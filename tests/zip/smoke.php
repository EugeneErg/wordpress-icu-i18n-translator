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
use EugeneErg\WordPressIcuI18nTranslator\Admin\SettingsPage;
use EugeneErg\WordPressIcuI18nTranslator\Cli\Command;
use EugeneErg\WordPressIcuI18nTranslator\Cli\Output;
use EugeneErg\WordPressIcuI18nTranslator\Installer;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ConfiguredProviders;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use EugeneErg\WordPressIcuI18nTranslator\Settings\Settings;
use EugeneErg\WordPressIcuI18nTranslator\Settings\SettingsStore;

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

    #: build/cart.min.js:1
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

    public function warning(string $text): void
    {
        $this->lines[] = 'Warning: ' . $text;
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

$json = $theme . '/languages/shop-de_DE-' . md5('build/cart.js') . '.json';
$check(str_contains((string) @file_get_contents($json), '"Hello":["Hallo"]'), 'the JSON of build/cart.min.js written');
add_filter('determine_locale', static fn (): string => 'de_DE');
$src = plugins_url('build/cart.min.js', WP_PLUGIN_DIR . '/shop/shop.php');
wp_register_script('shop-cart', $src === '' ? false : $src, [], '1.0');
$check(load_script_textdomain('shop-cart', 'shop', $theme . '/languages') === @file_get_contents($json), 'WordPress loads the JSON of the script');
remove_all_filters('determine_locale');

foreach (['php', 'mo'] as $format) {
    add_filter('translation_file_format', static fn (): string => $format);
    load_textdomain('shop', $theme . '/languages/shop-de_DE.mo', 'de_DE');
    $check(translate('Hello', 'shop') === 'Hallo' && sprintf(_n('%d item', '%d items', 2, 'shop'), 2) === '2 Artikel', "WordPress reads the {$format} file");
    unload_textdomain('shop');
    remove_all_filters('translation_file_format');
}

// the settings page: every provider made from what it saved, with the zip's own HTTP client
$admin = wp_insert_user(['user_login' => 'smoke-admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator']);
wp_set_current_user(is_int($admin) ? $admin : 0);
$settings = new Settings(new SettingsStore());
$settings->save([
    'ICU_I18N_CLAUDE_KEY' => 'sk-ant', 'ICU_I18N_LLM_URL' => 'http://localhost:11434/v1', 'ICU_I18N_LLM_MODEL' => 'qwen2.5:7b',
    'ICU_I18N_DEEPL_KEY' => 'a', 'ICU_I18N_GOOGLE_KEY' => 'b', 'ICU_I18N_AZURE_KEY' => 'c',
    'ICU_I18N_AMAZON_ACCESS_KEY' => 'd', 'ICU_I18N_AMAZON_SECRET_KEY' => 'e', 'ICU_I18N_AMAZON_REGION' => 'eu-central-1',
    'ICU_I18N_LIBRETRANSLATE_URL' => 'https://translate.example.org',
]);
remove_all_filters(Services::PROVIDERS);
$check(count((new Services($wpdb, $settings->value(...)))->providers()) === 7, 'the seven providers of the settings are made');
ob_start();
(new SettingsPage($settings, static fn (Settings $settings): ConfiguredProviders => throw new LogicException('not asked')))->render();
$check(str_contains((string) ob_get_clean(), '<h2>OpenAI-compatible model</h2>'), 'the settings page shows');

// an update from GitHub, GitHub answered here: WordPress offers it, downloads it, checks it, installs it
$zip = getenv('ZIP_FILE');
$check(is_string($zip) && is_file($zip), 'the zip to update with is there');
$check(get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin)['UpdateURI'] === 'https://github.com/EugeneErg/wordpress-icu-i18n-translator', 'the zip updates from GitHub');
$package = 'https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases/download/99.0.0/wordpress-icu-i18n-translator.zip';
add_filter('pre_http_request', static function (mixed $preempt, array $args, string $url) use ($zip, $package): mixed {
    if ($url === $package && is_string($args['filename'] ?? null)) {
        copy((string) $zip, $args['filename']);

        return ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => $args['filename']];
    }

    if (str_starts_with($url, 'https://api.github.com/repos/EugeneErg/wordpress-icu-i18n-translator/releases/latest')) {
        $release = ['tag_name' => '99.0.0', 'html_url' => 'https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases/tag/99.0.0', 'assets' => [
            ['name' => 'wordpress-icu-i18n-translator.zip', 'browser_download_url' => $package, 'digest' => 'sha256:' . hash_file('sha256', (string) $zip)],
        ]];

        return ['headers' => [], 'body' => (string) json_encode($release), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
    }

    // WordPress.org: nothing for this site
    return ['headers' => [], 'body' => '{"plugins":[],"themes":[],"translations":[],"no_update":[]}', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
}, 10, 3);
// installed: WordPress checks for updates again
wp_installing(false);
wp_update_plugins();
$offered = get_site_transient('update_plugins');
$response = is_object($offered) && isset($offered->response) && is_array($offered->response) ? $offered->response : [];
$offer = $response[$plugin] ?? null;
$check(is_object($offer) && ($offer->new_version ?? null) === '99.0.0', 'WordPress offers 99.0.0');

require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
$upgraded = (new Plugin_Upgrader(new Automatic_Upgrader_Skin()))->upgrade($plugin);
$check($upgraded === true, 'the update installs' . (is_wp_error($upgraded) ? ': ' . $upgraded->get_error_message() : ''));
$check(is_file(WP_PLUGIN_DIR . '/' . $plugin), 'the plugin is there after it');

deactivate_plugins($plugin);
uninstall_plugin($plugin);
$check($tables() === [], 'deleting the plugin dropped its tables');
$check(get_option(SettingsStore::OPTION) === false, 'and its settings');

$files = glob($theme . '/languages/*');
array_map(unlink(...), $files === false ? [] : $files);
rmdir($theme . '/languages');
rmdir($theme);
