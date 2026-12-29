#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
compose=(docker --context colima compose --project-name k4-parser -f compose.yaml -f compose.colima.yaml)
sync_name=k4-parser
code_volume=k4-parser_sail-code
image=k4-parser-sail:php84-migrated

app() {
    "${compose[@]}" exec -T laravel.test "$@"
}

sync_exists() {
    mutagen sync list "$sync_name" >/dev/null 2>&1
}

prepare_code_volume() {
    if ! command -v mutagen >/dev/null; then
        printf 'Mutagen is required: brew install mutagen-io/mutagen/mutagen\n' >&2
        exit 1
    fi

    local on_volume=(docker --context colima run --rm --pull never -v "$code_volume:/volume" --entrypoint)

    if docker --context colima volume inspect "$code_volume" >/dev/null 2>&1 \
        && "${on_volume[@]}" test "$image" -d /volume/code; then
        return
    fi

    # An old session would read the empty volume as deletions and delete the Mac's files.
    if sync_exists; then
        mutagen sync terminate "$sync_name"
    fi

    docker --context colima volume create "$code_volume" >/dev/null
    "${on_volume[@]}" install "$image" -d /volume/code
}

start_sync() {
    local has_code=true
    app test -f /var/www/html/artisan || has_code=false
    # Docker gives an empty volume to root when a container first mounts it.
    app chown sail /var/www/html

    if sync_exists; then
        mutagen sync resume "$sync_name"
    else
        DOCKER_CONTEXT=colima mutagen sync create --name "$sync_name" --configuration-file docker/mutagen.yml \
            "$PWD" 'docker://sail@k4-parser-laravel.test-1/var/www/html'
    fi

    mutagen sync flush "$sync_name"

    if ! app test -f /var/www/html/artisan; then
        printf 'The code did not reach the container. Check: mutagen sync list --long %s\n' "$sync_name" >&2
        exit 1
    fi

    # The web server gave up while there was no code to serve.
    if ! $has_code; then
        "${compose[@]}" restart laravel.test
    fi
}

case ${1:-} in
    start)
        prepare_code_volume
        "${compose[@]}" up -d --no-build --pull never
        start_sync
        ;;
    stop)
        if sync_exists; then
            mutagen sync flush "$sync_name" || printf 'The last changes could not be synced.\n' >&2
            mutagen sync pause "$sync_name"
        fi
        "${compose[@]}" stop
        ;;
    status)
        "${compose[@]}" ps --all
        mutagen sync list "$sync_name"
        ;;
    *)
        printf 'Usage: bash %s {start|stop|status}\n' "$0" >&2
        exit 2
        ;;
esac
