<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Scripts;

use EugeneErg\PoFormatterIcuI18nTranslator\Exceptions\PoException;
use EugeneErg\PoFormatterIcuI18nTranslator\Gettext\PluralForms;
use EugeneErg\PoFormatterIcuI18nTranslator\Po\Block;
use EugeneErg\PoFormatterIcuI18nTranslator\Po\Entry;
use EugeneErg\PoFormatterIcuI18nTranslator\Po\PoReader;
use EugeneErg\SyncIcuI18nTranslator\DerivedFiles;
use EugeneErg\SyncIcuI18nTranslator\SyncException;

use function array_map;
use function array_values;
use function explode;
use function in_array;
use function json_encode;
use function ksort;
use function md5;
use function pathinfo;
use function preg_match_all;
use function preg_replace;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strrpos;
use function substr;
use function trim;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PATHINFO_EXTENSION;
use const PREG_SET_ORDER;
use const SORT_STRING;

/**
 * The translations of scripts, as `wp i18n make-json` writes them: for every script the texts of a .po come
 * from, a JED 1.x JSON of its translated texts beside the .po, named {domain}-{locale}-{md5 of the script}.json,
 * which wp_set_script_translations() loads with the folder of the .po.
 *
 * The scripts of a text are taken from the references ("#:") of the template (.pot) when there is one — the
 * .po keeps the references of the time it was made — else from the .po. A script is a path relative to the
 * plugin or theme, as make-pot writes it; a minified one (.min.js) is known by its unminified name, as
 * WordPress does. The texts stay in the .po and .mo as well.
 */
final readonly class ScriptTranslations implements DerivedFiles
{
    /**
     * A file name of a reference: wrapped in U+2068 and U+2069 when it has spaces, then an optional line.
     */
    private const REFERENCE = '/\\x{2068}([^\\x{2069}]*)\\x{2069}(?::\\d+)?|(\\S+)/u';

    /**
     * @param string|null $domain the text domain, when the name of the .po does not start with it: the JSON
     *                            files are {domain}-{locale}-….json beside the .po, as WordPress looks for them;
     *                            null for {domain}-{locale}.po, whose name they take
     * @param bool $machine whether the texts a provider translated (fuzzy) are written, as the .mo writes them
     * @param list<string> $extensions the extensions of scripts, without the dot
     */
    public function __construct(
        private string|null $domain = null,
        private bool $machine = true,
        private array $extensions = ['js'],
        private PoReader $reader = new PoReader(),
    ) {
    }

    /**
     * The headers of the header entry of a file.
     *
     * @param list<Block> $blocks
     *
     * @return array<string, string>
     */
    private static function headers(array $blocks): array
    {
        $headers = [];

        foreach ($blocks as $block) {
            if ($block->entry?->isHeader() !== true) {
                continue;
            }

            foreach (explode("\n", $block->entry->msgstr[0] ?? '') as $line) {
                $parts = explode(':', $line, 2);

                if (isset($parts[1])) {
                    $headers[trim($parts[0])] = trim($parts[1]);
                }
            }
        }

        return $headers;
    }

    /**
     * The files a reference line names.
     *
     * @return list<string>
     */
    private static function referenced(string $comment): array
    {
        preg_match_all(self::REFERENCE, substr($comment, 2), $matches, PREG_SET_ORDER);

        return array_map(
            static fn (array $match): string => ($match[1] ?? '') !== '' ? $match[1] : (string) preg_replace('/:\\d+\\z/', '', $match[2] ?? ''),
            $matches,
        );
    }

    /**
     * The name WordPress knows a script by: its path with "/", without "./", a minified one unminified.
     */
    private static function script(string $file): string
    {
        $file = (string) preg_replace('#\\A(\\./)+#', '', str_replace('\\', '/', $file));

        return str_ends_with($file, '.min.js') ? substr($file, 0, -strlen('.min.js')) . '.js' : $file;
    }

    /**
     * @throws SyncException
     */
    public function files(string $path, string $content, string|null $template, string $locale): array
    {
        try {
            $blocks = $this->reader->read($content);
            $references = $template === null ? $blocks : $this->reader->read($template);
        } catch (PoException $exception) {
            throw new SyncException('Cannot make the translations of scripts of ' . $path . ': ' . $exception->getMessage(), 0, $exception);
        }

        $texts = $this->texts($blocks);
        $scripts = [];

        foreach ($references as $block) {
            $entry = $block->entry;

            if ($entry === null || !isset($texts[$entry->key()])) {
                continue;
            }

            foreach ($this->scripts($entry) as $script) {
                $scripts[$script][$entry->key()] = $texts[$entry->key()];
            }
        }

        $headers = self::headers($blocks);
        $base = $this->domain === null
            ? (str_ends_with($path, '.po') ? substr($path, 0, -3) : $path)
            : (str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/') + 1) : '') . $this->domain . '-' . $locale;
        $files = [];

        foreach ($scripts as $script => $messages) {
            $files[$base . '-' . md5($script) . '.json'] = $this->json($script, $messages, $headers, $locale);
        }

        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * The texts of a file a script shows: those a person translated, and with $machine those a provider did.
     *
     * @param list<Block> $blocks
     *
     * @return array<string, list<string>> the forms of each text by key
     */
    private function texts(array $blocks): array
    {
        $texts = [];

        foreach ($blocks as $block) {
            $entry = $block->entry;

            if ($entry !== null && !$entry->isHeader() && ($entry->isTranslated() || ($this->machine && $entry->isMachine()))) {
                $texts[$entry->key()] = array_values($entry->msgstr);
            }
        }

        return $texts;
    }

    /**
     * The scripts an entry is in.
     *
     * @return list<string>
     */
    private function scripts(Entry $entry): array
    {
        $scripts = [];

        foreach ($entry->comments as $comment) {
            if (!str_starts_with($comment, '#:')) {
                continue;
            }

            foreach (self::referenced($comment) as $file) {
                $script = self::script($file);

                if (in_array(pathinfo($script, PATHINFO_EXTENSION), $this->extensions, true) && !in_array($script, $scripts, true)) {
                    $scripts[] = $script;
                }
            }
        }

        return $scripts;
    }

    /**
     * @param array<string, list<string>> $messages
     * @param array<string, string> $headers
     */
    private function json(string $script, array $messages, array $headers, string $locale): string
    {
        $language = $headers['Language'] ?? $locale;
        $forms = $headers['Plural-Forms'] ?? PluralForms::forLanguage($language)?->header();
        $head = ['domain' => 'messages', 'lang' => $language, ...($forms === null ? [] : ['plural-forms' => $forms])];
        $data = isset($headers['PO-Revision-Date']) ? ['translation-revision-date' => $headers['PO-Revision-Date']] : [];

        return json_encode([
            ...$data,
            'generator' => 'eugene-erg/wordpress-icu-i18n-translator',
            'source' => $script,
            'domain' => 'messages',
            'locale_data' => ['messages' => ['' => $head, ...$messages]],
        ], JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    }
}
