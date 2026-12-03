<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\SyncIcuI18nTranslator\SyncException;
use EugeneErg\WordPressIcuI18nTranslator\Scripts\ScriptTranslations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function file_put_contents;
use function json_decode;
use function md5;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const JSON_THROW_ON_ERROR;

/**
 * The JSON translations of scripts, as make-json writes them and WordPress loads them.
 *
 * @internal
 */
final class ScriptTranslationsTest extends TestCase
{
    private const POT = <<<'EOD'
        msgid ""
        msgstr ""

        #: build/index.min.js:1 src/Cart.php:12
        msgid "Hello"
        msgstr ""

        #: build/index.js:3
        #: ./build/admin.js:7
        msgctxt "button"
        msgid "Save"
        msgstr ""

        #: build/index.js:5
        msgid "%d item"
        msgid_plural "%d items"
        msgstr[0] ""
        msgstr[1] ""

        #: ⁨build/my script.js⁩:2 build/style.css:1
        msgid "Bye"
        msgstr ""

        #: build/index.js:9
        msgid "Not translated"
        msgstr ""

        #: cart.php:1
        msgid "Only in PHP"
        msgstr ""

        EOD;

    private const PO = <<<'EOD'
        msgid ""
        msgstr ""
        "Language: de_DE\n"
        "PO-Revision-Date: 2026-12-03 10:00+0000\n"
        "Plural-Forms: nplurals=2; plural=(n != 1);\n"

        #: build/old.js:1
        msgid "Hello"
        msgstr "Hallo"

        msgctxt "button"
        msgid "Save"
        msgstr "Speichern"

        #, fuzzy
        msgid "%d item"
        msgid_plural "%d items"
        msgstr[0] "%d Artikel"
        msgstr[1] "%d Artikel"

        msgid "Bye"
        msgstr "Tschüss"

        msgid "Not translated"
        msgstr ""

        msgid "Only in PHP"
        msgstr "Nur in PHP"

        EOD;

    /**
     * @return array<mixed>
     */
    private static function decode(string $json): array
    {
        return (array) json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<mixed> the texts of a JSON, its header under ""
     */
    private static function messages(string $json): array
    {
        $data = self::decode($json)['locale_data'] ?? null;
        self::assertIsArray($data);
        $messages = $data['messages'] ?? null;
        self::assertIsArray($messages);

        return $messages;
    }

    private static function json(string $script): string
    {
        return 'languages/shop-de_DE-' . md5($script) . '.json';
    }

    #[Test]
    public function aJsonForEveryScriptOfTheTemplate(): void
    {
        $files = (new ScriptTranslations())->files('languages/shop-de_DE.po', self::PO, self::POT, 'de_DE');

        $this->assertEqualsCanonicalizing(
            [self::json('build/index.js'), self::json('build/admin.js'), self::json('build/my script.js')],
            array_keys($files),
            'a minified script by its own name, ./ dropped, a name with spaces; no CSS, no PHP, none of the .po',
        );
        $this->assertSame([
            'translation-revision-date' => '2026-12-03 10:00+0000',
            'generator' => 'eugene-erg/wordpress-icu-i18n-translator',
            'source' => 'build/index.js',
            'domain' => 'messages',
            'locale_data' => ['messages' => [
                '' => ['domain' => 'messages', 'lang' => 'de_DE', 'plural-forms' => 'nplurals=2; plural=(n != 1);'],
                'Hello' => ['Hallo'],
                "button\u{4}Save" => ['Speichern'],
                '%d item' => ['%d Artikel', '%d Artikel'],
            ]],
        ], self::decode($files[self::json('build/index.js')]));
        $this->assertStringContainsString('"Tschüss"', $files[self::json('build/my script.js')], 'unescaped, as make-json writes it');
    }

    #[Test]
    public function machineTextsCanBeLeftOut(): void
    {
        $files = (new ScriptTranslations(machine: false))->files('languages/shop-de_DE.po', self::PO, self::POT, 'de_DE');

        $this->assertArrayNotHasKey('%d item', self::messages($files[self::json('build/index.js')]));
    }

    #[Test]
    public function withoutATemplateTheReferencesOfThePo(): void
    {
        $files = (new ScriptTranslations())->files('languages/shop-de_DE.po', self::PO, null, 'de_DE');

        $this->assertSame([self::json('build/old.js')], array_keys($files));
    }

    #[Test]
    public function otherExtensionsAndHeadersFromTheLanguage(): void
    {
        $po = "msgid \"Hello\"\nmsgstr \"Привет\"\n";
        $pot = "#: src/app.ts:1 src/app.js:2\nmsgid \"Hello\"\nmsgstr \"\"\n";

        $files = (new ScriptTranslations(extensions: ['ts']))->files('i18n/ru', $po, $pot, 'ru_RU');

        $this->assertSame(['i18n/ru-' . md5('src/app.ts') . '.json'], array_keys($files), 'not a .po: its whole name');
        $data = self::decode($files['i18n/ru-' . md5('src/app.ts') . '.json']);
        $this->assertArrayNotHasKey('translation-revision-date', $data);
        $this->assertSame(
            ['domain' => 'messages', 'lang' => 'ru_RU', 'plural-forms' => 'nplurals=3; plural=(n % 10 == 1 && n % 100 != 11) ? 0 : ((n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? 1 : 2);'],
            self::messages($files['i18n/ru-' . md5('src/app.ts') . '.json'])[''] ?? null,
        );
        $this->assertSame(
            ['domain' => 'messages', 'lang' => 'xx'],
            self::messages((new ScriptTranslations())->files('xx.po', $po, "#: a.js\nmsgid \"Hello\"\nmsgstr \"\"\n", 'xx')['xx-' . md5('a.js') . '.json'] ?? '')[''] ?? null,
            'no plural forms for a language gettext does not know',
        );
    }

    #[Test]
    public function theDomainWhenThePoIsNotNamedAfterIt(): void
    {
        $po = "msgid \"Hello\"\nmsgstr \"Hallo\"\n";
        $pot = "#: a.js\nmsgid \"Hello\"\nmsgstr \"\"\n";

        $this->assertSame(['lang/theme-de_DE-' . md5('a.js') . '.json'], array_keys((new ScriptTranslations('theme'))->files('lang/de_DE.po', $po, $pot, 'de_DE')));
        $this->assertSame(['theme-de_DE-' . md5('a.js') . '.json'], array_keys((new ScriptTranslations('theme'))->files('de_DE.po', $po, $pot, 'de_DE')));
    }

    #[Test]
    public function aBrokenFileIsNamed(): void
    {
        $this->expectException(SyncException::class);
        $this->expectExceptionMessage('Cannot make the translations of scripts of languages/shop-de_DE.po: ');

        (new ScriptTranslations())->files('languages/shop-de_DE.po', 'msgid "Hello', null, 'de_DE');
    }

    #[Test]
    public function wordPressLoadsTheJsonOfAScript(): void
    {
        $folder = sys_get_temp_dir() . '/scripts-' . uniqid();
        mkdir($folder);
        $files = (new ScriptTranslations())->files('shop-de_DE.po', self::PO, self::POT, 'de_DE');
        $name = 'shop-de_DE-' . md5('build/index.js') . '.json';
        file_put_contents($folder . '/' . $name, $files[$name] ?? '');
        $switch = static fn (): string => 'de_DE';
        add_filter('determine_locale', $switch);

        try {
            $src = plugins_url('build/index.min.js', WP_PLUGIN_DIR . '/shop/shop.php');
            $this->assertNotSame('', $src);
            wp_register_script('shop-index', $src, [], '1.0');

            $this->assertSame($files[$name] ?? null, load_script_textdomain('shop-index', 'shop', $folder), 'the name WordPress looks for: the md5 of the unminified script');
        } finally {
            remove_filter('determine_locale', $switch);
            wp_deregister_script('shop-index');
            unlink($folder . '/' . $name);
            rmdir($folder);
        }
    }
}
