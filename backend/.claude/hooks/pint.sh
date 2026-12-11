#!/usr/bin/env bash
# PostToolUse (Edit|Write|MultiEdit): format the edited PHP file with Pint inside Docker.
set -u

file=$(jq -r '.tool_input.file_path // .tool_response.filePath // empty')
root="${CLAUDE_PROJECT_DIR:-$(pwd)}"

case "$file" in
    *.php) ;;
    *) exit 0 ;;
esac

case "$file" in
    "$root"/*) relative="${file#"$root"/}" ;;
    /*) exit 0 ;;
    *) relative="$file" ;;
esac

[ -f "$root/$relative" ] || exit 0

cd "$root" || exit 0
USER_ID=$(id -u) GROUP_ID=$(id -g) docker compose -f compose.yaml exec -T fullstack-php \
    vendor/bin/pint --format agent "$relative"
