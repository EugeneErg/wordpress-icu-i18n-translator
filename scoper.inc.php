<?php

/*
 * PHP-Scoper for the zip (bin/build-zip.sh): every library but the translator's own moves under
 * EugeneErg\WordPressIcuI18nTranslator\Vendor, so another plugin's Doctrine, PSR or Nyholm — of another
 * version — never meets this plugin's. The EugeneErg packages keep their names: the filters of the plugin
 * take them, in the zip as with Composer. The names WordPress and WP-CLI declare stay as they are.
 */

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

$wordpress = static function (string $kind): array {
    $names = json_decode((string) file_get_contents(__DIR__ . "/tools/scoper/vendor/sniccowp/php-scoper-wordpress-excludes/generated/exclude-wordpress-{$kind}.json"), true);

    return is_array($names) ? $names : throw new RuntimeException("No list of the {$kind} of WordPress: composer install --working-dir=tools/scoper.");
};

return [
    'prefix' => 'EugeneErg\\WordPressIcuI18nTranslator\\Vendor',
    'finders' => [
        Finder::create()->files()->in('src'),
        Finder::create()->files()->ignoreVCS(true)->notName('/\\.(md|dist|neon|xml|yml|yaml)$|^(LICENSE|CHANGELOG|composer\\.lock)/i')->exclude(['bin', 'doc', 'docs', 'test', 'tests'])->in('vendor'),
        Finder::create()->append(['wordpress-icu-i18n-translator.php', 'uninstall.php', 'composer.json', 'README.md']),
    ],
    'exclude-namespaces' => ['EugeneErg', 'WpOrg', 'WP_CLI'],
    'exclude-classes' => [...$wordpress('classes'), ...$wordpress('interfaces'), 'WP_CLI', 'WP_CLI_Command'],
    'exclude-functions' => $wordpress('functions'),
    'exclude-constants' => [...$wordpress('constants'), 'ABSPATH', 'WP_CLI', 'WP_UNINSTALL_PLUGIN', 'DB_HOST', 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'MYSQL_CLIENT_FLAGS'],
];
