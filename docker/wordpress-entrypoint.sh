#!/bin/sh
set -eu

# Multisite's dashboard calls each site's configured localhost URL from Apache.
# Keep the normal container port and listen on the host port on loopback as well.
port="${WORDPRESS_LOOPBACK_PORT:-80}"
case "$port" in
    ''|*[!0-9]*) echo 'Invalid WordPress port.' >&2; exit 2 ;;
esac
if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then
    echo 'Invalid WordPress port.' >&2
    exit 2
fi
if [ "$port" -ne 80 ]; then
    printf 'Listen 127.0.0.1:%s\n' "$port" > /etc/apache2/conf-enabled/wordpress-local-loopback.conf
else
    rm -f /etc/apache2/conf-enabled/wordpress-local-loopback.conf
fi

exec docker-entrypoint.sh "$@"
