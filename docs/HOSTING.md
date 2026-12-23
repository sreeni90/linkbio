# Hosting

The starter is built for ordinary shared hosting: PHP, MySQL or MariaDB, files and SMTP. It needs no Redis, queue worker, daemon, Docker or Node on the server.

## Runtime choices

| Service | Setting | Why |
| --- | --- | --- |
| Sessions | `SESSION_DRIVER=file` | Works on one server without extra services. |
| Cache | `CACHE_STORE=file` | Same. |
| Queue | `QUEUE_CONNECTION=sync` | No worker process. Email goes through the outbox instead. |
| Mail | `MAIL_MAILER=smtp`, `MAIL_TIMEOUT=10` | Short timeout so a slow mail server cannot hang a request. |
| Files | `storage/app/private` | Never linked into `public/`; downloads go through a policy check. |

These are also the built-in defaults when no `.env` exists, which is the state of a fresh release ZIP.

## Qualify a host

Before promising support for a provider, test a real account on the same plan:

- Map a subdomain to `public/`. Confirm HTTPS, URL rewriting (`public/.htaccess` for Apache/LiteSpeed) and that hidden files are not served.
- Check the web PHP and the cron PHP versions separately.
- Create a database and a scoped user; confirm InnoDB, utf8mb4 and that migrations run.
- Confirm `storage/` and `bootstrap/cache/` are writable without world-writable permissions.
- Send a test email from **Installation** and check a real mailbox.
- Measure upload and POST size limits and memory. The default upload limit is 5 MB (`config/starter.php`).
- Check whether the panel allows a cron entry and its smallest interval.

## Cron

```text
* * * * * cd /home/account/apps/myapp && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use the panel's actual PHP binary and path. If the panel has separate time fields, paste only the part after the five stars.

| Task | With cron | Without cron |
| --- | --- | --- |
| Email retries | Every minute, bounded batches (`deliveries:retry`). | Owners see "Email not sent yet" and can press **Retry**. |
| Expired invitations | Removed daily after 30 days (`invitations:purge`). | Still refused on every request; rows stay until removed. |
| Heartbeat | Recorded every minute (`starter:heartbeat`). | Dashboard and **Installation** say scheduled tasks are not running. |
| Custom domain recheck | Daily (`domains:recheck`); a domain stops serving after three missing TXT records. | Verified domains keep serving even if their record is removed. |

On a five-minute plan everything still works; retries just happen less often.

## Custom domains

A custom domain shows one profile at the root of its own host, such as `links.example.com`. Three things must be true before visitors see it:

1. A manager has verified it on the profile's **Domain** tab with the DNS TXT record shown there (`_linkbio-challenge.<host>`).
2. The domain's DNS points at this site: a CNAME to the host in `APP_URL` (or `LINKBIO_DOMAIN_TARGET` if you set one), or an A record to the server.
3. The web server answers for the domain with a TLS certificate and sends it to the same `public/` folder as the main site. On cPanel-style hosting, add it as an alias (parked) domain of the site and use the panel's AutoSSL; on your own server, add it to the site's `server_name` or `ServerAlias` and issue a certificate (for example with Certbot).

LinkBio never fetches anything from the domain and does not issue certificates. On a verified host it serves only `/`, `/go/{key}`, `/avatar/…` and `/credit/…`; every other path is 404, and no session cookie is set. A host that someone added but has not verified also answers 404. Keep the cron entry: `domains:recheck` runs daily at 03:17 and stops a domain whose TXT record has been missing for three checks in a row.

## Never expose the project root

If the panel cannot point the document root at `public/`, use a different plan. Do not move `.env`, `vendor/`, `storage/` or backups into the web root.

## Troubleshooting

| Symptom | First check | Next step |
| --- | --- | --- |
| Home works, other pages 404 | Document root and `public/.htaccess` | Restore the packaged `.htaccess` or ask the host to enable rewriting. |
| 500 after upload | `storage/logs/laravel.log`, PHP version, folder ownership | Fix permissions or missing extensions. Keep debug off. |
| 419 on sign-in | `APP_URL`, HTTPS, session folder writable | Correct the address and storage settings. |
| No styles | `public/build/manifest.json` | Upload the release ZIP's `public/build` folder again. |
| Emails not sent | **Installation** page, SMTP settings, cron | Fix SMTP, then press **Retry** or wait for cron. |
