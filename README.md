# LinkBio

Self-hosted creator pages. Publish one mobile page for every channel, change the order of your links without changing the shared address, and see which links get clicks, without tracking visitors.

Status: **0.1.0, released 2026-12-22** ([release page](https://github.com/sreeni90/linkbio/releases/tag/v0.1.0)); timed links, custom domains and agency branding are on `main` for 0.2.0. Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `.starter-origin`). The support matrix is provisional until the release checks pass on real hosts.

> **Example.** A photographer reserves `/p/mira`, adds a portfolio and a booking link, then prints a QR code. She moves the booking link to the top for wedding season and publishes again. The printed code still works and shows the new order.

## Features

- **Profiles:** reserve a 3–30 character lowercase handle, add a display name, a 160-character bio and an avatar cropped to a square.
- **Links:** up to 50 ordered links (buttons or social links) per profile. Reorder by dragging or with keyboard Up/Down buttons, hide a link without deleting it. Only plain `http`/`https` addresses are accepted; scripts, credentials, control characters and other schemes are refused on save and again on publish.
- **Drafts and publishing:** every edit goes to a private draft. A manager publishes an immutable snapshot, swapped in atomically. Unpublishing hides the page and every click link at once. Preview the draft at phone or wide width.
- **Timed links:** give a link a start time, an end time or both, in the workspace time zone. Visitors see it, and its click link works, only in between. It appears and disappears on time without publishing again; the editor shows each link's state and the preview says how many links are hidden right now.
- **Custom domains:** a manager can show a profile at the root of its own domain, such as `links.example.com`. The workspace proves control with a DNS TXT record first; the domain is rechecked daily and stops serving after three missing records. A verified domain serves only that page, its click links and images, with no sign-in pages and no cookies. The `/p/{handle}` address keeps working. Operators can suspend an abused domain.
- **Agency branding:** an agency running pages for clients can put its name, logo and accent colour on the workspace. Members see them at the top of every screen, and each published page can show "Page by" the agency, linked to its website. A rebrand shows at once without republishing.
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
<img src="docs/screenshots/domain-pending-360.png" alt="Custom domain screen with the DNS TXT record to publish, at 360 px" width="200">
</p>

## Roles

| Role | Can |
| --- | --- |
| Member | Create profiles, edit drafts, preview, share, read analytics. |
| Manager | Everything a member can, plus publish, unpublish and delete profiles, manage custom domains and the workspace's agency branding. |
| Owner | Everything a manager can, plus the starter's member and workspace administration. |
| Visitor | Sees only the last published version at `/p/{handle}` or on the profile's custom domain. No account needed. |
| Operator | Suspends and restores custom domains under **Installation → Custom domains**. |

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI), with the extensions in [docs/INSTALL.md](docs/INSTALL.md). GD is needed for avatars and PNG QR codes. |
| Laravel | 13.49 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional (needed for the daily custom domain recheck). No Redis, queue worker, daemon or Docker. |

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
| `POST /w/{ws}/profiles/{id}/domain` | Manager | Claim a custom domain; `POST …/domain/verify` checks its TXT record (6 a minute). |
| `PUT /w/{ws}/branding` | Manager | Agency name, website and accent colour; `POST /w/{ws}/branding/logo` uploads the logo. |
| `GET /` on a custom domain | Public | The profile's current snapshot; `/go/{key}` redirects as above. Anything else is 404, and 410 while an operator has suspended the domain. |

## Configuration

`config/linkbio.php`: links per profile (`LINKBIO_MAX_LINKS`, default 50), profiles per workspace (`LINKBIO_MAX_PROFILES`, default 25), avatar size, reserved handles, theme presets and the minimum contrast ratio. Custom domains: domains per workspace (`LINKBIO_MAX_DOMAINS`, default 25) and the host a domain's CNAME should point at (`LINKBIO_DOMAIN_TARGET`, default the host in `APP_URL`). Serving a custom domain also needs the web server and a TLS certificate set up for it: see [docs/HOSTING.md](docs/HOSTING.md#custom-domains).

## Known limits

- One handle per profile, fixed at creation, and at most one custom domain per profile.
- Custom domains were tested with a fake DNS resolver and the Host header, not against a live domain with a real certificate. LinkBio does not issue TLS certificates; the host or operator does.
- Timed links follow the server clock; a page cached by a proxy for longer than the app allows (`no-cache`) could show a link late.
- Analytics days are UTC days, and the counts are events: one visitor can view or click many times.
- The keyboard pass at 360 px is scripted in headless Chrome; it has not been tried with a screen reader or on a real phone.

## Documentation

- [Install](docs/INSTALL.md), [Hosting](docs/HOSTING.md), [Upgrade](docs/UPGRADE.md), [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Checks](docs/CHECKS.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
