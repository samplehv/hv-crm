#!/usr/bin/env bash
# One-time setup for a GitHub Codespace: packages, .env, demo database.
set -euo pipefail
cd "$(dirname "$0")/.."

# ZipArchive is needed for Excel (.xlsx) import. Best effort: the rest of the demo works without it.
if ! php -m | grep -qi '^zip$'; then
  (sudo apt-get update -y && sudo apt-get install -y pkg-config libzip-dev && sudo docker-php-ext-install zip) \
    || echo "PHP zip extension not installed: .xlsx import won't work, CSV import and everything else will."
fi

if php -m | grep -qi '^zip$'; then
  composer install --no-interaction --prefer-dist
else
  composer install --no-interaction --prefer-dist --ignore-platform-req=ext-zip
fi

[ -f .env ] || cp .env.example .env
url="http://localhost:8000"
if [ -n "${CODESPACE_NAME:-}" ]; then
  url="https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
fi
set_env() { grep -q "^$1=" .env && sed -i "s#^$1=.*#$1=$2#" .env || echo "$1=$2" >> .env; }
set_env APP_URL "$url"
set_env TRUSTED_PROXIES "*"          # Codespaces' HTTPS proxy, so links and forms stay https
set_env MAIL_MAILER log              # demo: sign-in codes go to storage/logs/laravel.log
php artisan key:generate --force

touch database/database.sqlite
php artisan migrate:fresh --seed --force
echo "Setup done. Demo password: see DEMO.md"
