<?php

/*
 * The zip on a WordPress of its own: installed, activated, used, deleted — beside another plugin that brings
 * its own Doctrine DBAL and Nyholm PSR-7, which the zip must not touch.
 *
 *   php tests/zip/smoke.php <site>
 *
 * <site> is a WordPress with wp-config.php and the plugin unzipped into wp-content/plugins (bin/smoke-zip.sh
 * makes one). Exits 1 on the first thing that is not as expected.
 */

declare(strict_types=1);

use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\WordPressIcuI18nTranslator\Cli\Command;
use EugeneErg\WordPressIcuI18nTranslator\Cli\Output;
use EugeneErg\WordPressIcuI18nTranslator\Installer;
use EugeneErg\WordPressIcuI18nTranslator\Services;

$site = rtrim($argv[1] ?? '', '/');
$check = static function (bool $condition, string $what): void {
    echo ($condition ? 'ok     ' : 'FAILED ') . $what . "\n";

    if (!$condition) {
        exit(1);
    }
};

define('WP_INSTALLING', true);

require $site . '/wp-load.php';

$wpdb = $GLOBALS['wpdb'];

if (!$wpdb instanceof wpdb) {
    echo "FAILED WordPress has no database\n";

    exit(1);
}

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

require_once ABSPATH . 'wp-admin/includes/plugin.php';

// a run before left its site: WordPress installs once
$wpdb->query('SET FOREIGN_KEY_CHECKS = 0');

foreach ($wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix) . '%')) as $table) {
    $wpdb->query("DROP TABLE `{$table}`");
}

$wpdb->query('SET FOREIGN_KEY_CHECKS = 1');

add_filter('pre_wp_mail', '__return_true');
wp_install('Smoke', 'admin', 'admin@example.org', false, '', 'password');

$plugin = 'wordpress-icu-i18n-translator/wordpress-icu-i18n-translator.php';
$activated = activate_plugin($plugin);
$check($activated === null, 'activated' . (is_wp_error($activated) ? ': ' . $activated->get_error_message() : ''));

$tables = static fn (): array => $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'icu_i18n_') . '%'));
$check(count($tables()) === 4, 'activation made the four tables');
$check(get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin)['Version'] === getenv('ZIP_VERSION'), 'the header has the version ' . getenv('ZIP_VERSION'));

$theme = sys_get_temp_dir() . '/icu-i18n-smoke-' . uniqid();
mkdir($theme . '/languages', 0o777, true);
file_put_contents($theme . '/languages/shop.pot', <<<'EOD'
    msgid ""
    msgstr ""
    "Content-Type: text/plain; charset=UTF-8\n"

    msgid "Hello"
    msgstr ""

    #, php-format
    msgid "%d item"
    msgid_plural "%d items"
    msgstr[0] ""
    msgstr[1] ""

    EOD);
add_filter(Services::PROVIDERS, static fn (array $providers): array => [...$providers, new DictionaryTranslator(['Hello' => 'Hallo', 'item' => 'Artikel', 'items' => 'Artikel'])]);

$output = new class() implements Output {
    /**
     * @var list<string>
     */
    public array $lines = [];

    public function line(string $text): void
    {
        $this->lines[] = $text;
    }

    public function success(string $text): void
    {
        $this->lines[] = 'Success: ' . $text;
    }

    public function error(string $text): never
    {
        echo "FAILED the command said: {$text}\n";

        exit(1);
    }
};
(new Command(new Services($wpdb), new Installer($wpdb), $output))->sync([$theme], ['locale' => 'de_DE']);
echo '       ' . implode("\n       ", $output->lines) . "\n";

foreach (['po', 'mo', 'l10n.php'] as $extension) {
    $check(is_file("{$theme}/languages/shop-de_DE.{$extension}"), "shop-de_DE.{$extension} written");
}

foreach (['php', 'mo'] as $format) {
    add_filter('translation_file_format', static fn (): string => $format);
    load_textdomain('shop', $theme . '/languages/shop-de_DE.mo', 'de_DE');
    $check(translate('Hello', 'shop') === 'Hallo' && sprintf(_n('%d item', '%d items', 2, 'shop'), 2) === '2 Artikel', "WordPress reads the {$format} file");
    unload_textdomain('shop');
    remove_all_filters('translation_file_format');
}

deactivate_plugins($plugin);
uninstall_plugin($plugin);
$check($tables() === [], 'deleting the plugin dropped its tables');

$files = glob($theme . '/languages/*');
array_map(unlink(...), $files === false ? [] : $files);
rmdir($theme . '/languages');
rmdir($theme);
