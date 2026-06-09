#!/usr/bin/env bash
# Build a WordPress.org-ready distribution zip for FICTBASE.
# Usage: bash bin/build-plugin.sh [version]
# Output: /tmp/fictbase-{version}.zip
#
# The zip contains only production files — tests, dev tooling, and
# Composer metadata are excluded via .distignore.

set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_SLUG="fictbase"

# Resolve version: argument → plugin header → fallback
if [[ "${1:-}" != "" ]]; then
  VERSION="$1"
else
  VERSION=$(grep "Stable tag:" "$PLUGIN_DIR/readme.txt" | head -1 | sed 's/.*Stable tag: *//')
fi

if [[ -z "$VERSION" ]]; then
  echo "ERROR: could not determine version. Pass it as an argument: bash bin/build-plugin.sh 2.2.0"
  exit 1
fi

DIST_DIR="/tmp/${PLUGIN_SLUG}-build-$$"
OUT_ZIP="/tmp/${PLUGIN_SLUG}-${VERSION}.zip"

echo "==> Building FICTBASE v${VERSION}"
echo "    Source : $PLUGIN_DIR"
echo "    Output : $OUT_ZIP"

# ---------------------------------------------------------------------------
# 1. Fresh vendor install (production only, no dev dependencies)
# ---------------------------------------------------------------------------
echo ""
echo "--> Installing Composer dependencies (--no-dev) ..."
composer install --no-dev --no-interaction --quiet --working-dir="$PLUGIN_DIR"

# ---------------------------------------------------------------------------
# 2. Regenerate .pot file
# ---------------------------------------------------------------------------
if command -v wp &>/dev/null; then
  echo "--> Regenerating .pot file ..."
  wp i18n make-pot "$PLUGIN_DIR" "$PLUGIN_DIR/languages/${PLUGIN_SLUG}.pot" --quiet 2>/dev/null || true
else
  echo "--> wp-cli not found; skipping .pot regeneration (existing file will be included)"
fi

# ---------------------------------------------------------------------------
# 3. Build rsync exclude list from .distignore and copy the plugin
# ---------------------------------------------------------------------------
echo "--> Copying files to staging directory ..."
rm -rf "$DIST_DIR"
mkdir -p "$DIST_DIR"

# Convert .distignore into rsync --exclude flags.
# rsync understands trailing-slash patterns (tests/ = exclude that dir)
# and glob patterns (*.swp) natively.
RSYNC_EXCLUDES=(--exclude='.git')
if [[ -f "$PLUGIN_DIR/.distignore" ]]; then
  while IFS= read -r pattern; do
    [[ "$pattern" =~ ^[[:space:]]*# ]] && continue  # comment
    [[ -z "${pattern// }" ]] && continue             # blank
    pattern="${pattern%%#*}"                         # strip inline comment
    pattern="${pattern%"${pattern##*[![:space:]]}"}" # trim trailing space
    RSYNC_EXCLUDES+=(--exclude="$pattern")
  done < "$PLUGIN_DIR/.distignore"
fi

rsync -a "${RSYNC_EXCLUDES[@]}" "$PLUGIN_DIR/" "$DIST_DIR/${PLUGIN_SLUG}/"
echo "    Applied $(( ${#RSYNC_EXCLUDES[@]} - 1 )) exclusion patterns"

# ---------------------------------------------------------------------------
# 4. Create the zip
# ---------------------------------------------------------------------------
echo "--> Creating zip archive ..."
rm -f "$OUT_ZIP"
(cd "$DIST_DIR" && zip -r -q "$OUT_ZIP" "${PLUGIN_SLUG}/")

# ---------------------------------------------------------------------------
# 5. Cleanup and report
# ---------------------------------------------------------------------------
rm -rf "$DIST_DIR"
SIZE=$(du -sh "$OUT_ZIP" | cut -f1)
echo ""
echo "==> Done!"
echo "    File : $OUT_ZIP"
echo "    Size : $SIZE"
echo ""
echo "Upload this zip at: https://wordpress.org/plugins/developers/add/"
