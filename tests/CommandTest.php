<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\L10nPhpFormatterIcuI18nTranslator\L10n\L10nFile;
use EugeneErg\MoFormatterIcuI18nTranslator\Mo\MoFile;
use EugeneErg\WordPressIcuI18nTranslator\Cli\Command;
use EugeneErg\WordPressIcuI18nTranslator\Installer;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

use function count;
use function sprintf;

/**
 * "wp icu-i18n sync" and "install" on a plugin folder, in WordPress, on its database.
 *
 * @internal
 */
final class CommandTest extends TestCase
{
    private const POT = <<<'EOD'
        msgid ""
        msgstr ""
        "Content-Type: text/plain; charset=UTF-8\n"

        #: build/index.js:3
        msgid "Hello"
        msgstr ""

        #. translators: %d: how many items are in the cart
        #: cart.php:12
        #, php-format
        msgid "%d item"
        msgid_plural "%d items"
        msgstr[0] ""
        msgstr[1] ""

        EOD;

    private string $plugin;

    private RecordingOutput $output;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plugin = sys_get_temp_dir() . '/icu-i18n-' . uniqid();
        mkdir($this->plugin . '/languages', 0o777, true);
        file_put_contents($this->plugin . '/languages/shop.pot', self::POT);
        $this->output = new RecordingOutput();
        add_filter(Services::PROVIDERS, static fn (array $providers): array => [...$providers, new DictionaryTranslator(['Hello' => 'Hallo', 'item' => 'Artikel', 'items' => 'Artikel', 'Bye' => 'Tschüss'])]);
    }

    protected function tearDown(): void
    {
        $files = glob($this->plugin . '/languages/*');

        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->plugin . '/languages');
        rmdir($this->plugin);
        parent::tearDown();
    }

    /**
     * The next provider translates, so without the warning nobody would learn of the wrong key; it fails for every
     * language and is told of once for each.
     */
    #[Test]
    public function aProviderThatFailsIsTold(): void
    {
        $failing = new class() implements TranslatorInterface {
            public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
            {
                throw new RuntimeException('wrong key');
            }

            public function translate(TranslationRequest $request): TranslationResult
            {
                throw new RuntimeException('never asked');
            }
        };
        add_filter(Services::PROVIDERS, static fn (array $providers): array => [$failing, ...$providers], 20);

        $this->command()->sync([$this->plugin], ['locale' => 'de_DE']);

        $this->assertCount(1, $this->output->warnings);
        $this->assertStringEndsWith(' failed (en to de_DE): wrong key', $this->output->warnings[0]);
        $this->assertCount(1, $this->output->successes);
    }

    #[Test]
    public function aPluginIsTranslatedIntoItsPoMoAndL10nPhpFiles(): void
    {
        $this->command()->sync([$this->plugin], ['locale' => 'de_DE, ', 'show-machine' => true]);

        $this->assertSame([
            'created   languages/shop-de_DE.po (2 machine)',
            '          Hello, %d item',
            'created   languages/shop-de_DE.mo',
            'created   languages/shop-de_DE.l10n.php',
            'created   languages/shop-de_DE-dfbff627e6c248bcb3b61d7d06da9ca9.json',
        ], $this->output->lines);
        $this->assertSame(['4 file(s) written; 2 text(s) by a provider to review (--show-machine).'], $this->output->successes);
        $po = (string) file_get_contents($this->plugin . '/languages/shop-de_DE.po');
        $this->assertStringContainsString("#, fuzzy\nmsgid \"Hello\"\nmsgstr \"Hallo\"", $po);
        $this->assertStringContainsString("#. translators: %d: how many items are in the cart\n#: cart.php:12\n#, fuzzy, php-format\nmsgid \"%d item\"", $po, 'what make-pot wrote for translators stays');
        $this->assertStringContainsString('"Language: de_DE\\n"', $po);
        $this->assertSame('Hallo', L10nFile::read((string) file_get_contents($this->plugin . '/languages/shop-de_DE.l10n.php'))->messages['Hello'] ?? null);
        $this->assertCount(3, MoFile::read((string) file_get_contents($this->plugin . '/languages/shop-de_DE.mo')), 'the header and both texts');

        foreach (['php', 'mo'] as $format) {
            add_filter('translation_file_format', static fn (): string => $format);
            $this->assertTrue(load_textdomain('shop', $this->plugin . '/languages/shop-de_DE.mo', 'de_DE'), "WordPress loads the {$format} file");
            $this->assertSame('Hallo', translate('Hello', 'shop'));
            $this->assertSame('5 Artikel', sprintf(_n('%d item', '%d items', 5, 'shop'), 5));
            unload_textdomain('shop');
            remove_all_filters('translation_file_format');
        }
    }

    #[Test]
    public function aSecondRunKeepsWhatIsThere(): void
    {
        $this->command()->sync([$this->plugin], ['locale' => 'de_DE']);
        $this->output = new RecordingOutput();

        $this->command()->sync([$this->plugin], ['locale' => 'de_DE']);

        $this->assertSame(['unchanged languages/shop-de_DE.po (2 machine)', 'unchanged languages/shop-de_DE.mo', 'unchanged languages/shop-de_DE.l10n.php', 'unchanged languages/shop-de_DE-dfbff627e6c248bcb3b61d7d06da9ca9.json'], $this->output->lines, 'still to be reviewed');
        $this->assertSame(['0 file(s) written; 2 text(s) by a provider to review (--show-machine).'], $this->output->successes);
    }

    #[Test]
    public function theWordsOfTheGlossaryAreTranslatedAgain(): void
    {
        $this->command()->sync([$this->plugin], ['locale' => 'de_DE']);
        add_filter(Services::GLOSSARY, static fn (): Glossary => new Glossary(['Hello']));
        $this->output = new RecordingOutput();

        $this->command()->sync([$this->plugin], ['locale' => 'de_DE', 'retranslate' => 'nothing, hello']);

        $this->assertStringContainsString("msgid \"Hello\"\nmsgstr \"Hello\"", (string) file_get_contents($this->plugin . '/languages/shop-de_DE.po'));
        $this->assertStringContainsString('Translated again: 1.', implode('', $this->output->successes));
    }

    #[Test]
    public function aGlossaryOfTheFilterMustBeOne(): void
    {
        add_filter(Services::GLOSSARY, static fn (): array => []);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The filter "icu_i18n_translator_glossary" must give a Glossary, array given.');

        (new Services($this->wpdb))->glossary();
    }

    #[Test]
    public function aTextNewInThePotIsAddedAsWordPressFlagsIt(): void
    {
        $this->command()->sync([$this->plugin], ['locale' => 'de_DE']);
        file_put_contents($this->plugin . '/languages/shop.pot', self::POT . "\n#: build/cart.js:4\n#, php-format\nmsgid \"Bye, %s\"\nmsgstr \"\"\n");

        $this->command()->sync([$this->plugin], ['locale' => 'de_DE']);

        // as msgmerge adds it: with its references, so its script gets a JSON
        $this->assertStringEndsWith("#: build/cart.js:4\n#, fuzzy, php-format\nmsgid \"Bye, %s\"\nmsgstr \"Tschüss, %s\"\n", (string) file_get_contents($this->plugin . '/languages/shop-de_DE.po'));
        $this->assertFileExists($this->plugin . '/languages/shop-de_DE-' . md5('build/cart.js') . '.json');
    }

    #[Test]
    public function aDryRunWritesNothing(): void
    {
        $this->command()->sync([$this->plugin], ['locale' => 'de_DE,fr_FR', 'source' => 'en', 'dry-run' => true]);

        $this->assertSame([
            'would be created languages/shop-de_DE.po',
            'would be created languages/shop-de_DE.mo',
            'would be created languages/shop-de_DE.l10n.php',
            'would be created languages/shop-fr_FR.po',
            'would be created languages/shop-fr_FR.mo',
            'would be created languages/shop-fr_FR.l10n.php',
        ], $this->output->lines);
        $this->assertSame([], $this->output->successes);
        $this->assertFileDoesNotExist($this->plugin . '/languages/shop-de_DE.po');
    }

    /**
     * WordPress updates a plugin without activating it again.
     */
    #[Test]
    public function aSyncBringsTheTablesUpToDate(): void
    {
        $this->installer->uninstall();

        $this->command()->sync([$this->plugin], ['locale' => 'de_DE']);

        $this->assertFileExists($this->plugin . '/languages/shop-de_DE.po');
        $this->assertSame([], $this->installer->install(), 'nothing left to do');
    }

    #[Test]
    public function theLanguagesOfTheSiteAreTheDefault(): void
    {
        add_filter('get_available_languages', static fn (): array => ['de_DE']);

        $this->command()->sync([$this->plugin]);

        $this->assertFileExists($this->plugin . '/languages/shop-de_DE.po');
    }

    #[Test]
    public function whatCannotBeDoneIsSaid(): void
    {
        $this->assertFails(fn () => $this->command()->sync(['/no/such/folder'], ['locale' => 'de_DE']), '"/no/such/folder" is not a folder.');

        add_filter('get_available_languages', '__return_empty_array');
        $this->assertFails(fn () => $this->command()->sync([$this->plugin]), 'Nothing to do: pass --locale, or install a language on the site.');

        remove_all_filters(Services::PROVIDERS);
        $this->assertFails(fn () => $this->command()->sync([$this->plugin], ['locale' => 'de_DE']), 'No provider translates from "en" into "de_DE". Set one up on the settings page, or add it with the "icu_i18n_translator_providers" filter.');

        add_filter(Services::PATTERNS, static fn (): string => 'not a list');
        $this->assertFails(fn () => $this->command()->sync([$this->plugin], ['locale' => 'de_DE']), 'The filter "icu_i18n_translator_patterns" must give an array, string given.');
    }

    #[Test]
    public function translationsLeftOutFailTheCommand(): void
    {
        remove_all_filters(Services::PROVIDERS);
        add_filter(Services::PROVIDERS, static fn (): array => [new class() implements TranslatorInterface {
            public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
            {
                return true;
            }

            public function translate(TranslationRequest $request): TranslationResult
            {
                return new TranslationResult([]);
            }
        }]);

        $this->assertFails(
            fn () => $this->command()->sync([$this->plugin], ['locale' => 'de_DE']),
            '6 translation(s) were left out: write them into the files by hand, the next sync keeps what you write.',
        );
        $this->assertStringStartsWith('Not written: Hello of languages/shop-de_DE.po — ', $this->output->warnings[0]);
    }

    #[Test]
    public function installSaysWhatItDid(): void
    {
        $this->command()->install();
        $this->installer->uninstall();
        $this->command()->install();

        $this->assertSame('The tables are up to date.', $this->output->successes[0] ?? null);
        $this->assertMatchesRegularExpression('/^\\d+ statement\\(s\\) run: the tables are up to date\\.$/', $this->output->successes[1] ?? '');

        $command = new Command(new Services($this->wpdb), new Installer(new DatabaseAt(false)), $this->output);
        $this->assertFails(static fn () => $command->install(), 'DB_HOST of wp-config.php is not a host the translator can connect to.');

        $command = new Command(new Services($this->wpdb), new Installer(new DatabaseAt(['localhost', null, '/no/such.sock', false])), $this->output);
        $this->assertFails(static fn () => $command->install(), null);
        $this->assertStringContainsString('No such file or directory', $this->output->errors[1] ?? '', 'the socket of DB_HOST is used');

        $command = new Command(new Services($this->wpdb), new Installer(new DatabaseAt(['127.0.0.1', 1, null, false])), $this->output);
        $this->assertFails(static fn () => $command->install(), null);
        $this->assertStringContainsString('Connection refused', $this->output->errors[2] ?? '', 'the port of DB_HOST is used');
    }

    private function command(): Command
    {
        return new Command(new Services($this->wpdb), new Installer($this->wpdb), $this->output);
    }

    /**
     * @param callable(): mixed $run
     */
    /**
     * @param callable(): mixed $run
     * @param string|null $message what the command said, if it is to be compared as a whole
     */
    private function assertFails(callable $run, string|null $message): void
    {
        $this->assertSame(RecordingOutput::FAILED, self::thrown($run, RuntimeException::class)->getMessage());

        if ($message !== null) {
            $this->assertSame($message, $this->output->errors[count($this->output->errors) - 1] ?? null);
        }
    }
}
