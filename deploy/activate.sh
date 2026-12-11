#!/usr/bin/env bash
# Activates an uploaded release on Uberspace 7. deploy.yml runs it on the server after the upload.
# Usage: activate.sh <release name>   (a folder in /var/www/virtual/<account>/miaumiau/releases)
set -euo pipefail

# Apache may enter /var/www/virtual/<account>, but not the home folder. The document root links here.
base="/var/www/virtual/$(id -un)/miaumiau"
release="$base/releases/$1"
shared="$base/shared"
keep=5

if [ ! -f "$shared/.env.local" ]; then
    echo "Missing $shared/.env.local, see docs/deployment.md" >&2
    exit 1
fi

cd "$release"
ln -sfn "$shared/.env.local" .env.local
mkdir -p "$shared/uploads/avatars"
ln -sfn "$shared/uploads" public/uploads
# The log files outlive the release (config/packages/monolog.yaml)
mkdir -p "$shared/log" var
ln -sfn "$shared/log" var/log

php bin/console cache:clear --no-interaction
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

# Switch in one step: a request sees the old or the new release, never a mix.
ln -sfn "$release" "$base/current.new"
mv -T "$base/current.new" "$base/current"
# PHP-FPM caches the resolved paths of the old release.
uberspace tools restart php

# Old releases, oldest first by name, except the newest ones
find "$base/releases" -mindepth 1 -maxdepth 1 -type d | sort | head -n -"$keep" | xargs -r rm -rf

echo "Release $1 is live."
