#!/bin/sh
set -e

# اضبط المنفذ اللي المنصة بتديه (Railway و غيرها)
PORT="${PORT:-8080}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
echo "[gh] apache listening on ${PORT}"

echo "[gh] db host=${DB_HOST:-UNSET} name=${DB_NAME:-UNSET} driver=${DB_DRIVER:-UNSET} env=${APP_ENV:-UNSET}"
php -r 'echo "[gh] php sees DB_HOST=" . (getenv("DB_HOST") ?: "UNSET") . " SERVER=" . (isset($_SERVER["DB_HOST"]) ? "yes" : "no") . "\n";'
echo "[gh] CONFIGCHECK getenv_count=$(grep -c getenv /var/www/html/config/config.php 2>/dev/null || echo 0) local=$(test -f /var/www/html/config/config.local.php && echo yes || echo no)"
echo "[gh] waiting for database..."
i=0
while [ $i -lt 30 ]; do
  if php -r '
    define("GH_APP", true);
    require "/var/www/html/app/config.php";
    require "/var/www/html/app/db.php";
    exit(gh_db_connected() ? 0 : 1);
  ' 2>/dev/null; then
    echo "[gh] database reachable"
    break
  fi
  i=$((i+1))
  sleep 2
done

if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
  echo "[gh] applying schema"
  php /var/www/html/tools/migrate.php || echo "[gh] migration failed (will retry on next boot)"
  if [ "${SEED_DEMO:-1}" = "1" ]; then
    php /var/www/html/tools/migrate.php --seed || true
  fi
fi

exec "$@"
