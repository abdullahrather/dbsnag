#!/bin/sh
# Starts the website and the queue. If one of them ends, the container ends too, so that Docker can start it again.
set -eu
umask 077

mkdir -p /tmp/storage/app/private /tmp/storage/framework/cache/data /tmp/storage/framework/sessions /tmp/storage/framework/views /tmp/storage/logs
# The key that encrypts the addresses of the databases. Without it, they can't be read any more.
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s /data/key ]; then
        if [ -s /data/dbsnag.sqlite ]; then echo "The file /data/key is missing, so the saved addresses can't be read." >&2; exit 1; fi
        php84 -r 'echo "base64:".base64_encode(random_bytes(32));' > /data/key
    fi
    APP_KEY=$(cat /data/key)
    export APP_KEY
fi
[ -e /data/dbsnag.sqlite ] || : > /data/dbsnag.sqlite

php84 artisan config:cache --quiet
php84 artisan route:cache --quiet
php84 artisan migrate --force --quiet
php84 artisan runs:recover

php-fpm84 --nodaemonize &
all=$!
php84 artisan queue:work --timeout=0 --tries=1 --sleep=1 --quiet &
all="$all $!"
caddy run --config /etc/caddy/Caddyfile &
all="$all $!"
trap 'kill $all 2>/dev/null; wait; exit 0' TERM INT
echo "dbsnag runs at port 8080."

is_whole() {
    for one in $all; do kill -0 "$one" 2>/dev/null || return 1; done
}
while is_whole; do
    sleep 2 &
    wait $!
done
echo "A part of dbsnag ended, so all of it stops." >&2
kill $all 2>/dev/null || true
exit 1
