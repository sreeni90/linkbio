# Changelog

## 0.1.0 (2026-12-22)

- Generated from the shared starter 0.1.0 (eb6c821).
- Profiles with unique lowercase handles. Handles of deleted profiles are retired and can only be reclaimed by the same workspace after confirmation.
- Draft link editor: up to 50 ordered links, drag and keyboard reordering, visibility toggle, and an ordered `PUT` that refuses keys from other profiles.
- Avatar upload with a square crop, re-encoded as PNG; preset themes and contrast-checked colours.
- Publishing writes an immutable snapshot and swaps the live version atomically; unpublishing hides the page and its click links at once. Draft preview at phone and wide widths.
- Daily view and click counters with no visitor data; analytics for 7 or 30 days.
- Share screen with the canonical URL and QR code downloads (PNG and SVG).
- `iconv` is now a required PHP extension (QR code encoding).
