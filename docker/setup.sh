#!/bin/sh
set -eu

mode="${1:-single}"
case "$mode" in
    single|multisite) ;;
    *) echo 'Setup mode must be single or multisite.' >&2; exit 2 ;;
esac
wp_cli() { wp --url="$WORDPRESS_URL" "$@"; }
write_rewrites() {
    wp_cli eval '
        require_once ABSPATH . "wp-admin/includes/misc.php";
        $file = ABSPATH . ".htaccess";
        $rules = preg_split("/\R/", trim(stream_get_contents(STDIN)));
        $marker = "WordPress";
        $lines = is_file($file) ? (array) file($file, FILE_IGNORE_NEW_LINES) : [];
        if (is_multisite() && in_array("# BEGIN WordPress Multisite", $lines, true)) {
            $marker = "WordPress Multisite";
            // WordPress matches marker prefixes, so remove the exact obsolete block ourselves.
            $stream = fopen($file, "r+");
            if (!$stream || !flock($stream, LOCK_EX)) {
                WP_CLI::error("Could not open .htaccess for its rewrite upgrade.");
            }
            try {
                $contents = stream_get_contents($stream);
                if (false === $contents) { WP_CLI::error("Could not read .htaccess."); }
                $lines = preg_split("/\r?\n/", $contents);
                $start = array_search("# BEGIN WordPress", $lines, true);
                $end = array_search("# END WordPress", $lines, true);
                if (false !== $start && false !== $end && $start < $end) {
                    $block = array_slice($lines, $start + 1, $end - $start - 1);
                    if (in_array("# BEGIN WordPress Multisite", $block, true) || in_array("# END WordPress Multisite", $block, true)) {
                        WP_CLI::error("Separate the overlapping WordPress markers in .htaccess.");
                    }
                    array_splice($lines, $start, $end - $start + 1);
                    $updated = implode("\n", $lines);
                    rewind($stream);
                    if (fwrite($stream, $updated) !== strlen($updated) || !ftruncate($stream, strlen($updated))) {
                        WP_CLI::error("Could not remove the obsolete single-site rules from .htaccess.");
                    }
                    fflush($stream);
                }
            } finally {
                fclose($stream);
            }
        }
        if (!insert_with_markers($file, $marker, $rules)) {
            WP_CLI::error("Could not update the WordPress rewrite rules in .htaccess.");
        }
    '
}

fresh_install=0
if wp_cli core is-installed --network >/dev/null 2>&1; then
    # A normal restart must retain an existing network and its rewrite rules.
    mode=multisite
elif wp_cli core is-installed >/dev/null 2>&1; then
    if [ "$mode" = multisite ]; then
        wp_cli --skip-plugins core multisite-convert --title="$WORDPRESS_TITLE" --base=/
    fi
else
    fresh_install=1
    command=install
    if [ "$mode" = multisite ]; then command=multisite-install; fi
    # Do not enable shell tracing or WP-CLI debug output: credentials come
    # from the private environment, with no interactive password prompt.
    wp_cli core "$command" \
        --title="$WORDPRESS_TITLE" \
        --admin_user="$WORDPRESS_ADMIN_USER" \
        --admin_email="$WORDPRESS_ADMIN_EMAIL" \
        --admin_password="$WORDPRESS_ADMIN_PASSWORD" \
        --skip-email
fi

# This project manages the ACF dependency pinned in Dockerfile.
mkdir -p wp-content/plugins/advanced-custom-fields
cp -a /opt/acf/. wp-content/plugins/advanced-custom-fields/

if [ "$mode" = multisite ]; then
    wp_cli plugin activate advanced-custom-fields --network
    write_rewrites <<'HTACCESS'
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteRule ^([_0-9a-zA-Z-]+/)?wp-admin$ $1wp-admin/ [R=301,L]
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
RewriteRule ^([_0-9a-zA-Z-]+/)?(wp-(content|admin|includes).*) $2 [L]
RewriteRule ^([_0-9a-zA-Z-]+/)?(.*\.php)$ $2 [L]
RewriteRule . index.php [L]
</IfModule>
HTACCESS
    for slug in site-a site-b; do
        case "$slug" in site-a) brand=comingsoon ;; site-b) brand=superherohype ;; esac
        if ! wp_cli site list --field=path | grep -Exq "/($slug|$brand)/"; then
            wp_cli site create --slug="$slug" --title="Test $slug" --private
            wp --url="${WORDPRESS_URL%/}/$slug/" rewrite structure '/%postname%/'
        fi
    done
    wp_cli site list --fields=blog_id,url
else
    wp_cli plugin activate advanced-custom-fields
    if [ "$fresh_install" = 1 ]; then wp_cli rewrite structure '/%postname%/'; fi
    write_rewrites <<'HTACCESS'
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
HTACCESS
fi

wp_cli core version
wp_cli plugin get advanced-custom-fields --fields=name,status,version
