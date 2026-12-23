#!/usr/bin/env bash
# Sets up what the tests need next to WordPress (installed by Composer):
# a content folder with the SQLite database drop-in.
# With WP_TESTS_DB=mysql the drop-in is skipped and the tests use MySQL from the WP_TESTS_DB_* variables.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CONTENT="${WP_TESTS_CONTENT_DIR:-$ROOT/tests/.content}"
SQLITE_VERSION="${SQLITE_VERSION:-v2.1.15}"
NEEDS_WOO=0
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$CONTENT/plugins" "$CONTENT/database" "$CONTENT/uploads" "$CONTENT/themes"
if [ ! -d "$CONTENT/themes/twentytwentyfive" ]; then
  cp -r "$ROOT/vendor/johnpbloch/wordpress-core/wp-content/themes/twentytwentyfive" "$CONTENT/themes/"
fi

if [ "${WP_TESTS_DB:-sqlite}" = "sqlite" ]; then
  if [ ! -d "$CONTENT/plugins/sqlite-database-integration" ]; then
    curl -fsSL -o "$TMP/sqlite.zip" "https://codeload.github.com/WordPress/sqlite-database-integration/zip/refs/tags/$SQLITE_VERSION"
    unzip -q "$TMP/sqlite.zip" -d "$TMP/sqlite"
    mv "$TMP"/sqlite/sqlite-database-integration-* "$CONTENT/plugins/sqlite-database-integration"
  fi
  sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$CONTENT/plugins/sqlite-database-integration#" \
      -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
      "$CONTENT/plugins/sqlite-database-integration/db.copy" > "$CONTENT/db.php"
else
  rm -f "$CONTENT/db.php"
fi

if [ "$NEEDS_WOO" = "1" ] && [ ! -f "$CONTENT/plugins/woocommerce/woocommerce.php" ]; then
  curl -fsSL -o "$TMP/woocommerce.zip" "https://github.com/woocommerce/woocommerce/releases/download/$WOO_VERSION/woocommerce.zip"
  unzip -q "$TMP/woocommerce.zip" -d "$CONTENT/plugins"
fi

echo "Test content folder ready: $CONTENT"
