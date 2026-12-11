#!/bin/sh
set -eu

host="${PHP_FPM_HEALTHCHECK_HOST:-127.0.0.1}"
port="${PHP_FPM_HEALTHCHECK_PORT:-9000}"

response="$(
    SCRIPT_NAME=/status \
    SCRIPT_FILENAME=/status \
    REQUEST_METHOD=GET \
    cgi-fcgi -bind -connect "${host}:${port}"
)"

printf '%s\n' "${response}" | grep -q '^pool:'
