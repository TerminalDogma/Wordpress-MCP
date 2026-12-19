ARG WORDPRESS_CLI_IMAGE=wordpress:cli-php8.3@sha256:6bcc7bb91f5157c4b915e74ee131873e99c1c1ff48f602e4a6f6cd17827305cb
ARG WORDPRESS_APACHE_IMAGE=wordpress:7.1.5-php8.3-apache@sha256:5514072bf6fadd563e98959724880fbc0afb99455a8644e878d373aabf7706d5
FROM ${WORDPRESS_CLI_IMAGE} AS cli
FROM ${WORDPRESS_APACHE_IMAGE}

COPY --from=cli /usr/local/bin/wp /usr/local/bin/wp

# ACF Free, from its official upstream repository, with an immutable revision
# and archive checksum. The optional secret supports managed proxy CA trust.
RUN --mount=type=secret,id=proxy_ca \
    set -eu; \
    if [ -f /run/secrets/proxy_ca ]; then export CURL_CA_BUNDLE=/run/secrets/proxy_ca; fi; \
    curl --fail --location --retry 3 \
      https://github.com/AdvancedCustomFields/acf/archive/fa4ceb7b2773ac520d9b3c36d7271853bccd7a8f.tar.gz \
      --output /tmp/acf.tar.gz; \
    echo 'caf1ef3f5abaf8b4e78f5c230bda43d20b66b8316d5f6b8d46d93d5dd3ac3c57  /tmp/acf.tar.gz' | sha256sum --check --strict; \
    mkdir -p /opt/acf; \
    tar -xzf /tmp/acf.tar.gz -C /opt/acf --strip-components=1; \
    rm -f /tmp/acf.tar.gz; \
    rm -rf /opt/acf/.github /opt/acf/.gitignore

COPY --chmod=0644 docker/setup.sh /opt/wordpress/setup.sh
COPY --chmod=0644 docker/verify.php /opt/wordpress/verify.php
COPY --chmod=0644 docker/cli.sh /opt/wordpress/cli.sh
COPY --chmod=0644 docker/wordpress-entrypoint.sh /opt/wordpress/wordpress-entrypoint.sh
RUN chmod 0755 /opt/wordpress
