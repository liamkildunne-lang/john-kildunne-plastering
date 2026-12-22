#!/usr/bin/env bash
# Helper to configure SMTP (Gmail App Password or Namecheap/Hostinger SMTP) from SSH terminal.
set -euo pipefail
SITE=/var/www/johnkildunneplastering.co.uk
cd "$SITE"

echo "Email setup for John Kildunne Plastering"
read -r -p "SMTP Host [smtp.gmail.com]: " HOST
HOST=${HOST:-smtp.gmail.com}
read -r -p "SMTP User / Email [Johnkildunne@gmail.com]: " USER_ADDR
USER_ADDR=${USER_ADDR:-Johnkildunne@gmail.com}
read -r -s -p "App Password (hidden): " PASS
echo
[ -n "$PASS" ] || { echo "No password entered, cancelled."; exit 1; }

MAIL_HOST="$HOST" MAIL_USER="$USER_ADDR" MAIL_PASS="$PASS" sudo -E -u www-data php -r '
require "app/bootstrap.php";
set_setting("smtp_host", getenv("MAIL_HOST"));
set_setting("smtp_port", "465");
set_setting("smtp_secure", "ssl");
set_setting("smtp_user", getenv("MAIL_USER"));
set_setting("smtp_pass", getenv("MAIL_PASS"));
$res = send_mail(get_setting("email"), "John Kildunne Plastering email is working", "Test email succeeded.", email_shell("Email Connected!", "<p>Your website can now send booking alerts, quotes, and invoices.</p>"));
echo ($res["ok"] ? "SUCCESS: " : "FAILED: ") . $res["message"] . "\n";
'
