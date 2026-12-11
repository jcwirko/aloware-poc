#!/usr/bin/env bash
# Backup for the chat history rule: once .chat-history/log.md exists, every
# turn must append an entry to it.
#   chat-history.sh prompt  (UserPromptSubmit) records the log's state.
#   chat-history.sh stop    (Stop) blocks once if the log did not change.
set -u

input=$(cat)
root="${CLAUDE_PROJECT_DIR:-$(pwd)}"
log="$root/.chat-history/log.md"
session=$(printf '%s' "$input" | jq -r '.session_id // "default"')
state="${TMPDIR:-/tmp}/claude-chat-history-$session"

fingerprint() {
    if [ -f "$log" ]; then
        wc -c < "$log" | tr -d ' '
    else
        echo missing
    fi
}

case "${1:-}" in
    prompt)
        fingerprint > "$state"
        ;;
    stop)
        [ -f "$log" ] || exit 0
        [ "$(printf '%s' "$input" | jq -r '.stop_hook_active // false')" = "true" ] && exit 0
        [ -f "$state" ] || exit 0
        if [ "$(cat "$state")" = "$(fingerprint)" ]; then
            jq -n '{decision: "block", reason: "Append this exchange to .chat-history/log.md before finishing: a --- line, then - timestamp, - user_prompt, - assistant_response_summary and - files_affected, following the existing entries. Never edit or delete previous entries."}'
        fi
        ;;
esac
exit 0
