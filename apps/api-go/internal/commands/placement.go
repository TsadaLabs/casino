package commands

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
	"open-casino/api-go/internal/catalogsql"
)

var itemResource = catalogResource{"banner_placement_items", "BannerPlacementItem", []string{"sort_order", "is_active"}}

func (s apiService) placementItem(w http.ResponseWriter, r *http.Request) {
	if _, ok := s.adminActor(w, r); !ok {
		return
	}
	var in fields
	if r.Method != "DELETE" {
		var ok bool
		if in, ok = catalogInput(w, r); !ok {
			return
		}
	}
	ctx := r.Context()
	reorder := strings.HasSuffix(r.URL.Path, "/reorder")
	var data map[string]any
	err := pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		// All placement mutations lock the parent before looking at membership.
		raw := r.PathValue("id")
		placement, err := strconv.ParseInt(raw, 10, 64)
		if err != nil {
			return missingRow("BannerPlacement", raw)
		}
		if err = tx.QueryRow(ctx, "SELECT id FROM banner_placements WHERE id=$1 FOR UPDATE", placement).Scan(&placement); errors.Is(err, pgx.ErrNoRows) {
			return missingRow("BannerPlacement", raw)
		}
		if err != nil {
			return err
		}
		if reorder {
			return reorderPlacement(ctx, tx, placement, in["banner_ids"])
		}
		var item int64
		if r.Method != "POST" {
			banner, err := strconv.ParseInt(r.PathValue("banner"), 10, 64)
			if err != nil {
				return missingRow(itemResource.model, "")
			}
			err = tx.QueryRow(ctx, "SELECT id FROM banner_placement_items WHERE placement_id=$1 AND banner_id=$2 FOR UPDATE", placement, banner).Scan(&item)
			if errors.Is(err, pgx.ErrNoRows) {
				return missingRow(itemResource.model, "")
			}
			if err != nil {
				return err
			}
			if r.Method == "DELETE" {
				_, err = tx.Exec(ctx, "DELETE FROM banner_placement_items WHERE id=$1", item)
				return err
			}
		}
		id, err := savePlacementItem(ctx, tx, placement, item, in)
		if err != nil {
			return err
		}
		rows, err := tx.Query(ctx, catalogsql.ItemSelect+" WHERE i.id=$1", id)
		if err != nil {
			return err
		}
		data, err = pgx.CollectExactlyOneRow(rows, pgx.RowToMap)
		return err
	})
	var rejection *catalogError
	switch {
	case errors.As(err, &rejection):
		send(w, rejection.status, rejection.body)
	case err != nil:
		fail(w, err)
	case reorder:
		send(w, 200, fields{"message": "Placement banners reordered."})
	case r.Method == "DELETE":
		w.WriteHeader(http.StatusNoContent)
	case r.Method == "POST":
		send(w, 201, fields{"message": "Banner attached to placement.", "data": data})
	default:
		send(w, 200, fields{"message": "Placement banner updated.", "data": data})
	}
}

func reorderPlacement(ctx context.Context, tx pgx.Tx, placement int64, input any) error {
	ids, err := relationIDs(ctx, tx, "banner_ids", input)
	if err != nil {
		return err
	}
	var matches bool
	err = tx.QueryRow(ctx, `SELECT count(*)=cardinality($2::bigint[]) AND count(*) FILTER(WHERE banner_id=ANY($2))=count(*)
 FROM banner_placement_items WHERE placement_id=$1`, placement, ids).Scan(&matches)
	if err != nil {
		return err
	}
	if !matches {
		return validationError("banner_ids", "banner_ids must contain all banners attached to the placement exactly once.")
	}
	_, err = tx.Exec(ctx, `UPDATE banner_placement_items i SET sort_order=ordered.pos,updated_at=now()
    FROM unnest($2::bigint[]) WITH ORDINALITY AS ordered(id,pos)
    WHERE i.placement_id=$1 AND i.banner_id=ordered.id`, placement, ids)
	return err
}

func savePlacementItem(ctx context.Context, tx pgx.Tx, placement, item int64, in fields) (int64, error) {
	var banner int64
	if v, present := in["banner_id"]; present || item == 0 {
		if !present {
			return 0, validationError("banner_id", "The banner id field is required.")
		}
		var err error
		banner, err = strconv.ParseInt(fmt.Sprint(v), 10, 64)
		if err != nil {
			return 0, validationError("banner_id", "The banner id field must be an integer.")
		}
		err = tx.QueryRow(ctx, "SELECT id FROM banners WHERE id=$1 FOR KEY SHARE", banner).Scan(&banner)
		if errors.Is(err, pgx.ErrNoRows) {
			return 0, validationError("banner_id", "The selected banner id is invalid.")
		}
		if err != nil {
			return 0, err
		}
	}
	patch, err := itemResource.validate(ctx, tx, item, in)
	if err != nil {
		return 0, err
	}
	if err = validateSchedule(in, patch); err != nil {
		return 0, err
	}
	resource := itemResource
	resource.columns = []string{"placement_id", "banner_id", "sort_order", "is_active", "starts_at", "ends_at"}
	if item == 0 {
		var duplicate bool
		var next int64
		err = tx.QueryRow(ctx, `SELECT count(*) FILTER(WHERE banner_id=$2)>0,coalesce(max(sort_order),0)::bigint+1
        FROM banner_placement_items WHERE placement_id=$1`, placement, banner).Scan(&duplicate, &next)
		if err != nil {
			return 0, err
		}
		if duplicate {
			return 0, validationError("banner_id", "This banner is already attached to the placement.")
		}
		if patch["sort_order"] == nil {
			patch["sort_order"] = next
		}
		patch["placement_id"] = placement
		patch["banner_id"] = banner
	}
	return resource.save(ctx, tx, item, patch)
}

func validateSchedule(in, patch fields) error {
	for _, key := range []string{"starts_at", "ends_at"} {
		v, ok := in[key]
		if !ok {
			continue
		}
		if v == nil || v == "" {
			patch[key] = nil
			continue
		}
		var stamp time.Time
		var err error
		for _, format := range []string{time.RFC3339, time.DateTime, time.DateOnly} {
			stamp, err = time.Parse(format, fmt.Sprint(v))
			if err == nil {
				break
			}
		}
		if err != nil {
			return validationError(key, "The "+strings.ReplaceAll(key, "_", " ")+" field must be a valid date.")
		}
		patch[key] = stamp.UTC()
	}
	start, hasStart := patch["starts_at"].(time.Time)
	if end, ok := patch["ends_at"].(time.Time); ok && hasStart && end.Before(start) {
		return validationError("ends_at", "The ends at field must be a date after or equal to starts at.")
	}
	return nil
}
