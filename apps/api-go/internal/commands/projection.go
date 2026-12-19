package commands

import (
	"context"
	"errors"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

var errProjectionConflict = errors.New("projection requires reconciliation")

type projectionSource struct {
	incoming              bool
	reference             *int64
	round                 string
	transaction, player   int64
	linked, game, session *int64
	currency              string
	created               time.Time
}

// This adapter accepts only an existing synthetic provider record. The
// projection never posts money or executes an external game request.
func (s apiService) projectBet(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	id, err := strconv.ParseInt(r.PathValue("id"), 10, 64)
	if err != nil || id <= 0 {
		w.WriteHeader(404)
		return
	}
	ctx := r.Context()
	err = projectTransaction(ctx, s.main, s.slots, id, false)
	switch {
	case err == nil:
		w.WriteHeader(204)
	case errors.Is(err, errProjectionConflict):
		send(w, 409, fields{"message": "Projection requires reconciliation."})
	default:
		fail(w, err)
	}
}

func projectSource(ctx context.Context, main, slots pgx.Tx, src projectionSource) (int64, error) {
	// Serialize projectors for the same player, including the first transaction
	// when there is no bet or rank progress row to lock yet.
	var provider, currency int64
	err := main.QueryRow(ctx, `SELECT p.id,c.id FROM users u CROSS JOIN providers p CROSS JOIN currencies c
 WHERE u.id=$1 AND u.role='player' AND p.slug='slotegrator' AND p.type='game' AND c.code=$2
 AND ($3::bigint IS NULL OR EXISTS(SELECT 1 FROM games WHERE id=$3))
 AND ($4::bigint IS NULL OR EXISTS(SELECT 1 FROM game_sessions WHERE id=$4 AND user_id=u.id AND currency_id=c.id AND game_id=$3))
 FOR UPDATE OF u`, src.player, src.currency, src.game, src.session).Scan(&provider, &currency)
	if errors.Is(err, pgx.ErrNoRows) {
		return 0, errProjectionConflict
	}
	if err != nil {
		return 0, err
	}
	if src.incoming {
		if err := src.resolveReferences(ctx, main, slots); err != nil {
			return 0, err
		}
	}
	bet, err := projectionBet(ctx, main, src, provider, currency)
	if err != nil {
		return 0, err
	}
	var ids []int64
	if err = main.QueryRow(ctx, "SELECT array_agg(transaction_id) FROM game_bet_links WHERE bet_id=$1", bet).Scan(&ids); err != nil {
		return 0, err
	}
	total, err := summarizeBet(ctx, slots, ids, bet, src.transaction)
	if err != nil {
		return 0, err
	}
	// Replaying a closed projection may repair the secondary pointer. Its
	// amounts, closure and XP must already agree. Do not reopen or re-award.
	var closed, matches bool
	err = main.QueryRow(ctx, `SELECT is_closed,
    status='closed' AND closed_at IS NOT NULL AND bet_minor=$2 AND payout_minor=$3
    AND has_final_flag=$4 AND close_reason IS NOT DISTINCT FROM $5
    AND started_at IS NOT DISTINCT FROM $6 AND last_transaction_at IS NOT DISTINCT FROM $7
    AND ($2=0 OR EXISTS (SELECT 1 FROM rank_xp_entries x WHERE x.bet_id=b.id
     AND x.source_type='bet' AND x.source_id=b.id AND x.user_id=b.player_id
     AND x.currency_id=b.currency_id AND x.awarded_wager_minor=b.bet_minor))
    FROM bets b WHERE id=$1`, bet, total.wager, total.payout, total.final, total.reason, total.first, total.last).Scan(&closed, &matches)
	if err != nil {
		return 0, err
	}
	if closed {
		if !matches || total.reason == nil {
			return 0, errProjectionConflict
		}
		return bet, nil
	}
	_, err = main.Exec(ctx, `UPDATE bets SET bet_minor=$2,payout_minor=$3,has_final_flag=$4,status=$5,
 is_closed=$6,close_reason=$7,started_at=$8,last_transaction_at=$9,
 closed_at=CASE WHEN $6 THEN coalesce(closed_at,now()) END,updated_at=now() WHERE id=$1`,
		bet, total.wager, total.payout, total.final, total.status, total.reason != nil, total.reason, total.first, total.last)
	if err != nil {
		return 0, err
	}
	if total.wager > 0 {
		err = awardProjectionXP(ctx, main, src.player, bet, currency, total.wager, total.payout)
	}
	return bet, err
}

func projectionBet(ctx context.Context, tx pgx.Tx, src projectionSource, provider, currency int64) (int64, error) {
	var bet int64
	var same bool
	err := tx.QueryRow(ctx, `SELECT b.id,b.player_id=$2 AND b.provider_id=$3 AND b.currency_id=$4
 AND b.game_id IS NOT DISTINCT FROM $5 AND b.session_id IS NOT DISTINCT FROM $6
 FROM game_bet_links l JOIN bets b ON b.id=l.bet_id WHERE l.transaction_id=$1 FOR UPDATE OF b`,
		src.transaction, src.player, provider, currency, src.game, src.session).Scan(&bet, &same)
	if err == nil {
		if !same || src.linked != nil && *src.linked != bet || src.reference != nil && *src.reference != bet {
			return 0, errProjectionConflict
		}
		return bet, nil
	}
	if !errors.Is(err, pgx.ErrNoRows) {
		return 0, err
	}
	if src.linked != nil {
		return 0, errProjectionConflict
	}
	if src.reference != nil {
		tag, e := tx.Exec(ctx, `INSERT INTO game_bet_links(transaction_id,bet_id)
 SELECT $1,id FROM bets WHERE id=$2 AND player_id=$3 AND provider_id=$4 AND currency_id=$5 AND game_id IS NOT DISTINCT FROM $6 AND session_id IS NOT DISTINCT FROM $7 AND NOT is_closed`, src.transaction, *src.reference, src.player, provider, currency, src.game, src.session)
		if e != nil {
			return 0, e
		}
		if tag.RowsAffected() != 1 {
			return 0, errProjectionConflict
		}
		return *src.reference, nil
	}
	args := []any{provider, src.player, currency, src.game, src.session}
	err = tx.QueryRow(ctx, `SELECT id,last_transaction_at <= $6 AND EXISTS(SELECT 1 FROM game_bet_links l WHERE l.bet_id=b.id)
 FROM bets b WHERE provider_id=$1 AND player_id=$2 AND currency_id=$3
 AND game_id IS NOT DISTINCT FROM $4 AND session_id IS NOT DISTINCT FROM $5 AND NOT is_closed
 AND ($7='' OR meta->>'provider_round'=$7)
 AND last_transaction_at>=now()-interval '600 seconds' ORDER BY last_transaction_at DESC,id DESC LIMIT 1 FOR UPDATE`, append(args, src.created, src.round)...).Scan(&bet, &same)
	if errors.Is(err, pgx.ErrNoRows) {
		err = tx.QueryRow(ctx, `INSERT INTO bets(provider_id,player_id,currency_id,game_id,session_id,status,meta,created_at,updated_at)
  VALUES($1,$2,$3,$4,$5,'open',CASE WHEN $6::text='' THEN '{"projection":{"warnings":[]}}'::json ELSE json_build_object('projection',json_build_object('warnings','[]'::json),'provider_round',$6::text) END,now(),now()) RETURNING id`, append(args, src.round)...).Scan(&bet)
	} else if err == nil && !same {
		return 0, errProjectionConflict
	}
	if err != nil {
		return 0, err
	}
	_, err = tx.Exec(ctx, "INSERT INTO game_bet_links(transaction_id,bet_id) VALUES($1,$2)", src.transaction, bet)
	return bet, err
}

type betSummary struct {
	wager, payout int64
	final         bool
	status        string
	reason        *string
	first, last   time.Time
}

func summarizeBet(ctx context.Context, slots pgx.Tx, ids []int64, bet, source int64) (betSummary, error) {
	var b betSummary
	var pending, timeout bool
	var count int
	err := slots.QueryRow(ctx, `WITH source AS (
   SELECT player_id,currency_code,game_uuid,session_id FROM slotegrator_transactions WHERE id=$3
  ), members AS (
   SELECT t.* FROM slotegrator_transactions t CROSS JOIN source s WHERE t.id=ANY($1::bigint[])
   AND (t.bet_id IS NULL OR t.bet_id=$2) AND t.player_id=s.player_id
   AND upper(t.currency_code)=upper(s.currency_code)
   AND t.game_uuid IS NOT DISTINCT FROM s.game_uuid
   AND t.session_id IS NOT DISTINCT FROM s.session_id
   AND t.action IN ('bet','win','refund','rollback')
  ) SELECT count(*),
  coalesce(sum(amount_minor) FILTER(WHERE status='processed' AND action='bet'),0)::bigint,
  coalesce(sum(amount_minor) FILTER(WHERE status='processed' AND action IN ('win','refund')),0)::bigint,
  bool_or(status='pending_resolution'),
  bool_or(lower(trim(coalesce(request_payload->>'finished',''))) IN ('1','true','yes','on')),
  (array_agg(created_at ORDER BY id))[1],(array_agg(created_at ORDER BY id DESC))[1],
  (array_agg(created_at ORDER BY id DESC))[1]<now()-interval '600 seconds'
  FROM members`, ids, bet, source).Scan(&count, &b.wager, &b.payout, &pending, &b.final, &b.first, &b.last, &timeout)
	if err != nil {
		return b, err
	}
	if count != len(ids) {
		return b, errProjectionConflict
	}
	b.status = "open"
	if pending {
		b.status = "pending_resolution"
	} else if b.final || timeout {
		reason := "timeout"
		if b.final {
			reason = "provider_finished"
		}
		b.status, b.reason = "closed", &reason
	}
	return b, nil
}

func ProjectBet(ctx context.Context, mainPool, slotPool *pgxpool.Pool, id int64) error {
	return projectTransaction(ctx, mainPool, slotPool, id, true)
}
func projectTransaction(ctx context.Context, mainPool, slotPool *pgxpool.Pool, id int64, incoming bool) error {
	return pgx.BeginTxFunc(ctx, slotPool, pgx.TxOptions{AccessMode: pgx.ReadWrite}, func(slots pgx.Tx) error {
		src := projectionSource{transaction: id, incoming: incoming}
		var player, session string
		err := slots.QueryRow(ctx, `SELECT t.bet_id,coalesce(t.player_id,''),upper(coalesce(t.currency_code,'')),g.game_id,coalesce(t.session_id,''),t.created_at
   FROM slotegrator_transactions t LEFT JOIN slotegrator_games g ON g.uuid=t.game_uuid
   WHERE t.id=$1 AND t.action IN ('bet','win','refund','rollback') FOR UPDATE OF t`, id).Scan(&src.linked, &player, &src.currency, &src.game, &session, &src.created)
		if errors.Is(err, pgx.ErrNoRows) {
			return nil
		}
		if err != nil {
			return err
		}
		src.player, err = strconv.ParseInt(player, 10, 64)
		if err != nil || src.player <= 0 || strings.HasPrefix(player, "+") {
			return errProjectionConflict
		}
		if session = strings.TrimSpace(session); session != "" {
			n, err := strconv.ParseInt(session, 10, 64)
			if err != nil || n <= 0 || strings.HasPrefix(session, "+") {
				return errProjectionConflict
			}
			src.session = &n
		}
		// Commit the source link with the bet and XP first. A failed second
		// commit is repaired on retry using that same link even for a closed bet.
		var bet int64
		err = pgx.BeginFunc(ctx, mainPool, func(main pgx.Tx) error {
			var err error
			bet, err = projectSource(ctx, main, slots, src)
			return err
		})
		if err != nil {
			return err
		}
		if src.linked != nil {
			return nil
		}
		_, err = slots.Exec(ctx, "UPDATE slotegrator_transactions SET bet_id=$1,updated_at=now() WHERE id=$2", bet, id)
		return err
	})
}

// For new provider receipts resolve explicit source references before
// considering an open round. A delayed or ambiguous reversal must never
// allocate a new bet or change a closed award.
func (s *projectionSource) resolveReferences(ctx context.Context, main, slots pgx.Tx) error {
	var status, action string
	var references []string
	err := slots.QueryRow(ctx, `SELECT t.status,t.action,coalesce(t.round_id,''),
 CASE WHEN action='rollback' THEN ARRAY(SELECT provider_transaction_id FROM slotegrator_rollback_items WHERE slotegrator_webhook_transaction_id=t.id)
 WHEN coalesce(t.bet_transaction_id,'')<>'' THEN ARRAY[t.bet_transaction_id] ELSE ARRAY[]::varchar[] END
 FROM slotegrator_transactions t WHERE t.id=$1`, s.transaction).Scan(&status, &action, &s.round, &references)
	if err != nil {
		return err
	}
	if status != "processed" {
		return errProjectionConflict
	}
	if len(references) == 0 {
		if action == "refund" || action == "rollback" {
			return errProjectionConflict
		}
		return nil
	}
	for _, ref := range references {
		var source int64
		err = slots.QueryRow(ctx, `SELECT r.id FROM slotegrator_transactions r JOIN slotegrator_transactions t ON t.id=$1
 WHERE r.provider_transaction_id=$2 AND r.status='processed' AND r.id<>t.id AND r.player_id=t.player_id
 AND upper(r.currency_code)=upper(t.currency_code) AND r.game_uuid IS NOT DISTINCT FROM t.game_uuid
 AND r.session_id IS NOT DISTINCT FROM t.session_id AND (t.action='rollback' OR r.action='bet')`, s.transaction, ref).Scan(&source)
		if errors.Is(err, pgx.ErrNoRows) {
			return errProjectionConflict
		}
		if err != nil {
			return err
		}
		var bet int64
		err = main.QueryRow(ctx, "SELECT bet_id FROM game_bet_links WHERE transaction_id=$1", source).Scan(&bet)
		if errors.Is(err, pgx.ErrNoRows) || s.reference != nil && *s.reference != bet {
			return errProjectionConflict
		}
		if err != nil {
			return err
		}
		s.reference = &bet
	}
	return nil
}
