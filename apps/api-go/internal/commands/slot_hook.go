package commands

import (
	"crypto/hmac"
	"crypto/sha1"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log"
	"net/http"
	"net/url"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
)

type slotForm struct {
	Values map[string]string
	Items  []map[string]string
}

var slotItemPattern = regexp.MustCompile(`^rollback_transactions\[(0|[1-9][0-9]{0,2})\]\[(action|amount|type|transaction_id)\]$`)

func slotEsc(v string) string { return strings.ReplaceAll(url.QueryEscape(v), "~", "%7E") }

// PHP sorts top-level fields only. Preserve nested rollback order, reject
// duplicate keys, and sign exactly the values passed to the posting path.
func parseSlotForm(raw string, headers map[string]string) (slotForm, string, error) {
	p := slotForm{Values: map[string]string{}}
	groups := map[string][]string{}
	bad := errors.New("invalid form")
	for key, v := range headers {
		groups[key] = []string{slotEsc(key) + "=" + slotEsc(v)}
	}
	for _, pair := range strings.Split(raw, "&") {
		k, v, ok := strings.Cut(pair, "=")
		key, e1 := url.QueryUnescape(k)
		value, e2 := url.QueryUnescape(v)
		if !ok || e1 != nil || e2 != nil || key == "" || strings.ContainsAny(key, " .\x00") || len(value) > 191 {
			return p, "", bad
		}
		group := key
		if match := slotItemPattern.FindStringSubmatch(key); match != nil {
			group = "rollback_transactions"
			n, _ := strconv.Atoi(match[1])
			if n > len(p.Items) || n >= 100 {
				return p, "", bad
			}
			if n == len(p.Items) {
				p.Items = append(p.Items, map[string]string{})
			}
			if _, exists := p.Items[n][match[2]]; exists {
				return p, "", bad
			}
			p.Items[n][match[2]] = value
		} else {
			if strings.ContainsAny(key, "[]") || group == "rollback_transactions" || groups[group] != nil {
				return p, "", bad
			}
			p.Values[key] = value
		}
		groups[group] = append(groups[group], slotEsc(key)+"="+slotEsc(value))
	}
	keys := make([]string, 0, len(groups))
	for k := range groups {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	var canonical []string
	for _, k := range keys {
		canonical = append(canonical, groups[k]...)
	}
	return p, strings.Join(canonical, "&"), nil
}
func (s pilot) slotHook(w http.ResponseWriter, r *http.Request) {
	reject := func(msg string) { send(w, 200, fields{"error_code": "INTERNAL_ERROR", "error_description": msg}) }
	headers := map[string]string{}
	for _, k := range []string{"X-Merchant-Id", "X-Timestamp", "X-Nonce", "X-Sign"} {
		if len(r.Header.Values(k)) != 1 || r.Header.Get(k) == "" || len(r.Header.Get(k)) > 191 {
			reject("Missing auth header.")
			return
		}
		if k != "X-Sign" {
			headers[k] = r.Header.Get(k)
		}
	}
	merchant := "fixture"
	if s.runtime != nil {
		merchant = s.runtime.MerchantID
	}
	if merchant == "" || headers["X-Merchant-Id"] != merchant {
		reject("Invalid merchant id.")
		return
	}
	ts, err := strconv.ParseInt(headers["X-Timestamp"], 10, 64)
	now := time.Now().Unix()
	if err != nil || ts < now-30 || ts > now+30 {
		reject("Expired request timestamp.")
		return
	}
	ctx := r.Context()
	var key string
	if s.runtime == nil {
		key, err = s.slotFixtureKey(ctx)
	} else {
		var active bool
		err = s.main.QueryRow(ctx, "SELECT EXISTS(SELECT 1 FROM providers WHERE type='game' AND slug='slotegrator' AND is_active)").Scan(&active)
		if active {
			key = s.runtime.MerchantKey
		}
	}
	if err != nil || key == "" {
		reject("Invalid merchant id.")
		return
	}
	raw, err := io.ReadAll(http.MaxBytesReader(w, r.Body, 65536))
	if err != nil || strings.TrimSpace(strings.SplitN(r.Header.Get("Content-Type"), ";", 2)[0]) != "application/x-www-form-urlencoded" {
		reject("")
		return
	}
	p, canonical, err := parseSlotForm(string(raw), headers)
	mac := hmac.New(sha1.New, []byte(key))
	mac.Write([]byte(canonical))
	if err != nil || !hmac.Equal([]byte(hex.EncodeToString(mac.Sum(nil))), []byte(r.Header.Get("X-Sign"))) {
		reject("Invalid sign.")
		return
	}
	action := p.Values["action"]
	reused := false
	err = pgx.BeginTxFunc(ctx, s.slots, pgx.TxOptions{AccessMode: pgx.ReadWrite}, func(tx pgx.Tx) error {
		tag, e := tx.Exec(ctx, `INSERT INTO slotegrator_nonces(merchant_id,nonce,action,received_at,created_at,updated_at) VALUES($3,$1,$2,now(),now(),now()) ON CONFLICT DO NOTHING`, headers["X-Nonce"], action, merchant)
		reused = tag.RowsAffected() == 0
		return e
	})
	if err != nil {
		reject("")
		return
	}
	if reused {
		reject("Duplicated nonce.")
		return
	}
	switch action {
	case "balance", "bet", "win", "rollback", "refund":
	default:
		reject("Unsupported action.")
		return
	}
	v := p.Values
	if v["_fx"] != "" || v["player_id"] == "" || v["currency"] == "" || len(v["currency"]) > 16 || len(v["type"]) > 64 || ((action == "rollback") != (len(p.Items) > 0)) ||
		(action != "balance" && (v["game_uuid"] == "" || v["transaction_id"] == "" || action != "refund" && v["type"] == "")) ||
		(action == "refund" && v["bet_transaction_id"] == "") || (action == "rollback" && v["type"] != "rollback") {
		reject("")
		return
	}
	if n, ok := v["casino_request_retry_count"]; ok {
		count, e := strconv.Atoi(n)
		if e != nil || count < 0 || count > 33 {
			reject("")
			return
		}
		delete(v, "casino_request_retry_count")
	}
	var wallet slotWallet
	wallet.User = commandNumber(v["player_id"])
	if wallet.User <= 0 {
		reject("Player not found.")
		return
	}
	err = s.main.QueryRow(ctx, `SELECT w.id,c.id,c.precision,w.balance_minor,c.code FROM users u JOIN wallets w ON w.id=u.selected_wallet_id AND w.user_id=u.id AND w.type='funds' JOIN currencies c ON c.id=w.currency_id WHERE u.id=$1 AND u.role='player'`, wallet.User).Scan(&wallet.ID, &wallet.Currency, &wallet.Precision, &wallet.Balance, &wallet.Code)
	if err != nil {
		reject("Wallet not found.")
		return
	}
	if err = s.slotRates(ctx, &wallet, strings.ToUpper(v["currency"])); err != nil {
		if errors.Is(err, pgx.ErrNoRows) {
			reject("Currency not found.")
		} else {
			reject("Exchange rate not found.")
		}
		return
	}
	if action == "balance" {
		balance, err := wallet.presented()
		if err != nil {
			reject("")
			return
		}
		send(w, 200, fields{"balance": balance})
		return
	}
	if action != "rollback" && v["amount"] != "" {
		if !unsignedDecimal.MatchString(v["amount"]) {
			reject("Invalid amount format.")
			return
		}
		if _, frac, _ := strings.Cut(v["amount"], "."); len(frac) > wallet.PayloadPrecision {
			reject("Invalid amount precision.")
			return
		}
	}
	out, err := s.settleSlot(ctx, p, wallet)
	if err != nil {
		var pgErr interface{ SQLState() string }
		if errors.As(err, &pgErr) {
			log.Printf("write contract SQL error %s", pgErr.SQLState())
		} else {
			log.Printf("slot receipt failed %T", err)
		}
		reject("")
		return
	}
	w.Header().Set("Content-Type", "application/json")
	w.Write(out)
}

type slotWallet struct {
	User, ID, Currency, Balance int64
	Precision, PayloadPrecision int
	Payload, Rate, ReturnRate   string
	Code                        string
}

func (w slotWallet) display() json.Number {
	if w.Precision == 0 {
		return json.Number(strconv.FormatInt(w.Balance, 10))
	}
	digits := fmt.Sprintf("%0*d", w.Precision+1, w.Balance)
	cut := len(digits) - w.Precision
	return json.Number(strings.TrimRight(strings.TrimRight(digits[:cut]+"."+digits[cut:], "0"), "."))
}
