<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\WordPressIcuI18nTranslator\Updates\GitHubUpdates;
use PHPUnit\Framework\Attributes\Test;
use WP_Error;

/**
 * Updates of the zip from GitHub releases, with GitHub answered by "pre_http_request".
 *
 * @internal
 */
final class GitHubUpdatesTest extends TestCase
{
    private const FILE = '/plugins/wordpress-icu-i18n-translator/wordpress-icu-i18n-translator.php';

    private const PACKAGE = 'https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases/download/9.1.0/wordpress-icu-i18n-translator.zip';

    private const ZIP = 'the bytes of the zip';

    private GitHubUpdates $updates;

    /**
     * @var list<string>
     */
    private array $asked = [];

    /**
     * @var array<mixed>|null what GitHub answers about the latest release; null: it cannot be reached
     */
    private array|null $latest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->updates = new GitHubUpdates(self::FILE);
        $this->updates->forget();
        $this->latest = self::release(hash('sha256', self::ZIP));
        add_filter('pre_http_request', fn (mixed $preempt, array $args, string $url): array|WP_Error => $this->answer($args, $url), 10, 3);
    }

    protected function tearDown(): void
    {
        $this->updates->forget();
        remove_all_actions('delete_site_transient_update_plugins');
        parent::tearDown();
    }

    /**
     * @return array<string, mixed> a release as the GitHub API gives it
     */
    private static function release(string $sha256, string $version = '9.1.0', string|null $package = null): array
    {
        return [
            'tag_name' => $version,
            'html_url' => "https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases/tag/{$version}",
            'assets' => [
                ['name' => 'notes.txt', 'browser_download_url' => 'https://github.com/x/notes.txt', 'digest' => 'sha256:00'],
                [
                    'name' => 'wordpress-icu-i18n-translator.zip',
                    'browser_download_url' => $package ?? self::PACKAGE,
                    'digest' => str_contains($sha256, ':') ? $sha256 : "sha256:{$sha256}",
                ],
            ],
        ];
    }

    #[Test]
    public function theLatestReleaseIsTheUpdate(): void
    {
        $update = $this->updates->update(false, [], plugin_basename(self::FILE));

        $this->assertSame([
            'id' => 'https://github.com/EugeneErg/wordpress-icu-i18n-translator',
            'slug' => 'wordpress-icu-i18n-translator',
            'version' => '9.1.0',
            'url' => 'https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases/tag/9.1.0',
            'package' => self::PACKAGE,
            'requires_php' => '8.2',
        ], $update);
        $this->assertSame(['https://api.github.com/repos/EugeneErg/wordpress-icu-i18n-translator/releases/latest'], $this->asked);

        $this->updates->update(false, [], plugin_basename(self::FILE));
        $this->assertCount(1, $this->asked(), 'asked twice a day at most');

        $this->assertSame(['id' => 'other'], $this->updates->update(['id' => 'other'], [], 'other/other.php'), 'another plugin is not ours');
    }

    #[Test]
    public function wordPressAsksThroughItsUpdateUri(): void
    {
        $this->updates->register();

        $update = apply_filters('update_plugins_github.com', false, [], plugin_basename(self::FILE), []);
        $this->assertIsArray($update);
        $this->assertSame('9.1.0', $update['version'] ?? null);

        delete_site_transient('update_plugins');
        $this->updates->update(false, [], plugin_basename(self::FILE));
        $this->assertCount(2, $this->asked(), '"Check again" asks GitHub again');
        remove_all_filters('update_plugins_github.com');
        remove_all_filters('upgrader_pre_download');
    }

    #[Test]
    public function aZipIsInstalledOnlyWhenItIsTheOneGitHubPublished(): void
    {
        $path = $this->updates->download(false, self::PACKAGE);
        $this->assertIsString($path);
        $this->assertSame(self::ZIP, file_get_contents($path));
        unlink($path);

        $this->updates->forget();
        $this->latest = self::release(hash('sha256', 'another zip'));
        $refused = $this->updates->download(false, self::PACKAGE);
        $this->assertInstanceOf(WP_Error::class, $refused);
        $this->assertSame('The zip of 9.1.0 is not the one GitHub published: its SHA-256 differs. Nothing was installed.', $refused->get_error_message());

        $other = 'https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases/download/1.0.0/wordpress-icu-i18n-translator.zip';
        $unknown = $this->updates->download(false, $other);
        $this->assertInstanceOf(WP_Error::class, $unknown);
        $this->assertSame("{$other} is not the zip of the latest release of EugeneErg/wordpress-icu-i18n-translator.", $unknown->get_error_message());

        $this->assertFalse($this->updates->download(false, 'https://downloads.wordpress.org/plugin/akismet.zip'), 'another package is WordPress\'s');
        $this->assertSame('/tmp/x.zip', $this->updates->download('/tmp/x.zip', 'https://downloads.wordpress.org/plugin/akismet.zip'));
        $this->assertFalse($this->updates->download(['odd'], null));
    }

    #[Test]
    public function aFailedDownloadIsSaid(): void
    {
        remove_all_filters('pre_http_request');
        add_filter('pre_http_request', fn (mixed $preempt, array $args, string $url): array|WP_Error => $url === self::PACKAGE
            ? new WP_Error('http_request_failed', 'connection reset')
            : ['headers' => [], 'body' => (string) json_encode($this->latest), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null], 10, 3);

        $failed = $this->updates->download(false, self::PACKAGE);

        $this->assertInstanceOf(WP_Error::class, $failed);
        $this->assertSame('connection reset', $failed->get_error_message());
    }

    #[Test]
    public function noZipYetOrNoGitHubIsNoUpdate(): void
    {
        $this->latest = ['tag_name' => '9.1.0', 'html_url' => 'https://github.com/x', 'assets' => []];
        $this->assertFalse($this->updates->update(false, [], plugin_basename(self::FILE)), 'the zip is still being built');
        $this->assertFalse($this->updates->update(false, [], plugin_basename(self::FILE)), 'and an hour passes before the next try');
        $this->assertCount(1, $this->asked());

        foreach ([
            null,
            ['message' => 'Not Found'],
            self::release(hash('sha256', 'x'), version: 'v9.1.0-beta'),
            self::release(hash('sha256', 'x'), package: 'https://evil.example.org/wordpress-icu-i18n-translator.zip'),
            self::release('sha1:0123'),
        ] as $latest) {
            $this->updates->forget();
            $this->latest = $latest;
            $this->assertFalse($this->updates->update(false, [], plugin_basename(self::FILE)));
        }
    }

    /**
     * What WordPress gets for a request: the zip, or GitHub's answer about the latest release (a method, not the
     * filter's closure, as the release changes after setUp()).
     *
     * @param array<mixed> $args
     *
     * @return array<string, mixed>|WP_Error
     */
    private function answer(array $args, string $url): array|WP_Error
    {
        $this->asked[] = $url;

        if ($url === self::PACKAGE) {
            $filename = $args['filename'] ?? null;
            $this->assertIsString($filename);
            file_put_contents($filename, self::ZIP);

            return ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => $filename];
        }

        return $this->latest === null
            ? new WP_Error('http_request_failed', 'unreachable')
            : ['headers' => [], 'body' => (string) json_encode($this->latest), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
    }

    /**
     * @return list<string> the URLs asked so far
     */
    private function asked(): array
    {
        return $this->asked;
    }
}
