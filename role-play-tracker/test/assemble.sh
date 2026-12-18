#!/usr/bin/env bash
# Builds a fake home folder: the test fixtures (the parts of your server this repo cannot hold) plus the real zip, extracted the way you will extract it.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
ZIP="${1:?usage: assemble.sh <zip> <fake-home>}"; FAKE="${2:?}"
rm -rf "$FAKE"; mkdir -p "$FAKE"
cp -r "$HERE/fixtures/private" "$FAKE/private"
unzip -q "$ZIP" -d "$FAKE"
