package runtimeapp

import (
	"bytes"
	"context"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha256"
	"crypto/tls"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"github.com/redis/go-redis/v9"
	"io"
	"net"
	"net/http"
	"net/mail"
	"net/smtp"
	"open-casino/api-go/internal/commands"
	"os"
	"strconv"
	"strings"
	"time"

	"github.com/gorilla/websocket"
	"open-casino/api-go/internal/access"
)

func requestID() string { var b [16]byte; rand.Read(b[:]); return hex.EncodeToString(b[:]) }
func (a *app) limit(r *http.Request) bool {
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return false
	}
	digest := sha256.Sum256([]byte(host))
	n, err := a.redis.Eval(r.Context(), `local v=redis.call('INCR',KEYS[1]);if v==1 then redis.call('EXPIRE',KEYS[1],60) end;return v`, []string{fmt.Sprintf("%sauth:%x", a.stream, digest)}).Int()
	return err == nil && n <= 10
}

// An OTP is delivered only over authenticated TLS. Keep credentials, recipient
// and message out of request logs and queue diagnostics.
func sendCode(ctx context.Context, channel, address string, code []byte) error {
	unavailable := errors.New("delivery unavailable")
	if channel == "phone" {
		base, err := providerBase(os.Getenv("TERMII_BASE_URL"))
		sender, key, network := os.Getenv("TERMII_SENDER_ID"), os.Getenv("TERMII_API_KEY"), os.Getenv("TERMII_CHANNEL")
		if err != nil || base == "" || key == "" || sender == "" {
			return unavailable
		}
		if network == "" {
			network = "generic"
		}
		msg := map[string]any{"api_key": key, "to": strings.TrimPrefix(address, "+"), "from": sender, "channel": network, "type": "plain", "sms": "Your TsadaBet verification code is " + string(code) + ". It expires in 5 minutes."}
		return sendMessage(ctx, deliveryClient(), base+"/api/sms/send", "", msg)
	}
	if channel != "email" {
		return unavailable
	}
	addr := os.Getenv("CASINO_SMTP_ADDR")
	host, _, err := net.SplitHostPort(addr)
	from := os.Getenv("MAIL_FROM_ADDRESS")
	user, password := os.Getenv("CASINO_SMTP_USER"), os.Getenv("CASINO_SMTP_PASSWORD")
	if os.Getenv("CASINO_RESEND_KEY") == "" && (err != nil || user == "" || password == "") {
		return unavailable
	}
	for _, v := range []string{address, from} {
		m, e := mail.ParseAddress(v)
		if e != nil || m.Address != v || strings.ContainsAny(v, "\r\n") {
			return unavailable
		}
	}
	if key := os.Getenv("CASINO_RESEND_KEY"); key != "" {
		return sendMessage(ctx, deliveryClient(), "https://api.resend.com/emails", key, map[string]any{"from": from, "to": []string{address}, "subject": "Verification code", "text": "Your verification code is " + string(code) + "."})
	}
	d := tls.Dialer{Config: &tls.Config{ServerName: host, MinVersion: tls.VersionTLS12}, NetDialer: &net.Dialer{Timeout: 4 * time.Second}}
	conn, err := d.DialContext(ctx, "tcp", addr)
	if err != nil {
		return unavailable
	}
	defer conn.Close()
	conn.SetDeadline(time.Now().Add(6 * time.Second))
	c, err := smtp.NewClient(conn, host)
	if err != nil {
		return unavailable
	}
	defer c.Close()
	if c.Auth(smtp.PlainAuth("", user, password, host)) != nil || c.Mail(from) != nil || c.Rcpt(address) != nil {
		return unavailable
	}
	body, err := c.Data()
	if err != nil {
		return unavailable
	}
	if _, err = fmt.Fprintf(body, "From: %s\r\nTo: %s\r\nSubject: Verification code\r\n\r\nYour verification code is %s.\r\n", from, address, code); err != nil {
		return unavailable
	}
	return body.Close()
}

func (a *app) signature(socket, channel string) string {
	mac := hmac.New(sha256.New, []byte(a.secret))
	mac.Write([]byte(socket + ":" + channel))
	return a.key + ":" + hex.EncodeToString(mac.Sum(nil))
}
func (a *app) authorize(ctx context.Context, actor access.Actor, socket, channel string) (string, error) {
	sig := a.signature(socket, channel)
	err := a.redis.Set(ctx, a.stream+"grant:"+sig, strconv.FormatInt(actor.TokenID, 10), time.Minute).Err()
	return sig, err
}

type message struct {
	Event   string `json:"event"`
	Channel string `json:"channel,omitempty"`
	Data    any    `json:"data"`
}
type subscription struct {
	Channel string `json:"channel"`
	Auth    string `json:"auth"`
}

func (a *app) websocket(parent context.Context) http.HandlerFunc {
	up := websocket.Upgrader{HandshakeTimeout: 5 * time.Second, CheckOrigin: func(r *http.Request) bool { return a.origins[r.Header.Get("Origin")] }}
	return func(w http.ResponseWriter, r *http.Request) {
		if r.PathValue("key") != a.key {
			w.WriteHeader(404)
			return
		}
		conn, err := up.Upgrade(w, r, nil)
		if err != nil {
			return
		}
		defer conn.Close()
		ctx, cancel := context.WithCancel(parent)
		defer cancel()
		var b [12]byte
		rand.Read(b[:])
		socket := fmt.Sprintf("%d.%d", uintFrom(b[:6]), uintFrom(b[6:]))
		write := func(m message) error {
			conn.SetWriteDeadline(time.Now().Add(4 * time.Second))
			return conn.WriteJSON(m)
		}
		if write(message{Event: "pusher:connection_established", Data: fmt.Sprintf(`{"socket_id":"%s","activity_timeout":30}`, socket)}) != nil {
			return
		}
		conn.SetReadLimit(16384)
		type input struct {
			Event string          `json:"event"`
			Data  json.RawMessage `json:"data"`
		}
		incoming := make(chan input, 8)
		go func() {
			defer cancel()
			for {
				var in input
				conn.SetReadDeadline(time.Now().Add(75 * time.Second))
				if conn.ReadJSON(&in) != nil {
					return
				}
				select {
				case incoming <- in:
				case <-ctx.Done():
					return
				}
			}
		}()
		granted := map[string]int64{}
		var notices <-chan *redis.Message
		var sub *redis.PubSub
		defer func() {
			if sub != nil {
				sub.Close()
			}
		}()
		tick := time.NewTicker(20 * time.Second)
		defer tick.Stop()
		const presence = "private-dashboard.presence"
		online := a.stream + "online-players"
		// One expiring score per authenticated player, shared by every tab and replica.
		// Only administrators receive the count. No member identifiers leave Redis.
		snapshot := func() error {
			now := time.Now().Unix()
			count, err := a.redis.ZCount(ctx, online, strconv.FormatInt(now-45, 10), "+inf").Result()
			if err != nil {
				return err
			}
			return write(message{Event: "players.online", Channel: presence, Data: fmt.Sprintf(`{"count":%d}`, count)})
		}
		valid := func(id int64, channel string) bool {
			var actor access.Actor
			err := a.main.QueryRow(ctx, `SELECT u.id,u.role,u.email_verified_at IS NOT NULL FROM personal_access_tokens t JOIN users u ON u.id=t.tokenable_id WHERE t.id=$1 AND t.tokenable_type='App\Models\User' AND (t.expires_at IS NULL OR t.expires_at>now())`, id).Scan(&actor.ID, &actor.Role, &actor.Verified)
			if err != nil || actor.Role == "admin" && !actor.Verified || !commands.AllowsPrivateChannel(actor, channel) {
				return false
			}
			if channel == "private-player.presence" {
				now := time.Now().Unix()
				_, err = a.redis.Pipelined(ctx, func(p redis.Pipeliner) error {
					p.ZRemRangeByScore(ctx, online, "-inf", strconv.FormatInt(now-46, 10))
					p.ZAdd(ctx, online, redis.Z{Score: float64(now), Member: actor.ID})
					p.Expire(ctx, online, time.Minute)
					return nil
				})
			}
			return err == nil
		}
		for {
			select {
			case <-ctx.Done():
				return
			case <-tick.C:
				for ch, id := range granted {
					if !valid(id, ch) {
						return
					}
				}
				if _, ok := granted[presence]; ok && snapshot() != nil {
					return
				}
				if write(message{Event: "pusher:ping", Data: map[string]any{}}) != nil {
					return
				}
			case in := <-incoming:
				switch in.Event {
				case "pusher:ping":
					if write(message{Event: "pusher:pong", Data: map[string]any{}}) != nil {
						return
					}
				case "pusher:subscribe", "pusher:unsubscribe":
					var req subscription
					if json.Unmarshal(in.Data, &req) != nil {
						return
					}
					if in.Event == "pusher:unsubscribe" {
						delete(granted, req.Channel)
						continue
					}
					if len(granted) >= 16 || !hmac.Equal([]byte(req.Auth), []byte(a.signature(socket, req.Channel))) {
						return
					}
					id, err := a.redis.GetDel(ctx, a.stream+"grant:"+req.Auth).Int64()
					if err != nil || !valid(id, req.Channel) {
						return
					}
					if req.Channel == "private-dashboard.events" && sub == nil {
						sub = a.redis.Subscribe(ctx, a.stream+"admin")
						if _, err = sub.Receive(ctx); err != nil {
							return
						}
						notices = sub.Channel()
					}
					granted[req.Channel] = id
					if write(message{Event: "pusher_internal:subscription_succeeded", Channel: req.Channel, Data: "{}"}) != nil {
						return
					}
					if req.Channel == presence && snapshot() != nil {
						return
					}
				}
			case msg, ok := <-notices:
				if !ok {
					return
				}
				const ch = "private-dashboard.events"
				if id, ok := granted[ch]; ok {
					if !valid(id, ch) || write(message{Event: "admin.event.recorded", Channel: ch, Data: msg.Payload}) != nil {
						return
					}
				}
			}
		}
	}
}
func uintFrom(b []byte) uint64 {
	var n uint64
	for _, v := range b {
		n = n<<8 | uint64(v)
	}
	return n
}

func deliveryClient() *http.Client {
	return &http.Client{Timeout: 10 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
}
func sendMessage(ctx context.Context, client *http.Client, endpoint, key string, payload map[string]any) error {
	failed := errors.New("delivery unavailable")
	body, err := json.Marshal(payload)
	if err != nil {
		return failed
	}
	defer clear(body)
	req, err := http.NewRequestWithContext(ctx, "POST", endpoint, bytes.NewReader(body))
	if err != nil {
		return failed
	}
	req.Header.Set("Accept", "application/json")
	req.Header.Set("Content-Type", "application/json")
	if key != "" {
		req.Header.Set("Authorization", "Bearer "+key)
	}
	res, err := client.Do(req)
	if err != nil {
		return failed
	}
	defer res.Body.Close()
	if res.StatusCode < 200 || res.StatusCode >= 300 {
		return failed
	}
	_, err = io.Copy(io.Discard, io.LimitReader(res.Body, 16384))
	if err != nil {
		return failed
	}
	return nil
}
