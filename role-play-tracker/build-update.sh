#!/usr/bin/env bash
# Builds dist/role-play-tracker-update1.zip: ONLY the files that changed since the first upload, rooted at the HOME folder.
# tools.php, apps.js and the public outside-evaluator page are unchanged, so they are left out on purpose.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="$HERE/../dist/role-play-tracker-update1.zip"
mkdir -p "$(dirname "$OUT")"; rm -f "$OUT"
cd "$HERE/home" && zip -q -X "$OUT" \
  private/lib/roleplay.php \
  public_html/members/api/roleplay.php \
  public_html/members/role-play-tracker/index.html \
  public_html/members/role-play-tracker/logo.png
unzip -Z1 "$OUT"
