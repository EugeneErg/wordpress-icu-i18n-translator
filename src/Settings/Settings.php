<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Settings;

use Closure;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ProviderCatalog;

use function constant;
use function defined;
use function is_string;

/**
 * The settings of the providers: a constant of wp-config.php, else what the settings page stored. A constant
 * wins, and its field on the page is locked.
 */
final readonly class Settings
{
    /**
     * @var Closure(string): (string|null)
     */
    private Closure $constant;

    /**
     * @param Closure(string): (string|null)|null $constant a constant by name; those of wp-config.php by default
     */
    public function __construct(
        public SettingsStore $store,
        private SecretBox $box = new SecretBox(),
        Closure|null $constant = null,
    ) {
        $this->constant = $constant ?? static function (string $name): string|null {
            $value = defined($name) ? constant($name) : null;

            return is_string($value) && $value !== '' ? $value : null;
        };
    }

    public static function isSecret(string $name): bool
    {
        foreach (ProviderCatalog::all() as $definition) {
            foreach ($definition->fields as $field) {
                if ($field->setting === $name) {
                    return $field->secret;
                }
            }
        }

        return false;
    }

    /**
     * The value a provider is made with.
     */
    public function value(string $name): string|null
    {
        return ($this->constant)($name) ?? $this->stored($name);
    }

    /**
     * Whether wp-config.php sets it: the page cannot change it.
     */
    public function inConfig(string $name): bool
    {
        return ($this->constant)($name) !== null;
    }

    /**
     * What the page stored, opened when it is a key.
     */
    public function stored(string $name): string|null
    {
        $value = $this->store->all()[$name] ?? null;

        return $value !== null && self::isSecret($name) ? $this->box->open($value) : $value;
    }

    /**
     * Whether a key was stored but cannot be opened: the salts of wp-config.php changed.
     */
    public function unreadable(string $name): bool
    {
        return isset($this->store->all()[$name]) && $this->stored($name) === null;
    }

    /**
     * Stores the page's values; null removes one, "" is kept (no provider chosen). A key is sealed.
     *
     * @param array<string, string|null> $values
     */
    public function save(array $values): void
    {
        $stored = $this->store->all();

        foreach ($values as $name => $value) {
            if ($value === null) {
                unset($stored[$name]);
            } else {
                $stored[$name] = self::isSecret($name) ? $this->box->seal($value) : $value;
            }
        }

        $this->store->save($stored);
    }
}
