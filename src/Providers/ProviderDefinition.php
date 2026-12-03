<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Providers;

/**
 * A provider the plugin can set up: its package and its settings, the first of which sets it up.
 */
final readonly class ProviderDefinition
{
    /**
     * @param class-string $class the class of its package, there when the package is installed
     * @param non-empty-list<ProviderField> $fields
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $class,
        public string $package,
        public array $fields,
    ) {
    }

    /**
     * The setting whose value says the provider is set up.
     */
    public function primary(): ProviderField
    {
        return $this->fields[0];
    }
}
