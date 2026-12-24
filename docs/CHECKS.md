# Checks

Results of the ClientDesk product cases (A07-T01 to A07-T06) and the shared release cases (S-T01 to S-T10) for ClientDesk 0.1.0, and the checks for the 0.2.0 customer portal and email sync. The starter's own run is recorded in its repository.

## Run of 24 December 2026, ClientDesk 0.2.0 (customer portal and email sync)

Environment: Laravel 13.49.0, PHP 8.3.6, MariaDB 10.11.14 and SQLite. The automated suite (233 tests) passed on MariaDB 10.11, including the four race tests; on SQLite 228 pass and 5 are skipped by design (the browser install and the race tests need MySQL or MariaDB). The 0.1.0 migrations followed by the 0.2.0 migration, a rollback of it and a re-run were tried on MariaDB.

| Check | Result | Evidence |
| --- | --- | --- |
| Portal off by default, managers only | Pass | `PortalTest::test_the_portal_is_off_until_a_manager_turns_it_on`: `/portal/<ws>` is 404 until a manager turns it on; sales members get 403 on the settings. |
| Access needs recorded consent | Pass | `test_access_needs_the_customers_agreement_and_an_enabled_portal`: no access without the consent box or with the portal off; the timeline records the address the customer agreed to. |
| Only the contact's owner or a manager | Pass | `test_a_sales_member_manages_portal_access_only_for_their_own_contacts`: another member's contact answers 404 for access and shared updates. |
| One-time link, nothing internal shown | Pass | `test_a_customer_signs_in_with_a_one_time_link_and_sees_only_what_is_shared`: the token is moved out of the address bar (Referrer-Policy no-referrer), opening the link does not use it, the portal shows the deal and the shared update but no internal note, other contact or portal log. |
| Link used twice, expired, raced, other workspace | Pass | `test_a_link_works_once_and_not_after_it_expires`, `test_two_uses_of_the_same_link_open_one_session`, and `ConcurrencyTest::test_two_simultaneous_uses_of_a_portal_link_open_one_session` (two processes on MariaDB: one session). |
| No account discovery | Pass | `test_asking_for_a_link_reveals_nothing_about_the_address`: unknown addresses and contacts without access get the same message and no email; `test_repeated_requests_send_one_link_a_minute`. |
| Every way access ends | Pass | Removal by the team, the customer closing access, an email change (a case-only edit keeps it), turning the portal off and on, and 2 hours idle each end the open session on its next page load; links from before a removal stay dead after access is given again. |
| Customer messages | Pass | `test_a_customer_message_reaches_the_timeline_and_the_owner`; the owner is not emailed after leaving the workspace; a link email whose access was removed before sending goes out as nothing. |
| Email sync copies only team and contact mail | Pass | `MailSyncTest`: sent mail goes to each recipient contact, received mail to the sender contact only; newsletters, strangers and a stranger with a contact's address in the display name store nothing; opted-out contacts are left out; one workspace never copies into another. |
| Resumes, de-duplicates, bounded | Pass | Same Message-ID twice copied once; later runs resume from the cursor; 50-message batches; first run looks back 200 messages; a renumbered folder is read again without duplicates; messages over 2 MB keep only the subject. |
| No overlap, failures recorded | Pass | A held lease makes a second run return at once and an expired one does not block; `ConcurrencyTest::test_two_simultaneous_email_syncs_copy_once` (MariaDB); a failed sign-in is recorded, shown in words and releases the lease; a failing background sync never breaks the page. |
| Without cron | Pass | Opening Today runs a sync after the response, not again until stale; with cron running, visits never sync. |
| Retention | Pass | `test_copied_text_is_removed_after_the_retention_period`: after 30 days only "Email received: <subject>" remains. |
| Password and settings | Pass | Managers only; password stored encrypted (raw column differs), kept when left empty, never shown; disconnecting deletes it. |
| Private hosts | Pass | `test_mail_servers_on_private_addresses_are_refused_unless_allowed`: loopback, private, link-local and IPv6 loopback refused unless `CLIENTDESK_MAIL_SYNC_ALLOW_PRIVATE_HOSTS=true`. |
| Real IMAP protocol | Pass | `ImapClientTest` against `tests/Fixtures/fake-imap-server.php` on 127.0.0.1: sign-in with a non-ASCII password sent as a literal, EXAMINE, UID SEARCH, sizes, bodies and headers by literal; wrong password and folder give clear reasons; a full sync through the real client. `EmailMessageTest` covers encoded headers, address lists, nested multipart, quoted-printable, base64 HTML-only mail, quoted history, signatures and broken input. |
| S-T08 Browser pass | Pass | Local run with headless Chromium at 360 px (52 checks, 0 problems): portal sign-in page, the link's Continue page, portal home, Portal and email, the contact page, and three new error forms (invalid portal email, empty portal message, email sync without a server). |
| S-T09 Backup and restore | Pass | `ReleaseChecksTest::test_s_t09_crm_data_survives_backup_and_restore` now includes the five new tables and reads the encrypted mailbox password back after restore. |
| S-T10 Upgrade from 0.1.0 | Pass | 0.1.0 schema, then the 0.2.0 migration on MariaDB; rollback and re-apply clean. Both features stay off after the upgrade. |

Not tried for real: a real mail provider's IMAP server (Gmail, Fastmail, a host's own mail), SSL/TLS and STARTTLS against a real certificate (the stand-in server is plain TCP), a real inbox receiving the portal emails, a real shared host, a screen reader and a real phone.

## Run of 22 December 2026, ClientDesk 0.1.0 (pre-release)

Environment: Laravel 13.48.0, Livewire 4.4.13, PHP 8.3.6 (CLI, the PHP built-in web server and `php artisan serve`), Composer 2.8.12, Node 22.24. Databases: MariaDB 10.11.14 and SQLite. The automated suite (183 tests) passed on MariaDB; on SQLite 180 pass and 3 are skipped by design (the full browser install and the two race tests need MySQL or MariaDB). CI repeats the suite on PHP 8.3 with MySQL 8.4 and PHP 8.4 with MariaDB 10.11.

Manual runs on MariaDB:

- `php artisan clientdesk:demo`: preview "2 to add, 1 duplicate, 0 rejected", import "2 added, 1 skipped, 0 rejected", open value 900, then after closing the 500 deal as won, open 400 and won 500.
- Release ZIP (`scripts/build-release.sh 0.1.0`): `sha256sum -c` OK; `/install` 403 before the setup secret; unlock and install through the browser installer form; afterwards `/install` 404, the secret file removed, `.env` mode 600, `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` 404; sign in, run the demo, and Today, Contacts, Pipeline, Reports and Import load (200) with Reports showing USD 400.00 open, USD 500.00 won, USD 0.00 lost.

Not run in this environment: MySQL 8.4 and PHP 8.4 (CI jobs), a real shared-hosting account, a real SMTP server, a screen reader and a real phone.

## ClientDesk cases

| Case | Result | Evidence |
| --- | --- | --- |
| A07-T01 Import the same email with different casing | Pass | `ImportTest::test_a07_t01_email_casing_duplicates_are_flagged_and_one_is_inserted`: the second row is flagged "Same email as row 2 in this file" and one contact is inserted. A row matching an existing contact in other capitals is flagged too, and `ContactsTest::test_an_email_differing_only_in_case_is_a_duplicate` covers the form. |
| A07-T02 Replace the source file after preview | Pass | `ImportTest::test_a07_t02_a_replaced_file_is_refused_and_needs_a_new_preview`: confirmation fails with "The file changed after the preview", nothing is inserted, the preview is closed, the file is deleted and the page asks for a new upload. A deleted file is refused the same way. |
| A07-T03 Replay the same qualification command | Pass | `PipelineTest::test_a07_t03_replaying_qualification_creates_nothing_more`: one deal and one conversion entry after repeats. `ConcurrencyTest::test_two_simultaneous_qualifications_create_one_deal` (MariaDB): two processes qualify the same lead at the same moment; one creates, the other gets the same deal. |
| A07-T04 Submit a loss with no reason | Pass | `PipelineTest::test_a07_t04_losing_without_a_reason_keeps_the_deal_open`: an empty or blank reason is refused and the deal stays in its open stage with no close date. Browser pass: the error shows beside the reason field at 360 px. |
| A07-T05 Visit an unassigned contact as a sales member | Pass | `ContactsTest::test_a07_t05_unassigned_contact_and_its_notes_are_inaccessible`: the contact, its edit page, its deal, notes, follow-ups and every action on it return 404; its name and notes appear on none of the member's screens; nothing changes. |
| A07-T06 Close a 500-unit deal in a 900-unit open pipeline | Pass | `ReportsTest::test_a07_t06_closing_500_of_900_moves_it_from_open_to_won`: open value 400, won value 500, losses 0; the Reports page shows the same. Also in the demo command and the ZIP run. |

Ticket completion conditions: A07-01 each salesperson sees the right customers (`ContactsTest`), A07-02 skipped, rejected and inserted counts add up to the input (`ImportTest::test_counts_add_up_to_the_input_and_existing_contacts_are_not_overwritten`), A07-03 retrying qualification creates no extra deal (A07-T03), A07-04 Today and overdue respect the owner's time zone (`FollowUpTest::test_today_and_overdue_follow_each_owners_time_zone`, with owners at UTC+14 and UTC-11), A07-05 won sales stay separate from open value and losses (`ReportsTest`).

## Shared cases

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | Starter `InstallerTest`, unchanged in this app, passes. ZIP run above. |
| S-T02 Cross-workspace replay | Pass | `IsolationTest::test_records_of_another_workspace_are_not_found_and_unchanged`: every ClientDesk route replayed with another workspace's contact, deal, follow-up, stage, company and import ids returns 404; nothing changes on the target, no activity entry is added and the attacker's export holds none of the target's data. Starter `WorkspaceIsolationTest` passes. |
| S-T03 Member removed with an open screen | Pass | `ReleaseChecksTest::test_s_t03_a_removed_member_cannot_act_from_an_open_screen`: after removal, completing a follow-up and qualifying from an open screen return 404 and change nothing. Exports run synchronously. Starter `MembershipTest` passes. |
| S-T04 Hidden fields to raise privileges | Pass | `ReleaseChecksTest::test_s_t04_extra_fields_are_ignored`: `workspace_id`, `lead_state`, `normalized_email`, `owner_id` (for a sales member), `role`, `stage_id`, `conversion_key`, `closed_at` and `lost_reason` sent with forms are ignored. Imports apply only with a token tied to the previewed file, mapping and owner. Starter `PrivilegeEscalationTest` passes. |
| S-T05 Repeat a successful request | Pass | Qualifying again returns the same deal (A07-T03); confirming an import again returns the first result (`ImportTest::test_a_repeated_confirmation_returns_the_original_result`, and `ConcurrencyTest` with two processes on MariaDB); marking a follow-up done twice records it once (`FollowUpTest::test_marking_done_is_recorded_once`). ClientDesk has no public form. |
| S-T06 SMTP and cron disabled | Pass | ClientDesk sends no email. `FollowUpTest::test_the_today_screen_works_without_cron`: due follow-ups show with no scheduler heartbeat. Import previews expire on the next request without cron; the hourly prune only deletes files sooner. Starter `MailAndCronOutageTest` passes. |
| S-T07 Disallowed upload and private path | Pass | `ReleaseChecksTest::test_s_t07_only_csv_is_accepted_and_the_upload_is_private`: a `.php` upload and a binary file named `.csv` are refused; an accepted file is stored under a random name on the private disk, not under `public/`, and `/storage/...` returns 404. `ImportTest` refuses files over 2 MB or 500 rows, non-UTF-8 files, files without a header and duplicate column names. Exports neutralize spreadsheet formulas. Starter `PrivateFilesTest` passes. |
| S-T08 Long labels, keyboard and 360 px | Pass | `ScreensTest`: every ClientDesk screen renders for a manager and a sales member with long names and escapes typed HTML. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`, seeded by `tests/Browser/seed.php`): headless Chromium at 360 x 800 with an 82-character workspace name, a 66-character owner and contact name, a long email, company, deal title and follow-up signs in by keyboard, walks 3 guest pages and 33 signed-in pages with Tab only (opening the mobile menu with Enter), and sends 8 forms with bad input, including a new contact without an email, a deal lost without a reason and a follow-up without a title. Every control was reached, every focused control showed a visible change and stayed inside the 360 px view, every error was visible, tied to its field and inside the view, and no page scrolled sideways. Fixed on the way: the new-deal address without a contact returned 404; it now leads to Contacts. Screenshots at 360 px and 1280 px: [docs/screenshots](screenshots/README.md). Not covered: a screen reader and a real phone. |
| S-T09 Restore a snapshot to a separate account | Pass | `ReleaseChecksTest::test_s_t09_crm_data_survives_backup_and_restore` (SQLite and MariaDB): companies, contacts, pipelines, stages, deals, activities, reminders and imports are in the backup and every row count matches after restore. Starter `BackupRestoreTest` passes. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first ClientDesk release. The ClientDesk migration rolls back and re-applies cleanly on MariaDB. |

## Problems found and fixed during these checks

- An `E-mail` column header was not recognized because hyphens were turned into spaces before matching. The import now recognizes `E-mail` and `E-mail address`.
- On MySQL 8.4 (CI), confirming an import failed with "The preview changed": MySQL returns JSON object keys in its own order, which changed the confirmation token. The token now sorts the column mapping first, with a test for it.
- The browser pass followed the new-deal address without its contact and got a 404. That address now leads to Contacts with a hint.

The starter's own fixes are listed in the [starter's checks](https://github.com/sreeni90/laravel-saas-starter/blob/main/docs/CHECKS.md).
