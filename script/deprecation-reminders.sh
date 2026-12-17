#!/usr/bin/env bash
#
# Comments on open contrib deprecation issues once their deadlines pass. See
# deprecation-reminders.jq for the rules.
#
# To try it without the tracker: ISSUES=<file of gh issue list JSON> TODAY=YYYY-MM-DD DRY_RUN=1
set -euo pipefail

dir=$(dirname "$0")

if [ -n "${ISSUES:-}" ]; then
  issues=$(cat "$ISSUES")
else
  issues=$(gh issue list --label deprecation --state open --limit 100 --json number,createdAt,body,comments)
fi

jq -c --arg today "${TODAY:-}" -f "$dir/deprecation-reminders.jq" <<<"$issues" |
  while read -r reminder; do
    number=$(jq -r .number <<<"$reminder")
    body=$(jq -r .body <<<"$reminder")
    if [ -n "${DRY_RUN:-}" ]; then
      printf '#%s %s\n\n' "$number" "$body"
    else
      gh issue comment "$number" --body "$body"
    fi
  done
