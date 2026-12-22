#!/usr/bin/env bash
# Runs every 5 minutes from cron: pulls updates from GitHub and requests HTTPS once DNS resolves here.
set -uo pipefail
SITE=/var/www/johnkildunneplastering.co.uk
DOMAIN=johnkildunneplastering.co.uk
EMAIL=Johnkildunne@gmail.com
cd "$SITE" || exit 1

before=$(git rev-parse HEAD)
if git pull -q --ff-only 2>/dev/null; then
  after=$(git rev-parse HEAD)
  if [ "$before" != "$after" ]; then
    echo "$(date -Is) updated $before -> $after"
    bash "$SITE/deploy/setup.sh" --quick
  fi
fi

if [ ! -d "/etc/letsencrypt/live/$DOMAIN" ]; then
  me=$(curl -s -4 -m 10 https://ifconfig.me || true)
  a=$(getent ahostsv4 "$DOMAIN" | awk 'NR==1{print $1}')
  w=$(getent ahostsv4 "www.$DOMAIN" | awk 'NR==1{print $1}')
  if [ -n "$me" ] && [ "$a" = "$me" ] && [ "$w" = "$me" ]; then
    echo "$(date -Is) DNS resolves here, requesting Let's Encrypt certificate"
    certbot --nginx -d "$DOMAIN" -d "www.$DOMAIN" --redirect --agree-tos -m "$EMAIL" -n --keep-until-expiring
  fi
fi
