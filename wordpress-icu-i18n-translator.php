<?php

/**
 * Plugin Name:       ICU i18n Translator
 * Plugin URI:        https://github.com/EugeneErg/wordpress-icu-i18n-translator
 * Description:       "wp icu-i18n sync" translates the .pot of a plugin or theme into .po, .mo, .l10n.php and script JSON files with machine translation, keeping what people wrote.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            Eugene Erg
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT.
 */

declare(strict_types=1);

use EugeneErg\WordPressIcuI18nTranslator\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

// the zip carries its libraries; installed with Composer, the site's autoloader has them
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

if ($GLOBALS['wpdb'] instanceof wpdb) {
    // WP-CLI defines WP_CLI, as true
    (new Plugin(__FILE__, $GLOBALS['wpdb']))->boot(defined('WP_CLI'), is_admin());
}
