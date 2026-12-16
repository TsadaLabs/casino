package commands

import (
	"crypto/rand"
	"encoding/hex"
	"errors"
	"fmt"
	"io"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/jackc/pgx/v5"
)

func (s pilot) media(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	// Both actions use the same per-user Laravel throttle bucket.
	if !s.allowRequest(w, r, actor.ID, "media", 30) {
		return
	}
	input, ok := catalogInput(w, r)
	if !ok {
		return
	}
	if strings.HasSuffix(r.URL.Path, "/presign") {
		s.signUpload(w, r, actor.ID, input)
		return
	}
	s.completeUpload(w, r, actor.ID, input)
}

var uploadExt = map[string]string{"image/jpeg": "jpg", "image/png": "png", "image/webp": "webp"}

func (s pilot) signUpload(w http.ResponseWriter, r *http.Request, user int64, input fields) {
	var v fieldErrors
	scope, _ := input["scope"].(string)
	mime, _ := input["mime_type"].(string)
	scope, mime = strings.TrimSpace(scope), strings.TrimSpace(mime)
	switch scope {
	case "banners", "branding", "categories", "games", "publishers":
	case "":
		v.add("scope", "The scope field is required.")
	default:
		v.add("scope", "The selected scope is invalid.")
	}
	ext, ok := uploadExt[mime]
	if mime == "" {
		v.add("mime_type", "The mime type field is required.")
	} else if !ok {
		v.add("mime_type", "The selected mime type is invalid.")
	}
	raw := strings.TrimSpace(fmt.Sprint(input["size"]))
	size, err := strconv.ParseInt(raw, 10, 64)
	switch {
	case input["size"] == nil || raw == "":
		v.add("size", "The size field is required.")
	case err != nil:
		v.add("size", "The size field must be an integer.")
	case size < 1:
		v.add("size", "The size field must be at least 1.")
	case size > 10<<20:
		v.add("size", "The size field must not be greater than 10485760.")
	}
	if err := v.err(); err != nil {
		send(w, 422, err.(*catalogError).body)
		return
	}
	now := time.Now().UTC()
	expires := now.Add(5 * time.Minute)
	var random [32]byte
	rand.Read(random[:])
	token := hex.EncodeToString(random[:])
	var path string
	if s.runtime != nil && s.runtime.PublicAPI == "" {
		send(w, 503, fields{"message": "Image uploads unavailable."})
		return
	}
	err = s.main.QueryRow(r.Context(), `INSERT INTO media_uploads(digest,user_id,path,size,mime,expires)
 VALUES($1,$2,$3::text||gen_random_uuid()::text||$4::text,$5,$6,$7) RETURNING path`,
		ticketDigest(token), user, "media/"+scope+"/"+now.Format("2006/01")+"/", "."+ext, size, mime, expires.Unix()).Scan(&path)
	if err != nil {
		fail(w, err)
		return
	}
	if s.runtime != nil {
		addr := s.runtime.PublicAPI + "/storage/" + path
		send(w, 200, fields{"data": fields{"path": path, "upload_url": addr, "public_url": addr, "headers": fields{"Content-Type": mime, "X-Upload-Token": token}, "upload_token": token, "expires_at": expires.Format(time.RFC3339)}})
		return
	}
	send(w, 200, fields{"data": fields{"path": path, "upload_url": "https://upload.example.test/" + path + "?expiration=" + strconv.FormatInt(expires.Unix(), 10),
		"headers":    fields{"Content-Type": mime, "Cache-Control": "public, max-age=31536000, immutable"},
		"public_url": "https://assets.example.test/" + path, "upload_token": token, "expires_at": expires.Format("2006-01-02T15:04:05-07:00")}})
}

func (s pilot) completeUpload(w http.ResponseWriter, r *http.Request, user int64, input fields) {
	token, ok := input["upload_token"].(string)
	token = strings.TrimSpace(token)
	reject := func(message string) { invalid(w, "upload_token", message) }
	switch {
	case input["upload_token"] == nil || ok && token == "":
		reject("The upload token field is required.")
		return
	case !ok:
		reject("The upload token field must be a string.")
		return
	case len(token) > 8192:
		reject("The upload token field must not be greater than 8192 characters.")
		return
	}
	ctx := r.Context()
	var owner, expires, size int64
	var path, mime string
	err := s.main.QueryRow(ctx, `SELECT user_id,path,mime,size,expires FROM media_uploads WHERE digest=$1`, ticketDigest(token)).Scan(&owner, &path, &mime, &size, &expires)
	switch {
	case errors.Is(err, pgx.ErrNoRows):
		reject("The image upload token is invalid.")
		return
	case err != nil:
		fail(w, err)
		return
	case owner != user:
		reject("This upload belongs to another administrator.")
		return
	case expires < time.Now().Unix():
		reject("The image upload has expired.")
		return
	}
	// A failed size or MIME check commits deletion of only the bad object.
	var problem string
	err = pgx.BeginFunc(ctx, s.main, func(tx pgx.Tx) error {
		if s.runtime != nil {
			var ok bool
			if err := tx.QueryRow(ctx, `SELECT expires>=extract(epoch from now())::bigint FROM media_uploads WHERE digest=$1 AND user_id=$2 FOR UPDATE`, ticketDigest(token), user).Scan(&ok); err != nil || !ok {
				problem = "The image upload token is invalid."
				return nil
			}
		}
		var actual int64
		var prefix []byte
		err := tx.QueryRow(ctx, `SELECT octet_length(decode(content,'base64')),substring(decode(content,'base64') FROM 1 FOR 512)
   FROM media_objects WHERE path=$1 FOR UPDATE`, path).Scan(&actual, &prefix)
		switch {
		case errors.Is(err, pgx.ErrNoRows):
			problem = "The uploaded image was not found in storage."
			return nil
		case err != nil:
			return err
		case actual != size:
			problem = "The uploaded image size does not match the signed request."
		case http.DetectContentType(prefix) != mime:
			problem = "The uploaded file type does not match the signed request."
		default:
			if s.runtime != nil {
				_, err = tx.Exec(ctx, "UPDATE media_uploads SET completed_at=coalesce(completed_at,now()) WHERE path=$1", path)
				return err
			}
			return nil
		}
		_, err = tx.Exec(ctx, "DELETE FROM media_objects WHERE path=$1", path)
		return err
	})
	if err != nil {
		fail(w, err)
		return
	}
	if problem != "" {
		reject(problem)
		return
	}
	base := "https://assets.example.test/"
	if s.runtime != nil {
		base = s.runtime.PublicAPI + "/storage/"
	}
	send(w, 200, fields{"message": "Image upload completed.", "data": fields{"path": path, "url": base + path, "mime_type": mime, "size": size}})
}

func (s pilot) uploadObject(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Cache-Control", "no-store")
	token := r.Header.Get("X-Upload-Token")
	if len(token) != 64 {
		w.WriteHeader(403)
		return
	}
	var size int64
	var mime string
	path := r.PathValue("path")
	ctx := r.Context()
	err := s.main.QueryRow(ctx, `SELECT size,mime FROM media_uploads WHERE path=$1 AND digest=$2 AND completed_at IS NULL AND expires>=extract(epoch from now())::bigint`, path, ticketDigest(token)).Scan(&size, &mime)
	if err != nil || r.Header.Get("Content-Type") != mime {
		w.WriteHeader(403)
		return
	}
	b, err := io.ReadAll(http.MaxBytesReader(w, r.Body, size))
	if err != nil || int64(len(b)) != size || http.DetectContentType(b) != mime {
		w.WriteHeader(422)
		return
	}
	tag, err := s.main.Exec(ctx, `INSERT INTO media_objects(path,content) SELECT path,encode($3::bytea,'base64') FROM media_uploads
 WHERE path=$1 AND digest=$2 AND completed_at IS NULL AND expires>=extract(epoch from now())::bigint
 ON CONFLICT DO NOTHING`, path, ticketDigest(token), b)
	if err != nil {
		fail(w, err)
		return
	}
	if tag.RowsAffected() != 1 {
		w.WriteHeader(409)
		return
	}
	w.WriteHeader(200)
}
func (s pilot) publicObject(w http.ResponseWriter, r *http.Request) {
	var b []byte
	var mime string
	err := s.main.QueryRow(r.Context(), `SELECT decode(content,'base64'),mime FROM media_objects JOIN media_uploads USING(path) WHERE path=$1 AND completed_at IS NOT NULL`, r.PathValue("path")).Scan(&b, &mime)
	if err != nil {
		w.WriteHeader(404)
		return
	}
	w.Header().Set("Content-Type", mime)
	w.Header().Set("Cache-Control", "public, max-age=31536000, immutable")
	w.Header().Set("Content-Security-Policy", "default-src 'none'; sandbox")
	w.Write(b)
}
