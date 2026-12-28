package commands

import (
	"context"
	"crypto/cipher"
	"net/http"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"open-casino/api-go/internal/access"
	"open-casino/api-go/internal/igsp"
)

type Options struct {
	RGS                                           *igsp.Client
	ProviderCipher                                cipher.AEAD
	ProviderTimeout                               time.Duration
	ResendKey                                     string
	SandboxDeposits, Withdrawals                  bool
	GamingURL, GamingKey                          string
	PublicAPI, PlayerOrigin, Version, UpdateOwner string
	OAuth                                         map[string]OAuthClient
	PaymentURL, PaymentPublic, SlotURL, RatesURL  string
	LaunchOrigins                                 map[string]bool
	PaymentKey                                    string
	TrackingToken, MerchantID, MerchantKey        string
	Authorize                                     func(context.Context, access.Actor, string, string) (string, error)
	SendCode                                      func(context.Context, string, string, []byte, string) error
}
type deliveryContext struct{}

func Register(mux *routeMux, main, slots *pgxpool.Pool, options Options) {
	s := apiService{main: main, slots: slots, runtime: &options}
	s.registerLocal(mux)
	mux.HandleFunc("POST /api/player/favorites/events", s.favoriteVisit)
	mux.HandleFunc("PUT /api/player/favorites/{game}", s.favorite)
	mux.HandleFunc("DELETE /api/player/favorites/{game}", s.favorite)
	s.registerIGSP(mux)
	mux.HandleFunc("GET /ops/jobs", s.queueStatus)
	s.registerSyncCommands(mux)
	s.registerSlotTools(mux)
	mux.HandleFunc("POST /api/admin/media/images/presign", s.media)
	mux.HandleFunc("POST /api/admin/media/images/complete", s.media)
	mux.HandleFunc("PUT /storage/{path...}", s.uploadObject)
	mux.HandleFunc("GET /storage/{path...}", s.publicObject)
	mux.HandleFunc("POST /api/admin/catalog/clear", s.clearCatalog)
	mux.HandleFunc("GET /api/admin/settings/updates", s.updateStatus)
	mux.HandleFunc("POST /api/admin/settings/updates/{action}", s.updateStatus)
	mux.HandleFunc("GET /api/player/oauth/{provider}/redirect", s.oauth)
	mux.HandleFunc("GET /api/player/oauth/{provider}/callback", s.oauth)
	mux.HandleFunc("POST /api/player/oauth/exchange", s.oauth)
	mux.HandleFunc("POST /api/player/wallets/{id}/deposit-address", s.payment(false, depositAddress))
	mux.HandleFunc("POST /api/player/deposit-requests", s.payment(false, paymentCommand(false)))
	mux.HandleFunc("POST /api/admin/providers/cpay/currencies/refresh", s.refreshCpay)
	mux.HandleFunc("POST /api/admin/settings/exchange-rates/sync", s.syncRates)
	mux.HandleFunc("POST /api/public/sessions", s.launch)
	mux.HandleFunc("POST /api/public/visit", s.visit)
	mux.HandleFunc("POST /api/player/sessions", s.launch)
	mux.HandleFunc("POST /api/hooks/cpay", s.cpayHook)
	mux.HandleFunc("POST /api/player/withdrawal-requests", s.payment(false, paymentCommand(true)))
	mux.HandleFunc("POST /api/admin/withdrawal-requests/{id}/approve", s.payment(true, reviewWithdrawal(true)))
	withDelivery := func(h http.HandlerFunc) http.HandlerFunc {
		return func(w http.ResponseWriter, r *http.Request) {
			h(w, r.WithContext(context.WithValue(r.Context(), deliveryContext{}, s.runtime)))
		}
	}
	for _, action := range []string{"login", "register", "verify-otp", "resend-otp"} {
		mux.HandleFunc("POST /api/admin/"+action, withDelivery(s.adminAuth))
	}
	for _, action := range []string{"start", "resend", "verify"} {
		mux.HandleFunc("POST /api/player/auth/"+action, withDelivery(s.passwordless))
	}
	for _, action := range []string{"request", "verify"} {
		mux.HandleFunc("POST /api/player/email-verification/"+action, withDelivery(s.playerEmail))
	}
	mux.HandleFunc("POST /api/broadcasting/auth", s.authorizePrivateChannel)
	mux.HandleFunc("POST /api/internal/frontend-tracking/bootstrap", s.tracking)
	mux.HandleFunc("POST /api/hooks/slotegrator", s.slotHook)
	mux.HandleFunc("POST /api/admin/players/{id}/bonuses", s.financial(true, issueBonus))
	mux.HandleFunc("POST /api/player/bonuses/{id}/cancel", s.financial(false, cancelBonus))
	mux.HandleFunc("POST /api/admin/withdrawal-requests/{id}/reject", s.financial(true, reviewWithdrawal(false)))
	mux.HandleFunc("GET /api/admin/settings/email-sender", s.editSettings)
	mux.HandleFunc("PUT /api/admin/settings/email-sender", s.editSettings)
	mux.HandleFunc("POST /api/admin/currency-routes", s.editCurrencyRoute)
	mux.HandleFunc("PUT /api/admin/currency-routes/{id}", s.editCurrencyRoute)
	mux.HandleFunc("DELETE /api/admin/currency-routes/{id}", s.editCurrencyRoute)
}

func DeliverRules(ctx context.Context, tx pgx.Tx, id int64) error { return deliver(ctx, tx, id) }
