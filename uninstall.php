<?php

/*
 * Deleting the plugin drops its tables on every site, and the translations in them: the .po files of the
 * plugins and themes keep theirs.
 */

declare(strict_types=1);

use EugeneErg\WordPressIcuI18nTranslator\Installer;

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

if ($GLOBALS['wpdb'] instanceof wpdb) {
    (new Installer($GLOBALS['wpdb']))->uninstallEverywhere();
}
