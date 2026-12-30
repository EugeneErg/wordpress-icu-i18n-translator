<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Cli;

use Doctrine\DBAL\Exception as DatabaseError;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\SyncIcuI18nTranslator\SyncedFile;
use EugeneErg\SyncIcuI18nTranslator\SyncReport;
use EugeneErg\SyncIcuI18nTranslator\SyncResult;
use EugeneErg\WordPressIcuI18nTranslator\Installer;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use InvalidArgumentException;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function explode;
use function get_available_languages;
use function is_dir;
use function is_string;
use function realpath;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * Translates gettext catalogs of plugins and themes, keeping what people wrote.
 */
final readonly class Command
{
    public function __construct(private Services $services, private Installer $installer, private Output $output = new WpCliOutput())
    {
    }

    /**
     * @return list<string> what an option lists, separated by commas
     */
    private static function listed(string $option): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $option)), static fn (string $value): bool => $value !== ''));
    }

    /**
     * Translates the .pot of a plugin or theme into .po, .mo and .l10n.php files and the JSON of its scripts.
     *
     * A text a person translated in a .po file stays; a new one is translated by the providers and marked
     * fuzzy, for review. The .mo, .l10n.php and JSON files are written anew from the .po.
     *
     * ## OPTIONS
     *
     * <path>
     * : The folder of the plugin or theme.
     *
     * [--locale=<locales>]
     * : The languages to write, separated by commas. Default: the languages installed on the site.
     *
     * [--source=<locale>]
     * : The language of the .pot.
     * ---
     * default: en_US
     * ---
     *
     * [--dry-run]
     * : List the files that would be written; translate nothing.
     *
     * [--show-machine]
     * : List the texts a provider translated.
     *
     * [--retranslate=<words>]
     * : Translate the texts with these words, separated by commas, again. What people wrote stays.
     *
     * ## EXAMPLES
     *
     *     wp icu-i18n sync wp-content/plugins/shop --locale=de_DE,fr_FR
     *
     * @param list<string> $args
     * @param array<string, bool|string> $assoc
     */
    public function sync(array $args, array $assoc = []): void
    {
        $root = realpath($args[0] ?? '');

        if ($root === false || !is_dir($root)) {
            $this->output->error(sprintf('"%s" is not a folder.', $args[0] ?? ''));
        }

        $locales = isset($assoc['locale']) && is_string($assoc['locale']) ? self::listed($assoc['locale']) : array_values(get_available_languages());
        $retranslate = isset($assoc['retranslate']) && is_string($assoc['retranslate']) ? self::listed($assoc['retranslate']) : [];

        if ($locales === []) {
            $this->output->error('Nothing to do: pass --locale, or install a language on the site.');
        }

        $source = isset($assoc['source']) && is_string($assoc['source']) && $assoc['source'] !== '' ? $assoc['source'] : 'en_US';
        $dryRun = isset($assoc['dry-run']) && $assoc['dry-run'] !== false;

        try {
            if (!$dryRun) {
                $this->installer->install(); // WordPress updates a plugin without activating it again
            }

            $result = $this->services->sync($root, new OutputLogger($this->output))->sync($source, $locales, $dryRun, $retranslate);
        } catch (DatabaseError|InvalidArgumentException|TranslatorExceptionInterface $exception) {
            $this->output->error($exception->getMessage() . ($exception instanceof UnexpectedTranslateDirectionException && $this->services->providers() === []
                ? ' Set one up on the settings page, or add it with the "' . Services::PROVIDERS . '" filter.'
                : ''));
        }

        // the paths as the author of the plugin knows them: inside its folder
        $relative = static fn (string $path): string => str_starts_with($path, $root . '/') ? substr($path, strlen($root) + 1) : $path;
        $report = SyncReport::of(
            new SyncResult(
                array_map(static fn (SyncedFile $file): SyncedFile => new SyncedFile($relative($file->path), $file->action, $file->machineKeys, $file->unwritten), $result->files),
                array_combine(array_map($relative, array_keys($result->skipped)), $result->skipped),
                retranslated: $result->retranslated,
            ),
            $dryRun,
            isset($assoc['show-machine']) && $assoc['show-machine'] !== false,
        );

        foreach ($report->lines as $line) {
            $this->output->line($line);
        }

        foreach ($report->warnings as $warning) {
            $this->output->warning($warning);
        }

        if ($report->summary !== null) {
            $this->output->success($report->summary);
        }

        if ($report->error !== null) {
            $this->output->error($report->error);
        }
    }

    /**
     * Creates the plugin's tables of the site, or brings them up to date.
     *
     * Activation makes them, and "wp icu-i18n sync" too when they are missing or of an older version.
     *
     * @param list<string> $args
     * @param array<string, bool|string> $assoc
     */
    public function install(array $args = [], array $assoc = []): void
    {
        try {
            $statements = $this->installer->install();
        } catch (DatabaseError|TranslatorExceptionInterface $exception) {
            $this->output->error($exception->getMessage());
        }

        $this->output->success($statements === [] ? 'The tables are up to date.' : count($statements) . ' statement(s) run: the tables are up to date.');
    }
}
