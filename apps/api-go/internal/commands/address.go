package commands

import (
	"context"
	"encoding/json"
	"errors"
	"github.com/jackc/pgx/v5"
	"net/url"
	"strings"
)

func depositAddress(ctx context.Context, tx pgx.Tx, user, wallet int64, in fields) (emailResult, error) {
	var zero emailResult
	var cur, owner int64
	if err := tx.QueryRow(ctx, "SELECT user_id,currency_id FROM wallets WHERE id=$1 AND type='funds' FOR UPDATE", wallet).Scan(&owner, &cur); err != nil {
		return zero, err
	}
	if owner != user {
		return zero, badCommand(403, "")
	}
	const key = "provider_currency_route_id"
	route := commandNumber(in[key])
	var provider, currency int64
	var slug, direction, configured, secret, coin, node string
	var active bool
	err := tx.QueryRow(ctx, `SELECT p.id,r.currency_id,p.slug,r.direction,r.is_active AND p.is_active,coalesce(r.cpay_currency_id,r.meta->>'cpay_currency_id',''),
 coalesce(CASE WHEN p.config #>> '{cpay,base_url}'='http://simulator:8090' AND p.config #>> '{cpay,public_key}'='fixture' THEN p.config #>> '{cpay,private_key}' END,''),
 r.provider_currency_code,coalesce(r.meta->>'cpay_node_type',r.network_code,'')
 FROM provider_currency_routes r JOIN providers p ON p.id=r.provider_id WHERE r.id=$1 AND p.type='payment' FOR SHARE`, route).Scan(&provider, &currency, &slug, &direction, &active, &configured, &secret, &coin, &node)
	if errors.Is(err, pgx.ErrNoRows) {
		return zero, validationError(key, "The selected provider currency route id is invalid.")
	}
	if err != nil {
		return zero, err
	}
	switch {
	case slug != "cpay":
		return zero, validationError(key, "Selected route is not supported by this payment method.")
	case !active:
		return zero, validationError(key, "Selected route is not active.")
	case currency != cur:
		return zero, validationError(key, "Selected route is not available for this wallet currency.")
	case direction != "both" && direction != "deposit":
		return zero, validationError(key, "Selected route does not support deposits.")
	}
	if o, _ := ctx.Value(deliveryContext{}).(*Options); o != nil {
		secret = o.PaymentKey
		if secret == "" {
			return zero, validationError("provider", "Payment method configuration is incomplete.")
		}
	}
	var id int64
	err = tx.QueryRow(ctx, `UPDATE wallet_addresses SET last_used_at=now(),updated_at=now() WHERE id=(
 SELECT id FROM wallet_addresses WHERE wallet_id=$1 AND provider_id=$2 AND provider_currency_route_id=$3 AND status='active'
 AND (expires_at IS NULL OR expires_at>now()) ORDER BY id DESC LIMIT 1) RETURNING id`, wallet, provider, route).Scan(&id)
	if errors.Is(err, pgx.ErrNoRows) {
		if secret == "" {
			return zero, validationError("provider", "Payment method configuration is incomplete.")
		}
		failure := badCommand(422, "Unable to create a deposit address for the selected payment method.")
		headers, err := cpayHeaders(ctx, secret)
		if err != nil {
			return zero, failure
		}
		items, err := listCpayCurrencies(ctx, headers)
		if err != nil {
			return zero, failure
		}
		var selected fields
		var matches int
		for _, item := range items {
			if configured != "" && item["_id"] == configured {
				selected = item
				matches = 1
				break
			}
			name, _ := item["name"].(string)
			network, _ := item["nodeType"].(string)
			if strings.EqualFold(name, coin) && canonicalNetwork(network) == canonicalNetwork(node) {
				matches++
				selected = item
			}
		}
		if matches != 1 {
			return zero, failure
		}
		currencyID := selected["_id"].(string)
		if currencyID == "." || currencyID == ".." || url.PathEscape(currencyID) != currencyID {
			return zero, failure
		}
		var response struct{ Data struct{ Address, ID string } }
		base, _ := paymentEndpoint(ctx)
		err = providerJSON(ctx, base, "POST", "/api/public/wallet/"+currencyID, []byte(`{"typeWallet":"user","setMain":false}`), headers, 1, &response)
		if err != nil || strings.TrimSpace(response.Data.Address) == "" || strings.TrimSpace(response.Data.ID) == "" {
			return zero, failure
		}
		meta, _ := json.Marshal(fields{"provider": "cpay", "cpay_wallet_id": response.Data.ID, "cpay_currency_id": currencyID, "cpay_currency_name": selected["name"], "cpay_currency_title": selected["title"], "cpay_node_type": selected["nodeType"]})
		err = tx.QueryRow(ctx, `INSERT INTO wallet_addresses(wallet_id,provider_id,provider_currency_route_id,address,reference,status,is_default,last_used_at,meta,created_at,updated_at)
 VALUES($1,$2,$3,$4,$5,'active',false,now(),$6::json,now(),now()) RETURNING id`, wallet, provider, route, response.Data.Address, response.Data.ID, string(meta)).Scan(&id)
		if err != nil {
			return zero, err
		}
	} else if err != nil {
		return zero, err
	}
	row, err := commandRow(ctx, tx, `SELECT a.id,a.wallet_id,a.provider_currency_route_id,a.address,a.tag,a.memo,a.status,a.is_default,
 to_char(a.expires_at,`+resourceTime+`) expires_at,to_char(a.last_used_at,`+resourceTime+`) last_used_at,
 json_build_object('id',r.id,'provider_currency_code',r.provider_currency_code,'network_code',r.network_code,'network_label',r.network_label,'direction',r.direction) provider_currency_route
 FROM wallet_addresses a JOIN provider_currency_routes r ON r.id=a.provider_currency_route_id WHERE a.id=$1`, id)
	return emailResult{200, fields{"data": row}}, err
}
