#!/usr/bin/env bash
#
# One-shot installer for Sheets Sync on a fresh Ubuntu 22.04 / 24.04 server.
#
#   sudo ./scripts/setup-ubuntu.sh [options]
#
# Installs PHP 8.3 + extensions, MySQL 8, Nginx, Composer, Node.js 22, deploys the app to
# /var/www/sheets-sync, creates the database, runs migrations, creates the UI admin,
# configures Nginx, the cron entry for the daily schedule, and a systemd queue worker.
# Safe to re-run: existing .env values (APP_KEY, DB password) are kept.
#
# Options (or the same names as environment variables):
#   --domain=example.com          server_name for Nginx (default: _ = any host / server IP)
#   --dir=/var/www/sheets-sync    install directory
#   --admin-email=you@x.com       UI login (default: admin@example.com)
#   --admin-password=...          (default: random, printed at the end)
#   --credentials=/path/key.json  Google service-account key to install
#   --sync-time=02:00             daily sync time      --timezone=UTC
#   --demo                        use demo data (no Google account needed) and load the example config
#   --skip-assets                 do not install Node.js / rebuild front-end assets (prebuilt ones are shipped)
#
set -euo pipefail

SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_DIR="${APP_DIR:-/var/www/sheets-sync}"
DOMAIN="${DOMAIN:-_}"
DB_NAME="${DB_NAME:-sheets_sync}"
DB_USER="${DB_USER:-sheets_sync}"
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@example.com}"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-}"
GOOGLE_CREDENTIALS="${GOOGLE_CREDENTIALS:-}"
SYNC_TIME="${SYNC_TIME:-02:00}"
TIMEZONE="${TIMEZONE:-UTC}"
DEMO="${DEMO:-0}"
SKIP_ASSETS="${SKIP_ASSETS:-0}"
PHP_VERSION="8.3"
APP_USER="www-data"

for arg in "$@"; do
  case "$arg" in
    --domain=*) DOMAIN="${arg#*=}" ;;
    --dir=*) APP_DIR="${arg#*=}" ;;
    --admin-email=*) ADMIN_EMAIL="${arg#*=}" ;;
    --admin-password=*) ADMIN_PASSWORD="${arg#*=}" ;;
    --credentials=*) GOOGLE_CREDENTIALS="${arg#*=}" ;;
    --sync-time=*) SYNC_TIME="${arg#*=}" ;;
    --timezone=*) TIMEZONE="${arg#*=}" ;;
    --demo) DEMO=1 ;;
    --skip-assets) SKIP_ASSETS=1 ;;
    -h|--help) sed -n '2,25p' "$0"; exit 0 ;;
    *) echo "Unknown option: $arg" >&2; exit 1 ;;
  esac
done

step() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!! %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }
rand() { # random alphanumeric string; "|| true": tr gets SIGPIPE when head exits, fatal under pipefail
  local s; s="$(LC_ALL=C tr -dc 'A-Za-z0-9' </dev/urandom 2>/dev/null | head -c "${1:-24}" || true)"; printf '%s' "$s"
}
as_app() { sudo -u "$APP_USER" -H "$@"; }

[[ $EUID -eq 0 ]] || die "Run as root: sudo $0"
grep -qi ubuntu /etc/os-release || warn "This script targets Ubuntu; continuing anyway."
[[ -z "$GOOGLE_CREDENTIALS" || -f "$GOOGLE_CREDENTIALS" ]] || die "Credentials file not found: $GOOGLE_CREDENTIALS"
export DEBIAN_FRONTEND=noninteractive

# --------------------------------------------------------------------------- packages
step "Installing system packages (PHP $PHP_VERSION, MySQL, Nginx)"
apt-get update -qq
apt-get install -y -qq ca-certificates curl gnupg unzip git rsync software-properties-common cron >/dev/null
if ! apt-cache show "php${PHP_VERSION}-fpm" >/dev/null 2>&1; then
  step "Adding ppa:ondrej/php (PHP $PHP_VERSION is not in this Ubuntu release)"
  add-apt-repository -y ppa:ondrej/php >/dev/null
  apt-get update -qq
fi
apt-get install -y -qq nginx mysql-server \
  "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-mbstring" \
  "php${PHP_VERSION}-xml" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-bcmath" \
  "php${PHP_VERSION}-intl" "php${PHP_VERSION}-sqlite3" >/dev/null
systemctl enable --now mysql nginx "php${PHP_VERSION}-fpm" cron >/dev/null

if ! command -v composer >/dev/null; then
  step "Installing Composer"
  EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  ACTUAL="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
  [[ "$EXPECTED" == "$ACTUAL" ]] || die "Composer installer checksum mismatch"
  php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
fi

if [[ "$SKIP_ASSETS" != 1 ]]; then
  NODE_MAJOR="$(node -v 2>/dev/null | sed -E 's/^v([0-9]+).*/\1/' || echo 0)"
  if [[ "${NODE_MAJOR:-0}" -lt 20 ]]; then
    step "Installing Node.js 22 (NodeSource)"
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash - >/dev/null
    apt-get install -y -qq nodejs >/dev/null
  fi
fi

# --------------------------------------------------------------------------- code
step "Deploying application to $APP_DIR"
mkdir -p "$APP_DIR"
if [[ "$SRC_DIR" != "$APP_DIR" ]]; then
  rsync -a --delete \
    --exclude .git --exclude node_modules --exclude vendor --exclude .env \
    --exclude 'storage/logs/*' --exclude 'storage/app/private/*' --exclude 'storage/framework/sessions/*' \
    --exclude composer.local.json \
    "$SRC_DIR/" "$APP_DIR/"
fi
chown -R "$APP_USER:$APP_USER" "$APP_DIR"
mkdir -p /var/www/.composer /var/www/.npm /var/www/.cache && chown -R "$APP_USER:$APP_USER" /var/www/.composer /var/www/.npm /var/www/.cache
cd "$APP_DIR"

step "Installing PHP dependencies"
as_app composer install --no-dev --optimize-autoloader --no-interaction --no-progress

if [[ "$SKIP_ASSETS" != 1 ]]; then
  step "Building front-end assets"
  if ! (as_app npm ci --no-audit --no-fund --loglevel=error && as_app npm run build); then
    [[ -f public/build/manifest.json ]] && warn "Asset build failed - using the prebuilt assets in public/build." || die "Asset build failed."
  fi
fi

# --------------------------------------------------------------------------- database
step "Creating MySQL database '$DB_NAME' and user '$DB_USER'"
if [[ -f .env ]] && grep -q '^DB_PASSWORD=.\+' .env; then
  DB_PASS="$(grep '^DB_PASSWORD=' .env | cut -d= -f2- | tr -d '"')"
else
  DB_PASS="$(rand 24)"
fi
mysql --protocol=socket -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

# --------------------------------------------------------------------------- .env
step "Configuring .env"
[[ -f .env ]] || cp .env.example .env
chown "$APP_USER:$APP_USER" .env && chmod 640 .env
set_env() { # set_env KEY VALUE  (adds the key if missing)
  local key="$1" value="$2"
  if grep -q "^${key}=" .env; then
    sed -i "s|^${key}=.*|${key}=${value//|/\\|}|" .env
  else
    echo "${key}=${value}" >> .env
  fi
}
APP_URL="http://${DOMAIN}"
if [[ "$DOMAIN" == "_" ]]; then
  SERVER_IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
  APP_URL="http://${SERVER_IP:-localhost}"
fi
set_env APP_ENV production
set_env APP_DEBUG false
set_env APP_URL "$APP_URL"
set_env LOG_LEVEL info
set_env DB_CONNECTION mysql
set_env DB_HOST 127.0.0.1
set_env DB_PORT 3306
set_env DB_DATABASE "$DB_NAME"
set_env DB_USERNAME "$DB_USER"
set_env DB_PASSWORD "$DB_PASS"
set_env QUEUE_CONNECTION database
set_env SHEETS_SYNC_TIME "$SYNC_TIME"
set_env SHEETS_SYNC_TIMEZONE "$TIMEZONE"
set_env SHEETS_READER "$([[ "$DEMO" == 1 ]] && echo demo || echo google)"
grep -q '^APP_KEY=base64' .env || as_app php artisan key:generate --force --no-interaction

if [[ -n "$GOOGLE_CREDENTIALS" ]]; then
  step "Installing Google service-account key"
  install -D -m 600 -o "$APP_USER" -g "$APP_USER" "$GOOGLE_CREDENTIALS" storage/app/private/google/service-account.json
fi

# --------------------------------------------------------------------------- app
step "Running migrations and creating the admin user"
as_app php artisan migrate --force --no-interaction
GENERATED_PASSWORD=""
if [[ -z "$ADMIN_PASSWORD" ]]; then
  if [[ "$(mysql --protocol=socket -uroot -N -e "SELECT COUNT(*) FROM \`${DB_NAME}\`.users WHERE email='${ADMIN_EMAIL//\'/}'")" != 0 ]]; then
    echo "   Admin ${ADMIN_EMAIL} already exists - password unchanged (reset: php artisan sheets:admin ${ADMIN_EMAIL})."
  else
    ADMIN_PASSWORD="$(rand 16)"; GENERATED_PASSWORD=1
  fi
fi
[[ -n "$ADMIN_PASSWORD" ]] && as_app php artisan sheets:admin "$ADMIN_EMAIL" --password="$ADMIN_PASSWORD" --no-interaction >/dev/null

if [[ "$DEMO" == 1 ]]; then
  step "Loading demo configuration and running a first sync"
  as_app php artisan sheets:config:import sheets-config.example.json --no-interaction
  as_app php artisan sheets:sync --no-interaction || true
fi

as_app php artisan config:cache --no-interaction >/dev/null
as_app php artisan route:cache --no-interaction >/dev/null
as_app php artisan view:cache --no-interaction >/dev/null

# --------------------------------------------------------------------------- nginx
step "Configuring Nginx"
LISTEN_V6=""; [[ -f /proc/net/if_inet6 ]] && LISTEN_V6="listen [::]:80;"
cat > /etc/nginx/sites-available/sheets-sync <<NGINX
server {
    listen 80;
    ${LISTEN_V6}
    server_name ${DOMAIN};
    root ${APP_DIR}/public;
    index index.php;
    charset utf-8;
    client_max_body_size 8m;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }
    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php${PHP_VERSION}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 300;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
NGINX
ln -sf /etc/nginx/sites-available/sheets-sync /etc/nginx/sites-enabled/sheets-sync
rm -f /etc/nginx/sites-enabled/default
nginx -t -q || die "Nginx configuration test failed (see the message above)."
systemctl reload nginx

# --------------------------------------------------------------------------- scheduler + worker
step "Installing the scheduler (cron) and the queue worker (systemd)"
cat > /etc/cron.d/sheets-sync <<CRON
# Laravel scheduler - runs the daily Google Sheets sync at SHEETS_SYNC_TIME
* * * * * ${APP_USER} cd ${APP_DIR} && php artisan schedule:run >> /dev/null 2>&1
CRON
chmod 644 /etc/cron.d/sheets-sync

cat > /etc/systemd/system/sheets-sync-worker.service <<UNIT
[Unit]
Description=Sheets Sync queue worker (runs "Sync now" jobs from the UI)
After=network.target mysql.service

[Service]
User=${APP_USER}
Group=${APP_USER}
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php ${APP_DIR}/artisan queue:work --sleep=3 --tries=1 --timeout=3600 --max-time=86400
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable sheets-sync-worker >/dev/null 2>&1
systemctl restart sheets-sync-worker

if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then
  ufw allow 'Nginx Full' >/dev/null || true
fi

# --------------------------------------------------------------------------- summary
SUMMARY="/root/sheets-sync-install.txt"
PREVIOUS_PASSWORD_LINE="$( [[ -z "$GENERATED_PASSWORD" && -f "$SUMMARY" ]] && grep '^Admin password:' "$SUMMARY" || true)"
{
  echo "Sheets Sync installed $(date -Is)"
  echo "URL:            ${APP_URL}"
  echo "Admin login:    ${ADMIN_EMAIL}"
  if [[ -n "$GENERATED_PASSWORD" ]]; then echo "Admin password: ${ADMIN_PASSWORD}"; elif [[ -n "$PREVIOUS_PASSWORD_LINE" ]]; then echo "$PREVIOUS_PASSWORD_LINE (from the first install)"; fi
  echo "App directory:  ${APP_DIR}"
  echo "Database:       ${DB_NAME} (user ${DB_USER}, password in ${APP_DIR}/.env)"
  echo "Daily sync:     ${SYNC_TIME} ${TIMEZONE}  (cron: /etc/cron.d/sheets-sync)"
  echo "Queue worker:   systemctl status sheets-sync-worker"
} > "$SUMMARY"
chmod 600 "$SUMMARY"

step "Done"
cat "$SUMMARY"
echo
if [[ "$DEMO" == 1 ]]; then
  echo "Demo mode is on (SHEETS_READER=demo). For real spreadsheets set SHEETS_READER=google in ${APP_DIR}/.env,"
  echo "then run: sudo -u ${APP_USER} php ${APP_DIR}/artisan config:cache"
elif [[ -z "$GOOGLE_CREDENTIALS" && ! -f storage/app/private/google/service-account.json ]]; then
  echo "Next: create a Google service-account key (docs/GOOGLE_API_SETUP.md) and upload it on Settings,"
  echo "or re-run this script with --credentials=/path/to/key.json"
fi
echo "This summary is saved in ${SUMMARY}."
