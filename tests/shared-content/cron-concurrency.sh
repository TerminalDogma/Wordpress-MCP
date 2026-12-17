#!/bin/sh
set -eu
if [ "${MSC_DISPOSABLE_TESTS:-}" != 1 ]; then
    echo 'Run this test only on the disposable multisite.'
    exit 1
fi
site_url=$1
coordination=$(mktemp -d "$PWD/dist/cron-test.XXXXXX")
trap 'rm -rf "$coordination"' EXIT
chmod a+rwx "$coordination"
run() {
    docker compose run --no-deps --rm -T -v "$coordination:/msc-cron-test" cli --url="$site_url" --user=1 eval-file /msc-tests/cron-concurrency.php "$1"
}
run seed
run wordpress > "$coordination/wordpress.log" 2>&1 &
wordpress_pid=$!
run shared > "$coordination/shared.log" 2>&1 &
shared_pid=$!
failed=0
wait "$wordpress_pid" || failed=1
wait "$shared_pid" || failed=1
cat "$coordination/wordpress.log" "$coordination/shared.log"
test "$failed" = 0
run inspect

run seed
run reject-save > "$coordination/rejected.log" 2>&1 &
rejected_pid=$!
run accept-edit > "$coordination/accepted.log" 2>&1 &
accepted_pid=$!
failed=0
wait "$rejected_pid" || failed=1
wait "$accepted_pid" || failed=1
cat "$coordination/rejected.log" "$coordination/accepted.log"
test "$failed" = 0
run inspect-recovery
