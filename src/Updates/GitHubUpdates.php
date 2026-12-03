<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Updates;

use WP_Error;

use function add_action;
use function add_filter;
use function delete_transient;
use function download_url;
use function get_transient;
use function hash_equals;
use function hash_file;
use function is_array;
use function is_string;
use function is_wp_error;
use function json_decode;
use function ltrim;
use function plugin_basename;
use function preg_match;
use function set_transient;
use function sprintf;
use function str_starts_with;
use function substr;
use function wp_delete_file;
use function wp_remote_get;
use function wp_remote_retrieve_body;
use function wp_remote_retrieve_response_code;

/**
 * Updates of the zip from the releases of its repository, as WordPress updates its own plugins: the zip says
 * "Update URI: https://github.com/EugeneErg/wordpress-icu-i18n-translator", so WordPress asks the
 * "update_plugins_github.com" filter, not WordPress.org. Installed with Composer, the plugin has no such header
 * and Composer updates it.
 *
 * A zip is installed only when it is the asset of a release of this repository and its SHA-256 is the digest
 * GitHub gives for that asset.
 */
final readonly class GitHubUpdates
{
    public const REPOSITORY = 'EugeneErg/wordpress-icu-i18n-translator';

    public const ASSET = 'wordpress-icu-i18n-translator.zip';

    private const CACHE = 'icu_i18n_translator_release';

    private const DOWNLOADS = 'https://github.com/' . self::REPOSITORY . '/releases/download/';

    public function __construct(private string $file)
    {
    }

    /**
     * @return array{version: string, page: string, package: string, sha256: string}|null
     */
    private static function read(mixed $release): array|null
    {
        if (!is_array($release) || !is_string($release['tag_name'] ?? null) || !is_string($release['html_url'] ?? null) || !is_array($release['assets'] ?? null)) {
            return null;
        }

        foreach ($release['assets'] as $asset) {
            if (is_array($asset) && ($asset['name'] ?? null) === self::ASSET && is_string($asset['browser_download_url'] ?? null) && is_string($asset['digest'] ?? null)) {
                return self::valid([
                    'version' => ltrim($release['tag_name'], 'v'),
                    'page' => $release['html_url'],
                    'package' => $asset['browser_download_url'],
                    'sha256' => str_starts_with($asset['digest'], 'sha256:') ? substr($asset['digest'], 7) : '',
                ]);
            }
        }

        return null;
    }

    /**
     * Only a zip of this repository, with a digest, is offered.
     *
     * @param array<mixed> $release
     *
     * @return array{version: string, page: string, package: string, sha256: string}|null
     */
    private static function valid(array $release): array|null
    {
        $version = $release['version'] ?? null;
        $page = $release['page'] ?? null;
        $package = $release['package'] ?? null;
        $sha256 = $release['sha256'] ?? null;

        if (!is_string($version) || !is_string($page) || !is_string($package) || !is_string($sha256)
            || preg_match('/^\\d+\\.\\d+\\.\\d+$/', $version) !== 1
            || $package !== self::DOWNLOADS . $version . '/' . self::ASSET
            || preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1) {
            return null;
        }

        return ['version' => $version, 'page' => $page, 'package' => $package, 'sha256' => $sha256];
    }

    public function register(): void
    {
        add_filter('update_plugins_github.com', $this->update(...), 10, 3);
        add_filter('upgrader_pre_download', $this->download(...), 10, 2);
        // "Check again" on Dashboard → Updates asks GitHub again too
        add_action('delete_site_transient_update_plugins', $this->forget(...), 10, 0);
    }

    /**
     * What WordPress shows and installs: the latest release with a zip.
     *
     * @param array<string, mixed>|false $update another plugin's answer
     * @param array<string, mixed> $plugin the header of the plugin asked about
     *
     * @return array<string, mixed>|false
     */
    public function update(array|false $update, array $plugin, string $file): array|false
    {
        if ($file !== plugin_basename($this->file)) {
            return $update;
        }

        $release = $this->release();

        return $release === null ? false : [
            'id' => 'https://github.com/' . self::REPOSITORY,
            'slug' => 'wordpress-icu-i18n-translator',
            'version' => $release['version'],
            'url' => $release['page'],
            'package' => $release['package'],
            'requires_php' => '8.2',
        ];
    }

    /**
     * Downloads the zip of a release itself and checks it against its digest; anything else is WordPress's.
     *
     * @return false|string|WP_Error false for a package of another plugin
     */
    public function download(mixed $reply, mixed $package): bool|string|WP_Error
    {
        if (!is_string($package) || !str_starts_with($package, self::DOWNLOADS)) {
            return $reply === false || is_string($reply) || $reply instanceof WP_Error ? $reply : false;
        }

        $release = $this->release();

        if ($release === null || $release['package'] !== $package) {
            return new WP_Error('icu_i18n_unknown_package', sprintf('%s is not the zip of the latest release of %s.', $package, self::REPOSITORY));
        }

        $path = download_url($package);

        if (is_wp_error($path)) {
            return $path;
        }

        $hash = hash_file('sha256', $path);

        if ($hash === false || !hash_equals($release['sha256'], $hash)) {
            wp_delete_file($path);

            return new WP_Error('icu_i18n_digest', sprintf('The zip of %s is not the one GitHub published: its SHA-256 differs. Nothing was installed.', $release['version']));
        }

        return $path;
    }

    /**
     * Forgets the release asked for, so the next check asks GitHub again.
     */
    public function forget(): void
    {
        delete_transient(self::CACHE);
    }

    /**
     * The latest release, asked of GitHub twice a day at most.
     *
     * @return array{version: string, page: string, package: string, sha256: string}|null null when it has no zip yet
     */
    private function release(): array|null
    {
        $cached = get_transient(self::CACHE);

        if (is_array($cached)) {
            return self::valid($cached);
        }

        $response = wp_remote_get('https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest', [
            'headers' => ['Accept' => 'application/vnd.github+json'],
            'timeout' => 10,
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            // GitHub cannot be asked now: an hour before the next try, not a request on every page of the admin
            set_transient(self::CACHE, ['none' => true], HOUR_IN_SECONDS);

            return null;
        }

        $release = self::read(json_decode(wp_remote_retrieve_body($response), true));
        set_transient(self::CACHE, $release ?? ['none' => true], $release === null ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS);

        return $release;
    }
}
