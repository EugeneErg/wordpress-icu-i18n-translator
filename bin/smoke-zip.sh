#!/usr/bin/env bash
#
# Tries dist/wordpress-icu-i18n-translator.zip on a WordPress of its own (tests/zip/smoke.php):
#
#   bin/smoke-zip.sh 1.1.0
#
# The database is that of the tests (WP_TESTS_DB_*), under the prefix "zip_"; the core is that of
# vendor/roots/wordpress-no-content (or WP_CORE_DIR), copied.
set -euo pipefail

version="${1:?Usage: bin/smoke-zip.sh <version>}"
root="$(cd "$(dirname "$0")/.." && pwd)"
site="$(mktemp -d)"
trap 'rm -rf "$site"' EXIT

cp -R "${WP_CORE_DIR:-$root/vendor/roots/wordpress-no-content}/." "$site/"
mkdir -p "$site/wp-content/plugins" "$site/wp-content/themes" "$site/wp-content/mu-plugins"
cp "$root/tests/zip/other-plugin.php" "$site/wp-content/mu-plugins/"
unzip -q "$root/dist/wordpress-icu-i18n-translator.zip" -d "$site/wp-content/plugins"

cat > "$site/wp-config.php" <<PHP
<?php
define('DB_NAME', '${WP_TESTS_DB_NAME:-wordpress_tests}');
define('DB_USER', '${WP_TESTS_DB_USER:-wp}');
define('DB_PASSWORD', '${WP_TESTS_DB_PASSWORD:-wp}');
define('DB_HOST', '${WP_TESTS_DB_HOST:-127.0.0.1}');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('WP_DEBUG', true);
define('FS_METHOD', 'direct');
define('WP_HOME', 'http://example.org');
define('WP_SITEURL', 'http://example.org');
\$table_prefix = 'zip_';
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require_once ABSPATH . 'wp-settings.php';
PHP

ZIP_VERSION="$version" ZIP_FILE="$root/dist/wordpress-icu-i18n-translator.zip" php "$root/tests/zip/smoke.php" "$site"
