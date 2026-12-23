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

## LinkBio

| Piece | Where |
| --- | --- |
| Tables | `profiles`, `links`, `profile_versions`, `daily_metrics`, `retired_handles` (`database/migrations/2026_12_22_000200_create_linkbio_tables.php`); `links.starts_at`/`ends_at`, `profile_domains`, `workspace_brandings` and `profiles.show_agency_credit` (the 2026_12_23 migrations) |
| Use cases | `app/Actions/LinkBio/`: create, update (details, appearance, avatar), edit links, publish, unpublish, delete, update branding; `Domains/`: add, verify, remove, recheck, moderate |
| Rules | `app/Support/LinkBio/`: `Handle`, `Destination` (URL safety), `Contrast`, `Snapshot`, `Metrics`, `Avatar`, `QrCode`, `Schedule` (timed links), `Hostname`, `Dns\*`, `BrandLogo`, `AgencyCredit` |
| Screens | `ProfileEditorController`, `ProfileShareController`, the `Profiles\Links` Livewire list, and `PublicProfileController` for `/p/{handle}` |
| Permissions | `ProfilePolicy`: members edit drafts and read analytics; managers publish, unpublish, delete and manage the custom domain. `WorkspacePolicy::manageBranding`: managers. Operators review domains (`Operator\DomainReviewController`). |

- **Draft and live are separate.** The `profiles` and `links` rows are the draft. Publishing serialises the visible links into an immutable `profile_versions` row and moves `published_version_id` in the same transaction, holding the profile row lock. Public routes read only that snapshot, so a draft edit, a query string or a preview can never change what a visitor sees or where a click goes.
- **Stable keys.** Each link has a random `stable_key`, unique per profile. Click URLs are `/p/{handle}/go/{key}`, so reordering keeps saved links working. All link edits run with the profile row locked and look keys up through that profile.
- **Counting.** `Metrics::record()` upserts one row per profile, UTC day, event type and link key, incrementing a counter. Nothing about the visitor is written. Failures are logged and ignored so the redirect still happens.
- **Avatars** live under `workspaces/{id}/avatars/` on the private disk, so `starter:backup` includes them. The file referenced by the live snapshot is kept until a newer version replaces it.
- **Timed links.** `starts_at` and `ends_at` are stored in UTC and copied into the snapshot as ISO 8601 strings. `Schedule::live()` filters the snapshot on every page view and `/go/{key}` returns 404 outside the window, so nothing needs to run on a timer and no republish is needed. Old snapshots without the keys are always live.
- **Custom domains.** `CustomDomainHost` is global middleware, so it runs before routing and the `web` group: a request whose host matches `profile_domains.verified_hostname` is answered by `PublicProfileController::forDomain()` with only the page, `/go/{key}`, `/avatar/…` and `/credit/…`, and never starts a session. The unique index on `verified_hostname` lets only one profile serve a host; several workspaces may wait on the same claim. Verification only asks DNS for a TXT record (`Dns\DnsResolver`, faked in tests).
- **Agency branding** is one `workspace_brandings` row. The logo is re-encoded with GD under `workspaces/{id}/branding/`. Whether a page shows the credit is part of its draft and snapshot; the agency's name, link and logo are read live when the page is shown.
