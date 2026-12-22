# Architecture

## Layout

```text
app/Actions/         One class per state-changing use case (workspaces, files, accounts)
app/Http/Requests/   Input validation and normalization
app/Http/Middleware/ Workspace resolution, installer gate, security headers
app/Livewire/        Interactive workspace screens (members, settings)
app/Policies/        Workspace and file permissions
app/Support/         Outbox, installer, backups, settings, CSV, activity log
database/migrations/ Ordered, forward-compatible schema changes
resources/views/     Blade pages and components
tests/Feature/       Policy, workflow, isolation and shared check tests
docs/                Install, hosting, upgrade, recovery and checks
```

## From request to commit

1. `ResolveWorkspace` loads `/w/{ws}` through the signed-in user's active membership. Anything else is a 404. Child records are loaded through the workspace (`$workspace->attachments()->whereKey(...)`), never by id alone.
2. A Form Request or Livewire `validate()` checks input. A policy is checked on every mutation. Only validated values reach the action.
3. The action writes related rows in one transaction and records activity. Email is recorded in the outbox in the same transaction and attempted after commit.
4. HTML writes answer with 303 and a status message. Disallowed actions are 403, inaccessible records 404.

Livewire components use the `BelongsToWorkspace` trait: the workspace id is `#[Locked]`, and the membership is re-resolved on every request, so removing a member takes effect on their next click.

## Identity and roles

| Role | Stored as | Can |
| --- | --- | --- |
| Member | `memberships.role = member` | Daily work, files. |
| Manager | `memberships.role = manager` | Workspace settings, activity log, exports. |
| Owner | `workspaces.owner_user_id` | Invitations, roles, removal, transfer, deletion. |
| Operator | `users.is_operator` | Installation settings only. No implicit workspace access. |

Registration never grants a membership. Invitations are accepted once, by POST, with the matching verified address.

## Tables

`users`, `workspaces`, `memberships`, `invitations`, `activity_logs`, `deliveries`, `attachments` and `settings`. Invitation tokens are stored as a SHA-256 digest for lookup and encrypted with the `APP_KEY` so the email can be rebuilt on retry. Deliveries store the recipient, kind and subject, never the message body.

## Email outbox

`Outbox::record()` writes a delivery with a unique `event_key`. `Outbox::attempt()` claims it with a lease, rebuilds the message from current state (a revoked invitation is cancelled, not sent), and records success or a short error code. Failures back off exponentially and stop after five tries. SMTP can accept a message just before a process dies, so the outbox can send twice in rare cases; each attempt carries a stable Message-ID.

## Installer

`Installation::state()` is `installed` when the flag file exists or the database holds an `installed_at` setting, so a lost flag file never reopens setup. The installer refuses to run without a 32+ byte secret in a private file, compares it in constant time, rate-limits attempts, runs read-only checks, refuses non-empty databases, writes `.env` atomically, journals each step for safe resumption and deletes the secret when done.

## Adding a product feature

1. Add a migration with `workspace_id` and indexes for common filters.
2. Add a model, an action per use case and a policy method on `WorkspacePolicy` or a new policy.
3. Put routes inside the `w/{ws}` group and load records through the workspace.
4. Add feature tests for the happy path, a role that is refused (403) and a cross-workspace replay (404).
5. Add new tables to the isolation test and check that `starter:backup` picks them up (it backs up every table that is not a framework table).

## ClientDesk

| Piece | Where |
| --- | --- |
| Tables | `companies`, `contacts`, `pipelines`, `stages`, `deals`, `activities`, `reminders`, `imports` (migration `2026_12_22_000100_create_clientdesk_tables`) |
| Abilities | `crm.use` (member), `crm.team`, `crm.import`, `crm.pipeline` (manager), `crm.export` (owner) in `ClientDeskServiceProvider`; record rules in `ContactPolicy`, `DealPolicy`, `ReminderPolicy`, `CompanyPolicy` |
| Use cases | `app/Actions/ClientDesk`: `SaveContact`, `ChangeLeadState`, `QualifyContact`, `SaveDeal`, `MoveDeal`, `LogActivity`, `Reminders`, `Imports`, `DeleteContact` |
| Support | `App\Support\ClientDesk`: `Money` (integer minor units), `Pipelines` (default pipeline), `CsvReader`, `Totals` |
| Screens | `app/Http/Controllers/ClientDesk`, views in `resources/views/clientdesk` |

**Ownership.** Records are loaded through the workspace, then checked by policy. A sales member who asks for a record that is not theirs gets the same 404 as for one that does not exist, on every screen and action, and the contact page lists only the timeline entries of deals the viewer may open.

**One email form.** `Contact::normalizeEmail()` (trim, lowercase) is used by the form, the import preview and the import apply. `(workspace_id, normalized_email)` is unique in the database, so a race between two writers ends in one contact and a friendly duplicate message.

**Conversion once.** Qualifying sets `deals.conversion_key = contact:{id}`, unique per workspace, inside a transaction that locks the contact row. A replay finds the deal and returns it; a simultaneous request waits for the lock or hits the unique key and returns the same deal (tested with two processes on MariaDB).

**One won, one lost.** `stages.outcome` holds `won` or `lost` for the two outcome stages and is null for open ones; `(pipeline_id, outcome)` is unique.

**Import.** The upload is stored under a random name in `workspaces/{id}/imports/` on the private disk and bound to the preview by its SHA-256. The confirmation carries a token made from the digest, the column mapping and the chosen owner, so it applies exactly the preview the manager saw. Apply locks the import row, rechecks the token, expiry, the manager's role, the owner's membership and the file's digest, then re-runs the duplicate check against the database and inserts each row in its own savepoint. Every row gets a recorded outcome. `clientdesk:prune-imports` (hourly) and every preview request expire old previews and delete their files.

**Time.** Follow-ups are entered in the owner's wall-clock time and stored in UTC; Today decides overdue and today per owner. Reports use whole days in the workspace time zone and the deal's `closed_at`.

