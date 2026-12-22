<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Admin;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ConfiguredProviders;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ProviderCatalog;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ProviderDefinition;
use EugeneErg\WordPressIcuI18nTranslator\Providers\ProviderField;
use EugeneErg\WordPressIcuI18nTranslator\Settings\Settings;
use Exception;

use function __;
use function add_action;
use function add_options_page;
use function add_submenu_page;
use function admin_url;
use function array_filter;
use function array_keys;
use function array_map;
use function array_search;
use function asort;
use function current_user_can;
use function delete_transient;
use function esc_attr;
use function esc_html;
use function explode;
use function get_current_user_id;
use function get_transient;
use function implode;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function network_admin_url;
use function sanitize_text_field;
use function set_transient;
use function sprintf;
use function trim;
use function wp_die;
use function wp_nonce_field;
use function wp_safe_redirect;
use function wp_unslash;
use function wp_verify_nonce;

/**
 * Settings → ICU i18n Translator (Network Settings on a network the plugin is active for): the providers, their
 * keys, which ones and in what order, and a try of each. What wp-config.php sets is shown locked.
 */
final readonly class SettingsPage
{
    public const SLUG = 'icu-i18n-translator';

    public const ACTION = 'icu_i18n_translator_save';

    private const NONCE = 'icu_i18n_translator_settings';

    /**
     * @param Closure(Settings): ConfiguredProviders $providers the providers of the settings
     */
    public function __construct(private Settings $settings, private Closure $providers)
    {
    }

    public function register(): void
    {
        add_action($this->settings->store->network ? 'network_admin_menu' : 'admin_menu', $this->menu(...));
        add_action('admin_post_' . self::ACTION, $this->handle(...), 10, 0);
    }

    public function url(): string
    {
        return $this->settings->store->network
            ? network_admin_url('settings.php?page=' . self::SLUG)
            : admin_url('options-general.php?page=' . self::SLUG);
    }

    /**
     * The action of admin-post.php: the form as PHP got it.
     */
    public function handle(): void
    {
        $this->submit($_POST);
    }

    /**
     * The form of the page: saves, then tries a provider if its button was pressed, and goes back to the page.
     *
     * @param array<mixed> $post as PHP gives it, slashed by WordPress
     */
    public function submit(array $post): void
    {
        /** @var array<mixed> $post */
        $post = wp_unslash($post);

        if (!current_user_can($this->capability()) || !is_string($post['_wpnonce'] ?? null) || wp_verify_nonce($post['_wpnonce'], self::NONCE) === false) {
            wp_die(esc_html__('You may not change these settings.', 'wordpress-icu-i18n-translator'), 403);
        }

        $this->save($post);
        $notices = [['success', __('Settings saved.', 'wordpress-icu-i18n-translator')]];
        $test = $post['test'] ?? null;

        if (is_string($test) && in_array($test, ProviderCatalog::ids(), true)) {
            $notices[] = $this->test($test);
        }

        set_transient($this->noticeKey(), $notices, 60);
        // admin-post.php ends after its action: nothing runs after the redirect
        wp_safe_redirect($this->url());
    }

    public function render(): void
    {
        if (!current_user_can($this->capability())) {
            wp_die(esc_html__('You may not change these settings.', 'wordpress-icu-i18n-translator'), 403);
        }

        echo '<div class="wrap"><h1>' . esc_html__('ICU i18n Translator', 'wordpress-icu-i18n-translator') . '</h1>';
        $this->notices();
        echo '<p>' . esc_html__('The providers translate new texts when "wp icu-i18n sync" runs, in this order; what one cannot translate goes to the next. A setting in wp-config.php wins and is locked here.', 'wordpress-icu-i18n-translator') . '</p>';
        echo '<form method="post" action="' . esc_attr(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::NONCE);

        $order = $this->order();
        $locked = $this->settings->inConfig(ProviderCatalog::PROVIDERS);

        foreach (ProviderCatalog::all() as $index => $definition) {
            $this->provider($definition, $order, $index, $locked);
        }

        echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__('Save', 'wordpress-icu-i18n-translator') . '</button></p>';
        echo '</form></div>';
    }

    private function menu(): void
    {
        $title = __('ICU i18n Translator', 'wordpress-icu-i18n-translator');

        if ($this->settings->store->network) {
            add_submenu_page('settings.php', $title, $title, $this->capability(), self::SLUG, $this->render(...));
        } else {
            add_options_page($title, $title, $this->capability(), self::SLUG, $this->render(...));
        }
    }

    private function capability(): string
    {
        return $this->settings->store->network ? 'manage_network_options' : 'manage_options';
    }

    /**
     * @param array<string, int> $order the position of each provider in use
     */
    private function provider(ProviderDefinition $definition, array $order, int $index, bool $locked): void
    {
        $id = esc_attr($definition->id);
        $used = isset($order[$definition->id]);

        echo '<h2>' . esc_html($definition->title) . '</h2><table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row">' . esc_html__('Use', 'wordpress-icu-i18n-translator') . '</th><td>';
        echo '<label><input type="checkbox" name="enabled[' . $id . ']" value="1"' . ($used ? ' checked' : '') . ($locked ? ' disabled' : '') . '> '
            . esc_html__('in this order:', 'wordpress-icu-i18n-translator') . '</label> ';
        echo '<input type="number" class="small-text" min="1" name="order[' . $id . ']" value="' . esc_attr((string) (($order[$definition->id] ?? $index) + 1)) . '"' . ($locked ? ' disabled' : '') . '>';

        if ($locked) {
            echo ' <span class="description">' . esc_html(sprintf(__('%s in wp-config.php chooses them.', 'wordpress-icu-i18n-translator'), ProviderCatalog::PROVIDERS)) . '</span>';
        }

        echo '</td></tr>';

        foreach ($definition->fields as $field) {
            $this->field($field);
        }

        echo '<tr><th scope="row"></th><td><button type="submit" class="button" name="test" value="' . $id . '">'
            . esc_html__('Save and try', 'wordpress-icu-i18n-translator') . '</button></td></tr></tbody></table>';
    }

    private function field(ProviderField $field): void
    {
        $name = esc_attr($field->setting);
        echo '<tr><th scope="row"><label for="' . $name . '">' . esc_html($field->label) . ($field->required ? '' : ' ' . esc_html__('(optional)', 'wordpress-icu-i18n-translator')) . '</label></th><td>';

        if ($this->settings->inConfig($field->setting)) {
            // the value stays in wp-config.php: a key is not shown, a setting is
            $shown = $field->secret ? '••••••••' : (string) $this->settings->value($field->setting);
            echo '<input type="text" class="regular-text" id="' . $name . '" value="' . esc_attr($shown) . '" disabled> <span class="description">'
                . esc_html(sprintf(__('set by %s in wp-config.php', 'wordpress-icu-i18n-translator'), $field->setting)) . '</span>';
        } elseif ($field->secret) {
            $stored = $this->settings->stored($field->setting) !== null;
            echo '<input type="password" class="regular-text" autocomplete="off" id="' . $name . '" name="settings[' . $name . ']" value="" placeholder="'
                . esc_attr($stored ? __('saved — type to replace', 'wordpress-icu-i18n-translator') : '') . '">';

            if ($stored) {
                echo ' <label><input type="checkbox" name="forget[' . $name . ']" value="1"> ' . esc_html__('remove', 'wordpress-icu-i18n-translator') . '</label>';
            } elseif ($this->settings->unreadable($field->setting)) {
                echo ' <span class="description">' . esc_html__('The saved key cannot be read: the salts of wp-config.php changed. Enter it again.', 'wordpress-icu-i18n-translator') . '</span>';
            }
        } else {
            echo '<input type="text" class="regular-text" id="' . $name . '" name="settings[' . $name . ']" value="' . esc_attr((string) $this->settings->stored($field->setting)) . '">';
        }

        if ($field->hint !== '') {
            echo '<p class="description">' . esc_html($field->hint) . '</p>';
        }

        echo '</td></tr>';
    }

    /**
     * @param array<mixed> $post
     */
    private function save(array $post): void
    {
        $input = is_array($post['settings'] ?? null) ? $post['settings'] : [];
        $forget = is_array($post['forget'] ?? null) ? $post['forget'] : [];
        $values = [];

        foreach (ProviderCatalog::all() as $definition) {
            foreach ($definition->fields as $field) {
                if ($this->settings->inConfig($field->setting)) {
                    continue;
                }

                $value = is_string($input[$field->setting] ?? null) ? trim(sanitize_text_field($input[$field->setting])) : '';

                if ($field->secret) {
                    // an empty key field keeps the saved key
                    if (isset($forget[$field->setting])) {
                        $values[$field->setting] = null;
                    } elseif ($value !== '') {
                        $values[$field->setting] = $value;
                    }
                } else {
                    $values[$field->setting] = $value === '' ? null : $value;
                }
            }
        }

        if (!$this->settings->inConfig(ProviderCatalog::PROVIDERS)) {
            $values[ProviderCatalog::PROVIDERS] = $this->chosen($post);
        }

        $this->settings->save($values);
    }

    /**
     * The providers checked, by their order and then that of the catalog: "claude,deepl"; "" for none.
     *
     * @param array<mixed> $post
     */
    private function chosen(array $post): string
    {
        $enabled = is_array($post['enabled'] ?? null) ? $post['enabled'] : [];
        $order = is_array($post['order'] ?? null) ? $post['order'] : [];
        $positions = [];

        foreach (ProviderCatalog::ids() as $index => $id) {
            if (isset($enabled[$id])) {
                $position = $order[$id] ?? null;
                $positions[$id] = (is_numeric($position) ? (int) $position : $index + 1) * 100 + $index;
            }
        }

        asort($positions);

        return implode(',', array_keys($positions));
    }

    /**
     * @return array<string, int> the providers in use and their positions, from 0
     */
    private function order(): array
    {
        $listed = $this->settings->value(ProviderCatalog::PROVIDERS);
        $ids = $listed === null
            ? array_map(
                static fn (ProviderDefinition $definition): string => $definition->id,
                array_filter(ProviderCatalog::all(), fn (ProviderDefinition $definition): bool => $this->settings->value($definition->primary()->setting) !== null),
            )
            : array_filter(array_map(trim(...), explode(',', $listed)), static fn (string $id): bool => $id !== '');
        $order = [];

        foreach ($ids as $id) {
            $order[$id] = (int) array_search($id, $ids, true);
        }

        return $order;
    }

    /**
     * Asks the provider to translate "Hello" into German, with the settings as saved.
     *
     * @return array{string, string} the kind of the notice and its text
     */
    private function test(string $id): array
    {
        $title = ProviderCatalog::get($id)->title;

        try {
            $result = ($this->providers)($this->settings)->provider($id)
                ->translate(new TranslationRequest([new SourceText(['Hello'])], 'de', 'en'));
            // a language model says why it could not in the result
            $pattern = ($result->translated[0] ?? throw $result->failures[0] ?? new TranslationFailedException())->pattern;
        } catch (Exception $exception) {
            return ['error', sprintf(__('%1$s: %2$s', 'wordpress-icu-i18n-translator'), $title, $exception->getMessage())];
        }

        $text = implode('', array_map(static fn (mixed $part): string => is_string($part) ? $part : '…', $pattern));

        return ['success', sprintf(__('%1$s works: "Hello" → "%2$s".', 'wordpress-icu-i18n-translator'), $title, $text)];
    }

    private function notices(): void
    {
        $notices = get_transient($this->noticeKey());
        delete_transient($this->noticeKey());

        foreach (is_array($notices) ? $notices : [] as $notice) {
            if (is_array($notice) && is_string($notice[0] ?? null) && is_string($notice[1] ?? null)) {
                echo '<div class="notice notice-' . esc_attr($notice[0]) . '"><p>' . esc_html($notice[1]) . '</p></div>';
            }
        }

        try {
            ($this->providers)($this->settings)->providers();
        } catch (Exception $exception) {
            echo '<div class="notice notice-warning"><p>' . esc_html($exception->getMessage()) . '</p></div>';
        }
    }

    private function noticeKey(): string
    {
        return 'icu_i18n_translator_notices_' . get_current_user_id();
    }
}
