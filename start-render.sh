#!/bin/sh
set -eu
php artisan migrate --force
php ping.php &
# Restart cleanly after queue:restart, a memory limit or a transient worker failure.
if [ "${QUEUE_CONNECTION:-database}" != sync ]; then
  (
    while true; do
      su -s /bin/sh www-data -c 'php artisan queue:work --sleep=1 --tries=3 --backoff=3 --timeout=60 --max-time=3600' || true
      sleep 2
    done
  ) &
fi
exec apache2-foreground
