<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Cli;

use Doctrine\DBAL\Exception as DatabaseError;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\SyncIcuI18nTranslator\SyncAction;
use EugeneErg\SyncIcuI18nTranslator\SyncedFile;
use EugeneErg\WordPressIcuI18nTranslator\Installer;
use EugeneErg\WordPressIcuI18nTranslator\Services;
use InvalidArgumentException;

use function array_filter;
use function array_map;
use function array_sum;
use function array_values;
use function count;
use function explode;
use function get_available_languages;
use function implode;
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

        $locales = isset($assoc['locale']) && is_string($assoc['locale'])
            ? array_values(array_filter(array_map(trim(...), explode(',', $assoc['locale'])), static fn (string $locale): bool => $locale !== ''))
            : array_values(get_available_languages());

        if ($locales === []) {
            $this->output->error('Nothing to do: pass --locale, or install a language on the site.');
        }

        $source = isset($assoc['source']) && is_string($assoc['source']) && $assoc['source'] !== '' ? $assoc['source'] : 'en_US';
        $dryRun = isset($assoc['dry-run']) && $assoc['dry-run'] !== false;

        try {
            $results = $this->services->sync($root)->sync($source, $locales, $dryRun);
        } catch (DatabaseError|InvalidArgumentException|TranslatorExceptionInterface $exception) {
            $this->output->error($exception->getMessage() . ($exception instanceof UnexpectedTranslateDirectionException && $this->services->providers() === []
                ? ' No provider translates new texts: add one with the "' . Services::PROVIDERS . '" filter.'
                : ''));
        }

        foreach ($results as $result) {
            $machine = count($result->machineKeys);
            $path = str_starts_with($result->path, $root . '/') ? substr($result->path, strlen($root) + 1) : $result->path;
            $this->output->line(sprintf('%-9s %s%s', ($dryRun ? 'would be ' : '') . $result->action->value, $path, $machine === 0 ? '' : " ({$machine} machine)"));

            if ($machine > 0 && isset($assoc['show-machine']) && $assoc['show-machine'] !== false) {
                $this->output->line('          ' . implode(', ', $result->machineKeys));
            }
        }

        if (!$dryRun) {
            $written = count(array_filter($results, static fn (SyncedFile $result): bool => $result->action !== SyncAction::Unchanged));
            $machine = array_sum(array_map(static fn (SyncedFile $result): int => count($result->machineKeys), $results));
            $this->output->success("{$written} file(s) written; {$machine} text(s) translated by a provider" . ($machine > 0 ? ': review them (--show-machine).' : '.'));
        }
    }

    /**
     * Creates the plugin's tables of the site, or brings them up to date.
     *
     * Activation makes them; this is for a site where the plugin is loaded without being activated
     * (a must-use plugin, Composer) and after an update.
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
