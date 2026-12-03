<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Providers;

/**
 * A setting of a provider: a constant of wp-config.php, or a field of the settings page under the same name.
 */
final readonly class ProviderField
{
    /**
     * @param string $setting the name of the constant and of the stored setting: ICU_I18N_DEEPL_KEY
     * @param bool $secret a key: kept encrypted, never shown again
     */
    public function __construct(
        public string $setting,
        public string $label,
        public bool $secret = false,
        public bool $required = true,
        public string $hint = '',
    ) {
    }
}
