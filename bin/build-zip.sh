#!/usr/bin/env bash
#
# Builds dist/wordpress-icu-i18n-translator.zip, the plugin for a site without Composer:
#
#   bin/build-zip.sh 1.1.0
#
# - the libraries and the providers (set up on the settings page or in wp-config.php) inside;
# - every library but the translator's own under a prefix (scoper.inc.php);
# - the version in the plugin header.
#
# The libraries are chosen for PHP 8.2, the lowest the plugin supports, whatever PHP builds it. Needs
# Composer, zip and the tools of tools/scoper (composer install --working-dir=tools/scoper).
set -euo pipefail

version="${1:?Usage: bin/build-zip.sh <version>}"
root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
source="$work/source"
plugin="$work/wordpress-icu-i18n-translator"

mkdir -p "$source"
cp -R "$root/src" "$root/wordpress-icu-i18n-translator.php" "$root/uninstall.php" "$root/README.md" "$root/composer.json" "$source/"

# the providers the zip carries, at the versions require-dev tests; nothing else of require-dev
providers="$(php -r '
    $file = $argv[1];
    $composer = json_decode(file_get_contents($file), true);
    foreach ($composer["require-dev"] as $name => $version) {
        if (preg_match("#^eugene-erg/(deepl|google-cloud|azure|amazon|libretranslate|llm|claude)-icu-i18n-translator$#", $name)) {
            echo "$name:$version\n";
        }
    }
    unset($composer["require-dev"], $composer["suggest"], $composer["scripts"], $composer["require"]["composer/installers"]);
    file_put_contents($file, json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));' "$source/composer.json")"
composer config --working-dir="$source" platform.php 8.2.0
# shellcheck disable=SC2086 # one argument a provider
composer require --working-dir="$source" --no-update --no-interaction $providers
composer update --working-dir="$source" --no-dev --no-interaction --no-progress --prefer-dist --no-plugins --no-scripts

php "$root/tools/scoper/vendor/bin/php-scoper" add-prefix --config="$root/scoper.inc.php" --working-dir="$source" --output-dir="$plugin" --force --no-interaction --quiet
composer dump-autoload --working-dir="$plugin" --classmap-authoritative --no-dev --no-interaction
# the autoloader is made anew above; nothing is exposed, so PHP-Scoper's own is not needed
rm "$plugin/composer.json" "$plugin/vendor/scoper-autoload.php"

sed -i -E "s/^( \* Version: +).*/\1${version}/" "$plugin/wordpress-icu-i18n-translator.php"
grep -q "Version:           ${version}\$" "$plugin/wordpress-icu-i18n-translator.php"
# the zip is updated from the releases of its repository (GitHubUpdates); Composer updates its own install
sed -i -E "s|^( \* Version: +.*)$|\1\n * Update URI:        https://github.com/EugeneErg/wordpress-icu-i18n-translator|" "$plugin/wordpress-icu-i18n-translator.php"
grep -q "Update URI:        https://github.com/EugeneErg/wordpress-icu-i18n-translator\$" "$plugin/wordpress-icu-i18n-translator.php"

mkdir -p "$root/dist"
rm -f "$root/dist/wordpress-icu-i18n-translator.zip"
(cd "$work" && zip -qr "$root/dist/wordpress-icu-i18n-translator.zip" wordpress-icu-i18n-translator)
echo "dist/wordpress-icu-i18n-translator.zip: ${version}"
