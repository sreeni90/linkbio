# Changelog

## Unreleased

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
