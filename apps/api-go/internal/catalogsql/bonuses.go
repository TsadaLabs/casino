package catalogsql

const BonusSelect = `SELECT x.id,x.code,x.name,x.description,x.type,x.status,x.currency_id,
 CASE WHEN c.id IS NOT NULL THEN json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol) END AS currency,
 x.amount_minor,to_json(trim_scale(x.percentage)) AS percentage,x.max_bonus_amount_minor,x.min_deposit_amount_minor,
 to_json(trim_scale(x.wagering_multiplier)) AS wagering_multiplier,x.validity_hours,x.wallet_mode,x.bonus_mode,
 x.win_mode,x.completion_mode,x.is_claimable,x.bonus_config_json,
 to_char(x.created_at,` + isoFormat + `) AS created_at,to_char(x.updated_at,` + isoFormat + `) AS updated_at,x.deleted_at
 FROM bonuses x LEFT JOIN currencies c ON c.id=x.currency_id WHERE x.deleted_at IS NULL`

var BonusFilters = map[string][]string{
	"type_options":            {"deposit", "cashback", "no_deposit", "free_spins"},
	"status_options":          {"draft", "active", "inactive", "archived"},
	"wallet_mode_options":     {"bonus_first", "cash_first"},
	"bonus_mode_options":      {"sticky", "consumable"},
	"win_mode_options":        {"lock_to_bonus", "credit_cash"},
	"completion_mode_options": {"release_locked_winnings", "release_locked_winnings_and_forfeit_bonus_remainder", "release_bonus_and_winnings"},
}

const PlayerBonuses = `SELECT u.id,u.user_id,u.bonus_id,u.currency_id,u.status,u.is_claimable,
 u.source_type,u.source_id,u.bonus_amount_minor,u.bonus_balance_minor,u.locked_winnings_minor,
 u.wagering_multiplier::numeric(30,2)::text AS wagering_multiplier,u.wagering_required_minor,u.wagering_completed_minor,
 to_char(u.activated_at,` + isoFormat + `) AS activated_at,to_char(u.expires_at,` + isoFormat + `) AS expires_at,
 to_char(u.completed_at,` + isoFormat + `) AS completed_at,to_char(u.cancelled_at,` + isoFormat + `) AS cancelled_at,
 u.cancel_reason,u.snapshot_json,u.meta,
 CASE WHEN b.id IS NOT NULL THEN json_build_object('id',b.id,'code',b.code,'name',b.name,'type',b.type) END AS bonus,
 json_build_object('id',c.id,'code',c.code,'name',c.name,'symbol',c.symbol) AS currency,
 to_char(u.created_at,` + isoFormat + `) AS created_at,to_char(u.updated_at,` + isoFormat + `) AS updated_at
 FROM user_bonuses u LEFT JOIN bonuses b ON b.id=u.bonus_id AND b.deleted_at IS NULL
 JOIN currencies c ON c.id=u.currency_id`
