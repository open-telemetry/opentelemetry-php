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

reminders=$(jq -c --arg today "${TODAY:-}" -f "$dir/deprecation-reminders.jq" <<<"$issues")

# One issue that can't take a comment, such as a locked one, mustn't hold up the others
failed=0
while read -r reminder; do
  [ -n "$reminder" ] || continue
  number=$(jq -r .number <<<"$reminder")
  body=$(jq -r .body <<<"$reminder")
  if [ -n "${DRY_RUN:-}" ]; then
    printf '#%s %s\n\n' "$number" "$body"
  elif ! gh issue comment "$number" --body "$body"; then
    echo "::error::Could not comment on #$number"
    failed=1
  fi
done <<<"$reminders"
exit "$failed"
