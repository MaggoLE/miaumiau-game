#!/usr/bin/env bash
# Runs all checks of the project in one go: sync, migrations of both databases, tests, linters, schema.
# Shows only a short line per check, and the output of a failed check. Exit code 1 if a check failed.
# Usage: check.sh [phpunit filter]
set -uo pipefail
cd "$(git -C "$(dirname "$0")" rev-parse --show-toplevel)" || exit 1

failed=0
run() {
    local label=$1
    shift
    local output
    if output=$("$@" 2>&1); then
        printf 'OK    %s %s\n' "$label" "$(printf '%s' "$output" | sed 's/\x1b\[[0-9;]*m//g' | grep -E '^OK \(' | tail -n 1)"
    else
        printf 'FAIL  %s\n%s\n' "$label" "$output" | tail -n 40
        failed=1
    fi
}

run "mutagen sync" ddev mutagen sync
run "migrations (dev)" ddev exec php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
run "migrations (test)" ddev exec php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --env=test
run "schema" ddev exec php bin/console doctrine:schema:validate
run "lint:container" ddev exec php bin/console lint:container
run "lint:twig" ddev exec php bin/console lint:twig templates/
run "lint:yaml" ddev exec php bin/console lint:yaml config/
if [ $# -gt 0 ]; then
    run "phpunit --filter $1" ddev exec php bin/phpunit --filter "$1"
else
    run "phpunit" ddev exec php bin/phpunit
fi
exit "$failed"
