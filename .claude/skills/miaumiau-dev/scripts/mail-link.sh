#!/usr/bin/env bash
# Prints the subject, the recipient and the first link of the newest mail in Mailpit.
# Usage: mail-link.sh [recipient]   (with a recipient: the newest mail to that address)
set -euo pipefail
cd "$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
ddev mutagen sync >/dev/null
ddev exec php .claude/skills/miaumiau-dev/scripts/mail-link.php "$@"
