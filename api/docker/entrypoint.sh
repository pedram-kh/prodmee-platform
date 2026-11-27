#!/bin/sh
# Prodmee API container entrypoint (P0-03, ruling P1 = A).
#
#   web              HTTP server (FrankenPHP) on :8080 (default)
#   worker           queue worker (Horizon replaces it in phase 1)
#   migrate          run database migrations, then exit (always an explicit step, never on boot)
#   artisan <cmd>    any artisan command, for diagnostics
#
# Refuses to start (exit 64) when a required setting is missing, or when APP_DEBUG is on in
# production or staging (Staging S-01). Prints the names of missing settings, never their values.
set -eu

REQUIRED="APP_KEY WEB_URL DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD REDIS_HOST AWS_BUCKET AWS_DEFAULT_REGION"

refuse() {
    echo "prodmee-entrypoint: refusing to start: $1" >&2
    exit 64
}

check_settings() {
    missing=""
    for name in $REQUIRED; do
        eval "value=\${$name:-}"
        if [ -z "$value" ]; then
            missing="$missing $name"
        fi
    done
    if [ -n "$missing" ]; then
        refuse "required settings missing:$missing"
    fi

    debug=$(printf '%s' "${APP_DEBUG:-false}" | tr '[:upper:]' '[:lower:]')
    case "${APP_ENV:-}" in
        production | staging)
            case "$debug" in
                true | 1 | yes | on | "(true)")
                    refuse "APP_DEBUG must be false when APP_ENV=${APP_ENV}"
                    ;;
            esac
            ;;
    esac
}

role="${1:-web}"
if [ "$#" -gt 0 ]; then
    shift
fi

case "$role" in
    web)
        check_settings
        php artisan optimize --no-interaction
        exec frankenphp run --config /etc/frankenphp/Caddyfile
        ;;
    worker)
        # Horizon (P1-05, D8): supervisors critical, default and images (config/horizon.php).
        check_settings
        php artisan optimize --no-interaction
        exec php artisan horizon --no-interaction
        ;;
    scheduler)
        # The scheduler (P1-05, D9): runs routes/console.php every minute; each task on one
        # server only, so a second scheduler container never runs a task twice (C5).
        check_settings
        php artisan optimize --no-interaction
        exec php artisan schedule:work --no-interaction
        ;;
    migrate)
        check_settings
        exec php artisan migrate --force --no-interaction
        ;;
    artisan)
        exec php artisan "$@"
        ;;
    *)
        echo "usage: prodmee-entrypoint web | worker | scheduler | migrate | artisan <command>" >&2
        exit 64
        ;;
esac
