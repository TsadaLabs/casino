# Admin image uploads

A verified administrator posts `scope`, `mime_type` and byte `size` to `/api/admin/media/images/presign`. The API accepts JPEG, PNG or WebP up to 10 MiB. Use the returned URL and headers to PUT the bytes exactly once. Never log the upload token.

Send `upload_token` to `/api/admin/media/images/complete` with the same admin session. Completion checks ownership, expiration, length and detected MIME type. Public reads under `/storage/` work only after completion. The main database holds both metadata and content. Include these objects when sizing database backups.
