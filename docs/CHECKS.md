# Checks

Results of the LinkBio acceptance cases (A01-T01 to A01-T06), the checks for the 0.2.0 features and the shared release cases (S-T01 to S-T10). The starter's own results are kept below for reference.

## LinkBio run of 23 December 2026, 0.2.0 features (pre-release)

Scope: timed links, custom domains and agency branding, on top of 0.1.0. Environment: Laravel 13.49.0, Livewire 4.4.13, PHP 8.3.6, Node 22.24, MariaDB 10.11 and SQLite, headless Chromium for the browser pass. The automated suite (225 tests: 67 new) passed on SQLite and on MariaDB; the full browser install and the second-database restore were skipped as designed (they need extra empty databases).

| Feature | Result | Evidence |
| --- | --- | --- |
| Timed links | Pass | `TimedLinksTest` and `ScheduleTest`: times entered in the workspace time zone (Asia/Kolkata in the test) are stored in UTC and shown back the same way; a published link is hidden and its click link 404s before the start and from the end, and shows in between, without publishing again; only clicks inside the window are counted; a schedule change in the draft does not reach visitors until publishing; end before start, 31 February, 24:00, a time inside the clock-change gap and free text are refused and nothing changes; the ordered `PUT` reads, writes and keeps schedules. |
| Custom domains | Pass | `CustomDomainTest` and `HostnameTest` (fake DNS resolver): managers only; bad hosts (paths, ports, IPs, single labels, the site's own host) refused; the exact TXT value is required and a failed lookup is reported as such; a verified host serves only the page, `/go/{key}`, the avatar and the credit logo, sets no session cookie, follows publishing and unpublishing, and 404s every other path including `/login` and `/p/{handle}`; an unverified claim serves nothing; the first workspace to verify a host wins; the daily recheck stops a domain after three missing records and ignores failed lookups; operators suspend (410) and restore; removal needs the host typed; deleting the profile removes the domain. |
| Agency branding | Pass | `AgencyBrandingTest`: managers only; name, website (same URL rules as links) and accent colour (white text contrast at least 4.5:1) validated; logos re-encoded and scaled to fit 320 × 96, non-images and SVG refused, old files deleted; members see the brand in the header; the "Page by" credit follows the published snapshot's choice, while the name, link and logo are read live; the credit logo is served only for a published page that shows the credit; works on a custom domain. |
| S-T02 for the new routes | Pass | `SharedChecksTest`: the Domain routes and branding routes replayed from another workspace return 404 and write nothing. |
| S-T08 for the new screens | Pass | Browser pass run locally in headless Chromium at 360 px with the long demo names: 38 checks, 0 problems, including the branding page, the Domain tab (verified, waiting for DNS, and a host with a path as an error form) and the operator's domain review. Screenshots in [docs/screenshots](screenshots/README.md). |
| S-T10 Upgrade from 0.1.0 | Pass | A 0.1.0 install (d945d81) on MariaDB with the demo data was migrated with this code: the three new migrations ran, the old published snapshot (written without schedule keys) still renders and its click link still redirects, and existing profiles default to showing the agency credit. |

Not run here: a live DNS lookup, a real custom domain with a TLS certificate behind a web server, MySQL 8.4 and PHP 8.4 (the CI jobs cover those), and a screen reader or real phone.

## LinkBio run of 22 December 2026, 0.1.0 (pre-release)

Environment: Laravel 13.48.0, Livewire 4.4.13, bacon/bacon-qr-code 3.1.1, PHP 8.3.6 (CLI and the PHP built-in web server), Composer 2.8.12, Node 22.24, MariaDB 10.11.14 and SQLite, zbar 0.23.93 for decoding QR codes. The automated suite (156 tests: the starter's 104 plus 52 for LinkBio) passed on MariaDB; on SQLite 155 passed and the MySQL-family full install was skipped as designed.

Not run in this environment: MySQL 8.4 and PHP 8.4 (covered by the CI jobs once the code is on `main`), a real shared-hosting account, a real SMTP server, and scanning a printed code with a phone camera.

### LinkBio cases

| Case | Result | Evidence |
| --- | --- | --- |
| A01-T01 Reserve Mira after mira exists | Pass | `ProfileCreationTest`: "Mira" is normalised to "mira" and refused with "Try mira-2"; the first profile's row is unchanged; the unique index refuses a duplicate even when the check is skipped. Handles of deleted profiles are retired. |
| A01-T02 Change a URL without publishing | Pass | `PublishingTest`: the click route still redirects to the old destination until a manager publishes; `?to=` and `?destination=` overrides are ignored. |
| A01-T03 Script URL and a foreign link key | Pass | `LinkEditingTest`: `javascript:` is refused in the editor, in an edit and in the ordered `PUT`; a key from another profile rejects the whole `PUT` (422); existing links on both profiles are unchanged. `Destination` refuses 19 unsafe forms (other schemes, credentials, control and bidi characters, backslashes, protocol-relative). |
| A01-T04 Move the last entry up by keyboard | Pass | `LinkEditingTest`: the Up buttons are real buttons with labels; two presses move "Booking" to the top, a fresh component (refresh) shows the saved order, and the published page shows it after publishing. Drag and drop (`wire:sort`) saves the same way. |
| A01-T05 Unpublish and revisit a saved click link | Pass | `PublishingTest`: after unpublishing, `/p/mira` and the saved `/p/mira/go/{key}` return 404; republishing brings both back with a new version. |
| A01-T06 Open a preview and click a preview link | Pass | `MetricsTest`: preview links go straight to the destination, not through the counting route; counters stay at zero. Prefetches and HEAD requests are not counted either. |

Ticket completion conditions: handle uniqueness and ownership (A01-01), avatar, theme, order, preview and visibility persist (A01-02, `AppearanceAndAvatarTest`), draft edits stay private with phone and desktop user agents (A01-03), daily counters increment with no IP address, user agent or referrer stored in any table (A01-04, `MetricsTest`), and the exported QR decodes to the stable public URL (A01-05, `ShareTest`, decoded with zbar).

**Demo script, over HTTP against `php artisan serve` on MariaDB:** sign in, create `/p/mira`, save two links, publish, download the PNG QR, decode it (`http://127.0.0.1:8010/p/mira`), open the page (Portfolio, Booking), follow the first link (302 to its destination), read analytics (2 views, 1 click), move Booking first: the public page still shows the old order; publish again: the QR file is byte-identical and the same address now shows Booking, Portfolio; the saved click link still redirects.

**Release ZIP:** `scripts/build-release.sh 0.1.0` built `linkbio-0.1.0-install.zip` (no dev dependencies, no `.env`, no history). Installed into an empty MariaDB database with `starter:install` and served with the PHP web server: `/up` and `/login` 200; `/install`, `/p/nobody`, `/.env`, `/composer.json` and `/storage/logs/laravel.log` 404.

### Shared cases on LinkBio

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer | Pass | Starter `InstallerTest` unchanged and passing; ZIP install: `/install` 404 after setup. |
| S-T02 Cross-workspace replay | Pass | `SharedChecksTest`: every profile route (editor, preview, share, analytics, avatar, QR, details, appearance, links, publish, unpublish, delete) replayed from another workspace returns 404 under both workspace slugs; the target's profile, links, versions and activity log are unchanged. Livewire editor cannot be mounted for another workspace's profile. |
| S-T03 Member removed with an open screen | Pass | `LinkEditingTest` and `SharedChecksTest`: the next Livewire action on the open link editor returns 404 and saves nothing; a removed manager cannot open the editor or publish. |
| S-T04 Hidden fields | Pass | `ProfileCreationTest` and `SharedChecksTest`: `workspace_id`, `status` and `published_version_id` on create, and `profile_id`, `stable_key`, `position` and `id` on links are ignored; raw CSS and extra colour names are not read. |
| S-T05 Repeat a public request | Pass, by design | Public requests are reads. Each repeated view or click is counted as another event, and the analytics screen says so ("events, not people"). Counters use one row per day and key (unique index plus upsert). Repeating a create returns the "handle taken" error. |
| S-T06 SMTP and cron disabled | Pass | Starter `MailAndCronOutageTest` unchanged and passing. LinkBio sends no email and needs no cron: publishing, redirects and counting happen in the request. |
| S-T07 Disallowed upload and private path | Pass | `AppearanceAndAvatarTest`: a PHP file named .png, an SVG with a script, a GIF with a script and a too-small image are refused and nothing is written. Avatars are re-encoded with GD, stored on the private disk and served only through the draft (members) or the live snapshot (public). Starter `PrivateFilesTest` passing. |
| S-T08 Long labels, keyboard, 360 px | Pass | `SharedChecksTest`: every LinkBio control has a label, buttons have text, long names and URLs wrap, link buttons are at least 48 px tall, the public page sets the viewport. Reordering works with buttons as well as dragging. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): headless Chrome at 360 x 800 with an 82-character workspace name, a 66-character owner name and long demo content signs in by keyboard, walks 4 guest pages and 17 signed-in pages with Tab only (opening the mobile menu with Enter), and sends 6 forms with bad input. Every control was reached, every focused control showed a visible change and stayed inside the 360 px view, every error was visible, tied to its field and inside the view, and no page scrolled sideways. Fixed on the way: fields with help text lost the help when they showed an error, password errors showed in both forms on the profile page and the Share page scrolled sideways on a phone. Screenshots at 360 px and 1280 px: [docs/screenshots](screenshots/README.md). Not covered: a screen reader and a real phone. |
| S-T09 Restore a snapshot | Pass | `BackupRestoreTest`: a published profile with links, a version, a counter and an avatar restores into a separate database and file root; every table count matches and the avatar bytes match. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is LinkBio's first release. |

### Problems found and fixed during these checks

- Reordering and deleting links used Eloquent's `except()`, which matches primary keys, not the links' stable keys, so positions drifted. The edit now uses a plain collection keyed by stable key.
- Bidirectional control characters (for example U+202E) were accepted in link addresses. They are now refused.
- QR codes and canonical links used the request's Host header. They now use `APP_URL`.

# Starter shared checks (for reference)


Results of the shared release cases (S-T01 to S-T10) for the starter. Each generated application repeats these with its own product cases before release.

## Run of 22 December 2026, starter 0.1.0 (pre-release)

Environment: Laravel 13.48.0, Livewire 4.4.13, PHP 8.3.6 (CLI and the PHP built-in web server), Composer 2.8.12, Node 22.24. Databases: MariaDB 10.11.14, MySQL 8.0.46 and SQLite. The automated suite (104 tests) passed on all three, including the full browser install and the restore into a second database.

Not run in this environment, and covered by CI or still open: MySQL 8.4 (CI job), PHP 8.4 (CI job), a real shared-hosting account, a real SMTP server, and a real browser at 360 px.

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | `InstallerTest`: locked page reveals no paths; short secrets ignored; wrong secrets rate-limited after 5 tries; failed database check writes nothing; after setup `/install`, unlock and submit all return 404 even with a new secret. Release ZIP run: `/install` 403 before the secret, 404 after setup, secret file removed, `.env` mode 600. |
| S-T02 Cross-workspace replay | Pass | `WorkspaceIsolationTest`: overlapping slugs; replayed show, settings, activity, export, download, delete, retry and transfer requests return 404; no record, email, activity or delivery change on the target. Operators get 404 on workspaces they do not belong to. |
| S-T03 Member removed with an open Livewire screen | Pass | `MembershipTest`: the next Livewire request fails while rehydrating and the change is not saved; the full page and the CSV export return 404. Exports run synchronously, so no queued export can outlive the revocation. A demoted manager is refused (403) on the next action. |
| S-T04 Hidden fields to raise privileges | Pass | `PrivilegeEscalationTest` and `RegistrationTest`: `is_operator`, `email_verified_at`, `current_workspace_id`, `owner_user_id` and `slug` are ignored; the owner role cannot be granted by invitation or role change; the locked Livewire workspace id cannot be changed. |
| S-T05 Repeat a successful public request | Pass for the starter's flows | Accepting an invitation twice creates one membership and one activity entry; each email has a unique outbox key and a sent email is not retried. The starter has no public business form; products that add one (forms, bookings, payments) must add an idempotency key and their own test. |
| S-T06 SMTP and cron disabled | Pass | `MailAndCronOutageTest`: invitations are saved when SMTP fails; the members page shows "Email not sent yet" with a Retry button; the dashboard counts waiting emails and says scheduled tasks are not running; expiry is enforced on every request without cron; retries stop after the configured limit. |
| S-T07 Disallowed upload and private path | Pass | `PrivateFilesTest`: PHP, HTML, SVG, a PHP file renamed to .png, a .txt with a script tag and an oversized PDF are rejected; nothing is written to disk. `/storage/...` paths return 404; guests are sent to sign in and non-members get 404; quarantined files are not served. Release ZIP run: `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` return 404. |
| S-T08 Long labels, keyboard and 360 px | Partly verified | `InterfaceTest`: every page has a skip link, a main landmark and a viewport; every control has a label; errors use `role="alert"`, `aria-invalid` and `aria-describedby`; the mobile menu is a native disclosure that works by keyboard without scripts; long names wrap. Covered since by the browser pass in the S-T08 row above. |
| S-T09 Restore a snapshot to a separate account | Pass | `BackupRestoreTest` on SQLite, MariaDB and MySQL: sign-in hash, encrypted invitation token, file bytes and every table's row count match. Release ZIP drill: backup with a password, restore into a fresh extraction and an empty MariaDB database, `/install` stays closed, owner signs in and opens the private file. Total drill time 4.4 s, restore step 0.2 s. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first release, so there is no earlier version to upgrade from. Migrations were rolled back and re-applied on MariaDB without errors. The procedure is in `docs/UPGRADE.md`. |

## Problems found and fixed during these checks

- The installer's empty-database check could see tables from other databases on the same MySQL or MariaDB server. It now lists only the target database.
- The release ZIP returned errors before setup because the framework defaults expected a database session store. Defaults are now file sessions and cache, the sync queue and MySQL.
- Source installs could leave version history inside `vendor/` in the ZIP; the release script now removes it.
- A test email sent with the log mailer counted as working email. It no longer does.

## Generated application

`scripts/new-app.sh ../linkbio "LinkBio"` produced a separate repository that installed its dependencies, built assets, migrated on MariaDB, installed an owner with `starter:install`, passed its copy of the test suite and served the sign-in page and the owner's dashboard.
