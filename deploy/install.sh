#!/usr/bin/env bash
# Gokatale POS: install or update from GitHub on an Ubuntu server that already has nginx, PHP 8.3-FPM and MySQL.
#
# First install (on the VPS):
#   curl -4 -fsSL https://raw.githubusercontent.com/DERRO12/Gokatale_Saas/laravel/deploy/install.sh -o install-gokatale.sh
#   sudo bash install-gokatale.sh gokatale.tech
# Every update after that (pulls the latest code from GitHub):
#   sudo gokatale-update
#
# Keeps .env, uploads and the database; applies new migrations. Never stops, edits or restarts other
# sites: it only adds its own nginx site and reloads nginx and PHP-FPM.
set -euo pipefail
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1   # no hidden "run as root?" question

HOST="${1:-}"
REPO="${GK_REPO:-https://github.com/DERRO12/Gokatale_Saas.git}"
BRANCH="${GK_BRANCH:-laravel}"
APP=/var/www/gokatale
PHPV=8.3
SOCK="/run/php/php${PHPV}-fpm.sock"
DB=gokatale
DBUSER=gokatale
SECRETS=/root/gokatale-credentials.txt

say() { printf '\n==> %s\n' "$*"; }
trap 'rc=$?; echo; echo "!! Stopped: the step above failed (line $LINENO, exit $rc)."; echo "!! Recent back-office errors:"; tail -n 15 $(ls -t /var/www/gokatale/legacy/application/logs/log-*.php 2>/dev/null | head -1) 2>/dev/null; echo "!! Send these lines to Claude."' ERR
[ "$(id -u)" = 0 ] || { echo "Please run with sudo."; exit 1; }
if [ -z "$HOST" ] && [ -f "$APP/.env" ]; then
  HOST=$(grep -E '^APP_URL=' "$APP/.env" | sed -E 's#^APP_URL=https?://##; s#/.*##; s#"##g')
fi
[ -n "$HOST" ] || { echo "Usage: sudo bash install-gokatale.sh <hostname, e.g. gokatale.tech>"; exit 1; }

say "Checking the server"
command -v "php$PHPV" >/dev/null || { echo "php$PHPV not found"; exit 1; }
[ -S "$SOCK" ] || { echo "PHP-FPM socket $SOCK not found (is php$PHPV-fpm running?)"; exit 1; }
command -v nginx >/dev/null || { echo "nginx not found"; exit 1; }
command -v git >/dev/null || { echo "git not found. Install it:  sudo apt-get install -y git"; exit 1; }
missing=""
# Read the module list once: grep -q on a pipe can stop php early, and with pipefail that looked like a missing module.
mods="$("php$PHPV" -m 2>/dev/null | tr "[:upper:]" "[:lower:]")"
for m in mysqli pdo_mysql mbstring xml curl gd zip bcmath intl fileinfo tokenizer ctype openssl; do
  grep -qx "$m" <<< "$mods" || missing="$missing $m"
done
if [ -n "$missing" ]; then
  echo "PHP is missing:$missing"
  echo "Install them, then run this again:  sudo apt-get install -y$(for m in $missing; do case $m in pdo_mysql|mysqli) echo -n " php$PHPV-mysql";; *) echo -n " php$PHPV-$m";; esac; done | tr ' ' '\n' | sort -u | tr '\n' ' ')"
  exit 1
fi
free -m | awk '/Mem:/{print "Memory free (MB): "$7}'

say "Composer (PHP package tool)"
if ! command -v composer >/dev/null; then
  tmpc=$(mktemp -d)
  expected=$(curl -4 -fsSL https://composer.github.io/installer.sig)
  curl -4 -fsSL https://getcomposer.org/installer -o "$tmpc/setup.php"
  actual=$("php$PHPV" -r "echo hash_file('sha384', '$tmpc/setup.php');")
  [ "$expected" = "$actual" ] || { echo "Composer installer checksum did not match; stopping."; rm -rf "$tmpc"; exit 1; }
  "php$PHPV" "$tmpc/setup.php" --quiet --install-dir=/usr/local/bin --filename=composer
  rm -rf "$tmpc"
fi
composer --version --no-interaction 2>/dev/null | head -1

say "Code from GitHub ($BRANCH)"
if [ -d "$APP/.git" ]; then
  git config --global --add safe.directory "$APP" 2>/dev/null || true
  git -C "$APP" fetch --ipv4 --depth 50 origin "$BRANCH"
  git -C "$APP" reset --hard "origin/$BRANCH"
else
  if [ -d "$APP" ] && [ -n "$(ls -A "$APP" 2>/dev/null)" ]; then
    old="$APP.old-$(date +%Y%m%d%H%M%S)"
    echo "Moving the earlier copy aside to $old"
    mv "$APP" "$old"
  fi
  git clone --ipv4 --depth 50 --branch "$BRANCH" "$REPO" "$APP"
  git config --global --add safe.directory "$APP" 2>/dev/null || true
  # keep settings and uploads from an earlier copy, if there was one
  if [ -n "${old:-}" ]; then
    [ -f "$old/.env" ] && cp -p "$old/.env" "$APP/.env"
    for d in legacy/uploads legacy/qr_code legacy/images storage/app; do
      [ -d "$old/$d" ] && mkdir -p "$APP/$d" && cp -rn "$old/$d/." "$APP/$d/" 2>/dev/null || true
    done
  fi
fi
git -C "$APP" log -1 --format='Now on %h: %s (%cr)'

say "PHP packages"
cd "$APP"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts

FIRST=0
[ -f "$APP/.env" ] || FIRST=1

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

say "Folders and permissions"
mkdir -p storage/app/public storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache \
         legacy/uploads legacy/qr_code legacy/application/logs legacy/application/cache legacy/images
# legacy/images: item photos and receipt logos. application/cache: uploaded lists while they are read, the customer screen, mobile money.
rm -f legacy/asset/excel/*.xlsx legacy/assets/cart_data_*.json   # exports and carts that used to be left in web folders
chown -R www-data:www-data storage bootstrap/cache legacy/uploads legacy/qr_code legacy/application/logs legacy/application/cache legacy/images
chown root:www-data .env; chmod 640 .env

# The back office (legacy/) does not read .env by itself: hand it the DB_/GK_ settings.
envs() { grep -E '^(DB_|GK_|APP_URL=)' "$APP/.env" | tr -d '"'; }
run() { sudo -u www-data env $(envs | xargs) "php$PHPV" "$@"; }

# A key is needed for sessions and cookies; make one if .env has none (also after an interrupted first run).
if ! grep -qE "^APP_KEY=.+" .env; then
  "php$PHPV" artisan key:generate --force   # as root: only root may write .env
  chown -R www-data:www-data storage bootstrap/cache
  chown root:www-data .env; chmod 640 .env
fi
run artisan package:discover >/dev/null

# Base schema: load it when the restaurant tables are missing. A half-made database from an earlier failed
# run (an import that stopped partway) holds no restaurants or users, so those leftovers are cleared first.
tables_in() { mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB' AND table_name LIKE '$1'"; }
if [ "$(tables_in 'tbl\_outlets')" = 0 ]; then
  # A schema import that stopped partway leaves empty tables. Only clear them when no restaurant or user exists.
  data=0
  for t in tbl_companies tbl_users; do
    if [ "$(tables_in "$t")" != 0 ]; then
      n=$(mysql -N "$DB" -e "SELECT COUNT(*) FROM \`$t\`"); data=$((data + n))
    fi
  done
  if [ "$data" != 0 ]; then
    echo "The database has restaurants or users but no tbl_outlets; stopping so nothing is lost."; exit 1
  fi
  for t in $(mysql -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$DB'"); do
    echo "Clearing leftover table from an earlier run: $t"
    mysql "$DB" -e "DROP TABLE \`$t\`"
  done
  say "Loading the base schema and seed"
  mysql "$DB" < legacy/database/schema.sql
  mysql "$DB" < legacy/database/seed.sql
fi

say "Applying database updates"
sudo -u www-data env $(envs | xargs) GK_CLI_DEBUG=1 "php$PHPV" legacy/index.php gk_cli migrate
"php$PHPV" artisan storage:link >/dev/null 2>&1 || true   # as root: public/ is root-owned
mkdir -p storage/app/public/releases; chown -R www-data:www-data storage
run artisan config:cache
run artisan route:cache
run artisan view:cache

say "Server workers and database memory"
# Gokatale gets PHP workers of its own, sized to this server, so that a few slow pages here or on another site cannot
# hold up every till. If PHP does not accept them, the shared ones stay in use.
POOL="/etc/php/$PHPV/fpm/pool.d/gokatale.conf"
OWNSOCK="/run/php/php${PHPV}-fpm-gokatale.sock"
FREEMB=$(free -m | awk '/Mem:/{print $7}')
if [ ! -f "$POOL" ]; then
  W=$(( FREEMB / 2 / 60 )); [ "$W" -lt 6 ] && W=6; [ "$W" -gt 30 ] && W=30
  { cat <<POOL
; Written by deploy/install.sh on the first update; edit it freely, updates leave it alone.
[gokatale]
user = www-data
group = www-data
listen = $OWNSOCK
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = $W
pm.start_servers = 4
pm.min_spare_servers = 3
pm.max_spare_servers = 6
pm.max_requests = 1000
request_terminate_timeout = 310
POOL
    grep -hE '^(php_|env\[)' "/etc/php/$PHPV/fpm/pool.d/www.conf" 2>/dev/null || true; } > "$POOL"
fi
if "php-fpm$PHPV" -t >/dev/null 2>&1; then
  systemctl reload "php$PHPV-fpm" || true
  for _ in 1 2 3 4 5 6 7 8 9 10; do [ -S "$OWNSOCK" ] && break; sleep 0.5; done
else
  echo "PHP did not accept $POOL; keeping the shared workers."; mv "$POOL" "$POOL.off"
fi
if [ -S "$OWNSOCK" ] && [ -f "$POOL" ]; then
  SOCK="$OWNSOCK"; echo "Own PHP workers: up to $(awk -F= '/^pm.max_children/{print $2+0}' "$POOL")"
fi
# The database keeps its busiest tables in memory. The usual 128 MB is raised to a quarter of the RAM (1 GB at most), only
# when at least 700 MB stay free after that. No restart: other sites on this database go on working.
BP=$(mysql -N -e "SELECT @@innodb_buffer_pool_size DIV 1048576" 2>/dev/null || echo 0)
WANT=$(( $(free -m | awk '/Mem:/{print $2}') / 4 / 128 * 128 )); [ "$WANT" -gt 1024 ] && WANT=1024
CNF=/etc/mysql/conf.d/zz-gokatale.cnf
if [ "$BP" -gt 0 ] && [ "$WANT" -gt "$BP" ] && [ $(( FREEMB - WANT + BP )) -gt 700 ] && [ -d /etc/mysql/conf.d ] && [ ! -f "$CNF" ]; then
  printf '# Written by Gokatale deploy/install.sh\n[mysqld]\ninnodb_buffer_pool_size = %sM\n' "$WANT" > "$CNF"; chmod 644 "$CNF"
  mysql -e "SET GLOBAL innodb_buffer_pool_size = $(( WANT * 1048576 ))" 2>/dev/null || true
  sleep 2; NOW=$(mysql -N -e "SELECT @@innodb_buffer_pool_size DIV 1048576" 2>/dev/null || echo 0)
  if [ "$NOW" -ge "$WANT" ]; then echo "Database memory: $BP MB -> $NOW MB"
  else echo "Database memory: $BP MB now, $WANT MB from the next restart of the database or the server"; fi   # newer MariaDB cannot grow it while running
fi

say "Web server site for $HOST"
cat > /etc/nginx/sites-available/gokatale <<NGINX
# Gokatale POS. Reached through Cloudflare Tunnel (public hostname $HOST -> http://localhost:80).
# Scripts and styles without a version in their address are checked again after an hour, so a fix reaches every till the same
# day. With the time of their last change in it (Gk_asset_versions.php) they are kept: a changed file has a new address.
map \$request_uri \$gk_expires { default 7d; "~*\\.(js|css)$" 1h; "~*\\.(js|css)[?]v=[^&]*[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]$" 365d; }
# A picture or page someone uploaded must never run a script as if it were ours.
map \$uri \$gk_upload_csp { default ""; "~*^/(uploads|storage|images|qr_code)/.*\.(svg|html?|xml|xhtml)$" "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:"; }
server {
    listen 127.0.0.1:80;
    server_name $HOST www.$HOST;
    server_tokens off;
    root $APP/public;
    index index.php;
    client_max_body_size 310m;   # app uploads (.exe, .apk) in Super admin, App versions
    client_body_timeout 300s;
    access_log /var/log/nginx/gokatale.access.log;
    error_log  /var/log/nginx/gokatale.error.log warn;

    # Speed (a search ranking factor): compress text, keep one address (no www).
    if (\$host = www.$HOST) { return 301 https://$HOST\$request_uri; }
    gzip on; gzip_vary on; gzip_comp_level 5; gzip_min_length 512;
    gzip_types text/css application/javascript text/javascript application/json application/xml text/xml image/svg+xml text/plain application/manifest+json;
    location = /favicon.ico { expires 30d; access_log off; try_files \$uri =404; }
    location = /site.webmanifest { try_files \$uri /index.php?\$query_string; }

    location ~ /\.(?!well-known) { deny all; }
    location ~* \.(sql|gz|log|env)$ { deny all; }

    # Back-office static files: first public/, then legacy/ (like server.php). PHP files there are never run or shown.
    location ~ ^/(asset|assets|images|uploads|frequent_changing|qr_code|print_server|Twilio|op)/ {
        location ~ \.php\d?$ { return 404; }
        expires \$gk_expires; access_log off;
        add_header X-Content-Type-Options nosniff; add_header Content-Security-Policy \$gk_upload_csp;
        try_files \$uri @legacy_static;
    }
    location @legacy_static { add_header X-Content-Type-Options nosniff; add_header Content-Security-Policy \$gk_upload_csp; root $APP/legacy; expires \$gk_expires; access_log off; try_files \$uri /index.php?\$query_string; }

    location / { add_header X-Content-Type-Options nosniff; add_header Content-Security-Policy \$gk_upload_csp; try_files \$uri \$uri/ /index.php?\$query_string; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:$SOCK;
        fastcgi_param HTTPS on;
        fastcgi_param HTTP_X_FORWARDED_PROTO https;
        fastcgi_read_timeout 300;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/gokatale /etc/nginx/sites-enabled/gokatale
nginx -t
systemctl reload nginx
systemctl reload "php$PHPV-fpm" || true

say "Scheduled jobs and the update command"
cat > /etc/cron.d/gokatale <<CRON
* * * * * www-data cd $APP && php$PHPV artisan schedule:run >> /dev/null 2>&1
15 0 * * * www-data cd $APP && env \$(grep -E '^(DB_|GK_)' $APP/.env | tr -d '"' | xargs) php$PHPV legacy/index.php gk_cli expire_subscriptions >> /dev/null 2>&1
CRON
chmod 644 /etc/cron.d/gokatale

# Daily database backup at 02:30, kept for 14 days in /var/backups/gokatale.
mkdir -p /var/backups/gokatale && chmod 700 /var/backups/gokatale
cat > /usr/local/bin/gokatale-backup <<BAK
#!/usr/bin/env bash
set -o pipefail
f=/var/backups/gokatale/$DB-\$(date +%F).sql.gz
mysqldump --single-transaction --quick --routines "$DB" | gzip > "\$f.tmp" && mv "\$f.tmp" "\$f"
find /var/backups/gokatale -name '*.sql.gz' -mtime +14 -delete
BAK
chmod 700 /usr/local/bin/gokatale-backup
echo "30 2 * * * root /usr/local/bin/gokatale-backup >> /var/log/gokatale-backup.log 2>&1" > /etc/cron.d/gokatale-backup
chmod 644 /etc/cron.d/gokatale-backup
cat > /usr/local/bin/gokatale-update <<'UPD'
#!/usr/bin/env bash
# Pulls the latest Gokatale code from GitHub and applies it (runs a copy, since the update replaces the script).
set -e
[ "$(id -u)" = 0 ] || exec sudo "$0" "$@"
app=/var/www/gokatale; branch=${GK_BRANCH:-laravel}; tmp=$(mktemp)
# Taken with git, so it also works with a private repository and the server's own read-only key.
if git -C "$app" fetch --ipv4 --depth 50 origin "$branch" && git -C "$app" show "FETCH_HEAD:deploy/install.sh" > "$tmp" && [ -s "$tmp" ]; then :; else
  rm -f "$tmp"; echo "!! GitHub could not be reached, so nothing was changed. Try again in a few minutes."; exit 1
fi
bash "$tmp" "$@"; rm -f "$tmp"
UPD
chmod 755 /usr/local/bin/gokatale-update

say "Local check"
code=$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $HOST" http://127.0.0.1/up || true)
echo "Health check on this server: HTTP $code (200 means the app is running)"

# Ask for a super-admin whenever there is no real one yet (the seed's placeholder admin does not count).
if [ "$(mysql -N "$DB" -e "SELECT COUNT(*) FROM tbl_users WHERE is_super_admin=1 AND del_status='Live' AND email_address<>'admin@gokatale.local'")" = 0 ]; then
  say "Create your super-admin login (the password is not shown while you type)"
  read -rp "Super-admin email: " SA_EMAIL
  read -rsp "Super-admin password (8+ characters): " SA_PASS; echo
  sudo -u www-data env $(envs | xargs) GK_SA_EMAIL="$SA_EMAIL" GK_SA_PASSWORD="$SA_PASS" "php$PHPV" legacy/index.php gk_cli superadmin - -
  unset SA_PASS
fi
# Once a real super-admin exists, switch off the seed's placeholder admin, whose password ships in the code.
if [ "$(mysql -N "$DB" -e "SELECT COUNT(*) FROM tbl_users WHERE is_super_admin=1 AND del_status='Live' AND email_address<>'admin@gokatale.local'")" != 0 ]; then
  mysql "$DB" -e "UPDATE tbl_users SET will_login='No', active_status='Inactive', del_status='Deleted' WHERE email_address='admin@gokatale.local' AND del_status='Live'"
fi

say "Done: https://$HOST  (updates later: sudo gokatale-update)"
