# Renders the JSON of `release:run --format=json` as a comment on the release pull request, for
# split-monorepo.yaml. $next is the closing line.
if .releases == [] then "No releases." else
  (if .dry_run | not then "Released:" elif (.problems // []) == [] then "Ready to release:" else "Would release:" end),
  "",
  (.releases[] | "- \(.repository) \(.version), at [\(.target[0:7])](https://github.com/\(.repository)/commit/\(.target))"
    + (if .url then ": \(.url)" else "" end))
end,
(if .skipped == [] then empty else "", "Skipped:", "", (.skipped[] | "- \(.repository): \(.reason)") end),
(if (.problems // []) == [] then empty else "", "Problems:", "", (.problems[] | "- \(.)") end),
"",
$next
