#!/usr/bin/env bash
# Creates or deletes a confirmed test account for browser checks (dev environment only).
# The password is written to var/test-user.txt (ignored by git), never to the output.
# Usage:
#   test-user.sh create <email> [--name=Name] [--admin] [--uploads]
#   test-user.sh delete <email>     (also deletes the games and the uploaded image of the account)
set -euo pipefail
cd "$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
ddev mutagen sync >/dev/null
ddev exec php bin/console app:dev:test-user "$@"
# The command writes var/test-user.txt in the container: bring it to the host.
ddev mutagen sync >/dev/null
