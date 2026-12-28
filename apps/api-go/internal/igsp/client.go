package igsp

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"net/url"
	"os"
	"regexp"
	"strings"
	"time"
)

const Prefix = "/igsp/v1/"

var ID = regexp.MustCompile(`^[a-z][a-z0-9-]{1,39}$`)
var ErrPeer = errors.New("invalid or unavailable Tsada RGS connection")

var testPair = regexp.MustCompile(`^[A-Z0-9]{2,10}/[A-Z]{3}$`)
var testPrice = regexp.MustCompile(`^(0|[1-9][0-9]{0,11})(\.[0-9]{1,12})?$`)

type Config struct {
	TestRates  map[string]string `json:"test_rates,omitempty"`
	Operator   string            `json:"operator"`
	KeyID      string            `json:"key_id"`
	LaunchKey  []byte            `json:"launch_key"`
	WalletKey  []byte            `json:"wallet_key"`
	Endpoint   string            `json:"endpoint"`
	API        string            `json:"api_origin"`
	Player     string            `json:"player_origin"`
	Lobby      string            `json:"lobby_url"`
	TestWallet bool              `json:"test_wallet"`
}
type Client struct {
	TestRates                                     map[string]string
	Operator, KeyID, Endpoint, API, Player, Lobby string
	TestWallet                                    bool
	outbound, inbound                             Profile
	transport                                     *http.Client
}

func Load(path string) (*Client, error) {
	if path == "" {
		return nil, nil
	}
	f, e := os.Open(path)
	if e != nil {
		return nil, ErrPeer
	}
	defer f.Close()
	dec := json.NewDecoder(f)
	dec.DisallowUnknownFields()
	var cfg Config
	if dec.Decode(&cfg) != nil || dec.Decode(new(any)) != io.EOF {
		return nil, ErrPeer
	}
	return New(cfg, nil)
}
func origin(raw string) string {
	u, e := url.Parse(raw)
	if e != nil || u.Scheme != "https" || u.User != nil || u.Hostname() == "" || u.Fragment != "" || strings.Contains(raw, "\\") {
		return ""
	}
	return "https://" + u.Host
}
func New(c Config, transport http.RoundTripper) (*Client, error) {
	if !ID.MatchString(c.Operator) || c.Operator == "local" || !ID.MatchString(c.KeyID) || len(c.LaunchKey) < 64 || len(c.WalletKey) < 64 || bytes.Equal(c.LaunchKey, c.WalletKey) || origin(c.Lobby) == "" {
		return nil, ErrPeer
	}
	for _, v := range []string{c.Endpoint, c.API, c.Player} {
		if v == "" || origin(v) != v {
			return nil, ErrPeer
		}
	}
	for pair, price := range c.TestRates {
		if !testPair.MatchString(pair) || !testPrice.MatchString(price) || strings.Trim(price, "0.") == "" {
			return nil, ErrPeer
		}
	}
	profile := func(direction string, key []byte) Profile {
		return Profile{Tag: "sandbox." + c.Operator + "." + direction, Keys: map[string][]byte{c.KeyID: key}}
	}
	return &Client{
		TestRates: c.TestRates, Operator: c.Operator, KeyID: c.KeyID, Endpoint: c.Endpoint, API: c.API, Player: c.Player, Lobby: c.Lobby, TestWallet: c.TestWallet,
		outbound: profile("launch", c.LaunchKey), inbound: profile("wallet", c.WalletKey),
		transport: &http.Client{Timeout: 5 * time.Second, Transport: transport, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}}, nil
}

func (c *Client) Verify(r *http.Request, store Nonces) error {
	if r.Method != "POST" || r.URL.EscapedPath() != Prefix+"wallet" || r.URL.RawQuery != "" || len(r.Header.Values("X-Operator-ID")) != 1 || r.Header.Get("X-Operator-ID") != c.Operator || len(r.Header.Values("Idempotency-Key")) != 0 {
		return ErrInvalid
	}
	return c.inbound.Verify(r, store)
}

func (c *Client) request(ctx context.Context, path, key string, body any, out any) error {
	var raw []byte
	method, want := "GET", 200
	if body != nil {
		var err error
		raw, err = json.Marshal(body)
		if err != nil {
			return ErrPeer
		}
		method, want = "POST", 201
	}
	for attempt := 0; attempt < 2; attempt++ {
		r, err := http.NewRequestWithContext(ctx, method, c.Endpoint+Prefix+path, bytes.NewReader(raw))
		if err != nil {
			return ErrPeer
		}
		r.Header.Set("X-Operator-ID", c.Operator)
		if method == "POST" {
			r.Header.Set("Idempotency-Key", key)
			r.Header.Set("Content-Type", "application/json")
		}
		if c.outbound.Sign(r, c.KeyID) != nil {
			return ErrPeer
		}
		res, err := c.transport.Do(r)
		if err != nil {
			continue
		}
		data, err := io.ReadAll(io.LimitReader(res.Body, 4<<20))
		res.Body.Close()
		if err != nil || res.StatusCode >= 500 {
			continue
		}
		if res.StatusCode != want || len(data) >= 4<<20 || json.Unmarshal(data, out) != nil {
			return ErrPeer
		}
		return nil
	}
	return ErrPeer
}

type Launch struct {
	URL          string `json:"url"`
	Ref          string `json:"session_ref"`
	Presentation string `json:"presentation"`
	Expires      int    `json:"expires_in"`
}

var launchPath = regexp.MustCompile(`^/launch/[a-zA-Z0-9_-]+$`)

func (c *Client) Launch(ctx context.Context, key string, body map[string]any) (Launch, error) {
	var l Launch
	if c.request(ctx, "sessions", key, body, &l) != nil || origin(l.URL) != c.API || !launchPath.MatchString(strings.TrimPrefix(l.URL, c.API)) || l.Ref == "" || len(l.Ref) > 256 || l.Expires < 1 || l.Expires > 60 || l.Presentation != "iframe" && l.Presentation != "redirect" {
		return Launch{}, ErrPeer
	}
	return l, nil
}

type Card struct {
	ID          string            `json:"id"`
	Studio      string            `json:"provider_id"`
	Name        string            `json:"name"`
	Thumbnail   string            `json:"thumbnail"`
	Status      string            `json:"status"`
	Categories  []string          `json:"categories"`
	Currencies  []string          `json:"currencies"`
	Countries   []string          `json:"restricted_countries"`
	Devices     []string          `json:"devices"`
	Demo        bool              `json:"has_demo"`
	RTP         string            `json:"rtp,omitempty"`
	Languages   []string          `json:"languages,omitempty"`
	ReleaseDate string            `json:"release_date,omitempty"`
	BonusBuy    *bool             `json:"has_bonus_buy,omitempty"`
	Freespins   *bool             `json:"has_freespins,omitempty"`
	Jackpot     *bool             `json:"has_jackpot,omitempty"`
	Volatility  string            `json:"volatility,omitempty"`
	MaxWin      json.Number       `json:"max_win_multiplier,omitempty"`
	Tags        []string          `json:"tags,omitempty"`
	Images      map[string]string `json:"images,omitempty"`
}
type Catalog struct {
	Studios map[string]string
	Games   []Card
}

func (c *Client) list(ctx context.Context, resource string) ([]Card, error) {
	items := []Card{}
	seen := map[string]bool{}
	var snapshot time.Time
	cursor := ""
	for i := 0; i < 500; i++ {
		path := resource + "?limit=100"
		if cursor != "" {
			path += "&cursor=" + url.QueryEscape(cursor)
		}
		var page struct {
			Data []Card
			Meta struct {
				More     *bool `json:"has_more"`
				Returned *int
				AsOf     time.Time `json:"as_of"`
			}
			Cursor struct{ Next *string }
		}
		if c.request(ctx, path, "", nil, &page) != nil || page.Data == nil || page.Meta.AsOf.IsZero() || page.Meta.Returned == nil || *page.Meta.Returned != len(page.Data) || page.Meta.More == nil || *page.Meta.More != (page.Cursor.Next != nil) {
			return nil, ErrPeer
		}
		if i > 0 && !snapshot.Equal(page.Meta.AsOf) {
			return nil, ErrPeer
		}
		snapshot = page.Meta.AsOf
		for _, v := range page.Data {
			if !ID.MatchString(v.ID) || seen[v.ID] || v.Status != "active" || strings.TrimSpace(v.Name) == "" || len(v.Name) > 255 {
				return nil, ErrPeer
			}
			seen[v.ID] = true
			items = append(items, v)
		}
		if !*page.Meta.More {
			return items, nil
		}
		if len(page.Data) == 0 || *page.Cursor.Next == "" || len(*page.Cursor.Next) > 512 || cursor == *page.Cursor.Next {
			return nil, ErrPeer
		}
		cursor = *page.Cursor.Next
	}
	return nil, ErrPeer
}
func (c *Client) Catalog(ctx context.Context) (Catalog, error) {
	result := Catalog{Studios: map[string]string{}}
	studios, e := c.list(ctx, "providers")
	if e != nil {
		return result, e
	}
	for _, v := range studios {
		result.Studios[v.ID] = v.Name
	}
	games, e := c.list(ctx, "games")
	if e != nil {
		return result, e
	}
	for _, g := range games {
		src := origin(g.Thumbnail)
		if result.Studios[g.Studio] == "" || src != c.Player && src != c.API || len(g.Thumbnail) > 2048 || len(g.Devices) == 0 || len(g.Currencies) == 0 || g.Countries == nil || len(g.Categories) == 0 {
			return result, ErrPeer
		}
		for _, code := range g.Currencies {
			if !currency.MatchString(code) {
				return result, ErrPeer
			}
		}
		for _, asset := range g.Images {
			if host := origin(asset); len(asset) > 2048 || host != c.Player && host != c.API {
				return result, ErrPeer
			}
		}
		for _, cat := range g.Categories {
			if !ID.MatchString(cat) {
				return result, ErrPeer
			}
		}
	}
	result.Games = games
	return result, nil
}

// A losing round has no credit callback. Only the authenticated round journal
// can confirm that no win or refund remains outstanding.
func (c *Client) Lost(ctx context.Context, round, transaction, amount, currency string) bool {
	var h struct {
		Round        string `json:"round_id"`
		Status       string
		Transactions []struct {
			ID                               string `json:"transaction_id"`
			Action, Amount, Currency, Status string
		}
	}
	if !digits.MatchString(round) || c.request(ctx, "rounds/"+round, "", nil, &h) != nil || h.Round != round || h.Status != "CLOSED" || len(h.Transactions) != 1 {
		return false
	}
	tx := h.Transactions[0]
	return tx.ID == transaction && tx.Action == "bet" && tx.Status == "applied" && tx.Amount == amount && tx.Currency == currency
}

var digits = regexp.MustCompile(`^[1-9][0-9]{0,18}$`)
