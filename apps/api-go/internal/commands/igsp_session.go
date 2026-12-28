package commands

import (
	"context"
	"encoding/json"
	"errors"
	"golang.org/x/text/language"
	"math/big"
	"net/http"
	"slices"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/igsp"
)

func (s apiService) launchRGS(w http.ResponseWriter, r *http.Request, in launchRequest) {
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("Referrer-Policy", "no-referrer")
	c := s.runtime.RGS
	demo := in.SessionType == "demo"
	if c == nil || !demo && !c.TestWallet {
		send(w, 403, fields{"message": "This game mode is unavailable."})
		return
	}
	ctx := r.Context()
	country := strings.ToUpper(strings.TrimSpace(r.Header.Get("CF-IPCountry")))
	in.provider = rgsSlug
	var session int64
	var external, player string
	var game igsp.Card
	var walletCode string
	rate, source := "1", "identity"
	precision := 2
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		var raw []byte
		if e := tx.QueryRow(ctx, `SELECT i.card::text,cur.code FROM igsp_games i JOIN games g ON g.id=i.game_id AND g.provider_id=i.provider_id
 JOIN providers p ON p.id=g.provider_id JOIN game_currency gc ON gc.game_id=g.id JOIN currencies cur ON cur.id=gc.currency_id
 WHERE g.id=$1 AND cur.id=$2 AND i.operator=$3 AND p.slug='tsada-rgs' AND p.is_active AND g.is_active AND i.available AND cur.is_enabled AND cur.precision=2
 FOR SHARE OF g,i,p,cur`, in.GameID, in.CurrencyID, c.Operator).Scan(&raw, &in.currency); e != nil {
			return e
		}
		if e := json.Unmarshal(raw, &game); e != nil {
			return e
		}
		if !slices.Contains(game.Devices, in.Device) || !slices.Contains(game.Currencies, in.currency) || demo && !game.Demo || !countryPatternRGS(country) || slices.Contains(game.Countries, country) {
			return igsp.ErrPeer
		}
		if len(game.Languages) > 0 && !slices.Contains(game.Languages, in.Language) {
			in.Language = game.Languages[0]
		}
		var wallet *int64
		if !demo {
			walletCurrency := in.CurrencyID
			if in.WalletCurrencyID != nil {
				walletCurrency = *in.WalletCurrencyID
			}
			if e := tx.QueryRow(ctx, "SELECT w.id,c.code,c.precision FROM wallets w JOIN currencies c ON c.id=w.currency_id WHERE w.user_id=$1 AND w.currency_id=$2 AND w.type='funds' AND c.is_enabled FOR SHARE OF w,c", *in.user, walletCurrency).Scan(&wallet, &walletCode, &precision); e != nil {
				return e
			}
			var e error
			rate, source, e = gameRate(ctx, tx, c, walletCurrency, in.CurrencyID, walletCode, in.currency)
			if e != nil {
				return e
			}
			scope := int64(0)
			if walletCurrency != in.CurrencyID {
				scope = *wallet
			}
			if e := tx.QueryRow(ctx, `INSERT INTO igsp_players(operator,user_id,wallet_scope) VALUES($1,$2,$3)
 ON CONFLICT(operator,user_id,wallet_scope) DO UPDATE SET user_id=excluded.user_id RETURNING external_id::text`, c.Operator, *in.user, scope).Scan(&player); e != nil {
				return e
			}
		}
		if e := tx.QueryRow(ctx, `INSERT INTO game_sessions(game_id,currency_id,session_type,redirect_url,status,created_at,updated_at,user_id)
 VALUES($1,$2,$3,'','pending',now(),now(),$4) RETURNING id`, in.GameID, in.CurrencyID, in.SessionType, in.user).Scan(&session); e != nil {
			return e
		}
		return tx.QueryRow(ctx, `INSERT INTO igsp_sessions(session_id,operator,player_id,game,wallet_id,country,currency,wallet_precision,wallet_per_game,rate_source)
 VALUES($1,$2,nullif($3,'')::uuid,$4,$5,$6,$7,$8,$9,$10) RETURNING external_id::text`, session, c.Operator, player, game.ID, wallet, country, in.currency, precision, rate, source).Scan(&external)
	})
	if errors.Is(err, errNoGameRate) {
		invalid(w, "wallet_currency_id", "No current exchange rate for this wallet and game currency. Choose another pair.")
		return
	}
	if errors.Is(err, pgx.ErrNoRows) || errors.Is(err, igsp.ErrPeer) {
		send(w, 403, fields{"message": "Game unavailable for this country, device or currency."})
		return
	}
	if err != nil {
		fail(w, err)
		return
	}
	payload := fields{"game_id": game.ID, "is_demo": demo, "currency": in.currency, "device": in.Device, "language": in.Language, "lobby_url": c.Lobby}
	if !demo {
		payload["player_id"] = player
		payload["session_id"] = external
		payload["country"] = country
	}
	launch, err := c.Launch(ctx, external, payload)
	finish, cancel := context.WithTimeout(context.WithoutCancel(ctx), 5*time.Second)
	defer cancel()
	var out result
	if err == nil {
		_, err = s.main.Exec(finish, "UPDATE igsp_sessions SET session_ref=$2 WHERE session_id=$1", session, launch.Ref)
	}
	if err != nil {
		out = result{status: 502, code: "provider_launch_failed", message: "Unable to start the game."}
	}
	incident, e := s.finish(finish, session, in, out)
	if e != nil {
		fail(w, e)
		return
	}
	if err != nil {
		send(w, 502, fields{"message": out.message, "error_code": out.code, "error_id": incident})
		return
	}
	data := fields{"redirect_url": launch.URL, "presentation": launch.Presentation, "player_origin": c.Player}
	if !demo {
		data["wallet_currency"] = walletCode
		data["game_currency"] = in.currency
		if source != "identity" {
			r, _ := new(big.Rat).SetString(rate)
			data["game_per_wallet"] = r.Inv(r).FloatString(12)
		}
	}
	send(w, 201, fields{"data": data})
}

func countryPatternRGS(code string) bool {
	region, err := language.ParseRegion(code)
	return err == nil && len(code) == 2 && region.IsCountry() && region.String() == code
}
