package commands

import (
	"context"
	"crypto/rand"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"fmt"
	"hash/crc32"
	"math/big"
	"strconv"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

// Called only after locking and consuming a valid login_challenges challenge.
// Return a rejection with nil error to commit its consumption. Storage errors
// must roll back the entire operation, including the challenge deletion.
func (ch loginChallenge) login(ctx context.Context, tx pgx.Tx) (emailResult, error) {
	// A row lock cannot serialize two first registrations before the account exists.
	if _, err := tx.Exec(ctx, "SELECT pg_advisory_xact_lock(hashtextextended($1, 0))", "player-login:"+ch.address); err != nil {
		return emailResult{}, err
	}
	var id int64
	var role string
	// Select only fixed column names. A saved challenge retains its original channel.
	column := "email"
	if ch.channel == "phone" {
		column = "phone"
	}
	err := tx.QueryRow(ctx, "SELECT id,role FROM users WHERE "+column+"=$1 FOR UPDATE", ch.address).Scan(&id, &role)
	kind := "auth.player.login"
	switch {
	case errors.Is(err, pgx.ErrNoRows):
		if ch.intent != "register" || ch.terms == nil {
			return loginError("identifier", "No account was found. Register to create one."), nil
		}
		kind = "auth.player.registered"
		id, err = ch.register(ctx, tx, column)
	case err != nil:
		return emailResult{}, err
	case role != "player":
		return loginError("code", "Unable to continue with this identifier."), nil
	default:
		_, err = tx.Exec(ctx, `UPDATE users SET `+column+`_verified_at=coalesce(`+column+`_verified_at,now()),
     terms_accepted_at=coalesce(terms_accepted_at,$2::timestamptz),updated_at=now()
     WHERE id=$1 AND (`+column+`_verified_at IS NULL OR (terms_accepted_at IS NULL AND $2::timestamptz IS NOT NULL))`, id, ch.terms)
	}
	if err != nil {
		return emailResult{}, err
	}
	var terms any
	if ch.terms != nil {
		terms = ch.terms.UTC().Format("2006-01-02T15:04:05.000000Z")
	}
	details := fields{"identifier_type": ch.channel, "intent": ch.intent, "device_name": ch.device, "status": "success", "terms_accepted_at": terms}
	if err = recordAuthEvent(ctx, tx, kind, id, loginSource, nil, nil, details); err != nil {
		return emailResult{}, err
	}
	if err = ch.record(ctx, tx, "otp.player.verified", id); err != nil {
		return emailResult{}, err
	}
	return issuePlayerSession(ctx, tx, id, ch.device)
}

func issuePlayerSession(ctx context.Context, tx pgx.Tx, id int64, device string) (emailResult, error) {
	rank, err := rankProgress(ctx, tx, id, false)
	if err != nil {
		return emailResult{}, err
	}
	user, err := profileUser(ctx, tx, id, rank)
	if err != nil {
		return emailResult{}, err
	}
	rows, err := tx.Query(ctx, catalogsql.WalletList, id, id)
	if err != nil {
		return emailResult{}, err
	}
	wallets, err := pgx.CollectRows(rows, pgx.RowToMap)
	if err != nil {
		return emailResult{}, err
	}
	if len(wallets) > 0 {
		user["wallets"] = wallets
	}
	token, err := issueToken(ctx, tx, id, device)
	if err != nil {
		return emailResult{}, err
	}
	return emailResult{200, fields{"data": fields{"user": user, "token": token}}}, nil
}

func (ch loginChallenge) register(ctx context.Context, tx pgx.Tx, column string) (int64, error) {
	var id int64
	for attempt := 0; attempt < 20; attempt++ {
		name, err := playerName()
		if err != nil {
			return 0, err
		}
		err = tx.QueryRow(ctx, `INSERT INTO users(`+column+`,`+column+`_verified_at,username,role,country_id,terms_accepted_at,created_at,updated_at)
    VALUES($1,now(),$2,'player',$3,$4,now(),now()) ON CONFLICT(username) DO NOTHING RETURNING id`,
			ch.address, name, ch.country, ch.terms).Scan(&id)
		if errors.Is(err, pgx.ErrNoRows) {
			continue
		}
		if err != nil {
			return 0, err
		}
		if err = provisionPlayerWallets(ctx, tx, id); err != nil {
			return 0, err
		}
		return id, nil
	}
	return 0, errors.New("unable to allocate fixture username")
}

func playerName() (string, error) {
	adjectives := [...]string{"Brave", "Bright", "Clever", "Cosmic", "Golden", "Happy", "Lucky", "Magic", "Neon", "Rapid", "Royal", "Silver", "Smart", "Sunny", "Swift"}
	nouns := [...]string{"Ace", "Champion", "Hero", "Player", "Rocket", "Spinner", "Star", "Winner"}
	const numbers = 999000
	n, err := rand.Int(rand.Reader, big.NewInt(int64(len(adjectives)*len(nouns)*numbers)))
	if err != nil {
		return "", err
	}
	i := int(n.Int64())
	return adjectives[i/numbers/len(nouns)] + nouns[i/numbers%len(nouns)] + strconv.Itoa(1000+i%numbers), nil
}

func issueToken(ctx context.Context, tx pgx.Tx, id int64, device string) (string, error) {
	// Match Sanctum's opaque token and checksum convention in the test profile.
	// Only the hash is stored. The contract checks the result with PHP Sanctum.
	var entropy [40]byte
	const alphabet = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789"
	for i := range entropy {
		n, err := rand.Int(rand.Reader, big.NewInt(int64(len(alphabet))))
		if err != nil {
			return "", err
		}
		entropy[i] = alphabet[n.Int64()]
	}
	secret := fmt.Sprintf("%s%08x", entropy[:], crc32.ChecksumIEEE(entropy[:]))
	digest := sha256.Sum256([]byte(secret))
	var tokenID int64
	err := tx.QueryRow(ctx, `INSERT INTO personal_access_tokens(tokenable_type,tokenable_id,name,token,abilities,created_at,updated_at)
  VALUES('App\Models\User',$1,$2,$3,'["*"]',now(),now()) RETURNING id`, id, device, hex.EncodeToString(digest[:])).Scan(&tokenID)
	if err != nil {
		return "", err
	}
	return strconv.FormatInt(tokenID, 10) + "|" + secret, nil
}
