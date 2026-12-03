<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Settings;

use function delete_option;
use function delete_site_option;
use function get_option;
use function get_site_option;
use function is_array;
use function is_string;
use function update_option;
use function update_site_option;

/**
 * Where the settings page keeps its values: an option of the site, or of the network when the plugin is active
 * for the network — one set of keys for every site of it.
 */
final readonly class SettingsStore
{
    public const OPTION = 'icu_i18n_translator_settings';

    public function __construct(public bool $network = false)
    {
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        $stored = $this->network ? get_site_option(self::OPTION, []) : get_option(self::OPTION, []);
        $values = [];

        foreach (is_array($stored) ? $stored : [] as $name => $value) {
            if (is_string($value)) {
                $values[(string) $name] = $value;
            }
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    public function save(array $values): void
    {
        $this->network ? update_site_option(self::OPTION, $values) : update_option(self::OPTION, $values, false);
    }

    public function delete(): void
    {
        $this->network ? delete_site_option(self::OPTION) : delete_option(self::OPTION);
    }
}
