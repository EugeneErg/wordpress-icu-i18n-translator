<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator;

use Doctrine\DBAL\Exception;
use EugeneErg\WordPressIcuI18nTranslator\Database\WordPressDatabase;
use EugeneErg\WordPressIcuI18nTranslator\Settings\SettingsStore;
use wpdb;

use function array_reverse;
use function get_sites;
use function is_multisite;
use function restore_current_blog;
use function switch_to_blog;

/**
 * The plugin's tables: made on activation — on every site of a network when activated for the network, and
 * on each site made later — brought up to date by "wp icu-i18n sync" and "wp icu-i18n install", dropped on uninstall.
 */
final readonly class Installer
{
    private WordPressDatabase $database;

    public function __construct(private wpdb $wpdb)
    {
        $this->database = new WordPressDatabase($wpdb);
    }

    /**
     * Creates the missing tables of the current site and brings the others up to date.
     *
     * @return list<string> the statements run
     *
     * @throws Exception
     */
    public function install(): array
    {
        $storage = $this->database->storage();

        return $this->database->schema($storage)->install($storage->connection);
    }

    /**
     * Drops the tables of the current site, and the translations in them, and its settings.
     */
    public function uninstall(): void
    {
        $tables = $this->database->storage()->tables;

        // the links and the keys first: they refer to the others
        foreach (array_reverse($tables->all()) as $table) {
            $this->wpdb->query("DROP TABLE IF EXISTS `{$table}`");
        }

        (new SettingsStore())->delete();
    }

    /**
     * The activation hook.
     *
     * @throws Exception
     */
    public function activate(bool $networkWide = false): void
    {
        if ($networkWide && is_multisite()) {
            $this->onEverySite($this->install(...));
        } else {
            $this->install();
        }
    }

    /**
     * For a site made in a network the plugin is active for.
     *
     * @throws Exception
     */
    public function installOn(int $site): void
    {
        switch_to_blog($site);

        try {
            $this->install();
        } finally {
            restore_current_blog();
        }
    }

    /**
     * The uninstall hook: the tables and the settings of every site go, and of the network.
     */
    public function uninstallEverywhere(): void
    {
        if (is_multisite()) {
            $this->onEverySite($this->uninstall(...));
            (new SettingsStore(network: true))->delete();
        } else {
            $this->uninstall();
        }
    }

    /**
     * @param callable(): mixed $action
     */
    private function onEverySite(callable $action): void
    {
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
            switch_to_blog($site);

            try {
                $action();
            } finally {
                restore_current_blog();
            }
        }
    }
}
