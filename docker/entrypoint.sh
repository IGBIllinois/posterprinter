#!/bin/sh
#
# Container entrypoint: render the env-driven settings on first boot and make
# sure the runtime dirs are writable, then hand off to Apache.
#
set -e

APP_DIR="${APP_DIR:-/var/www/posterprinter}"
cd "$APP_DIR"

# Use the environment-driven settings unless an operator mounted their own
# conf/settings.inc.php (a bind mount wins and is left untouched).
if [ ! -f conf/settings.inc.php ]; then
    echo "entrypoint: writing conf/settings.inc.php from environment"
    cp conf/settings.docker.inc.php conf/settings.inc.php
fi

# Uploads and the log live outside the web root; named volumes / bind mounts
# can start empty or root-owned, so ensure they exist and Apache can write.
mkdir -p posters log
chown -R www-data:www-data posters log 2>/dev/null || true

exec "$@"
