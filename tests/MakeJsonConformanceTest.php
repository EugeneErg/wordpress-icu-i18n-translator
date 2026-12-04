<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Scripts\ScriptTranslations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_diff_key;
use function array_flip;
use function basename;
use function dirname;
use function escapeshellarg;
use function exec;
use function file_get_contents;
use function glob;
use function implode;
use function json_decode;
use function ksort;
use function md5;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

use const JSON_THROW_ON_ERROR;

/**
 * The JSON of scripts against `wp i18n make-json` itself, on a .po with every case: where they differ, the
 * difference is listed here with why ours is the one WordPress loads.
 *
 * @internal
 */
final class MakeJsonConformanceTest extends TestCase
{
    private const PO = __DIR__ . '/fixtures/make-json/shop-de_DE.po';

    /**
     * @param array<int|string, string> $files
     *
     * @return array<int|string, array<mixed>> the texts of each file, by file name
     */
    private static function texts(array $files): array
    {
        $texts = [];

        foreach ($files as $name => $json) {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            $locale = $data['locale_data'] ?? null;
            self::assertIsArray($locale);
            $messages = $locale['messages'] ?? null;
            self::assertIsArray($messages);
            $texts[$name] = $messages;
        }

        ksort($texts);

        return $texts;
    }

    /**
     * @return array<string, string> what make-json wrote, by file name
     */
    private static function makeJson(): array
    {
        $folder = sys_get_temp_dir() . '/make-json-' . uniqid();
        mkdir($folder);
        $wp = dirname(__DIR__) . '/vendor/bin/wp';
        exec(escapeshellarg($wp) . ' i18n make-json ' . escapeshellarg(self::PO) . ' ' . escapeshellarg($folder) . ' --allow-root 2>&1', $output, $code);
        self::assertSame(0, $code, implode("\n", $output));
        $files = [];

        $found = glob($folder . '/*.json');

        foreach ($found === false ? [] : $found as $file) {
            $files[basename($file)] = (string) file_get_contents($file);
            unlink($file);
        }

        rmdir($folder);

        return $files;
    }

    private static function json(string $script): string
    {
        return 'shop-de_DE-' . md5($script) . '.json';
    }

    #[Test]
    public function theSameTextsAsMakeJson(): void
    {
        $theirs = self::texts(self::makeJson());
        $ours = self::texts((new ScriptTranslations())->files('shop-de_DE.po', (string) file_get_contents(self::PO), null, 'de_DE'));

        // make-json hashes "./build/admin.js" as written, a path WordPress never asks for; and it splits a name
        // with a space wrapped in U+2068/U+2069, as gettext writes it, at the space
        $this->assertArrayHasKey(self::json('./build/admin.js'), $theirs);
        $this->assertArrayHasKey('shop-de_DE-' . md5("\u{2068}build/my") . '.json', $theirs);
        $renamed = [self::json('build/admin.js') => $theirs[self::json('./build/admin.js')], self::json('build/my script.js') => $theirs['shop-de_DE-' . md5("\u{2068}build/my") . '.json']];
        ksort($renamed);
        $this->assertSame($renamed, array_diff_key($ours, $theirs), 'the same texts, under the names WordPress loads');

        // make-json writes an untranslated text as "" and a plural with a form missing; @wordpress/i18n shows
        // the source for an empty form, so ours leaves them out and a plural is never half translated
        $index = self::json('build/index.js');
        $this->assertSame([''], $theirs[$index]['Not translated'] ?? null);
        $this->assertSame(['Hälfte'], $theirs[$index]['Half'] ?? null);
        $this->assertSame(array_diff_key($theirs[$index], array_flip(['Not translated', 'Half'])), $ours[$index] ?? null);
        $this->assertSame($theirs[self::json('build/sub/dir/x.js')], $ours[self::json('build/sub/dir/x.js')] ?? null);
        $this->assertCount(4, $ours);
    }
}
