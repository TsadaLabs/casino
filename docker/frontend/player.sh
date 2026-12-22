#!/bin/sh
set -eu

# Keep the signed Compose contract. Only these public values enter the HTML.
api=${NUXT_PUBLIC_API_BASE_URL:?}
host=${NUXT_PUBLIC_REVERB_HOST:?}
port=${NUXT_PUBLIC_REVERB_PORT:?}
scheme=${NUXT_PUBLIC_REVERB_SCHEME:?}
key=${NUXT_PUBLIC_REVERB_APP_KEY:?}
demo=${NUXT_PUBLIC_DEMO_MODE_ENABLED:-false}
tracking=false
if [ -n "${NUXT_TRACKING_INTERNAL_TOKEN:-}" ]; then tracking=true; fi
unset NUXT_TRACKING_INTERNAL_TOKEN

# Exclude markup, quotes, whitespace, shell and sed substitution characters.
case "$api$host$port$scheme$key$demo" in
  *[!a-zA-Z0-9_./:+-]*) echo 'Invalid player configuration' >&2; exit 1 ;;
esac
case "$api" in http://*|https://*) ;; *) exit 1 ;; esac
case "$scheme" in http|https) ;; *) exit 1 ;; esac
case "$port" in *[!0-9]*) exit 1 ;; esac

meta="<link rel=\"preconnect\" href=\"$api\" crossorigin><meta name=\"player\" data-api=\"${api%/}\" data-host=\"$host\" data-port=\"$port\" data-scheme=\"$scheme\" data-key=\"$key\" data-demo=\"$demo\" data-tracking=\"$tracking\">"
mkdir -p /srv/pages
for file in /srv/player/*.html; do
  sed "s|<!--player-config-->|$meta|" "$file" > "/srv/pages/${file##*/}"
done
exec nginx -g 'daemon off;'
