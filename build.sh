#!/bin/bash
# Packages the plugin into the format DirectAdmin expects: files at the tarball root, DA extracts them into the
# plugin directory itself.
#
#   da_maldet_quarantine_manager.tar.gz
#   ├── plugin.conf, version.html
#   ├── admin/      pages (CGI, run as diradmin)
#   ├── exec/       shared PHP + the root helper (install.sh copies it to /usr/local/sbin)
#   ├── hooks/      admin menu entry
#   ├── images/
#   └── scripts/    install.sh, update.sh, uninstall.sh (run as root by DirectAdmin)

set -e

PLUGIN_ID="da_maldet_quarantine_manager"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
# Local builds write to build/ (gitignored). The release workflow copies it from there to the repo root before
# publishing, so the tracked tarball at the root is only ever written by CI.
BUILD_DIR="${BUILD_DIR:-$SCRIPT_DIR/build}"
OUTPUT="$BUILD_DIR/${PLUGIN_ID}.tar.gz"
mkdir -p "$BUILD_DIR"
TMPDIR="$(mktemp -d)"

cleanup() { rm -rf "$TMPDIR"; }
trap cleanup EXIT

cp -r \
    "$SCRIPT_DIR/admin" \
    "$SCRIPT_DIR/exec" \
    "$SCRIPT_DIR/hooks" \
    "$SCRIPT_DIR/scripts" \
    "$SCRIPT_DIR/images" \
    "$SCRIPT_DIR/plugin.conf" \
    "$SCRIPT_DIR/version.html" \
    "$TMPDIR/"

find "$TMPDIR" -name '.DS_Store' -delete
find "$TMPDIR" -name '.gitkeep' -delete

tar -czf "$OUTPUT" -C "$TMPDIR" .

echo "Built: $OUTPUT"
