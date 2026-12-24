# Changelog

## 0.2.0 (unreleased)

- Customer portal, off until a manager turns it on. Access is given per contact after recording that the customer agreed to sign-in emails; customers sign in with one-time links (30 minutes, single use, token kept out of the address bar and safe from link scanners) and never get a password. They see their own deals, the updates shared with them and their messages, and can send messages, which reach the timeline and the owner by email through the outbox. Access ends when removed by the team, closed by the customer, when the contact's email changes or when the portal is turned off, and open sessions end on their next page load. Link requests never reveal whether an address has access and are rate limited.
- Email sync from one IMAP mailbox per workspace: emails between team members and contacts are copied to contact timelines (subject and a 2,000-character excerpt without quoted history, signatures or attachments); everything else is read past and stored nowhere. Read-only (EXAMINE, BODY.PEEK), bounded batches, a lease against overlapping runs, a resumable cursor that handles a renumbered folder, Message-ID de-duplication, a per-contact opt-out and a per-workspace retention period after which only the subject stays. Runs every five minutes with cron, or after the page is sent from Today or Contacts without it, or with Sync now. The password is encrypted with `APP_KEY`; private and local mail server addresses are refused unless the operator allows them. A small IMAP client and MIME reader in plain PHP, so no `imap` extension is needed.
- New Portal and email page for managers; portal and email cards on the contact page; timeline entries show who wrote them and which are visible in the portal.
- `clientdesk:sync-mail` (every five minutes) and `clientdesk:prune-portal-links` (hourly) on the schedule.
- Tests against a stand-in IMAP server, race tests on MariaDB for portal links and sync runs, and portal pages in the browser pass.
- Updated Laravel to 13.49.

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (a6f1bf8).
- Contacts and companies with owners; a sales member sees only assigned records. Emails are normalized before the per-workspace duplicate check; companies are never merged by name.
- CSV import with column mapping, a row-by-row preview, confirmation of the exact preview, duplicate checks in the file and the workspace at preview and apply, refusal of a changed file, a repeat-safe confirmation and removal of the uploaded file after import or expiry.
- One pipeline per workspace in one currency, with manager-defined open stages and exactly one won and one lost outcome. Qualifying a lead opens its deal once; losing needs a reason; reopening records the earlier outcome.
- Timeline notes, follow-ups in the owner's time zone and a Today screen that works without cron.
- Reports of open value, won value and losses for a period; owner-only, spreadsheet-safe CSV exports of contacts and deals.
- `clientdesk:demo` command with synthetic data, and `clientdesk:prune-imports` on the hourly schedule.
- Browser pass seed and screens for ClientDesk; release workflow that attaches the install ZIP and its checksum to each published release.
