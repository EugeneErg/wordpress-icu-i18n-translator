<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator;

use Closure;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10nPhpFormatter;
use EugeneErg\MoFormatterIcuI18nTranslator\MoFormatter;
use EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use EugeneErg\SyncIcuI18nTranslator\DerivedFile;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;
use EugeneErg\WordPressIcuI18nTranslator\Cache\TransientCache;
use EugeneErg\WordPressIcuI18nTranslator\Database\WordPressDatabase;
use EugeneErg\WordPressIcuI18nTranslator\Http\WordPressHttpClient;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ConfiguredProviders;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ProviderSettingsException;
use EugeneErg\WordPressIcuI18nTranslator\Scripts\ScriptTranslations;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Psr\SimpleCache\CacheInterface;
use wpdb;

use function apply_filters;
use function get_debug_type;
use function is_array;

/**
 * The translator of the site, put together when a command runs, so the filters of every plugin are in
 * place by then:
 *
 * - "icu_i18n_translator_providers" — the machine translators, tried in order: those wp-config.php sets up;
 * - "icu_i18n_translator_formatters" — the file formats by name: po, mo and l10n.php by default;
 * - "icu_i18n_translator_patterns" — the files of a plugin or theme: languages/{domain}-{locale}.po from
 *   languages/{domain}.pot, with its .mo, .l10n.php and the JSON translations of its scripts.
 * - "icu_i18n_translator_glossary" — a Glossary: names no translation changes, and terms with one of their own.
 *
 * Each filter gets this object too: its HTTP client and cache are the ones a provider needs.
 */
final readonly class Services
{
    public const PROVIDERS = 'icu_i18n_translator_providers';

    public const FORMATTERS = 'icu_i18n_translator_formatters';

    public const GLOSSARY = 'icu_i18n_translator_glossary';

    public const PATTERNS = 'icu_i18n_translator_patterns';

    /**
     * @param Closure(string): (string|null)|null $setting a setting of wp-config.php by name; its constants by default
     */
    public function __construct(private wpdb $wpdb, private Closure|null $setting = null)
    {
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidArgumentException
     */
    private static function listOf(mixed $value, string $filter): array
    {
        return is_array($value) ? $value : throw new InvalidArgumentException("The filter \"{$filter}\" must give an array, " . get_debug_type($value) . ' given.');
    }

    public function translator(LoggerInterface $logger = new NullLogger()): Translator
    {
        return (new WordPressDatabase($this->wpdb))->storage()->translator($this->providers(), $this->formatters(), glossary: $this->glossary(), logger: $logger);
    }

    public function sync(string $root, LoggerInterface $logger = new NullLogger()): CatalogSync
    {
        return new CatalogSync($this->translator($logger), $root, $this->patterns($root));
    }

    /**
     * The providers wp-config.php sets up (ConfiguredProviders), then what the filter makes of them.
     *
     * @return list<MessageTranslatorInterface|TranslatorInterface>
     *
     * @throws InvalidArgumentException when a filter gives something else
     * @throws ProviderSettingsException when a provider of wp-config.php cannot be made
     */
    public function providers(): array
    {
        $providers = [];

        $configured = (new ConfiguredProviders($this->http(), $this->factory(), $this->cache(), $this->setting))->providers();

        foreach (self::listOf(apply_filters(self::PROVIDERS, $configured, $this), self::PROVIDERS) as $provider) {
            $providers[] = $provider instanceof TranslatorInterface || $provider instanceof MessageTranslatorInterface
                ? $provider
                : throw new InvalidArgumentException('A provider of "' . self::PROVIDERS . '" must implement TranslatorInterface or MessageTranslatorInterface, ' . get_debug_type($provider) . ' given.');
        }

        return $providers;
    }

    /**
     * @return array<string, FormatterInterface>
     *
     * @throws InvalidArgumentException when a filter gives something else
     */
    public function formatters(): array
    {
        // php-format, as WordPress's make-pot flags printf texts and Poedit and Loco check them
        $defaults = ['po' => new PoFormatter(printf: 'php-format'), 'mo' => new MoFormatter(), 'l10n.php' => new L10nPhpFormatter()];
        $formatters = [];

        foreach (self::listOf(apply_filters(self::FORMATTERS, $defaults, $this), self::FORMATTERS) as $name => $formatter) {
            $formatters[(string) $name] = $formatter instanceof FormatterInterface
                ? $formatter
                : throw new InvalidArgumentException("The formatter \"{$name}\" of \"" . self::FORMATTERS . '" must implement FormatterInterface, ' . get_debug_type($formatter) . ' given.');
        }

        return $formatters;
    }

    /**
     * @throws InvalidArgumentException when a filter gives something else
     */
    public function glossary(): Glossary
    {
        $glossary = apply_filters(self::GLOSSARY, new Glossary(), $this);

        return $glossary instanceof Glossary
            ? $glossary
            : throw new InvalidArgumentException('The filter "' . self::GLOSSARY . '" must give a Glossary, ' . get_debug_type($glossary) . ' given.');
    }

    /**
     * @return list<FilePattern>
     *
     * @throws InvalidArgumentException when a filter gives something else
     */
    public function patterns(string $root): array
    {
        $defaults = [
            new FilePattern('languages/{domain}-{locale}.po', 'po', '{domain}', 'languages/{domain}.pot', [
                new DerivedFile('languages/{domain}-{locale}.mo', 'mo'),
                new DerivedFile('languages/{domain}-{locale}.l10n.php', 'l10n.php'),
                new ScriptTranslations(),
            ]),
        ];
        $patterns = [];

        foreach (self::listOf(apply_filters(self::PATTERNS, $defaults, $root, $this), self::PATTERNS) as $pattern) {
            $patterns[] = $pattern instanceof FilePattern
                ? $pattern
                : throw new InvalidArgumentException('A pattern of "' . self::PATTERNS . '" must be a FilePattern, ' . get_debug_type($pattern) . ' given.');
        }

        return $patterns;
    }

    /**
     * A PSR-18 client over the HTTP API of WordPress, for a provider.
     */
    public function http(float $timeout = 60.0): ClientInterface
    {
        return new WordPressHttpClient($timeout);
    }

    /**
     * The PSR-17 factories of requests and streams a provider's client takes.
     */
    public function factory(): Psr17Factory
    {
        return new Psr17Factory();
    }

    /**
     * A PSR-16 cache in transients, for a provider's language lists.
     */
    public function cache(): CacheInterface
    {
        return new TransientCache();
    }
}
