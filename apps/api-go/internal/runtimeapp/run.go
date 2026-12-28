package runtimeapp

import (
	"context"
	"errors"
	"log"
	"net"
	"net/http"
	"net/netip"
	"net/url"
	"os"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"github.com/redis/go-redis/v9"
	"open-casino/api-go/internal/commands"
	"open-casino/api-go/internal/dbjson"
	"open-casino/api-go/internal/igsp"
	"open-casino/api-go/internal/readapi"
	"open-casino/api-go/internal/routeaudit"
	"open-casino/api-go/internal/schema"
)

type app struct {
	feeds commands.Options
	proxy []netip.Prefix
	rates string

	main, slots, reader, slotReader *pgxpool.Pool
	redis                           *redis.Client
	key, secret, stream             string
	origins                         map[string]bool
}

type failure struct {
	stage string
	cause error
}

func (e *failure) Error() string { return e.stage }
func (e *failure) Unwrap() error { return e.cause }
func Diagnostic(err error) string {
	text := "casino process failed"
	var f *failure
	if errors.As(err, &f) {
		text += " during " + f.stage
	}
	var pg interface{ SQLState() string }
	if errors.As(err, &pg) {
		text += " SQLSTATE=" + pg.SQLState()
	}
	return text
}

func pool(ctx context.Context, dsn, db string, reader bool) (*pgxpool.Pool, error) {
	u, e := url.Parse(dsn)
	if e != nil || (u.Scheme != "postgres" && u.Scheme != "postgresql") || u.Hostname() == "" || u.User.Username() == "" || len(u.Path) < 2 {
		return nil, errors.New("explicit postgres url required")
	}
	cfg, e := pgxpool.ParseConfig(dsn)
	if e != nil {
		return nil, e
	}
	if db != "" {
		if cfg.ConnConfig.Database == db {
			return nil, errors.New("distinct databases required")
		}
		cfg.ConnConfig.Database = db
	}
	cfg.ConnConfig.ConnectTimeout = 5 * time.Second
	cfg.ConnConfig.RuntimeParams["timezone"] = "UTC"
	cfg.ConnConfig.RuntimeParams["search_path"] = "public"
	cfg.ConnConfig.RuntimeParams["statement_timeout"] = "15000"
	cfg.ConnConfig.RuntimeParams["lock_timeout"] = "5000"
	if reader {
		cfg.ConnConfig.RuntimeParams["default_transaction_read_only"] = "on"
	}
	cfg.ConnConfig.DefaultQueryExecMode = pgx.QueryExecModeExec
	cfg.AfterConnect = dbjson.AfterConnect
	return pgxpool.NewWithConfig(ctx, cfg)
}
func (a *app) close() {
	for _, p := range []*pgxpool.Pool{a.main, a.slots, a.reader, a.slotReader} {
		if p != nil {
			p.Close()
		}
	}
	if a.redis != nil {
		a.redis.Close()
	}
}

func Run(ctx context.Context, mode string) error {
	switch mode {
	case "api", "websocket", "migrate", "worker", "scheduler":
	default:
		return &failure{"command selection", nil}
	}
	var a app
	defer a.close()
	slots := os.Getenv("CASINO_SLOTS_DATABASE")
	if slots == "" {
		return &failure{"CASINO_SLOTS_DATABASE configuration", nil}
	}
	urlKey := "CASINO_WRITE_DSN"
	if mode == "migrate" {
		urlKey = "CASINO_MIGRATE_DSN"
	}
	if mode == "websocket" {
		urlKey = "CASINO_READ_DSN"
	}
	var err error
	a.main, err = pool(ctx, os.Getenv(urlKey), "", mode == "websocket")
	if err != nil {
		return &failure{urlKey, err}
	}
	a.slots, err = pool(ctx, os.Getenv(urlKey), slots, mode == "websocket")
	if err != nil {
		return &failure{"provider connection", err}
	}
	if mode == "migrate" {
		b := schema.Bootstrap{Reader: os.Getenv("CASINO_READ_ROLE"), Writer: os.Getenv("CASINO_WRITE_ROLE"), Email: os.Getenv("CASINO_ADMIN_EMAIL"), Password: []byte(os.Getenv("CASINO_ADMIN_PASSWORD"))}
		defer clear(b.Password)
		if err = schema.Install(ctx, a.main, a.slots, b); err != nil {
			return &failure{"schema installation", err}
		}
		log.Print("both database schemas verified")
		return nil
	}
	if mode == "api" {
		a.reader, err = pool(ctx, os.Getenv("CASINO_READ_DSN"), "", true)
		if err != nil {
			return &failure{"reader configuration", err}
		}
		a.slotReader, err = pool(ctx, os.Getenv("CASINO_READ_DSN"), slots, true)
		if err != nil {
			return &failure{"provider reader configuration", err}
		}
	}
	for _, db := range []struct {
		p    *pgxpool.Pool
		kind string
		read bool
	}{{a.main, "main", mode == "websocket"}, {a.slots, "slots", mode == "websocket"}, {a.reader, "main", true}, {a.slotReader, "slots", true}} {
		if db.p == nil {
			continue
		}
		if err = schema.Ready(ctx, db.p, db.kind); err != nil {
			return &failure{"schema readiness", err}
		}
		var writable, owner bool
		err = db.p.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM pg_class WHERE relnamespace='public'::regnamespace AND relkind IN ('r','p') AND has_table_privilege(current_user,oid,'INSERT,UPDATE,DELETE,TRUNCATE')),
 has_schema_privilege('public','CREATE') OR has_table_privilege('casino_migrations','UPDATE')`).Scan(&writable, &owner)
		if err != nil || owner || writable == db.read {
			return &failure{"database role verification", err}
		}
	}
	opts, err := redis.ParseURL(os.Getenv("CASINO_REDIS_URL"))
	if err != nil {
		return &failure{"Redis configuration", err}
	}
	opts.DialTimeout = 3 * time.Second
	a.redis = redis.NewClient(opts)
	if err = a.redis.Ping(ctx).Err(); err != nil {
		return &failure{"Redis connection", err}
	}
	a.stream = "casino:v1:"
	if mode == "scheduler" || mode == "api" {
		a.rates, err = providerBase(os.Getenv("CASINO_RATES_URL"))
		if err != nil {
			return &failure{"rates endpoint", err}
		}
	}
	if mode == "scheduler" {
		return a.schedule(ctx)
	}

	if mode == "worker" || mode == "api" {
		a.feeds.SlotURL, err = commands.ProviderURL(os.Getenv("CASINO_SLOT_URL"))
		if err != nil {
			return &failure{"games endpoint", err}
		}
		a.feeds.MerchantID = os.Getenv("CASINO_SLOT_MERCHANT")
		a.feeds.MerchantKey = os.Getenv("CASINO_SLOT_KEY")
		a.feeds.GamingURL, err = commands.ProviderURL(os.Getenv("CASINO_GAMINGDBX_URL"))
		if err != nil {
			return &failure{"GamingDBX endpoint", err}
		}
		a.feeds.GamingKey = os.Getenv("CASINO_GAMINGDBX_KEY")
		a.feeds.ProviderCipher, err = commands.ProviderCipher(os.Getenv("CASINO_PROVIDER_MASTER_KEY"))
		if err != nil {
			return &failure{"provider encryption key", err}
		}
		a.feeds.Withdrawals = os.Getenv("CASINO_CPAY_WITHDRAWALS") == "enabled"
		a.feeds.PaymentURL, err = providerBase(os.Getenv("CASINO_CPAY_URL"))
		a.feeds.PaymentPublic = os.Getenv("CASINO_CPAY_PUBLIC_KEY")
		a.feeds.PaymentKey = os.Getenv("CASINO_CPAY_PRIVATE_KEY")
		if err != nil || ((a.feeds.PaymentPublic != "" || a.feeds.PaymentKey != "") && (a.feeds.PaymentURL == "" || a.feeds.PaymentPublic == "" || len(a.feeds.PaymentKey) < 32)) {
			return &failure{"payout configuration", err}
		}
	}
	if mode == "worker" {
		return a.work(ctx)
	}
	a.key = os.Getenv("CASINO_WS_KEY")
	a.secret = os.Getenv("CASINO_WS_SECRET")
	a.origins = map[string]bool{}
	for _, origin := range strings.Split(os.Getenv("CASINO_ORIGINS"), ",") {
		u, e := url.Parse(strings.TrimSpace(origin))
		if e != nil || u.Host == "" || u.Path != "" || u.User != nil || u.RawQuery != "" || u.Fragment != "" || (u.Scheme != "https" && u.Scheme != "http") {
			return &failure{"CASINO_ORIGINS", nil}
		}
		a.origins[u.String()] = true
	}
	if len(a.secret) < 32 || a.key == "" || strings.ContainsAny(a.key, "/:{} ") {
		return &failure{"websocket configuration", nil}
	}
	addr := os.Getenv("CASINO_LISTEN")
	if addr == "" {
		addr = ":8080"
		if mode == "websocket" {
			addr = ":8081"
		}
	}
	for _, raw := range strings.Split(os.Getenv("CASINO_TRUSTED_PROXIES"), ",") {
		if raw == "" {
			continue
		}
		prefix, err := netip.ParsePrefix(strings.TrimSpace(raw))
		if err != nil || prefix.Bits() == 0 {
			return &failure{"trusted proxy configuration", err}
		}
		a.proxy = append(a.proxy, prefix)
	}
	mux := &routeaudit.Mux{}
	mux.HandleFunc("GET /up", a.ready)
	if mode == "api" {
		destinations := map[string]bool{}
		for _, raw := range strings.Split(os.Getenv("CASINO_LAUNCH_ORIGINS"), ",") {
			base, err := providerBase(strings.TrimSpace(raw))
			if err != nil {
				return &failure{"launch origins", err}
			}
			if base != "" {
				destinations[base] = true
			}
		}

		public, err := providerBase(os.Getenv("CASINO_PUBLIC_API_URL"))
		if err != nil {
			return &failure{"public API URL", err}
		}
		player, err := providerBase(os.Getenv("CASINO_PLAYER_URL"))
		if err != nil {
			return &failure{"player URL", err}
		}
		oauth := map[string]commands.OAuthClient{}
		for _, provider := range []string{"google", "facebook"} {
			prefix := "CASINO_" + strings.ToUpper(provider)
			oauth[provider] = commands.OAuthClient{ID: os.Getenv(prefix + "_CLIENT_ID"), Secret: os.Getenv(prefix + "_CLIENT_SECRET")}
		}
		options := a.feeds
		options.RGS, err = igsp.Load(os.Getenv("CASINO_IGSP_FILE"))
		if err != nil {
			return &failure{"Tsada RGS configuration", err}
		}
		if options.RGS != nil {
			if options.RGS.TestWallet && (options.Withdrawals || options.PaymentURL != "") {
				return &failure{"Tsada RGS test wallet requires isolated test funds", nil}
			}
			go commands.ReconcileRGS(ctx, a.main, options.RGS)
		}
		options.PublicAPI, options.PlayerOrigin, options.OAuth = public, player, oauth
		options.Version = os.Getenv("CASINO_VERSION")
		options.UpdateOwner = os.Getenv("CASINO_UPDATE_OWNER")
		options.LaunchOrigins, options.RatesURL = destinations, a.rates
		options.ResendKey = os.Getenv("CASINO_RESEND_KEY")

		options.SandboxDeposits = os.Getenv("CASINO_SANDBOX_DEPOSITS") == "enabled" && !options.Withdrawals && options.PaymentURL == "" && options.SlotURL == ""
		options.TrackingToken = os.Getenv("CASINO_TRACKING_TOKEN")
		options.Authorize, options.SendCode = a.authorize, sendCode
		var operator string
		if options.RGS != nil {
			operator = options.RGS.Operator
		}
		readapi.RegisterWithProviders(mux, a.reader, a.slotReader, options.ProviderDefaults(), operator, options.RGS != nil && options.RGS.TestWallet)
		commands.Register(mux, a.main, a.slots, options)
	} else {
		mux.HandleFunc("GET /app/{key}", a.websocket(ctx))
	}
	srv := &http.Server{Addr: addr, Handler: a.wrap(mux), ReadHeaderTimeout: 5 * time.Second, ReadTimeout: 12 * time.Second, WriteTimeout: 25 * time.Second, IdleTimeout: 60 * time.Second, MaxHeaderBytes: 32768}
	done := make(chan error, 1)
	go func() { done <- srv.ListenAndServe() }()
	log.Printf("casino %s started", mode)
	select {
	case <-ctx.Done():
		stop, cancel := context.WithTimeout(context.Background(), 20*time.Second)
		defer cancel()
		return srv.Shutdown(stop)
	case err := <-done:
		return &failure{"http listener", err}
	}
}

func (a *app) ready(w http.ResponseWriter, r *http.Request) {
	ctx, cancel := context.WithTimeout(r.Context(), 2*time.Second)
	defer cancel()
	for _, db := range []*pgxpool.Pool{a.main, a.slots, a.reader, a.slotReader} {
		if db != nil && db.Ping(ctx) != nil {
			w.WriteHeader(503)
			return
		}
	}
	if a.redis.Ping(ctx).Err() != nil {
		w.WriteHeader(503)
		return
	}
	w.WriteHeader(200)
}

func (a *app) wrap(next *routeaudit.Mux) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		a.clientAddress(r)
		id := requestID()
		w.Header().Set("X-Request-ID", id)
		w.Header().Set("X-Content-Type-Options", "nosniff")
		origin := r.Header.Get("Origin")
		w.Header().Add("Vary", "Origin")
		if origin != "" {
			if !a.origins[origin] {
				w.WriteHeader(403)
				return
			}
			w.Header().Set("Access-Control-Allow-Origin", origin)
			w.Header().Set("Access-Control-Allow-Credentials", "true")
			w.Header().Set("Access-Control-Allow-Methods", "GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS")
			w.Header().Set("Access-Control-Allow-Headers", "Authorization, Content-Type, Accept, X-Requested-With, X-Socket-ID, X-XSRF-TOKEN, X-Request-ID, X-Upload-Token, Cache-Control")
			if r.Method == "OPTIONS" {
				w.WriteHeader(204)
				return
			}
		}
		if r.URL.Path != "/up" {
			var mode string
			pool := a.reader
			if pool == nil {
				pool = a.main
			}
			var paused bool
			err := pool.QueryRow(r.Context(), `SELECT mode, CASE WHEN $1 THEN EXISTS(
 SELECT FROM settings WHERE "group"='site' AND name='maintenance'
 AND payload->>'mode' IN ('maintenance','coming_soon')) ELSE false END
 FROM casino_availability WHERE singleton`, playerRoute(r.URL.Path)).Scan(&mode, &paused)
			if err != nil || !permitted(mode, r) || paused {
				w.Header().Set("Content-Type", "application/json")
				w.Header().Set("Cache-Control", "no-store")
				w.Header().Set("Retry-After", "60")
				w.WriteHeader(503)
				w.Write([]byte(`{"message":"Scheduled maintenance. Please retry."}`))
				return
			}
		}
		measured := &statusWriter{ResponseWriter: w}
		if a.reader != nil {
			w = measured
		}
		start := time.Now()
		defer func() {
			if recover() != nil {
				log.Printf("request failed id=%s", id)
				w.WriteHeader(500)
			}
			if r.Pattern != "" && r.URL.Path != "/up" && a.reader != nil {
				if measured.code == 0 {
					measured.code = 200
				}
				log.Printf("request id=%s pattern=%q status=%d elapsed_ms=%d", id, r.Pattern, measured.code, time.Since(start).Milliseconds())
			}
		}()
		if r.URL.Path == "/api/admin/login" {
			if !a.limit(r) {
				w.Header().Set("Retry-After", "60")
				w.WriteHeader(429)
				return
			}
		}
		next.ServeHTTP(w, r)
	})
}

func providerBase(raw string) (string, error) {
	if raw == "" {
		return "", nil
	}
	u, e := url.Parse(strings.TrimRight(raw, "/"))
	if e != nil || u.Scheme != "https" || u.Hostname() == "" || u.User != nil || u.Path != "" || u.RawQuery != "" || u.Fragment != "" || u.ForceQuery {
		return "", errors.New("invalid endpoint")
	}
	return "https://" + u.Host, nil
}

// Only accept headers replaced by the configured ingress. Never use an
// arbitrary client-supplied forwarding chain to choose a throttle identity.
func (a *app) clientAddress(r *http.Request) {
	host, port, _ := net.SplitHostPort(r.RemoteAddr)
	peer, err := netip.ParseAddr(host)
	trusted := false
	for _, p := range a.proxy {
		if err == nil && p.Contains(peer.Unmap()) {
			trusted = true
			break
		}
	}
	if !trusted {
		r.Header.Del("CF-IPCountry")
	} else if ip, err := netip.ParseAddr(r.Header.Get("X-Real-IP")); err == nil {
		r.RemoteAddr = net.JoinHostPort(ip.Unmap().String(), port)
	}
	for _, name := range []string{"X-Real-IP", "Forwarded", "CF-Connecting-IP", "X-Forwarded-For"} {
		r.Header.Del(name)
	}
}
