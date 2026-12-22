#!/usr/bin/env bash
# Idempotent setup script for John Kildunne Plastering on Hostinger VPS (Ubuntu 24.04).
# Safe to run alongside craic.online on 72.61.206.212 — does NOT touch other nginx sites.
# Run as root:  bash /var/www/johnkildunneplastering.co.uk/deploy/setup.sh
set -euo pipefail

SITE=/var/www/johnkildunneplastering.co.uk
DOMAIN=johnkildunneplastering.co.uk
EMAIL=Johnkildunne@gmail.com
QUICK=${1:-}

if [ "$(id -u)" -ne 0 ]; then echo "Run this as root."; exit 1; fi
if [ ! -f "$SITE/public/index.php" ]; then echo "Clone the repo to $SITE first (see DEPLOY.md)."; exit 1; fi

PKGS="nginx php8.3-fpm php8.3-sqlite3 php8.3-mbstring php8.3-cli php8.3-gd php8.3-curl certbot python3-certbot-nginx git sqlite3 curl"
export DEBIAN_FRONTEND=noninteractive
PHP_RESTART=
if [ "$QUICK" != "--quick" ]; then
  MISSING=$(for p in $PKGS; do dpkg -s "$p" >/dev/null 2>&1 || echo "$p"; done)
  if [ -n "$MISSING" ]; then
    echo "==> Installing missing packages: $MISSING"
    apt-get update -y
    apt-get install -y $MISSING
    PHP_RESTART=1
  fi
fi

echo "==> Permissions for database and uploads"
git config --global --add safe.directory "$SITE" || true
mkdir -p "$SITE/data" "$SITE/public/uploads/gallery" "$SITE/public/uploads/bookings" "$SITE/public/uploads/jobs"
chown -R www-data:www-data "$SITE/data" "$SITE/public/uploads"
chmod 770 "$SITE/data"
chmod 775 "$SITE/public/uploads" "$SITE/public/uploads/gallery" "$SITE/public/uploads/bookings" "$SITE/public/uploads/jobs"
# Starter sample gallery images live in public/assets/gallery/ so admin can delete them if desired
chmod 775 "$SITE/public/assets/gallery"

if [ ! -f "$SITE/app/config.php" ]; then
  cp "$SITE/app/config.sample.php" "$SITE/app/config.php"
fi
chown root:www-data "$SITE/app/config.php"
chmod 640 "$SITE/app/config.php"

echo "==> Installing nginx site for $DOMAIN (leaving all other sites untouched)"
[ -f "/etc/nginx/sites-available/$DOMAIN" ] && cp -f "/etc/nginx/sites-available/$DOMAIN" "/etc/nginx/$DOMAIN.last-good"
cp "$SITE/deploy/nginx.conf" "/etc/nginx/sites-available/$DOMAIN"
ln -sf "/etc/nginx/sites-available/$DOMAIN" "/etc/nginx/sites-enabled/$DOMAIN"
if ! nginx -t; then
  echo "!! nginx config test failed, restoring previous file"
  [ -f "/etc/nginx/$DOMAIN.last-good" ] && cp -f "/etc/nginx/$DOMAIN.last-good" "/etc/nginx/sites-available/$DOMAIN"
  exit 1
fi
systemctl enable --now php8.3-fpm nginx
if [ -n "$PHP_RESTART" ]; then systemctl restart php8.3-fpm; else systemctl reload php8.3-fpm; fi
systemctl reload nginx

echo "==> Checking HTTPS certificate (Let's Encrypt)"
if [ -d "/etc/letsencrypt/live/$DOMAIN" ]; then
  certbot --nginx -d "$DOMAIN" -d "www.$DOMAIN" --redirect --agree-tos -m "$EMAIL" -n --keep-until-expiring || true
elif [ "$QUICK" != "--quick" ]; then
  if certbot --nginx -d "$DOMAIN" -d "www.$DOMAIN" --redirect --agree-tos -m "$EMAIL" -n; then
    echo "    HTTPS is live!"
  else
    echo "    HTTPS will turn on automatically once Namecheap DNS points at this server."
  fi
fi

echo "==> Installing 5-minute auto-update cron"
cat > /etc/cron.d/john-kildunne-plastering <<CRON
*/5 * * * * root $SITE/deploy/autoupdate.sh >> /var/log/jkp-autoupdate.log 2>&1
CRON
chmod 644 /etc/cron.d/john-kildunne-plastering

[ "$QUICK" = "--quick" ] && exit 0
echo
echo "Done! Once Namecheap DNS points @ and www to 72.61.206.212:"
echo "  Website:  https://$DOMAIN"
echo "  Admin:    https://$DOMAIN/admin/"
echo "  Sitemap:  https://$DOMAIN/sitemap.xml"
