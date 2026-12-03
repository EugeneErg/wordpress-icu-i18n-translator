<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Admin\SettingsPage;
use EugeneErg\WordPressIcuI18nTranslator\Plugin;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ConfiguredProviders;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use EugeneErg\WordPressIcuI18nTranslator\Settings\Settings;
use EugeneErg\WordPressIcuI18nTranslator\Settings\SettingsStore;
use PHPUnit\Framework\Attributes\Test;

use function dirname;

/**
 * Settings → ICU i18n Translator, as an administrator uses it.
 *
 * @internal
 */
final class SettingsPageTest extends TestCase
{
    private int $admin = 0;

    /**
     * @var list<string>
     */
    private array $redirects = [];

    /**
     * @var array<string, string>
     */
    private array $constants = [];

    protected function setUp(): void
    {
        parent::setUp();
        $admin = wp_insert_user(['user_login' => 'icu-admin-' . uniqid(), 'user_pass' => wp_generate_password(), 'role' => 'administrator']);
        $this->assertIsInt($admin);
        $this->admin = $admin;

        if (is_multisite()) {
            grant_super_admin($admin);
        }

        wp_set_current_user($admin);
        add_filter('wp_die_handler', WpDie::handler(...));
        // the redirect after a POST, taken instead of sent
        add_filter('wp_redirect', function (string $location): false {
            $this->redirects[] = $location;

            return false;
        });
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);

        if (is_multisite()) {
            revoke_super_admin($this->admin);
        }

        wp_delete_user($this->admin);
        remove_all_filters('wp_die_handler');
        remove_all_filters('wp_redirect');
        (new SettingsStore($this->network()))->delete();
        parent::tearDown();
    }

    #[Test]
    public function everyProviderHasItsFields(): void
    {
        $html = $this->render();

        foreach (['Claude', 'OpenAI-compatible model', 'DeepL', 'Google Cloud Translation', 'Azure Translator', 'Amazon Translate', 'LibreTranslate'] as $title) {
            $this->assertStringContainsString("<h2>{$title}</h2>", $html);
        }

        $this->assertStringContainsString('<input type="password" class="regular-text" autocomplete="off" id="ICU_I18N_DEEPL_KEY" name="settings[ICU_I18N_DEEPL_KEY]" value="" placeholder="">', $html);
        $this->assertStringContainsString('name="settings[ICU_I18N_LLM_URL]" value=""', $html);
        $this->assertStringContainsString('<button type="submit" class="button" name="test" value="deepl">Save and try</button>', $html);
        $this->assertStringContainsString('name="_wpnonce"', $html);
    }

    #[Test]
    public function savingKeepsKeysUnshownAndChoosesTheOrder(): void
    {
        $this->post([
            'settings' => ['ICU_I18N_DEEPL_KEY' => ' deepl-key:fx ', 'ICU_I18N_LLM_URL' => 'http://localhost:11434/v1', 'ICU_I18N_LLM_MODEL' => 'qwen2.5:7b'],
            'enabled' => ['deepl' => '1', 'llm' => '1'],
            'order' => ['deepl' => '1', 'llm' => '2', 'claude' => '1'],
        ]);

        $settings = $this->settings();
        $this->assertSame('deepl-key:fx', $settings->value('ICU_I18N_DEEPL_KEY'));
        $this->assertSame('deepl,llm', $settings->value('ICU_I18N_PROVIDERS'), 'checked ones, by their order');
        $this->assertSame([$this->page()->url()], $this->redirects);

        $html = $this->render();
        $this->assertStringNotContainsString('deepl-key', $html, 'a key is never shown again');
        $this->assertStringContainsString('placeholder="saved — type to replace"', $html);
        $this->assertStringContainsString('<div class="notice notice-success"><p>Settings saved.</p></div>', $html);
        $this->assertStringContainsString('value="qwen2.5:7b"', $html);
        $this->assertMatchesRegularExpression('/name="enabled\\[deepl\\]" value="1" checked> in this order:<\\/label> <input type="number" class="small-text" min="1" name="order\\[deepl\\]" value="1"/', $html);
        $this->assertMatchesRegularExpression('/name="order\\[llm\\]" value="2"/', $html);

        // an empty key field keeps the key; "remove" takes it away; nothing checked is no provider
        $this->post(['settings' => ['ICU_I18N_DEEPL_KEY' => '', 'ICU_I18N_LLM_MODEL' => '']]);
        $this->assertSame('deepl-key:fx', $this->settings()->value('ICU_I18N_DEEPL_KEY'));
        $this->assertNull($this->settings()->value('ICU_I18N_LLM_MODEL'));
        $this->assertSame('', $this->settings()->value('ICU_I18N_PROVIDERS'));

        $this->post(['forget' => ['ICU_I18N_DEEPL_KEY' => '1']]);
        $this->assertNull($this->settings()->value('ICU_I18N_DEEPL_KEY'));
    }

    #[Test]
    public function wpConfigWinsAndIsLocked(): void
    {
        $this->constants = ['ICU_I18N_DEEPL_KEY' => 'config-key', 'ICU_I18N_AZURE_REGION' => 'westeurope', 'ICU_I18N_PROVIDERS' => 'deepl'];

        $html = $this->render();
        $this->assertStringContainsString('<input type="text" class="regular-text" id="ICU_I18N_DEEPL_KEY" value="••••••••" disabled> <span class="description">set by ICU_I18N_DEEPL_KEY in wp-config.php</span>', $html);
        $this->assertStringContainsString('id="ICU_I18N_AZURE_REGION" value="westeurope" disabled', $html, 'a setting is shown, a key is not');
        $this->assertStringContainsString('ICU_I18N_PROVIDERS in wp-config.php chooses them.', $html);
        $this->assertStringNotContainsString('config-key', $html);

        $this->post(['settings' => ['ICU_I18N_DEEPL_KEY' => 'page-key', 'ICU_I18N_AZURE_REGION' => 'eastus'], 'enabled' => ['google' => '1']]);
        $this->assertSame([], (new SettingsStore($this->network()))->all(), 'nothing wp-config.php sets is stored');
    }

    #[Test]
    public function tryingAProviderTranslatesHello(): void
    {
        add_filter('pre_http_request', static function (mixed $preempt, array $args, string $url): array {
            $body = match (true) {
                str_contains($url, 'languages') => [['language' => str_ends_with($url, 'source') ? 'EN' : 'DE']],
                default => ['translations' => [['text' => 'Hallo']]],
            };

            return ['headers' => [], 'body' => (string) json_encode($body), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        }, 10, 3);

        $this->post(['settings' => ['ICU_I18N_DEEPL_KEY' => 'key:fx'], 'enabled' => ['deepl' => '1'], 'test' => 'deepl']);
        $this->assertStringContainsString('<div class="notice notice-success"><p>DeepL works: &quot;Hello&quot; → &quot;Hallo&quot;.</p></div>', $this->render());

        $this->post(['test' => 'amazon']);
        $this->assertStringContainsString('<div class="notice notice-error"><p>Amazon Translate: ICU_I18N_AMAZON_ACCESS_KEY is not set: in wp-config.php or on the settings page.</p></div>', $this->render());
    }

    #[Test]
    public function aKeyTheSaltsNoLongerOpenIsAskedForAgain(): void
    {
        (new SettingsStore($this->network()))->save(['ICU_I18N_GOOGLE_KEY' => 'sodium:' . base64_encode(str_repeat('x', 40))]);

        $this->assertStringContainsString('The saved key cannot be read: the salts of wp-config.php changed. Enter it again.', $this->render());
    }

    #[Test]
    public function thePluginPutsItInTheAdmin(): void
    {
        $file = dirname(__DIR__) . '/wordpress-icu-i18n-translator.php';

        (new Plugin($file, $this->wpdb))->boot(false, true);

        try {
            $links = apply_filters('plugin_action_links_' . plugin_basename($file), ['deactivate' => '<a>Deactivate</a>']);
            $this->assertIsArray($links);
            $this->assertIsString($links[0] ?? null);
            $this->assertStringContainsString('page=icu-i18n-translator">Settings</a>', $links[0]);
            $this->assertSame($links, apply_filters('network_admin_plugin_action_links_' . plugin_basename($file), ['deactivate' => '<a>Deactivate</a>']));

            // what admin-post.php does with the form
            $_POST = ['_wpnonce' => wp_create_nonce('icu_i18n_translator_settings'), 'test' => 'google'];
            do_action('admin_post_' . SettingsPage::ACTION);
            $this->assertCount(1, $this->redirects);
            $this->assertStringContainsString('Google Cloud Translation: ICU_I18N_GOOGLE_KEY is not set', $this->render());
        } finally {
            $_POST = [];
            remove_all_filters('plugin_action_links_' . plugin_basename($file));
            remove_all_filters('network_admin_plugin_action_links_' . plugin_basename($file));
            remove_all_actions('admin_post_' . SettingsPage::ACTION);
            remove_all_actions('admin_menu');
            remove_all_actions('network_admin_menu');
        }
    }

    #[Test]
    public function aProviderChosenWithoutItsSettingsIsWarnedOf(): void
    {
        $this->post(['enabled' => ['google' => '1']]);

        $this->assertStringContainsString('<div class="notice notice-warning"><p>ICU_I18N_GOOGLE_KEY is not set: in wp-config.php or on the settings page.</p></div>', $this->render());
    }

    #[Test]
    public function onlyAnAdministratorWithTheNonceChangesThem(): void
    {
        $this->assertSame(403, self::thrown(fn () => $this->page()->submit(['_wpnonce' => 'forged']), WpDie::class)->getCode());

        wp_set_current_user(0);
        $this->assertSame(403, self::thrown(fn () => $this->page()->submit(['_wpnonce' => wp_create_nonce('icu_i18n_translator_settings')]), WpDie::class)->getCode());
        $this->assertSame(403, self::thrown($this->render(...), WpDie::class)->getCode());
        $this->assertSame([], (new SettingsStore($this->network()))->all());
    }

    #[Test]
    public function thePageIsInTheMenuOfSettings(): void
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        global $submenu;

        $this->page()->register();
        do_action($this->network() ? 'network_admin_menu' : 'admin_menu');

        $parent = $this->network() ? 'settings.php' : 'options-general.php';
        $this->assertIsArray($submenu);
        $this->assertIsArray($submenu[$parent] ?? null);
        $this->assertContains(SettingsPage::SLUG, array_column($submenu[$parent], 2));
        $this->assertTrue(has_action('admin_post_' . SettingsPage::ACTION));
        $this->assertStringEndsWith($this->network() ? '/wp-admin/network/settings.php?page=icu-i18n-translator' : '/wp-admin/options-general.php?page=icu-i18n-translator', $this->page()->url());
        remove_all_actions('admin_post_' . SettingsPage::ACTION);
    }

    /**
     * On a network, as the plugin is active for it: the settings of the network.
     */
    private function network(): bool
    {
        return is_multisite();
    }

    /**
     * @param array<string, mixed> $post
     */
    private function post(array $post): void
    {
        $this->page()->submit(['_wpnonce' => wp_create_nonce('icu_i18n_translator_settings')] + $post);
    }

    private function render(): string
    {
        ob_start();

        try {
            $this->page()->render();
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    private function page(): SettingsPage
    {
        return new SettingsPage($this->settings(), function (Settings $settings): ConfiguredProviders {
            $services = new Services($this->wpdb);

            return new ConfiguredProviders($services->http(), $services->factory(), $services->cache(), $settings->value(...));
        });
    }

    private function settings(): Settings
    {
        $constants = $this->constants;

        return new Settings(new SettingsStore($this->network()), constant: static fn (string $name): string|null => $constants[$name] ?? null);
    }
}
