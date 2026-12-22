#!/usr/bin/env bash
# Configure Google Sign-In OAuth credentials for /admin/ directly in SQLite settings.
set -euo pipefail
SITE=/var/www/johnkildunneplastering.co.uk
cd "$SITE"

echo "Google Sign-In setup for John Kildunne Plastering (/admin/)"
echo "Authorized Redirect URI to add in Google Cloud Console:"
echo "  https://johnkildunneplastering.co.uk/api/auth/google/callback"
echo
read -r -p "Google OAuth Client ID: " CLIENT_ID
[ -n "$CLIENT_ID" ] || { echo "No Client ID entered, cancelled."; exit 1; }
read -r -s -p "Google OAuth Client Secret (hidden): " CLIENT_SECRET
echo
[ -n "$CLIENT_SECRET" ] || { echo "No Client Secret entered, cancelled."; exit 1; }
read -r -p "Allowed Google Admin Emails [Johnkildunne@gmail.com]: " ALLOWED
ALLOWED=${ALLOWED:-Johnkildunne@gmail.com}

G_ID="$CLIENT_ID" G_SECRET="$CLIENT_SECRET" G_ALLOWED="$ALLOWED" sudo -E -u www-data php -r '
require "app/bootstrap.php";
set_setting("google_oauth_client_id", trim(getenv("G_ID")));
set_setting("google_oauth_client_secret", trim(getenv("G_SECRET")));
set_setting("google_allowed_emails", trim(getenv("G_ALLOWED")));
echo "SUCCESS: Google Sign-In enabled for " . get_setting("google_allowed_emails") . "\n";
'
