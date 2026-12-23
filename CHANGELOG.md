# Changelog

## Unreleased

- Timed links: a link can have a start and an end time, set in the workspace time zone. Visitors see it, and its click link works, only in between, without publishing again. The editor shows each link's schedule and the preview says how many links are hidden right now. The ordered `PUT /links` accepts `starts_at` and `ends_at`.
- Custom domains: a manager can show a profile at the root of its own domain after proving control with a DNS TXT record (`_linkbio-challenge.<host>`). Verified domains are rechecked daily (`domains:recheck`) and stop serving after three missing records. A verified host serves only the published page, its click links and images, before routing, so it never starts a session or sets a cookie. The Share page adds the domain address and its QR code, and the page names the domain as canonical.
- Operators can suspend and restore a custom domain under Installation → Custom domains; a suspended domain answers 410.
- Agency branding: a workspace can have an agency name, website, logo (re-encoded PNG, at most 320 × 96) and accent colour (checked for readable white text). Members see them in the app header; each profile chooses under Appearance whether its page shows "Page by" the agency.
- Updated Laravel to 13.49.
- Publishing a release now builds the install ZIP and its SHA-256 file and attaches both to the release (`.github/workflows/release.yml`). The README explains how to install v0.1.0, which has no ZIP.

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (eb6c821).
- Profiles with unique lowercase handles. Handles of deleted profiles are retired and can only be reclaimed by the same workspace after confirmation.
- Draft link editor: up to 50 ordered links, drag and keyboard reordering, visibility toggle, and an ordered `PUT` that refuses keys from other profiles.
- Avatar upload with a square crop, re-encoded as PNG; preset themes and contrast-checked colours.
- Publishing writes an immutable snapshot and swaps the live version atomically; unpublishing hides the page and its click links at once. Draft preview at phone and wide widths.
- Daily view and click counters with no visitor data; analytics for 7 or 30 days.
- Share screen with the canonical URL and QR code downloads (PNG and SVG).
- `iconv` is now a required PHP extension (QR code encoding).
- Browser pass for check S-T08 in GitHub Actions: headless Chrome at 360 px with long names, keyboard only, plus screenshots at 360 px and 1280 px.
- Fixed: a field with help text kept only its error message for screen readers; it now announces both.
- Fixed: a wrong current password in the change-password form also showed beside the profile form's password field; each form now keeps its own errors.
- Fixed: the Share page scrolled sideways on a phone because the download buttons squeezed beside the QR code; they now drop below it.
