package commands

import (
	"context"
	"encoding/json"
	"errors"

	"github.com/jackc/pgx/v5"
)

// Update the cumulative wager and its XP together with the source link.
// The entry records the rank before the award, even on a promotion.
func awardProjectionXP(ctx context.Context, tx pgx.Tx, user, bet, currency, wager, payout int64) error {
	if _, err := rankProgress(ctx, tx, user, false); err != nil {
		return err
	}
	var oldXP, already int64
	var same bool
	err := tx.QueryRow(ctx, `SELECT xp_delta,awarded_wager_minor,user_id=$2 AND currency_id=$3
 FROM rank_xp_entries WHERE bet_id=$1 FOR UPDATE`, bet, user, currency).Scan(&oldXP, &already, &same)
	create := errors.Is(err, pgx.ErrNoRows)
	if !create {
		if err != nil {
			return err
		}
		if !same {
			return errProjectionConflict
		}
		if wager <= already {
			return nil
		}
	}
	var rate string
	var target int64
	err = tx.QueryRow(ctx, `SELECT coalesce(r.xp_per_major_unit,1)::text,
 greatest(0,div($2::numeric*coalesce(r.xp_per_major_unit,1),
 power(10::numeric,least(12,greatest(0,coalesce(c.precision,2))))))::bigint
 FROM currencies c LEFT JOIN rank_currency_xp_rates r ON r.currency_id=c.id WHERE c.id=$1`, currency, wager).Scan(&rate, &target)
	if err != nil {
		return err
	}
	delta := max(int64(0), target-oldXP)
	data, err := json.Marshal(fields{"last_wager_delta_minor": wager - already, "last_xp_delta": delta, "bet_minor": wager, "payout_minor": payout})
	if err != nil {
		return err
	}
	meta := string(data)
	if create {
		_, err = tx.Exec(ctx, `INSERT INTO rank_xp_entries(user_id,rank_id,currency_id,bet_id,source_type,source_id,xp_delta,awarded_wager_minor,xp_per_major_unit,meta,created_at,updated_at)
 SELECT user_id,rank_id,$2,$3,'bet',$3,$4,$5,$6::numeric,$7::json,now(),now() FROM user_rank_progress WHERE user_id=$1`, user, currency, bet, target, wager, rate, meta)
	} else {
		_, err = tx.Exec(ctx, `UPDATE rank_xp_entries SET rank_id=p.rank_id,xp_delta=$3,awarded_wager_minor=$4,
 xp_per_major_unit=$5::numeric,meta=$6::json,updated_at=now() FROM user_rank_progress p
 WHERE p.user_id=$1 AND bet_id=$2`, user, bet, target, wager, rate, meta)
	}
	if err != nil || delta == 0 {
		return err
	}
	_, err = tx.Exec(ctx, "UPDATE user_rank_progress SET lifetime_xp=lifetime_xp+$2 WHERE user_id=$1", user, delta)
	if err != nil {
		return err
	}
	_, err = rankProgress(ctx, tx, user, false)
	return err
}
