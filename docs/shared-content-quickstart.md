# Test the seven-site network on your Mac

Follow [the 2.0 setup and update guide](update-2.0.md) for full instructions, site URLs, content types, IGDB authentication, publishing, calendars and saving Docker data. First-time users can install Docker and clone the repository using [the Mac multisite guide](mac-multisite.md).

The [2.1 guide](update-2.1.md) covers linked company/platform/service pages, hidden empty Episode sections, weekly calendars and expandable busy days.

The [archive guide](catalog-archives.md) covers the bespoke catalog listings, metadata, filters, sorting and excerpt-free cards.

From your existing checkout, with Docker Desktop running:

```sh
export PATH="/Applications/Docker.app/Contents/Resources/bin:$PATH"
git pull --ff-only
sh bin/shared-content.sh setup
```

Preserve your `.env` and Docker volumes. Shared-content setup checks the main site and six branded sites. It creates missing sites by path and configures their initial profiles. It leaves existing site IDs and editorial settings in place. Running setup on a new database creates a demonstration network. Recovering historical content requires the corresponding database and uploads backup.

| Path | Site | Content |
|---|---|---|
| `/` | Main site | Network administration |
| `/site-a/` | ComingSoon | Film, television and people |
| `/site-b/` | SuperHeroHype | Film, television and comics |
| `/site-c/` | GameRevolution | Games across platforms |
| `/site-d/` | PlayStation LifeStyle | Sony games and consoles |
| `/site-e/` | DogTime | Dog breeds, news and health |
| `/site-f/` | Reality Tea | Reality shows, episodes and people |

Open the paths above on your configured local WordPress URL. Append `wp-admin/` for the dashboard. The optional `sh bin/shared-content.sh dogtime-demo` command adds sample DogTime content. Setup verifies the site itself without requiring the demo.

Run `python3 bin/verify-http.py shared` for the seven public pages, asset rewrites, administrator dashboards and Network Admin. Run `sh bin/shared-content.sh wp eval-file /msc-tests/installation.php` after the queue settles to check local database consistency, media and publication.

For a managed proxy, export `MSC_DEV_CA_BUNDLE` with the absolute path of a readable combined PEM trust bundle before setup. The Cloud runtime uses its system bundle when CODEX_PROXY_CERT is present. The overlay supplies the bundle to the build, PHP cURL and WP-CLI. WordPress HTTP requests to the official API and download hosts also use it. Keep TLS verification enabled. To verify live access, allow `api.wordpress.org` and `downloads.wordpress.org`, then run `sh bin/shared-content.sh wp eval-file /msc-tests/connectivity.php`. This command checks metadata and headers, uses the native plugin installer to download a temporary Akismet archive, checks its contents and removes the file. It does not install or activate a plugin.

After a rebuild, run `sh tests/shared-content/image.sh` from the repository root. It compares the running web and worker image IDs with the built image, checks both the bundled and persistent WordPress versions against the Dockerfile, and verifies Apache, the startup scripts and ACF. A named volume can keep an older WordPress installation after you rebuild the image. A stale container can also keep an older image after a volume upgrade. Check any local `WORDPRESS_APACHE_IMAGE` override before changing the pinned version.

Run `sh bin/shared-content.sh wp core verify-checksums` to compare the installed core with the official file list. The Docker image also supplies `wp-config-docker.php`. If WP-CLI flags this extra file, compare it with `/usr/src/wordpress/wp-config-docker.php` inside the web container. Check other differences separately. The Dockerfile pins the version for fresh installs. An existing named volume keeps its installed WordPress files. Back up the files and database before applying a maintenance update to an existing network.

Configure types at **Network Admin → Shared Content → Sites and Content Types** and private API credentials at **IGDB API**. Imports and edits default to global scope; local overrides remain explicit. New catalog entries follow the type's publication default, normally draft. ACF provides **Save and publish on this site** and a network-administrator **Save and publish globally** button. The full editor also has per-site publication controls.

```sh
sh bin/shared-content.sh queue  # process queued synchronization
sh bin/shared-content.sh demo   # add missing fictional examples, retaining edits
sh bin/shared-content.sh stop   # stop containers while preserving volumes
```

For previous features, see the [1.8 catch-up/recovery guide](update-1.8.md), [ACF guide](../multisite-shared-content/docs/acf.md), [field reference](../multisite-shared-content/docs/content-fields.md), and [verification](../VERIFICATION.md). Build installable plugin, theme and source ZIPs with `python3 tools/package-msc.py`.

## Test Yoast in a disposable environment

Cloud resolves external names at its managed proxy. WordPress normally looks up the package host locally before using the proxy. When that lookup fails, the local development plugin `msc-dev-packages.php` sends versioned WordPress core, theme and plugin ZIP requests to the fixed HTTPS download host through the configured proxy. This requires a local environment, the managed CA bundle and an HTTPS proxy. Redirects are disabled on that request. WordPress retains its normal checksum and signature handling. Other URLs and the container resolver are unchanged.

For the compatibility suite, run `MSC_DISPOSABLE_TESTS=1 python3 tests/shared-content/yoast-install.py` from the repository root on a disposable local copy. The script downloads Yoast 29.1 and its official checksum manifest over HTTPS, verifies each file, then installs the temporary ZIP and network-activates the plugin. The separate ZIP workflow in CI verifies every packaged file before installation.
