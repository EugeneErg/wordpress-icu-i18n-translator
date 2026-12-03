<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator;

use EugeneErg\WordPressIcuI18nTranslator\Cli\Command;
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
 * "wp icu-i18n" commands. On a page load it does nothing more; WordPress loads the .mo and .l10n.php files
 * the commands write.
 */
final readonly class Plugin
{
    public function __construct(private string $file, private wpdb $wpdb)
    {
    }

    public function boot(bool $cli): void
    {
        register_activation_hook($this->file, $this->installer()->activate(...));
        // after WordPress has made the tables of the site
        add_action('wp_initialize_site', [$this, 'initializeSite'], 200);

        if ($cli) {
            WP_CLI::add_command('icu-i18n', new Command(new Services($this->wpdb), $this->installer()));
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
