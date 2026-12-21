#!/bin/sh
# Container entrypoint: prepares the app, then serves it.
set -e

# A generated key is only valid for this container's lifetime. Set APP_KEY in the
# host's environment variables for sessions/cookies to survive restarts.
if [ -z "$APP_KEY" ]; then
    echo "WARNING: APP_KEY is not set - generating a temporary key (sessions reset on every restart)."
    export APP_KEY="$(php artisan key:generate --show)"
fi

php artisan migrate --force

# Make uploaded logos/banners reachable at /storage/...
php artisan storage:link --force || true

# Demo accounts are opt-in. Never enable this for a real production deployment.
if [ "$SEED_DEMO_DATA" = "true" ]; then
    php artisan db:seed --force
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT:-80}"
