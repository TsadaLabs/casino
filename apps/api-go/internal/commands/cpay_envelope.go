package commands

import (
	"bytes"
	"crypto/aes"
	"crypto/cipher"
	"crypto/hmac"
	"crypto/md5"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"net/http"
	"strings"
	"time"
	"unicode/utf8"
)

// Fixture-only CryptoJS compatibility. Authenticate both the token and the
// ciphertext before opening either CBC envelope. Never accept unsigned JWTs.
func openCpayFixture(encoded, password string) []byte {
	b, err := base64.StdEncoding.DecodeString(encoded)
	if err != nil || len(b) < 32 || len(b)%16 != 0 || string(b[:8]) != "Salted__" || password == "" {
		return nil
	}
	var derived, prev []byte
	for len(derived) < 48 {
		h := md5.New()
		h.Write(prev)
		h.Write([]byte(password))
		h.Write(b[8:16])
		prev = h.Sum(nil)
		derived = append(derived, prev...)
	}
	block, err := aes.NewCipher(derived[:32])
	if err != nil {
		return nil
	}
	body := b[16:]
	cipher.NewCBCDecrypter(block, derived[32:]).CryptBlocks(body, body)
	n := int(body[len(body)-1])
	if n == 0 || n > 16 || !bytes.Equal(body[len(body)-n:], bytes.Repeat([]byte{byte(n)}, n)) {
		return nil
	}
	return body[:len(body)-n]
}

type cpayMessage struct {
	Order    string `json:"orderId"`
	Kind     string `json:"typeTransaction"`
	Incoming string `json:"incomingTxHash"`
	Hash     string `json:"hash"`
	System   string `json:"systemStatus"`
	Currency string `json:"currency"`
	Wallet   struct {
		ID string `json:"id"`
	} `json:"wallet"`
	Payer   string `json:"payer"`
	Network string `json:"blockchain"`
	Amount  any    `json:"amount"`
	Status  any    `json:"status"`
}

func (m cpayMessage) external() string {
	if m.Hash != "" {
		return m.Hash
	}
	return m.Incoming
}
func (m cpayMessage) valid() bool {
	valid := func(v string, n int) bool {
		return strings.TrimSpace(v) != "" && utf8.RuneCountInString(v) <= n && !strings.ContainsAny(v, "\r\n\x00")
	}
	for _, v := range []string{m.Hash, m.Incoming, m.Payer} {
		if v != "" && !valid(v, 191) {
			return false
		}
	}
	return valid(m.Order, 191) && valid(m.Kind, 64) && valid(m.Currency, 32) && valid(m.Wallet.ID, 191) && valid(m.System, 64) && utf8.RuneCountInString(m.Network) <= 64 && m.Amount != nil
}
func (s pilot) cpayHook(w http.ResponseWriter, r *http.Request) {
	reject := func(code int, msg string) { send(w, code, fields{"status": "error", "message": msg}) }
	token, ok := strings.CutPrefix(r.Header.Get("Authorization"), "Bearer ")
	if !ok || token == "" {
		reject(401, "No token auth sent.")
		return
	}
	parts := strings.Split(token, ".")
	if len(parts) != 3 {
		reject(401, "Token is not parsed.")
		return
	}
	var secret string
	var err error
	if s.runtime != nil {
		err = s.main.QueryRow(r.Context(), `SELECT $1::text FROM providers WHERE slug='cpay' AND type='payment' AND is_active`, s.runtime.PaymentKey).Scan(&secret)
	} else {
		err = s.main.QueryRow(r.Context(), `SELECT config #>> '{cpay,private_key}' FROM providers WHERE slug='cpay' AND type='payment' AND is_active AND config #>> '{cpay,base_url}'='http://simulator:8090' AND config #>> '{cpay,public_key}'='fixture'`).Scan(&secret)
	}
	decode := base64.RawURLEncoding.Strict().DecodeString
	header, _ := decode(parts[0])
	claims, _ := decode(parts[1])
	sig, _ := decode(parts[2])
	var head struct{ Alg string }
	var auth struct {
		ID, Salt string
		Exp      int64
		Digest   string `json:"body_sha256"`
	}
	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write([]byte(parts[0] + "." + parts[1]))
	if err != nil || len(secret) < 32 || !hmac.Equal(sig, mac.Sum(nil)) || json.Unmarshal(header, &head) != nil || head.Alg != "HS256" || json.Unmarshal(claims, &auth) != nil || auth.ID == "" || auth.Salt == "" {
		reject(401, "Token is not valid.")
		return
	}
	if auth.Exp < time.Now().Unix() {
		reject(401, "Token is expired.")
		return
	}
	in, ok := catalogInput(w, r)
	if !ok {
		return
	}
	data, _ := in["data"].(string)
	if data == "" {
		reject(422, "Data not found.")
		return
	}
	digest := sha256.Sum256([]byte(data))
	if auth.Digest != hex.EncodeToString(digest[:]) {
		reject(401, "Token is not valid.")
		return
	}
	raw := openCpayFixture(data, string(openCpayFixture(auth.Salt, auth.ID)))
	var m cpayMessage
	d := json.NewDecoder(bytes.NewReader(raw))
	d.UseNumber()
	if !json.Valid(raw) || d.Decode(&m) != nil || !m.valid() {
		reject(422, "Body is not valid JSON.")
		return
	}
	switch m.Status {
	case true, "1", json.Number("1"):
		m.Status = true
	case false, "0", json.Number("0"):
		m.Status = false
	default:
		reject(422, "The status field must be true or false.")
		return
	}
	if m.Wallet.ID != auth.ID {
		reject(401, "Token wallet id does not match payload.")
		return
	}
	if err = s.receiveCpay(r, m, string(raw)); err != nil {
		fail(w, err)
		return
	}
	send(w, 200, fields{"status": "ok"})
}
