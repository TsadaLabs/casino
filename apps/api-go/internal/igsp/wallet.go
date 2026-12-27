package igsp

import (
	"encoding/json"
	"fmt"
	"io"
	"regexp"
	"strconv"
	"strings"
	"unicode/utf8"
)

type Request struct {
	Action   string `json:"action"`
	Player   string `json:"player_id"`
	Session  string `json:"session_id"`
	Game     string `json:"game_id"`
	Currency string `json:"currency"`
	ID       string `json:"transaction_id,omitempty"`
	Round    string `json:"round_id,omitempty"`
	Type     string `json:"type,omitempty"`
	Bet      string `json:"bet_transaction_id,omitempty"`
	Amount   string `json:"amount,omitempty"`
}
type Receipt struct {
	Status    string `json:"status,omitempty"`
	ID        string `json:"transaction_id,omitempty"`
	Reference string `json:"operator_transaction_id,omitempty"`
	Balance   string `json:"balance,omitempty"`
	Currency  string `json:"currency,omitempty"`
	Reason    string `json:"reason,omitempty"`
}

const MaxMinor = int64(900719925474)

var decimal = regexp.MustCompile(`^(0|[1-9][0-9]{0,9})\.[0-9]{2}$`)
var currency = regexp.MustCompile(`^[A-Z]{3}$`)

func Format(n int64) string { return fmt.Sprintf("%d.%02d", n/100, n%100) }
func Parse(reader io.Reader) (Request, int64, bool) {
	var q Request
	fields := map[string]*string{"action": &q.Action, "player_id": &q.Player, "session_id": &q.Session, "game_id": &q.Game, "currency": &q.Currency, "transaction_id": &q.ID, "round_id": &q.Round, "type": &q.Type, "bet_transaction_id": &q.Bet, "amount": &q.Amount}
	d := json.NewDecoder(reader)
	if v, e := d.Token(); e != nil || v != json.Delim('{') {
		return q, 0, false
	}
	for d.More() {
		key, e := d.Token()
		name, ok := key.(string)
		dst := fields[name]
		if e != nil || !ok || dst == nil || d.Decode(dst) != nil || *dst == "" || len(*dst) > 256 || !utf8.ValidString(*dst) || strings.ContainsAny(*dst, "\x00\ufffd") {
			return q, 0, false
		}
		delete(fields, name)
	}
	if v, e := d.Token(); e != nil || v != json.Delim('}') || d.Decode(new(any)) != io.EOF || q.Player == "" || q.Session == "" || !ID.MatchString(q.Game) || !currency.MatchString(q.Currency) {
		return q, 0, false
	}
	if q.Action == "balance" {
		return q, 0, len(fields) == 5
	}
	if q.ID == "" || !digits.MatchString(q.Round) || !decimal.MatchString(q.Amount) {
		return q, 0, false
	}
	switch q.Action {
	case "bet":
		if q.Type != "bet" || q.Bet != "" {
			return q, 0, false
		}
	case "win", "refund":
		if q.Bet == "" || q.Bet == q.ID || q.Action == "win" && q.Type != "win" || q.Action == "refund" && q.Type != "bet" {
			return q, 0, false
		}
	default:
		return q, 0, false
	}
	n, e := strconv.ParseInt(strings.Replace(q.Amount, ".", "", 1), 10, 64)
	return q, n, e == nil && n > 0 && n <= MaxMinor
}
