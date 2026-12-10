#!/usr/bin/env bash
# Gokatale POS: install or update on an Ubuntu server that already has nginx, PHP 8.3-FPM and MySQL.
# Run as root (sudo) from the folder holding gokatale-release.tar.gz:
#   sudo bash install.sh gokatale.tech
# Safe to run again for updates: keeps .env, uploads and the database; applies new migrations.
# It never stops, edits or restarts other sites: it only adds its own nginx site and reloads nginx.
set -euo pipefail

HOST="${1:-}"
[ -n "$HOST" ] || { echo "Usage: sudo bash install.sh <hostname, e.g. gokatale.tech>"; exit 1; }
APP=/var/www/gokatale
TARBALL="$(dirname "$0")/gokatale-release.tar.gz"
PHPV=8.3
SOCK="/run/php/php${PHPV}-fpm.sock"
DB=gokatale
DBUSER=gokatale
SECRETS=/root/gokatale-credentials.txt

say() { printf '\n==> %s\n' "$*"; }
[ "$(id -u)" = 0 ] || { echo "Please run with sudo."; exit 1; }
[ -f "$TARBALL" ] || { echo "Missing $TARBALL"; exit 1; }

say "Checking the server"
command -v "php$PHPV" >/dev/null || { echo "php$PHPV not found"; exit 1; }
[ -S "$SOCK" ] || { echo "PHP-FPM socket $SOCK not found (is php$PHPV-fpm running?)"; exit 1; }
command -v nginx >/dev/null || { echo "nginx not found"; exit 1; }
missing=""
for m in mysqli pdo_mysql mbstring xml curl gd zip bcmath intl fileinfo tokenizer ctype openssl; do
  "php$PHPV" -m | grep -qi "^$m$" || missing="$missing $m"
done
if [ -n "$missing" ]; then
  echo "PHP is missing:$missing"
  echo "Install them, then run this again:  sudo apt-get install -y$(for m in $missing; do case $m in pdo_mysql|mysqli) echo -n " php$PHPV-mysql";; *) echo -n " php$PHPV-$m";; esac; done | tr ' ' '\n' | sort -u | tr '\n' ' ')"
  exit 1
fi
free -m | awk '/Mem:/{print "Memory free (MB): "$7}'

FIRST=0
[ -f "$APP/.env" ] || FIRST=1

say "Unpacking the app to $APP"
mkdir -p "$APP"
tmp=$(mktemp -d)
# Unpack; a stray bad file name must not stop the install, so check the essentials instead of tar's exit code.
tar -xzf "$TARBALL" -C "$tmp" || echo "Note: some files could not be unpacked (see above); continuing."
[ -f "$tmp/artisan" ] && [ -f "$tmp/legacy/index.php" ] && [ -f "$tmp/public/index.php" ] || { echo "The app package looks incomplete."; exit 1; }
# production libraries come in their own package (built with composer --no-dev)
VENDOR="$(dirname "$0")/gokatale-vendor.tar.gz"
[ -f "$VENDOR" ] && tar -xzf "$VENDOR" -C "$tmp"
[ -f "$tmp/vendor/autoload.php" ] || { echo "Missing gokatale-vendor.tar.gz (libraries)"; exit 1; }
# keep what belongs to this server across updates
rsync -a --delete \
  --exclude '.env' --exclude 'storage/' --exclude 'legacy/uploads/' --exclude 'legacy/qr_code/' \
  --exclude 'legacy/application/logs/' --exclude 'public/storage' \
  "$tmp"/ "$APP"/
mkdir -p "$APP/storage/app/public" "$APP/storage/framework/"{cache/data,sessions,views} "$APP/storage/logs" \
         "$APP/legacy/uploads" "$APP/legacy/qr_code" "$APP/legacy/application/logs" "$APP/bootstrap/cache"
cp -rn "$tmp/storage/." "$APP/storage/" 2>/dev/null || true
cp -rn "$tmp/legacy/uploads/." "$APP/legacy/uploads/" 2>/dev/null || true
rm -rf "$tmp"

if [ "$FIRST" = 1 ]; then
  say "Creating the database and its user"
  DBPASS=$(openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 28)
  mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
ALTER USER '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
GRANT ALL PRIVILEGES ON \`$DB\`.* TO '$DBUSER'@'localhost';
FLUSH PRIVILEGES;
SQL
  cat > "$APP/.env" <<ENV
APP_NAME="Gokatale POS"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://$HOST
GK_APP_URL=https://$HOST/
APP_TIMEZONE=Africa/Kampala
APP_LOCALE=en
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=$DB
DB_USERNAME=$DBUSER
DB_PASSWORD=$DBPASS
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
ENV
  umask 077; printf 'Gokatale database\nhost: 127.0.0.1\ndatabase: %s\nuser: %s\npassword: %s\n' "$DB" "$DBUSER" "$DBPASS" > "$SECRETS"; umask 022
  echo "Database password saved to $SECRETS (root only)."
fi

say "Permissions"
chown -R www-data:www-data "$APP/storage" "$APP/bootstrap/cache" "$APP/legacy/uploads" "$APP/legacy/qr_code" "$APP/legacy/application/logs"
chown root:www-data "$APP/.env"; chmod 640 "$APP/.env"
cd "$APP"
# The back office (legacy/) does not read .env by itself: hand it the DB_/GK_ settings.
envs() { grep -E '^(DB_|GK_|APP_URL=)' "$APP/.env" | tr -d '"'; }
run() { sudo -u www-data env $(envs | xargs) "php$PHPV" "$@"; }

if [ "$FIRST" = 1 ]; then
  run artisan key:generate --force
  # Fresh database: load the base schema and the platform seed (only when empty).
  if [ "$(mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB'")" = 0 ]; then
    say "Loading the base schema and seed"
    mysql "$DB" < legacy/database/schema.sql
    mysql "$DB" < legacy/database/seed.sql
  fi
fi

run artisan package:discover --ansi >/dev/null

say "Applying database updates"
run legacy/index.php gk_cli migrate
run artisan storage:link >/dev/null 2>&1 || true
run artisan config:cache
run artisan route:cache
run artisan view:cache

say "Web server site for $HOST"
cat > /etc/nginx/sites-available/gokatale <<NGINX
# Gokatale POS. Reached through Cloudflare Tunnel (public hostname $HOST -> http://localhost:80).
server {
    listen 127.0.0.1:80;
    server_name $HOST www.$HOST;
    root $APP/public;
    index index.php;
    client_max_body_size 25m;
    access_log /var/log/nginx/gokatale.access.log;
    error_log  /var/log/nginx/gokatale.error.log warn;

    location ~ /\.(?!well-known) { deny all; }
    location ~* \.(sql|gz|log|env)$ { deny all; }

    # Back-office static files: first public/, then legacy/ (like server.php). PHP files there are never run or shown.
    location ~ ^/(asset|assets|images|uploads|frequent_changing|qr_code|print_server|Twilio|op)/ {
        location ~ \.php\d?$ { return 404; }
        expires 7d; access_log off;
        try_files \$uri @legacy_static;
    }
    location @legacy_static { root $APP/legacy; expires 7d; access_log off; try_files \$uri /index.php?\$query_string; }

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:$SOCK;
        fastcgi_param HTTPS on;
        fastcgi_param HTTP_X_FORWARDED_PROTO https;
        fastcgi_read_timeout 120;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/gokatale /etc/nginx/sites-enabled/gokatale
nginx -t
systemctl reload nginx

say "Scheduled jobs (every minute, as www-data)"
cat > /etc/cron.d/gokatale <<CRON
* * * * * www-data cd $APP && php$PHPV artisan schedule:run >> /dev/null 2>&1
15 0 * * * www-data cd $APP && env \$(grep -E '^(DB_|GK_)' $APP/.env | tr -d '"' | xargs) php$PHPV legacy/index.php gk_cli expire_subscriptions >> /dev/null 2>&1
CRON
chmod 644 /etc/cron.d/gokatale

say "Local check"
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $HOST" http://127.0.0.1/up || true)
echo "Health check on this server: HTTP $code (200 means the app is running)"

if [ "$FIRST" = 1 ]; then
  say "Create your super-admin login (the password is not shown while you type)"
  read -rp "Super-admin email: " SA_EMAIL
  read -rsp "Super-admin password (8+ characters): " SA_PASS; echo
  sudo -u www-data env $(envs | xargs) GK_SA_EMAIL="$SA_EMAIL" GK_SA_PASSWORD="$SA_PASS" "php$PHPV" legacy/index.php gk_cli superadmin - -
  unset SA_PASS
fi

say "Done. Last step: in Cloudflare add the public hostname $HOST -> HTTP localhost:80 on the existing tunnel."
