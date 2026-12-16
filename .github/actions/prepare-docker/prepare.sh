#!/usr/bin/env bash
set -euo pipefail

# Use anonymous access to public images and isolate the job from runner credentials.
DOCKER_CONFIG=$(mktemp -d "$RUNNER_TEMP/wordpress-docker.XXXXXX")
export DOCKER_CONFIG
printf '%s\n' '{"auths":{"https://index.docker.io/v1/":{}}}' > "$DOCKER_CONFIG/config.json"

select_image() {
    local image=$1 registry candidate
    if [[ ! $image =~ ^(wordpress|mariadb):[A-Za-z0-9._-]+@sha256:[0-9a-f]{64}$ ]]; then
        printf 'Invalid pinned Docker image: %s\n' "$image" >&2
        return 1
    fi
    for registry in docker.io/library public.ecr.aws/docker/library mirror.gcr.io/library; do
        candidate="$registry/$image"
        # A pull verifies the pinned manifest and its layers before selecting this registry.
        if timeout 60s docker pull "$candidate" >&2; then
            printf '%s\n' "$candidate"
            return
        fi
    done
    printf 'Could not pull %s by digest from a public registry.\n' "$image" >&2
    return 1
}

python3 bin/configure.py
cli=$(select_image "$(sed -n 's/^ARG WORDPRESS_CLI_IMAGE=//p' Dockerfile)")
apache=$(select_image "$(sed -n 's/^ARG WORDPRESS_APACHE_IMAGE=//p' Dockerfile)")
database=$(select_image "$(MARIADB_IMAGE= docker compose config --images db)")
printf 'Using %s\n' "$cli" "$apache" "$database"
{
    printf 'DOCKER_CONFIG=%s\n' "$DOCKER_CONFIG"
    printf 'WORDPRESS_CLI_IMAGE=%s\n' "$cli"
    printf 'WORDPRESS_APACHE_IMAGE=%s\n' "$apache"
    printf 'MARIADB_IMAGE=%s\n' "$database"
} >> "$GITHUB_ENV"
