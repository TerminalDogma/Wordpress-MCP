#!/bin/sh
# Check the two running services and the image behind the persistent web root.
set -eu
cd "$(dirname "$0")/../.."
export COMPOSE_FILE="${COMPOSE_FILE:-compose.yaml:compose.shared-content.yaml}"
expected=$(sed -n 's/^ARG WORDPRESS_APACHE_IMAGE=wordpress:\([0-9.]*\)-php.*/\1/p' Dockerfile)
test -n "$expected"
image=$(docker image inspect wordpress-acf:local --format '{{.Id}}')
for service in wordpress shared-worker; do
    container=$(docker compose ps -q "$service")
    if [ "$(docker inspect "$container" --format '{{.Image}}')" != "$image" ]; then
        echo "$service is using a stale image" >&2
        exit 1
    fi
    for root in /usr/src/wordpress /var/www/html; do
        version=$(docker exec -u 33 "$container" wp --path="$root" core version)
        if [ "$version" != "$expected" ]; then
            echo "$service $root contains WordPress $version, expected $expected" >&2
            exit 1
        fi
    done
    echo "PASS $service image and volume both use WordPress $expected"
done
web=$(docker compose ps -q wordpress)
for file in setup.sh cli.sh wordpress-entrypoint.sh verify.php; do
    docker exec -i -u 33 "$web" cmp - "/opt/wordpress/$file" < "docker/$file"
done
docker exec "$web" apache2ctl -t
docker exec -u 33 "$web" diff -qr /opt/acf /var/www/html/wp-content/plugins/advanced-custom-fields
echo 'PASS bootstrap files, Apache configuration and ACF installation'
