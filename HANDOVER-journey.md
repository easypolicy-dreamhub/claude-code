# Handover: journey page ("The journey of wealth")

- Repo file: `journey/index.html` -> server `public_html/journey/index.html` (public page, not under `members/`, no members login).
- Single self-contained file. Loads three.js from cdnjs, Google Fonts, and `/site-api/content.php` (WhatsApp number from Members > Site Settings). The E3 logo is an embedded base64 PNG: never retype it. Always start from the live file (download from cPanel), not from pasted text.
- Does not use the shared `/members/e3-toolkit.css` header: it is a public marketing page with its own header.

## Change log
- 2026-12-01: phone fix. The header is `position: fixed` with no background, so on phones the closing "Talk to us" section scrolled up behind it and overlapped the brand name. Added `.topbar::before` (solid ink backing, off by default) and a small script that adds `.solid` to `.topbar` once the closing heading reaches the brand name. Tablet/desktop unchanged (tested byte-identical at 1000x695 and 1180x820).
- Tested in Chromium (Playwright) at 393x851, 360x740, 844x390, 1000x695, 1180x820 with local copies of the fonts, three.js blocked (page fallback background). Not tested: the live 3D scene, Safari, Android Chrome with a moving address bar.
- Known: at the very bottom on a phone the heading's first line(s) sit under the header; scrolling up a little shows them.

## Roll back
In cPanel File Manager, `public_html/journey/`: delete `index.html`, rename `index-backup.html` to `index.html`.
