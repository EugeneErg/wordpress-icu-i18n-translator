<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Installer;
use PHPUnit\Framework\Attributes\Test;

use function dirname;

/**
 * The tables of a site, and of every site of a network (run with WP_MULTISITE=1).
 *
 * @internal
 */
final class InstallerTest extends TestCase
{
    private const TABLES = ['icu_i18n_groups', 'icu_i18n_translates', 'icu_i18n_group_translates', 'icu_i18n_paths'];

    #[Test]
    public function theTablesAreMadeOnceAsWordPressMakesItsOwn(): void
    {
        $this->assertSame([], $this->installer->install(), 'made in setUp: nothing to do');
        $this->assertSame(self::TABLES, $this->tablesOf('wptests_'));

        $status = $this->wpdb->get_row("SHOW TABLE STATUS LIKE 'wptests_icu_i18n_groups'", ARRAY_A);
        $this->assertIsArray($status);
        $this->assertIsString($status['Collation'] ?? null);
        $this->assertSame($this->wpdb->collate !== '' ? $this->wpdb->collate : 'utf8mb4', $this->wpdb->collate !== '' ? $status['Collation'] : substr($status['Collation'], 0, 7));
        $this->assertSame('InnoDB', $status['Engine']);
    }

    #[Test]
    public function uninstallDropsTheTables(): void
    {
        $this->installer->uninstall();
        $this->assertSame([], $this->tablesOf('wptests_'));

        $this->installer->activate();
        $this->assertSame(self::TABLES, $this->tablesOf('wptests_'));

        $this->installer->uninstallEverywhere();
        $this->assertSame([], $this->tablesOf('wptests_'));

        $this->installer->activate(networkWide: true);
        $this->assertSame(self::TABLES, $this->tablesOf('wptests_'), 'on a single site: the site');
    }

    #[Test]
    public function aNetworkGetsTablesOnEverySite(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('A network: WP_MULTISITE=1.');
        }

        $second = wpmu_create_blog('example.org', '/second/', 'Second', 1);
        $this->assertIsInt($second);

        try {
            $this->assertSame([], $this->tablesOf("wptests_{$second}_"), 'not active for the network: nothing');

            $this->installer->activate(networkWide: true);
            $this->assertSame(self::TABLES, $this->tablesOf("wptests_{$second}_"));

            $this->installer->uninstallEverywhere();
            $this->assertSame([], $this->tablesOf('wptests_'));
            $this->assertSame([], $this->tablesOf("wptests_{$second}_"));
            $this->installer->install();
        } finally {
            wp_delete_site($second);
        }
    }

    #[Test]
    public function aSiteMadeInANetworkThePluginIsActiveForGetsTables(): void
    {
        if (!is_multisite()) {
            self::markTestSkipped('A network: WP_MULTISITE=1.');
        }

        // the plugin of the bootstrap
        update_site_option('active_sitewide_plugins', [plugin_basename(dirname(__DIR__) . '/wordpress-icu-i18n-translator.php') => time()]);

        try {
            $third = wpmu_create_blog('example.org', '/third/', 'Third', 1);
            $this->assertIsInt($third);
            $this->assertSame(self::TABLES, $this->tablesOf("wptests_{$third}_"));

            switch_to_blog($third);
            (new Installer($this->wpdb))->uninstall();
            restore_current_blog();
            wp_delete_site($third);
        } finally {
            delete_site_option('active_sitewide_plugins');
        }
    }

    /**
     * @return list<string> the translator's tables under a prefix, in the order of TABLES
     */
    private function tablesOf(string $prefix): array
    {
        $found = [];

        foreach (self::TABLES as $table) {
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $prefix . $table)) === $prefix . $table) {
                $found[] = $table;
            }
        }

        return $found;
    }
}
