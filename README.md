# wordpress-icu-i18n-translator

A WordPress plugin for [eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/icu-i18n-translator): `wp icu-i18n
sync` translates the `.pot` of a plugin or theme into `.po`, `.mo` and `.l10n.php` files and the JSON translations
of its scripts, with machine translation, and keeps what people wrote. The translations it has seen live in the site's database, so a text translated once is
not sent to a provider again.

```bash
wp i18n make-pot wp-content/plugins/shop wp-content/plugins/shop/languages/shop.pot
wp icu-i18n sync wp-content/plugins/shop --locale=de_DE,fr_FR
```

```
created   languages/shop-de_DE.po (12 machine)
created   languages/shop-de_DE.mo
created   languages/shop-de_DE.l10n.php
created   languages/shop-de_DE-dbf007fe31e34e454835781a44960f10.json
…
Success: 8 file(s) written; 24 text(s) by a provider to review (--show-machine).
```

## Installing

**Without Composer:** download `wordpress-icu-i18n-translator.zip` from the
[latest release](https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases/latest) and upload it in
*Plugins → Add New → Upload Plugin*, or `wp plugin install wordpress-icu-i18n-translator.zip --activate`. It carries
its libraries and the seven providers below. The libraries of others (Doctrine, PSR, Nyholm) are renamed inside it, so
another plugin's copies, of another version, never meet these; the translator's own classes keep their names.

The zip updates itself as WordPress.org plugins do: a new release appears under *Dashboard → Updates*, and
automatic updates work. It comes from the releases of this repository, and is installed only when its SHA-256 is
the digest GitHub published for it.

**With Composer** — [composer/installers](https://github.com/composer/installers) puts it into `wp-content/plugins`:

```bash
composer require eugene-erg/wordpress-icu-i18n-translator
wp plugin activate wordpress-icu-i18n-translator
```

Activation makes the plugin's tables. `wp icu-i18n sync` makes them too when the plugin was loaded without activation (as a
must-use plugin), and brings them up to date after an update; `wp icu-i18n install` does only that.

Needs PHP 8.2+ with `intl` and `mysqli`, WordPress 6.5+ and its usual database, MySQL or MariaDB: the plugin connects
to it as WordPress does, from `DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` and `MYSQL_CLIENT_FLAGS` of
`wp-config.php`. A database drop-in for another database (SQLite) is not supported.

On a page load the plugin does nothing: WordPress loads the `.mo`, `.l10n.php` and JSON files the command writes.

## `wp icu-i18n sync <path>`

| Option | |
|---|---|
| `--locale=de_DE,fr_FR` | the languages to write; by default the languages installed on the site |
| `--source=en_US` | the language of the `.pot` (default `en_US`) |
| `--dry-run` | list the files that would be written; translate nothing |
| `--show-machine` | list the texts a provider translated |

By default `<path>/languages/{domain}.pot` gives `languages/{domain}-{locale}.po`, and from each `.po` its `.mo`,
`.l10n.php` and the JSON translations of its scripts are written anew.

- A text a person translated in a `.po` file stays as it is.
- A new text is translated by the providers and marked `fuzzy`: open the `.po` in Poedit or Loco, check it, and
  remove the mark. Until then the `.mo`, `.l10n.php` and JSON carry the machine translation, so the site shows it at
  once.
- Run the command again after `make-pot`: new texts are translated, the rest is kept.

### Scripts

The texts of JavaScript (`__()` of `@wordpress/i18n`) are written as `wp i18n make-json` writes them: for every
script a text of the `.po` comes from, a JED JSON of its translated texts beside the `.po`, named
`{domain}-{locale}-{md5 of the script}.json`. Load them for the script, with the folder of the `.po`:

```php
wp_set_script_translations('shop-cart', 'shop', plugin_dir_path(__FILE__) . 'languages');
```

- The scripts of a text are taken from the references (`#:`) of the `.pot`, as `make-pot` writes them: paths
  relative to the plugin or theme. A minified script (`build/cart.min.js`) is known by its unminified name, as
  WordPress does. Run `make-pot` on the files the site loads (`build/`), not on the sources.
- Only `.js` files: for other extensions, and for a `.po` not named `{domain}-{locale}.po`, add a
  `ScriptTranslations` of your own (below).
- The texts stay in the `.po` and `.mo` too (make-json's `--no-purge`): the `.po` is the one that is edited.
- A JSON of a script that is gone stays: the command does not delete files.

## Providers

**Settings → ICU i18n Translator** (*Network Admin → Settings* when the plugin is active for a network: one set for
every site). For each provider: its keys, whether it is used and in what order, and **Save and try** — it translates
"Hello" into German with what was saved and says what came back. Keys are kept encrypted with the salts of
`wp-config.php`, so a dump of the database does not give them away, and are never shown again; new salts make them
unreadable, and the page asks for them again.

| Provider | Settings |
|---|---|
| Claude | `ICU_I18N_CLAUDE_KEY`, `ICU_I18N_CLAUDE_MODEL` (`claude-sonnet-5-6` by default) |
| An OpenAI-compatible model — OpenAI, OpenRouter, Mistral, Ollama, LM Studio… | `ICU_I18N_LLM_URL`, `ICU_I18N_LLM_MODEL`, `ICU_I18N_LLM_KEY` (not for a local server) |
| DeepL | `ICU_I18N_DEEPL_KEY` (a key ending in `:fx` goes to the free API) |
| Google Cloud Translation | `ICU_I18N_GOOGLE_KEY` |
| Azure Translator | `ICU_I18N_AZURE_KEY`, `ICU_I18N_AZURE_REGION` |
| Amazon Translate | `ICU_I18N_AMAZON_ACCESS_KEY`, `ICU_I18N_AMAZON_SECRET_KEY`, `ICU_I18N_AMAZON_REGION` |
| LibreTranslate | `ICU_I18N_LIBRETRANSLATE_URL`, `ICU_I18N_LIBRETRANSLATE_KEY` |

The same names are constants of `wp-config.php`, which win over the page and lock its fields — keys out of the
database, different per environment:

```php
define('ICU_I18N_DEEPL_KEY', '…');
define('ICU_I18N_PROVIDERS', 'llm,deepl');   // which ones, in this order
```

Chosen neither way, every provider set up is used: the language models first — they translate whole messages —
then the services, in the order of the table. Requests go through the HTTP API of WordPress (the site's proxy and
certificates); the providers' language lists are kept a day in transients. Installed with Composer, a provider also
needs its package (`eugene-erg/deepl-icu-i18n-translator`…); the page and the command say which is missing.

Without a provider, `sync` works only while every text has a translation already (in the `.po` files or the
database), and stops at the first new one.

### In code

The `icu_i18n_translator_providers` filter gets the providers of the settings and can reorder them or add any other
— a model through a command-line tool, Google's Advanced edition with a service account, a provider of yours. Its second argument gives a PSR-18 client over the HTTP API of WordPress, the
PSR-17 factories and a PSR-16 cache in transients:

```php
use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\DeepLIcuI18nTranslator\Formality;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\WordPressIcuI18nTranslator\Services;

// DeepL with options the constants do not have
add_filter('icu_i18n_translator_providers', static function (array $providers, Services $services): array {
    $http = new HttpJsonClient($services->http(), $services->factory(), $services->factory());

    return [new DeepLTranslator(new DeepLClient($http, DEEPL_KEY), Formality::PreferLess, cache: $services->cache())];
}, 10, 2);
```

In the zip the PSR interfaces are renamed with the rest, so a provider that is not in it comes with Composer.

A provider that fails (an expired key, a service that is down) is told of as a warning of the command, though the next one
translates.

## Glossary

Names no translation changes, and words with a translation of their own:

```php
use EugeneErg\IcuI18nTranslator\Glossary;

add_filter('icu_i18n_translator_glossary', static fn (): Glossary => new Glossary(
    keep: ['Acme Pay', 'GitHub'],
    terms: ['checkout' => ['ru' => 'оформление заказа', 'de' => 'Kasse']],
));
```

- Names are guaranteed with every provider: they go as placeholders and come back as they were.
- Terms are given to the providers that can follow them: language models, in the case and the number the sentence needs.
  DeepL, Google Cloud Advanced and Amazon take a glossary you made in their service, see their packages.
- What is translated already does not change by itself. Have the messages of a word translated again, but for what people
  wrote:

```bash
wp icu-i18n sync wp-content/plugins/shop --retranslate="checkout,Acme Pay"
```

See [Glossary](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/providers.md#glossary) of the translator.

## Other files

| Filter | Default | |
|---|---|---|
| `icu_i18n_translator_formatters` | `po`, `mo`, `l10n.php` | the formats by name, `FormatterInterface` |
| `icu_i18n_translator_patterns` | `languages/{domain}-{locale}.po` from `languages/{domain}.pot`, with its `.mo`, `.l10n.php` and JSON of scripts | `FilePattern`s of [sync-icu-i18n-translator](https://github.com/EugeneErg/sync-icu-i18n-translator); gets the path of the plugin or theme |

```php
use EugeneErg\SyncIcuI18nTranslator\DerivedFile;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;
use EugeneErg\WordPressIcuI18nTranslator\Scripts\ScriptTranslations;

// a theme that keeps its translations in lang/, without .l10n.php files; its scripts are .js and .mjs
add_filter('icu_i18n_translator_patterns', static fn (): array => [
    new FilePattern('lang/{locale}.po', 'po', 'theme', 'lang/theme.pot', [
        new DerivedFile('lang/{locale}.mo', 'mo'),
        new ScriptTranslations(domain: 'theme', extensions: ['js', 'mjs']),
    ]),
]);
```

A filter that gives something else stops the command with what is wrong.

## The database

Four tables next to the site's, under its prefix: `wp_icu_i18n_groups`, `_translates`, `_group_translates`, `_paths`
(`wp_2_icu_i18n_…` on the second site of a network), in the charset and collation of WordPress. Activated for a
network, the plugin makes them on every site, and on each site made later. Deleting the plugin drops them, and its
settings, on every site; the `.po` files keep their translations.

## Testing

The tests run in WordPress itself, with its test suite, on a real MySQL or MariaDB — the suite empties that database,
so give it one of its own:

```bash
composer install
mysql -e "CREATE DATABASE wordpress_tests; CREATE USER wp@localhost IDENTIFIED BY 'wp'; GRANT ALL ON wordpress_tests.* TO wp@localhost"
composer check                          # pint --test, phpstan (level max), phpunit on a single site
WP_MULTISITE=1 vendor/bin/phpunit       # on a network
```

The zip — built for PHP 8.2, and tried on a WordPress of its own beside a plugin that brings its own Doctrine and
Nyholm, installed, activated, used and deleted:

```bash
composer install --working-dir=tools/scoper
bin/build-zip.sh 1.1.0     # dist/wordpress-icu-i18n-translator.zip
bin/smoke-zip.sh 1.1.0     # on the database of the tests, under the prefix zip_
```

`WP_TESTS_DB_HOST`, `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` and `WP_CORE_DIR` change the
defaults (`127.0.0.1`, `wordpress_tests`, `wp`, `wp`, `vendor/roots/wordpress-no-content`). `php bin/coverage.php` joins the
coverage of both runs (`--coverage-php`).

## Upgrading to 2.x

For `eugene-erg/icu-i18n-translator` 5: a sync of 400 keys makes tens of queries instead of thousands. The tables stay as
they are.

- Update the providers and formats together with this package: `composer update "eugene-erg/*" -W`.
- A provider of your own has one method for texts, see
  [Upgrading to 5.x](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/upgrading.md#upgrading-to-5x) of the translator.
- The sync now says which translations were left out and fails: before, they were missing without a word.

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 2.x — LTS | 2026-12-22 | until 3.0 | until 2028-12-22 |
| 1.x | 2026-12-03 | — | until 2027-12-03 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

What changed in each version: [releases](https://github.com/EugeneErg/wordpress-icu-i18n-translator/releases).

## License

MIT
