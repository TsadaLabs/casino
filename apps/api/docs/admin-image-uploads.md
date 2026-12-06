# Admin image uploads

Admin images are uploaded directly from the admin browser to Cloudflare R2. The API issues a short-lived presigned PUT URL and confirms the uploaded object before its public URL is used by an entity such as a banner.

## R2 configuration

The S3 API token must have permission to write, read, and delete objects in the configured bucket. `AWS_URL` must point to the public custom domain for the bucket.

Configure an R2 CORS policy for every admin origin that can upload images. Replace the production origin in this example with the deployed admin URL:

```json
[
  {
    "AllowedOrigins": [
      "https://admin.example.com",
      "http://admin.tsadacasino.local",
      "http://admin.tsadacasino.local:8080"
    ],
    "AllowedMethods": [
      "PUT"
    ],
    "AllowedHeaders": [
      "Content-Type",
      "Cache-Control"
    ],
    "ExposeHeaders": [
      "ETag"
    ],
    "MaxAgeSeconds": 3600
  }
]
```

## Upload flow

1. The authenticated admin requests `POST /api/admin/media/images/presign` with the scope, MIME type, and exact file size.
2. The browser sends the file body to the returned `upload_url` with PUT and the returned headers.
3. The browser sends the encrypted `upload_token` to `POST /api/admin/media/images/complete`.
4. The API verifies that the R2 object exists and that its size and MIME type match the request. A mismatched object is deleted.

Presigned URLs expire after five minutes. Supported image types are JPEG, PNG, and WebP. The maximum file size is 10 MB.
