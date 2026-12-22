<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Cli\WpCliOutput;
use EugeneErg\WordPressIcuI18nTranslator\Plugin;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use WP_CLI;
use WP_CLI\Dispatcher\CompositeCommand;
use WP_CLI\Dispatcher\Subcommand;
use WP_CLI\ExitException;
use WP_CLI\Loggers\Execution;

use function dirname;

/**
 * The plugin in WP-CLI: the command registered, its output in the terminal.
 *
 * @internal
 */
final class WpCliTest extends TestCase
{
    private Execution $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = new Execution();
        WP_CLI::set_logger($this->logger);
    }

    protected function tearDown(): void
    {
        $this->captureExit(false);
        parent::tearDown();
    }

    #[Test]
    public function thePluginRegistersItsCommandsUnderIcuI18n(): void
    {
        $root = WP_CLI::get_root_command();
        $this->assertInstanceOf(CompositeCommand::class, $root);
        $command = $root->get_subcommands()['icu-i18n'] ?? null;
        $this->assertInstanceOf(CompositeCommand::class, $command);
        $subcommands = $command->get_subcommands();
        $this->assertSame(['install', 'sync'], array_keys($subcommands));

        $sync = $subcommands['sync'];
        $this->assertInstanceOf(Subcommand::class, $sync);
        $this->assertSame('Translates the .pot of a plugin or theme into .po, .mo and .l10n.php files and the JSON of its scripts.', $sync->get_shortdesc());
        $this->assertStringContainsString('<path> [--locale=<locales>] [--source=<locale>] [--dry-run] [--show-machine]', $sync->get_synopsis());
    }

    #[Test]
    public function thePluginHooksIntoWordPress(): void
    {
        $file = dirname(__DIR__) . '/wordpress-icu-i18n-translator.php';
        $plugin = new Plugin($file, $this->wpdb);

        $plugin->boot(true, false);

        try {
            $this->assertSame(200, has_action('wp_initialize_site', [$plugin, 'initializeSite']));
            $this->assertTrue(has_action('activate_' . plugin_basename($file)));
        } finally {
            remove_action('wp_initialize_site', [$plugin, 'initializeSite'], 200);
        }
    }

    #[Test]
    public function theOutputGoesToTheTerminal(): void
    {
        $output = new WpCliOutput();
        $this->logger->ob_start();

        $output->line('created   languages/shop-de_DE.po');
        $output->warning('Not written: Hello');
        $output->success('1 file(s) written.');
        $this->captureExit(true);

        try {
            $output->error('"/x" is not a folder.');
        } catch (ExitException $exception) {
            $this->assertSame(1, $exception->getCode());
        } finally {
            $this->logger->ob_end();
        }

        $this->assertSame("created   languages/shop-de_DE.po\nSuccess: 1 file(s) written.\n", $this->logger->stdout);
        $this->assertSame("Warning: Not written: Hello\nError: \"/x\" is not a folder.\n", $this->logger->stderr);
    }

    /**
     * As WP_CLI::runcommand() does: an exit becomes an exception, so the test goes on.
     */
    private function captureExit(bool $capture): void
    {
        (new ReflectionProperty(WP_CLI::class, 'capture_exit'))->setValue(null, $capture);
    }
}
