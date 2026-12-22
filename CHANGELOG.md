# Changelog

## Unreleased

- Generated from the shared starter 0.1.0 (a6f1bf8).
- Contacts and companies with owners; a sales member sees only assigned records. Emails are normalized before the per-workspace duplicate check; companies are never merged by name.
- CSV import with column mapping, a row-by-row preview, confirmation of the exact preview, duplicate checks in the file and the workspace at preview and apply, refusal of a changed file, a repeat-safe confirmation and removal of the uploaded file after import or expiry.
- One pipeline per workspace in one currency, with manager-defined open stages and exactly one won and one lost outcome. Qualifying a lead opens its deal once; losing needs a reason; reopening records the earlier outcome.
- Timeline notes, follow-ups in the owner's time zone and a Today screen that works without cron.
- Reports of open value, won value and losses for a period; owner-only, spreadsheet-safe CSV exports of contacts and deals.
- `clientdesk:demo` command with synthetic data, and `clientdesk:prune-imports` on the hourly schedule.
- Browser pass seed and screens for ClientDesk; release workflow that attaches the install ZIP and its checksum to each published release.
