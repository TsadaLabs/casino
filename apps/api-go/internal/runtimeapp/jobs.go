package runtimeapp

import (
	"context"
	"errors"
	"fmt"
	"log"
	"os"
	"strconv"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
	"github.com/redis/go-redis/v9"
	"open-casino/api-go/internal/commands"
)

type queue struct {
	db   *pgxpool.Pool
	name string
}

func (a *app) queues() []queue {
	return []queue{{a.main, "events"}, {a.slots, "projections"}, {a.main, "payments"}}
}
func (a *app) schedule(ctx context.Context) error {
	done := make(chan struct{})
	go func() { defer close(done); a.hourly(ctx) }()
	defer func() { <-done }()
	ticker := time.NewTicker(time.Second)
	defer ticker.Stop()
	for {
		for _, q := range a.queues() {
			if err := a.publish(ctx, q); err != nil && ctx.Err() == nil {
				log.Printf("outbox publish delayed queue=%s", q.name)
			}
		}
		if err := a.clean(ctx); err != nil && ctx.Err() == nil {
			log.Print("scheduled cleanup delayed")
		}
		select {
		case <-ctx.Done():
			return nil
		case <-ticker.C:
		}
	}
}
func (a *app) clean(ctx context.Context) error {
	return pgx.BeginFunc(ctx, a.main, func(tx pgx.Tx) error {
		tag, err := tx.Exec(ctx, `INSERT INTO scheduler_runs(task,slot) VALUES ('expire',date_trunc('minute',now())) ON CONFLICT DO NOTHING`)
		if err != nil || tag.RowsAffected() == 0 {
			return err
		}
		_, err = tx.Exec(ctx, `DELETE FROM media_uploads WHERE completed_at IS NULL AND expires<extract(epoch from now())::bigint;
 DELETE FROM access_tokens WHERE expires_at<=now();
 DELETE FROM oauth_state WHERE expires<=now();
 DELETE FROM oauth_exchange WHERE expires<=now();
 DELETE FROM login_limits WHERE expires<extract(epoch from now())::bigint;
 DELETE FROM api_rate_limits WHERE expires<now();
 DELETE FROM account_challenges WHERE expires<extract(epoch from now()-interval '1 day')::bigint;
 DELETE FROM login_challenges WHERE expires<extract(epoch from now()-interval '1 day')::bigint;
 DELETE FROM scheduler_runs WHERE task='expire' AND slot<now()-interval '1 day';
 UPDATE scheduler_runs SET completed_at=now() WHERE task='expire' AND slot=date_trunc('minute',now())`, pgx.QueryExecModeSimpleProtocol)
		return err
	})
}

// PostgreSQL retains ownership until the effect commits. A lost XADD or
// a Redis reset can only delay delivery. The worker locks the same job ID.
func (a *app) publish(ctx context.Context, q queue) error {
	return pgx.BeginFunc(ctx, q.db, func(tx pgx.Tx) error {
		rows, err := tx.Query(ctx, `SELECT id FROM job_outbox WHERE completed_at IS NULL AND failed_at IS NULL AND available_at<=now()
 AND (published_at IS NULL OR published_at<now()-interval '60 seconds') AND (kind='withdrawal')=$1
 ORDER BY available_at,id LIMIT 50 FOR UPDATE SKIP LOCKED`, q.name == "payments")
		if err != nil {
			return err
		}
		ids, err := pgx.CollectRows(rows, pgx.RowTo[int64])
		if err != nil || len(ids) == 0 {
			return err
		}
		_, err = a.redis.Pipelined(ctx, func(pipe redis.Pipeliner) error {
			for _, id := range ids {
				pipe.XAdd(ctx, &redis.XAddArgs{Stream: a.stream + q.name, Values: map[string]any{"job": id}})
			}
			return nil
		})
		if err != nil {
			return err
		}
		_, err = tx.Exec(ctx, "UPDATE job_outbox SET published_at=now() WHERE id=ANY($1::bigint[])", ids)
		return err
	})
}

const group = "casino-workers-v1"

func (a *app) work(ctx context.Context) error {
	consumer := requestID()
	queues := a.queues()
	done := make(chan struct{}, len(queues))
	for _, q := range queues {
		go func() {
			defer func() { done <- struct{}{} }()
			name := a.stream + q.name
			for ctx.Err() == nil {
				err := a.redis.XGroupCreateMkStream(ctx, name, group, "0").Err()
				if err == nil || strings.Contains(err.Error(), "BUSYGROUP") {
					err = a.consume(ctx, q, name, consumer)
				}
				if err != nil && ctx.Err() == nil {
					log.Printf("consumer reconnecting queue=%s", q.name)
					select {
					case <-ctx.Done():
						return
					case <-time.After(time.Second):
					}
				}
			}
		}()
	}
	for range queues {
		<-done
	}
	return nil
}
func (a *app) consume(ctx context.Context, q queue, stream, consumer string) error {
	cursor := "0-0"
	for ctx.Err() == nil {
		batch, next, err := a.redis.XAutoClaim(ctx, &redis.XAutoClaimArgs{Stream: stream, Group: group, Consumer: consumer, MinIdle: 30 * time.Second, Start: cursor, Count: 12}).Result()
		if err != nil {
			return err
		}
		cursor = next
		if len(batch) == 0 {
			streams, e := a.redis.XReadGroup(ctx, &redis.XReadGroupArgs{Group: group, Consumer: consumer, Streams: []string{stream, ">"}, Block: 2 * time.Second, Count: 12}).Result()
			if errors.Is(e, redis.Nil) {
				continue
			}
			if e != nil {
				return e
			}
			for _, s := range streams {
				batch = append(batch, s.Messages...)
			}
		}
		for _, msg := range batch {
			id, e := strconv.ParseInt(fmt.Sprint(msg.Values["job"]), 10, 64)
			if e == nil && id > 0 {
				if err = a.runJob(ctx, q, id); err != nil {
					return err
				}
			}
			_, err = a.redis.TxPipelined(ctx, func(p redis.Pipeliner) error {
				p.XAck(ctx, stream, group, msg.ID)
				p.XDel(ctx, stream, msg.ID)
				return nil
			})
			if err != nil {
				return err
			}
		}
	}
	return nil
}
func (a *app) runJob(ctx context.Context, q queue, id int64) error {
	if q.name == "payments" {
		options, err := a.feeds.WithProvider(ctx, q.db, "cpay")
		if err != nil {
			return err
		}
		return commands.ExecutePayment(ctx, q.db, id, payoutSubmit(options))
	}
	return pgx.BeginFunc(ctx, q.db, func(tx pgx.Tx) error {
		var kind, phase string
		var source int64
		var version int
		err := tx.QueryRow(ctx, `SELECT kind,source_id,version,phase FROM job_outbox
 WHERE id=$1 AND completed_at IS NULL AND failed_at IS NULL AND available_at<=now() AND (kind='withdrawal')=$2 FOR UPDATE`, id, q.name == "payments").Scan(&kind, &source, &version, &phase)
		if errors.Is(err, pgx.ErrNoRows) {
			return nil
		}
		if err != nil {
			return err
		}
		err = pgx.BeginFunc(ctx, tx, func(unit pgx.Tx) error {
			if version != 1 {
				return errors.New("unknown job version")
			}
			switch kind {
			case "rules":
				if os.Getenv("RULES_ENGINE_ENABLED") == "false" {
					return nil
				}
				return commands.DeliverRules(ctx, unit, source)
			case "broadcast":
				var payload string
				if err := unit.QueryRow(ctx, `SELECT json_build_object('event',json_build_object('id',e.id,'event_id',e.event_id,'event_type',e.event_type,'user_id',e.user_id,
 'user_email',u.email,'timestamp',e.timestamp,'event_details',e.event_details,'incident_id',e.incident_id,'error_code',e.error_code,
 'provider_name',e.provider_name,'source',e.source,'created_at',e.created_at,'updated_at',e.updated_at))::text
 FROM events e LEFT JOIN users u ON u.id=e.user_id WHERE e.id=$1`, source).Scan(&payload); err != nil {
					return err
				}
				// Keep the publication marker with the Redis operation across a lost reply.
				return a.redis.Eval(ctx, `if redis.call("SET",KEYS[1],"1","NX","EX",86400) then return redis.call("PUBLISH",KEYS[2],ARGV[1]) end return 0`, []string{a.stream + "sent:" + strconv.FormatInt(id, 10), a.stream + "admin"}, payload).Err()
			case "catalog", "slotsync":
				return a.feeds.FeedPage(ctx, unit, a.main, kind, source, phase)
			case "projection":
				return commands.ProjectBet(ctx, a.main, a.slots, source)
			default:
				return errors.New("unavailable job handler")
			}
		})
		if err == nil {
			_, err = tx.Exec(ctx, "UPDATE job_outbox SET completed_at=now(),attempts=attempts+1,failure_code=NULL WHERE id=$1", id)
			return err
		}
		// Never retry a payout by treating it like an ordinary event.
		log.Printf("job not completed queue=%s id=%d", q.name, id)
		_, err = tx.Exec(ctx, `UPDATE job_outbox SET attempts=attempts+1,published_at=NULL,failure_code='handler_failed',
 available_at=now()+make_interval(secs=>power(2,least(attempts,8))::integer),failed_at=CASE WHEN attempts>=4 OR kind='withdrawal' THEN now() END WHERE id=$1`, id)
		if err == nil && (kind == "catalog" || kind == "slotsync") {
			table := "catalog_sync_runs"
			if kind == "slotsync" {
				table = "slotegrator_sync_runs"
			}
			_, err = tx.Exec(ctx, "UPDATE "+table+" SET status='failed',last_error='Provider sync failed',finished_at=now(),updated_at=now(),failed_items=failed_items+1 WHERE id=$1 AND status IN ('queued','running') AND EXISTS(SELECT 1 FROM job_outbox WHERE id=$2 AND failed_at IS NOT NULL)", source, id)
		}
		return err
	})
}

func (a *app) hourly(ctx context.Context) {
	ticker := time.NewTicker(time.Minute)
	defer ticker.Stop()
	for ctx.Err() == nil {
		for _, task := range []string{"rates", "catalog"} {
			if task == "catalog" && a.feeds.GamingURL == "" {
				var configured bool
				if err := a.main.QueryRow(ctx, `SELECT EXISTS(SELECT 1 FROM providers p JOIN provider_credentials pc ON pc.provider_id=p.id WHERE p.slug='gamingdbx' AND p.is_active AND pc.name='api_key' AND pc.value LIKE 'gcm1:%')`).Scan(&configured); err != nil || !configured {
					continue
				}
			}
			if task == "rates" && a.rates == "" {
				continue
			}
			err := pgx.BeginFunc(ctx, a.main, func(tx pgx.Tx) error {
				tag, err := tx.Exec(ctx, "INSERT INTO scheduler_runs(task,slot) VALUES ($1,date_trunc('hour',now())) ON CONFLICT DO NOTHING", task)
				if err != nil || tag.RowsAffected() == 0 {
					return err
				}
				if task == "catalog" {
					if err = enqueueIncremental(ctx, tx); err != nil {
						return err
					}
				} else if _, err = commands.SyncRates(ctx, tx, a.rates); err != nil {
					return err
				}
				_, err = tx.Exec(ctx, "UPDATE scheduler_runs SET completed_at=now() WHERE task=$1 AND slot=date_trunc('hour',now())", task)
				return err
			})
			if err != nil && ctx.Err() == nil {
				log.Printf("hourly task delayed task=%s", task)
			}
		}
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
		}
	}
}

func enqueueIncremental(ctx context.Context, tx pgx.Tx) error {
	var provider int64
	err := tx.QueryRow(ctx, "SELECT id FROM providers WHERE slug='gamingdbx' AND is_active FOR UPDATE").Scan(&provider)
	if errors.Is(err, pgx.ErrNoRows) {
		return nil
	}
	if err != nil {
		return err
	}
	_, err = tx.Exec(ctx, `WITH queued AS (
 INSERT INTO catalog_sync_runs(provider_id,status,mode,per_page,heartbeat_at,created_at,updated_at)
 SELECT $1,'queued','incremental',250,now(),now(),now()
 WHERE EXISTS(SELECT 1 FROM catalog_sync_runs WHERE provider_id=$1 AND status='completed' AND committed_cursor IS NOT NULL)
 AND NOT EXISTS(SELECT 1 FROM catalog_sync_runs WHERE provider_id=$1 AND status IN ('queued','running','cancelling')) RETURNING id)
 INSERT INTO catalog_jobs(run_id) SELECT id FROM queued`, provider)
	return err
}
