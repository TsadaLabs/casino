#!/bin/sh
set -eu

: "${API_DOMAIN:=api.tsadacasino.local}"
: "${APP_DOMAIN:=app.tsadacasino.local}"
: "${ADMIN_DOMAIN:=admin.tsadacasino.local}"
: "${REVERB_DOMAIN:=reverb.tsadacasino.local}"

envsubst '${API_DOMAIN} ${APP_DOMAIN} ${ADMIN_DOMAIN} ${REVERB_DOMAIN}' \
  < /etc/nginx/templates/default.conf.template \
  > /etc/nginx/conf.d/default.conf

exec nginx -g 'daemon off;'
