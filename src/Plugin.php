<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator;

use EugeneErg\WordPressIcuI18nTranslator\Admin\SettingsPage;
use EugeneErg\WordPressIcuI18nTranslator\Cli\Command;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ConfiguredProviders;
use EugeneErg\WordPressIcuI18nTranslator\Settings\Settings;
use EugeneErg\WordPressIcuI18nTranslator\Settings\SettingsStore;
use EugeneErg\WordPressIcuI18nTranslator\Updates\GitHubUpdates;
use WP_CLI;
use WP_Site;
use wpdb;

use function add_action;
use function get_site_option;
use function is_array;
use function plugin_basename;
use function register_activation_hook;

/**
 * What the plugin does in WordPress: its tables on activation and for new sites of a network, and the
 * "wp icu-i18n" commands, the settings page of the providers in the admin. On a page of the site it does
 * nothing: WordPress loads the .mo, .l10n.php and JSON files the commands write.
 */
final readonly class Plugin
{
    public function __construct(private string $file, private wpdb $wpdb)
    {
    }

    public function boot(bool $cli, bool $admin): void
    {
        register_activation_hook($this->file, $this->installer()->activate(...));
        // after WordPress has made the tables of the site
        add_action('wp_initialize_site', [$this, 'initializeSite'], 200);
        $settings = new Settings(new SettingsStore($this->isActiveForNetwork()));
        (new GitHubUpdates($this->file))->register();

        if ($cli) {
            WP_CLI::add_command('icu-i18n', new Command(new Services($this->wpdb, $settings->value(...)), $this->installer()));
        }

        if ($admin) {
            $page = new SettingsPage($settings, function (Settings $settings): ConfiguredProviders {
                $services = new Services($this->wpdb, $settings->value(...));

                return new ConfiguredProviders($services->http(), $services->factory(), $services->cache(), $settings->value(...));
            });
            $page->register();
            // a "Settings" link beside "Deactivate" in the list of plugins
            $link = static fn (array $links): array => ['<a href="' . esc_url($page->url()) . '">' . esc_html__('Settings', 'wordpress-icu-i18n-translator') . '</a>', ...$links];
            add_filter('plugin_action_links_' . plugin_basename($this->file), $link);
            add_filter('network_admin_plugin_action_links_' . plugin_basename($this->file), $link);
        }
    }

    /**
     * A new site of a network gets the tables when the plugin is active for the network.
     */
    public function initializeSite(WP_Site $site): void
    {
        if ($this->isActiveForNetwork()) {
            $this->installer()->installOn((int) $site->blog_id);
        }
    }

    private function installer(): Installer
    {
        return new Installer($this->wpdb);
    }

    /**
     * As is_plugin_active_for_network(), which is not loaded outside the admin.
     */
    private function isActiveForNetwork(): bool
    {
        $active = get_site_option('active_sitewide_plugins');

        return is_array($active) && isset($active[plugin_basename($this->file)]);
    }
}
