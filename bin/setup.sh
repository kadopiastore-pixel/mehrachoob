#!/usr/bin/env bash
# First-time local install of Mehra Wood (PRD M0).
# Usage (from the repo root, Git Bash or WSL):  bash bin/setup.sh
# Safe to re-run: every step checks before it acts.
set -euo pipefail
export MSYS_NO_PATHCONV=1   # stop Git Bash from rewriting /private, /project paths

cd "$(dirname "$0")/.."

if [[ ! -f .env ]]; then
  echo "✗ .env not found. Run: cp .env.example .env  (and change the passwords)"; exit 1
fi
set -a; source .env; set +a

wp() { docker compose --profile cli run --rm -T wpcli wp "$@"; }

echo "→ Starting containers…"
docker compose up -d --build

echo "→ Waiting for WordPress files…"
for i in {1..30}; do
  docker compose exec -T wordpress test -f /var/www/html/wp-load.php && break
  sleep 2
done

if ! wp core is-installed 2>/dev/null; then
  echo "→ Installing WordPress…"
  wp core install --url="$WP_URL" --title="$WP_TITLE" \
    --admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" \
    --admin_email="$WP_ADMIN_EMAIL" --skip-email
fi

echo "→ Persian language, timezone, permalinks…"
wp language core install fa_IR --activate || true
wp option update timezone_string 'Asia/Tehran'
wp option update blog_public 0          # local/staging: never indexed
wp rewrite structure '/%postname%/' --hard

echo "→ Plugins…"
wp plugin install woocommerce persian-woocommerce redis-cache --activate
wp language plugin install woocommerce fa_IR || true
wp redis enable || true
wp plugin activate woodshop-core

echo "→ WooCommerce base settings (FR-1.7, §2.3)…"
wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json
wp option update woocommerce_default_country 'IR'
wp option update woocommerce_currency 'IRT'
wp option update woocommerce_price_num_decimals 0
wp option update woocommerce_price_thousand_sep '٬'
wp option update woocommerce_currency_pos 'right_space'
wp option update woocommerce_enable_guest_checkout 'yes'
wp option update woocommerce_manage_stock 'yes'

echo "→ HPOS (PRD §2.1)…"
wp wc hpos enable 2>/dev/null \
  || wp option update woocommerce_custom_orders_table_enabled 'yes'
wp option update woocommerce_custom_orders_table_data_sync_enabled 'no'

echo "→ Theme…"
if [[ -f private/flatsome.zip ]]; then
  wp theme is-installed flatsome || wp theme install /private/flatsome.zip
  wp theme activate woodshop-child
  if [[ -f config/theme-mods.json ]]; then
    wp eval-file /project/bin/import-theme-mods.php
  fi
else
  echo "⚠ private/flatsome.zip not found — Flatsome (licensed) must be added by hand."
  echo "  Put the zip from Envato at private/flatsome.zip and re-run this script."
fi

if compgen -G "content/*/*.txt" > /dev/null; then
  echo "→ Importing versioned page/UX block content…"
  wp eval-file /project/bin/import-content.php
fi

echo
echo "✓ Done.  Site: $WP_URL   Admin: $WP_URL/wp-admin   Mail: http://localhost:${MAILPIT_PORT:-8025}"
