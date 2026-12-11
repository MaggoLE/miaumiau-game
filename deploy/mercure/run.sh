#!/usr/bin/env bash
# Starts the Mercure hub on Uberspace 7, with the port, the key and the addresses of the app.
# supervisord runs it (~/etc/services.d/mercure.ini), see docs/deployment.md.
set -euo pipefail

env_file="/var/www/virtual/$(id -un)/miaumiau/shared/.env.local"

# The last value of a variable in .env.local, without surrounding quotes
value() {
    sed -n "s/^$1=//p" "$env_file" | tail -n 1 | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'$/\1/"
}

MERCURE_PORT=$(value MERCURE_URL | sed -n 's|^https\{0,1\}://[^:/]*:\([0-9][0-9]*\)/.*|\1|p')
MERCURE_JWT_SECRET=$(value MERCURE_JWT_SECRET)
MERCURE_ISSUER=$(value MERCURE_JWT_ISSUER)
MERCURE_AUDIENCE=$(value MERCURE_JWT_AUDIENCE)
export MERCURE_PORT MERCURE_JWT_SECRET MERCURE_ISSUER MERCURE_AUDIENCE

for name in MERCURE_PORT MERCURE_JWT_SECRET MERCURE_ISSUER MERCURE_AUDIENCE; do
    if [ -z "${!name}" ]; then
        echo "Missing $name: check MERCURE_URL (with a port), MERCURE_JWT_SECRET, MERCURE_JWT_ISSUER and MERCURE_JWT_AUDIENCE in $env_file" >&2
        exit 1
    fi
done

exec "$HOME/mercure/mercure" run --config "$(dirname "$0")/Caddyfile" --adapter caddyfile
