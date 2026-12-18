#!/usr/bin/env bash
# Builds dist/role-play-tracker-upload.zip: rooted at the HOME folder (the one holding public_html and private).
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="$HERE/../dist/role-play-tracker-upload.zip"
mkdir -p "$(dirname "$OUT")"; rm -f "$OUT"
cd "$HERE/home" && zip -qr -X "$OUT" private public_html
unzip -l "$OUT"
