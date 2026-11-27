# Renders the JSON of `release:run --format=json` as a comment on the release pull request, for
# split-monorepo.yaml. $next is the closing line.
if .releases == [] then "No releases." else
  (if .dry_run then "Ready to release:" else "Released:" end),
  "",
  (.releases[] | "- \(.repository) \(.version), at [\(.target[0:7])](https://github.com/\(.repository)/commit/\(.target))"
    + (if .url then ": \(.url)" else "" end))
end,
(if .skipped == [] then empty else "", "Skipped:", "", (.skipped[] | "- \(.repository): \(.reason)") end),
"",
$next
