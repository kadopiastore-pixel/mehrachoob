#!/usr/bin/env bash
# Portable local stack (no Docker, no admin rights): PHP 8.2 + MariaDB 10.11 from tools/.
#
#   bash bin/local.sh setup     first install (safe to re-run)
#   bash bin/local.sh start     start MariaDB + web server  → http://localhost:8080
#   bash bin/local.sh stop      stop both
#   bash bin/local.sh status
#   bash bin/local.sh wp <args> run WP-CLI
#   bash bin/local.sh test      run woodshop-core unit tests
#
# tools/ and .local/ are gitignored. WordPress lives in .local/wordpress; the plugin,
# child theme and mu-plugins are directory junctions to this repo, so edits are live.
set -euo pipefail
export MSYS_NO_PATHCONV=1

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
[[ -f .env ]] || { echo "✗ .env not found (cp .env.example .env)"; exit 1; }
set -a; source <(sed '1s/^\xEF\xBB\xBF//; s/\r$//' .env); set +a

PHP="$ROOT/tools/php/php.exe"
WPCLI="$(cygpath -w "$ROOT/tools/bin/wp-cli.phar")"       # php.exe needs Windows paths
COMPOSER="$(cygpath -w "$ROOT/tools/bin/composer.phar")"
MYSQLD="$ROOT/tools/mariadb/bin/mysqld.exe"
MYADMIN="$ROOT/tools/mariadb/bin/mariadb-admin.exe"
DATADIR="$ROOT/.local/mariadb-data"
WPROOT="$ROOT/.local/wordpress"
PIDS="$ROOT/.local/pids"
PORT="${WP_PORT:-8080}"
DBP="${DB_PORT:-3307}"

wp() { "$PHP" "$WPCLI" --path="$(cygpath -w "$WPROOT")" "$@"; }
winpath() { cygpath -w "$1"; }

db_up() { "$MYADMIN" -h127.0.0.1 -P"$DBP" -uroot -p"$DB_ROOT_PASSWORD" ping >/dev/null 2>&1; }
# Redirect with the shell, not `curl -o /dev/null`: MSYS_NO_PATHCONV=1 sends the
# literal path "/dev/null" to curl.exe, which fails with exit code 23.
web_up() { curl --noproxy "*" -s --max-time 5 "http://127.0.0.1:$PORT/" >/dev/null 2>&1 ; }

start() {
  mkdir -p "$PIDS"
  if ! db_up; then
    nohup "$MYSQLD" "--defaults-file=$(winpath "$DATADIR/my.ini")" --console > "$ROOT/.local/mariadb.log" 2>&1 &
    echo $! > "$PIDS/mariadb"
    for _ in $(seq 1 30); do db_up && break; sleep 1; done
  fi
  db_up && echo "✓ MariaDB on 127.0.0.1:$DBP" || { echo "✗ MariaDB did not start (see .local/mariadb.log)"; exit 1; }
  if [[ -d "$WPROOT" ]] && ! web_up; then
    nohup "$PHP" -S "127.0.0.1:$PORT" -t "$(winpath "$WPROOT")" "$(winpath "$ROOT/bin/router.php")" > "$ROOT/.local/web.log" 2>&1 &
    echo $! > "$PIDS/web"
    sleep 1
  fi
  if [[ -d "$WPROOT" ]]; then echo "✓ Site on http://localhost:$PORT  (admin: /wp-admin)"; fi
}

stop() {
  for p in web mariadb; do
    if [[ -f "$PIDS/$p" ]]; then kill "$(cat "$PIDS/$p")" 2>/dev/null || true; rm -f "$PIDS/$p"; fi
  done
  db_up && "$MYADMIN" -h127.0.0.1 -P"$DBP" -uroot -p"$DB_ROOT_PASSWORD" shutdown 2>/dev/null || true
  echo "✓ stopped"
}

junction() { # $1 link (inside WP), $2 target (inside repo)
  [[ -e "$1" ]] && return 0
  powershell.exe -NoProfile -Command "New-Item -ItemType Junction -Path '$(winpath "$1")' -Target '$(winpath "$2")' | Out-Null"
}

setup() {
  start
  if [[ ! -f "$WPROOT/wp-load.php" ]]; then
    echo "→ Downloading WordPress (fa_IR)…"
    mkdir -p "$WPROOT"
    wp core download
  fi
  if [[ ! -f "$WPROOT/wp-config.php" ]]; then
    wp config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASSWORD" \
      --dbhost="127.0.0.1:$DBP" --dbcharset=utf8mb4 --skip-check --extra-php <<'PHP'
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISALLOW_FILE_EDIT', true );
PHP
  fi
  start   # web server now that WordPress files exist

  junction "$WPROOT/wp-content/plugins/woodshop-core" "$ROOT/wp-content/plugins/woodshop-core"
  junction "$WPROOT/wp-content/themes/woodshop-child" "$ROOT/wp-content/themes/woodshop-child"
  junction "$WPROOT/wp-content/mu-plugins"            "$ROOT/wp-content/mu-plugins"

  if ! wp core is-installed 2>/dev/null; then
    echo "→ Installing WordPress…"
    wp core install --url="http://localhost:$PORT" --title="$WP_TITLE" \
      --admin_user="$WP_ADMIN_USER" --admin_password="$WP_ADMIN_PASSWORD" \
      --admin_email="$WP_ADMIN_EMAIL" --skip-email
  fi

  wp language core install fa_IR --activate || echo "⚠ fa_IR language pack not available yet"
  wp option update timezone_string 'Asia/Tehran'
  wp option update blog_public 0
  wp rewrite structure '/%postname%/' 2>/dev/null || true   # its self-launched flush breaks on paths with spaces
  wp rewrite flush

  echo "→ Plugins…"
  wp plugin is-installed woocommerce || wp plugin install woocommerce
  wp plugin is-installed persian-woocommerce || wp plugin install persian-woocommerce
  wp plugin activate woocommerce persian-woocommerce
  wp language plugin install woocommerce fa_IR || true
  wp plugin activate woodshop-core

  echo "→ WooCommerce base settings…"
  wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json
  wp option update woocommerce_default_country 'IR'
  wp option update woocommerce_currency 'IRT'
  wp option update woocommerce_price_num_decimals 0
  wp option update woocommerce_currency_pos 'right_space'
  wp option update woocommerce_enable_guest_checkout 'yes'
  wp option update woocommerce_manage_stock 'yes'
  wp wc hpos enable 2>/dev/null || wp option update woocommerce_custom_orders_table_enabled 'yes'

  if [[ -f private/flatsome.zip ]]; then
    wp theme is-installed flatsome || wp theme install "$(winpath "$ROOT/private/flatsome.zip")"
    wp theme activate woodshop-child
  else
    echo "⚠ private/flatsome.zip not found — default theme stays active until Flatsome is added."
  fi
  echo "✓ Setup done. Admin user/password are in .env"
}

case "${1:-}" in
  setup)  setup ;;
  start)  start ;;
  stop)   stop ;;
  status) db_up && echo "MariaDB: up" || echo "MariaDB: down"; web_up && echo "Web: up (http://localhost:$PORT)" || echo "Web: down" ;;
  wp)     shift; wp "$@" ;;
  test)   cd wp-content/plugins/woodshop-core && "$PHP" "$COMPOSER" install --no-interaction --quiet && "$PHP" vendor/bin/phpunit ;;
  *)      sed -n '2,12p' "$0"; exit 1 ;;
esac
