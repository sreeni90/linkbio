# LinkBio

Self-hosted creator pages. Publish one mobile page for every channel, change the order of your links without changing the shared address, and see which links get clicks, without tracking visitors.

Status: **0.1.0, released 2026-12-22** ([release page](https://github.com/sreeni90/linkbio/releases/tag/v0.1.0)). Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `.starter-origin`). The support matrix is provisional until the release checks pass on real hosts.

> **Example.** A photographer reserves `/p/mira`, adds a portfolio and a booking link, then prints a QR code. She moves the booking link to the top for wedding season and publishes again. The printed code still works and shows the new order.

## Features

- **Profiles:** reserve a 3–30 character lowercase handle, add a display name, a 160-character bio and an avatar cropped to a square.
- **Links:** up to 50 ordered links (buttons or social links) per profile. Reorder by dragging or with keyboard Up/Down buttons, hide a link without deleting it. Only plain `http`/`https` addresses are accepted; scripts, credentials, control characters and other schemes are refused on save and again on publish.
- **Drafts and publishing:** every edit goes to a private draft. A manager publishes an immutable snapshot, swapped in atomically. Unpublishing hides the page and every click link at once. Preview the draft at phone or wide width.
- **Appearance:** five audited presets and four colours checked for readable contrast (WCAG AA, 4.5:1). No raw CSS or scripts.
- **Sharing:** copy the canonical URL or download a QR code as PNG or SVG. The code always encodes `/p/{handle}`, so it survives reordering and republishing.
- **Analytics:** daily page views and outbound clicks over 7 or 30 days, per link. Counts are aggregate events in UTC; no IP address, user agent, referrer or cookie is stored. Previews and browser prefetches are not counted.
- **Handles are never recycled silently:** a deleted profile's handle is retired. Only the same workspace can take it back, after confirming that old QR codes will open the new page.
- **From the starter:** accounts, workspaces with member/manager/owner roles, invitations, an email outbox, a browser installer, portable backups and shared-hosting defaults.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/public-page-360.png" alt="Public page at 360 px with a long name and long link labels" width="200">
<img src="docs/screenshots/profile-editor-360.png" alt="Profile editor at 360 px" width="200">
<img src="docs/screenshots/share-360.png" alt="Share page with the QR code at 360 px" width="200">
</p>

## Roles

| Role | Can |
| --- | --- |
| Member | Create profiles, edit drafts, preview, share, read analytics. |
| Manager | Everything a member can, plus publish, unpublish and delete profiles. |
| Owner | Everything a manager can, plus the starter's member and workspace administration. |
| Visitor | Sees only the last published version at `/p/{handle}`. No account needed. |

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI), with the extensions in [docs/INSTALL.md](docs/INSTALL.md). GD is needed for avatars and PNG QR codes. |
| Laravel | 13.48 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

## Download and install

From v0.1.1 on, each [release](https://github.com/sreeni90/linkbio/releases) has an install ZIP, `linkbio-<version>-install.zip`, and its `.sha256` file. The `Release package` workflow builds both from the release's tag and attaches them when the release is published. The ZIP holds production dependencies and compiled assets, so the host needs neither Composer nor npm. Follow [docs/INSTALL.md](docs/INSTALL.md) to upload it and run the browser installer.

v0.1.0 has no ZIP on its release page. Install it from source (`composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`, then the steps under "Source checkout" in [docs/INSTALL.md](docs/INSTALL.md)), or build the ZIP yourself from the `v0.1.0` tag with `scripts/build-release.sh 0.1.0`.

## Quick start for developers

```bash
git clone https://github.com/sreeni90/linkbio.git && cd linkbio
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# create the database named in .env (linkbio) and set DB_* in .env, then:
php artisan migrate
php artisan starter:install --name="You" --email=you@example.org --workspace="Studio"
php artisan serve
```

Sign in, open **Profiles**, reserve a handle, add two links and press **Publish**. Your page is at `http://127.0.0.1:8000/p/{handle}`. Open **Share** for the QR code and **Analytics** for counts.

Run the tests with `php artisan test` (SQLite by default; set `DB_CONNECTION`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` to run them on MySQL or MariaDB).

For a production install from the release ZIP with the browser installer, see [docs/INSTALL.md](docs/INSTALL.md). Set `APP_URL` to the public address: QR codes and canonical links are built from it.

## Main routes

| Method and path | Access | Behaviour |
| --- | --- | --- |
| `POST /w/{ws}/profiles` | Member | Reserve a handle. A collision is refused with a free alternative. |
| `PUT /w/{ws}/profiles/{id}/links` | Member | Replace the ordered list. Accepts only keys of this profile; any invalid entry rejects the whole request. |
| `POST /w/{ws}/profiles/{id}/publish` | Manager | Check every visible link, write a version and swap the live pointer. |
| `GET /p/{handle}` | Public | The current snapshot, or 404. |
| `GET /p/{handle}/go/{key}` | Public | Resolve the link from the live snapshot only, count the click and redirect (302). |
| `GET /w/{ws}/profiles/{id}/stats` | Member | Daily counts for 7 or 30 days. |

## Configuration

`config/linkbio.php`: links per profile (`LINKBIO_MAX_LINKS`, default 50), profiles per workspace (`LINKBIO_MAX_PROFILES`, default 25), avatar size, reserved handles, theme presets and the minimum contrast ratio.

## Known limits

- One handle per profile, fixed at creation. Custom domains, timed links and agency branding are not in this release.
- Analytics days are UTC days, and the counts are events: one visitor can view or click many times.
- The keyboard pass at 360 px is scripted in headless Chrome; it has not been tried with a screen reader or on a real phone.

## Documentation

- [Install](docs/INSTALL.md), [Hosting](docs/HOSTING.md), [Upgrade](docs/UPGRADE.md), [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Checks](docs/CHECKS.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
