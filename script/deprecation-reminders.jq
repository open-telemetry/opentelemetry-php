# Input: open deprecation issues, from `gh issue list --json number,createdAt,body,comments`.
# Output: one {number, body} per comment to post, for each deadline in contrib's MAINTENANCE.md
# that has passed. Each body starts with a marker, so a reminder is posted once. The removal date
# is part of its marker, so editing the date gets a fresh reminder on the new date.

def policy: "https://github.com/open-telemetry/opentelemetry-php-contrib/blob/main/MAINTENANCE.md";

def marker($key): "<!-- deprecation-reminder:\($key) -->";

# The issue form puts each field under a heading, with the value on the next non-blank line.
def removal_date:
  .body // "" | gsub("\r"; "")
  | [match("### Earliest removal date\n+([^\n]*)").captures[0].string] | first // ""
  | gsub("^\\s+|\\s+$"; "");

# strptime throws on 2027-13-01, but accepts 2027-02-30 and mktime rolls it over, so check the
# date survives the round trip too.
def epoch:
  if test("^[0-9]{4}-[0-9]{2}-[0-9]{2}$") then
    (try (strptime("%Y-%m-%d") | mktime) catch null) as $t
    | if $t != null and ($t | strftime("%Y-%m-%d")) == . then $t else null end
  else null end;

($today | if . == "" then now else epoch end) as $now
| .[]
| . as $issue
| [.comments[]?.body] as $said
| removal_date as $date
| ($date | epoch) as $removal
| (
    if ($issue.createdAt | fromdateiso8601) + 14 * 86400 <= $now then
      {key: "comment-period", text: "The 14 days for comment are over, so the maintainers can decide. To go ahead, mark the package deprecated, as [MAINTENANCE.md](\(policy)#mark-the-package-deprecated) describes, and leave this issue open until the package is removed. Otherwise, close this issue."}
    else empty end,
    if $removal == null then
      {key: "unreadable-date:\($date | @uri)", text: "The earliest removal date can't be read. Edit the issue so the date under \"Earliest removal date\" is in YYYY-MM-DD form."}
    elif $removal <= $now then
      {key: "removal-due:\($date)", text: "The earliest removal date, \($date), has passed. If the deprecation was released at least three months ago, remove the package, as [MAINTENANCE.md](\(policy)#remove-the-package) describes. If it was released later, edit the date in this issue, and this reminder comes again then."}
    else empty end
  )
| marker(.key) as $marker
| select(any($said[]; contains($marker)) | not)
| {number: $issue.number, body: "\($marker)\n\(.text)"}
