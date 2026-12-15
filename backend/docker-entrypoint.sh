#!/bin/sh

set -eu

cd /app

command_name="${1:-}"

# A fresh clone has no vendor/ directory because it is git-ignored. Install the
# locked dependency set on first start so `docker compose up` is self-contained.
if [ "${SYNC_INSTALL_DEPENDENCIES:-1}" = "1" ] && [ ! -f vendor/autoload.php ]; then
    echo "vendor/ is missing; running composer install..." >&2
    composer install --no-interaction --prefer-dist
fi

# Schema creation is idempotent, so ensuring it on every start is safe. Skip it
# for Composer commands so dependency operations do not require a database.
if [ "$command_name" != "composer" ] && [ "${SYNC_CREATE_SCHEMA:-1}" = "1" ]; then
    echo "Ensuring database schema exists..." >&2
    php bin/sync create-schema
fi

exec "$@"
