<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10nPhpFormatter;
use EugeneErg\MoFormatterIcuI18nTranslator\MoFormatter;
use EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter;
use EugeneErg\SyncIcuI18nTranslator\DerivedFile;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;
use EugeneErg\WordPressIcuI18nTranslator\Cache\TransientCache;
use EugeneErg\WordPressIcuI18nTranslator\Http\WordPressHttpClient;
use EugeneErg\WordPressIcuI18nTranslator\Scripts\ScriptTranslations;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * The translator put together from the filters.
 *
 * @internal
 */
final class ServicesTest extends TestCase
{
    #[Test]
    public function theDefaultsAreTheFilesOfWordPress(): void
    {
        $services = new Services($this->wpdb);

        $this->assertSame([], $services->providers());
        $this->assertSame(['po', 'mo', 'l10n.php'], array_keys($services->formatters()));
        $this->assertInstanceOf(PoFormatter::class, $services->formatters()['po']);
        $this->assertInstanceOf(MoFormatter::class, $services->formatters()['mo']);
        $this->assertInstanceOf(L10nPhpFormatter::class, $services->formatters()['l10n.php']);

        $pattern = $services->patterns('/plugin')[0] ?? null;
        $this->assertInstanceOf(FilePattern::class, $pattern);
        $this->assertSame('languages/{domain}-{locale}.po', $pattern->template);
        $this->assertSame('languages/{domain}.pot', $pattern->source);
        $this->assertEquals([
            new DerivedFile('languages/{domain}-{locale}.mo', 'mo'),
            new DerivedFile('languages/{domain}-{locale}.l10n.php', 'l10n.php'),
            new ScriptTranslations(),
        ], $pattern->derived);
    }

    #[Test]
    public function theFiltersAddAndGetTheServicesOfASite(): void
    {
        $given = [];
        add_filter(Services::PROVIDERS, static function (array $providers, Services $services) use (&$given): array {
            $given = [$services->http(10.0), $services->factory(), $services->cache()];

            return [...$providers, new DictionaryTranslator([])];
        }, 10, 2);
        add_filter(Services::FORMATTERS, static fn (array $formatters): array => ['po' => $formatters['po']]);
        add_filter(Services::PATTERNS, static fn (array $patterns, string $root): array => [new FilePattern("{$root}/{locale}/{domain}.po", 'po', '{domain}')], 10, 2);
        $services = new Services($this->wpdb);

        $this->assertInstanceOf(DictionaryTranslator::class, $services->providers()[0] ?? null);
        $this->assertSame(['po'], array_keys($services->formatters()));
        $this->assertSame('/plugin/{locale}/{domain}.po', ($services->patterns('/plugin')[0] ?? null)?->template);
        $this->assertInstanceOf(WordPressHttpClient::class, $given[0] ?? null);
        $this->assertInstanceOf(Psr17Factory::class, $given[1] ?? null);
        $this->assertInstanceOf(TransientCache::class, $given[2] ?? null);
        $this->assertSame(['po'], array_keys($services->sync('/plugin')->files('en') === [] ? ['po' => 1] : []), 'a sync of the root');
    }

    #[Test]
    public function whatAFilterGetsWrongIsSaid(): void
    {
        $services = new Services($this->wpdb);

        add_filter(Services::PROVIDERS, static fn (): array => [new stdClass()]);
        $this->assertRefused($services->providers(...), 'A provider of "icu_i18n_translator_providers" must implement TranslatorInterface or MessageTranslatorInterface, stdClass given.');

        add_filter(Services::FORMATTERS, static fn (): array => ['xml' => 'XmlFormatter']);
        $this->assertRefused($services->formatters(...), 'The formatter "xml" of "icu_i18n_translator_formatters" must implement FormatterInterface, string given.');

        add_filter(Services::PATTERNS, static fn (): array => ['languages/{locale}.po']);
        $this->assertRefused(static fn () => $services->patterns('/plugin'), 'A pattern of "icu_i18n_translator_patterns" must be a FilePattern, string given.');

        add_filter(Services::PROVIDERS, '__return_null', 20);
        $this->assertRefused($services->providers(...), 'The filter "icu_i18n_translator_providers" must give an array, null given.');
    }

    /**
     * @param callable(): mixed $call
     */
    private function assertRefused(callable $call, string $message): void
    {
        $this->assertSame($message, self::thrown($call, InvalidArgumentException::class)->getMessage());
    }
}
