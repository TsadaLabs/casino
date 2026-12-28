package readapi

import (
	"errors"
	"net/http"
	"open-casino/api-go/internal/access"

	"github.com/jackc/pgx/v5"
)

type privateRead func(http.ResponseWriter, *http.Request, identity)

func (api catalog) registerPrivate(mux *routeMux) {
	api.registerHistory(mux)
	mux.HandleFunc("GET /api/player/favorites", api.protected(false, api.favorites))
	mux.HandleFunc("GET /api/player/favorites/status", api.protected(false, api.favoriteStatus))
	api.registerReferenceReads(mux)
	mux.HandleFunc("GET /api/player/bonuses", api.protected(false, api.playerBonuses))
	mux.HandleFunc("GET /api/player/wallets/{wallet}/payment-options", api.protected(false, api.paymentOptions))
	mux.HandleFunc("GET /api/admin/me", api.protected(true, adminMe))
	mux.HandleFunc("GET /api/player/currencies", api.protected(false, api.playerCurrencies))
	mux.HandleFunc("GET /api/player/wallets", api.protected(false, api.wallets))
	mux.HandleFunc("GET /api/player/wallets/{wallet}/balance", api.protected(false, api.balance))
	mux.HandleFunc("GET /api/player/wallets/{wallet}/statement", api.protected(false, api.statement))
}

type identity = access.Actor

func (api catalog) protected(admin bool, next privateRead) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Cache-Control", "no-store, private")
		actor, err := access.Authenticate(api.db, r)
		if errors.Is(err, pgx.ErrNoRows) {
			respond(w, 401, map[string]string{"message": "Unauthenticated."})
			return
		}
		if err != nil {
			failure(w, err)
			return
		}
		if admin {
			if actor.Role != "admin" {
				respond(w, 403, map[string]string{"message": "Forbidden. Admin access required."})
				return
			}
		} else {
			data, err := access.CountryDecision(api.db, r, "country_blocked_")
			if err != nil {
				failure(w, err)
				return
			}
			if data["is_allowed"] == false {
				delete(data, "is_allowed")
				respond(w, 451, data)
				return
			}
		}
		next(w, r, actor)
	}
}

func adminMe(w http.ResponseWriter, r *http.Request, actor identity) {
	if !actor.Verified {
		respond(w, 403, map[string]string{"message": "Email verification is required."})
		return
	}
	respond(w, 200, map[string]any{"data": map[string]any{"user": map[string]any{"id": actor.ID, "email": actor.Email, "role": actor.Role}}})
}
