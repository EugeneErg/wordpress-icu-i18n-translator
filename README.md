# wordpress-icu-i18n-translator

A WordPress plugin for [eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/icu-i18n-translator): `wp icu-i18n
sync` translates the `.pot` of a plugin or theme into `.po`, `.mo` and `.l10n.php` files with machine translation,
and keeps what people wrote. The translations it has seen live in the site's database, so a text translated once is
not sent to a provider again.

```bash
wp i18n make-pot wp-content/plugins/shop wp-content/plugins/shop/languages/shop.pot
wp icu-i18n sync wp-content/plugins/shop --locale=de_DE,fr_FR
```

```
created   languages/shop-de_DE.po (12 machine)
created   languages/shop-de_DE.mo
created   languages/shop-de_DE.l10n.php
…
Success: 6 file(s) written; 24 text(s) translated by a provider: review them (--show-machine).
```

## Installing

With Composer — [composer/installers](https://github.com/composer/installers) puts it into `wp-content/plugins`:

```bash
composer require eugene-erg/wordpress-icu-i18n-translator
wp plugin activate wordpress-icu-i18n-translator
```

Activation makes the plugin's tables. Loaded without activation (as a must-use plugin), or after an update, make or
update them with `wp icu-i18n install`.

Needs PHP 8.2+ with `intl` and `mysqli`, WordPress 6.5+ and its usual database, MySQL or MariaDB: the plugin connects
to it as WordPress does, from `DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` and `MYSQL_CLIENT_FLAGS` of
`wp-config.php`. A database drop-in for another database (SQLite) is not supported.

On a page load the plugin does nothing: WordPress loads the `.mo` and `.l10n.php` files the command writes.

## `wp icu-i18n sync <path>`

| Option | |
|---|---|
| `--locale=de_DE,fr_FR` | the languages to write; by default the languages installed on the site |
| `--source=en_US` | the language of the `.pot` (default `en_US`) |
| `--dry-run` | list the files that would be written; translate nothing |
| `--show-machine` | list the texts a provider translated |

By default `<path>/languages/{domain}.pot` gives `languages/{domain}-{locale}.po`, and from each `.po` its `.mo` and
`.l10n.php` are written anew.

- A text a person translated in a `.po` file stays as it is.
- A new text is translated by the providers and marked `fuzzy`: open the `.po` in Poedit or Loco, check it, and
  remove the mark. Until then the `.mo` and `.l10n.php` carry the machine translation, so the site shows it at once.
- Run the command again after `make-pot`: new texts are translated, the rest is kept.

## Providers

None by default: without one, `sync` works only while every text has a translation already (in the `.po` files or
the database), and stops at the first new one. Add any of the translator's providers with the
`icu_i18n_translator_providers` filter, in a must-use plugin or a theme.
Its second argument gives a PSR-18 client over the WordPress HTTP API (the site's proxy and certificates), the PSR-17
factories and a PSR-16 cache in transients:

```php
use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\WordPressIcuI18nTranslator\Services;

add_filter('icu_i18n_translator_providers', static function (array $providers, Services $services): array {
    $http = new HttpJsonClient($services->http(), $services->factory(), $services->factory());

    return [...$providers, new DeepLTranslator(new DeepLClient($http, DEEPL_AUTH_KEY), cache: $services->cache())];
}, 10, 2);
```

Providers are tried in order: [DeepL](https://github.com/EugeneErg/deepl-icu-i18n-translator),
[Google Cloud](https://github.com/EugeneErg/google-cloud-icu-i18n-translator),
[Azure](https://github.com/EugeneErg/azure-icu-i18n-translator),
[Amazon](https://github.com/EugeneErg/amazon-icu-i18n-translator),
[LibreTranslate](https://github.com/EugeneErg/libretranslate-icu-i18n-translator) and others.

## Other files

| Filter | Default | |
|---|---|---|
| `icu_i18n_translator_formatters` | `po`, `mo`, `l10n.php` | the formats by name, `FormatterInterface` |
| `icu_i18n_translator_patterns` | `languages/{domain}-{locale}.po` from `languages/{domain}.pot`, with its `.mo` and `.l10n.php` | `FilePattern`s of [sync-icu-i18n-translator](https://github.com/EugeneErg/sync-icu-i18n-translator); gets the path of the plugin or theme |

```php
use EugeneErg\SyncIcuI18nTranslator\DerivedFile;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;

// a theme that keeps its translations in lang/, without .l10n.php files
add_filter('icu_i18n_translator_patterns', static fn (): array => [
    new FilePattern('lang/{locale}.po', 'po', 'theme', 'lang/theme.pot', [new DerivedFile('lang/{locale}.mo', 'mo')]),
]);
```

A filter that gives something else stops the command with what is wrong.

## The database

Four tables next to the site's, under its prefix: `wp_icu_i18n_groups`, `_translates`, `_group_translates`, `_paths`
(`wp_2_icu_i18n_…` on the second site of a network), in the charset and collation of WordPress. Activated for a
network, the plugin makes them on every site, and on each site made later. Deleting the plugin drops them on every
site; the `.po` files keep their translations.

## Testing

The tests run in WordPress itself, with its test suite, on a real MySQL or MariaDB — the suite empties that database,
so give it one of its own:

```bash
composer install
mysql -e "CREATE DATABASE wordpress_tests; CREATE USER wp@localhost IDENTIFIED BY 'wp'; GRANT ALL ON wordpress_tests.* TO wp@localhost"
composer check                          # pint --test, phpstan (level max), phpunit on a single site
WP_MULTISITE=1 vendor/bin/phpunit       # on a network
```

`WP_TESTS_DB_HOST`, `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD` and `WP_CORE_DIR` change the
defaults (`127.0.0.1`, `wordpress_tests`, `wp`, `wp`, `vendor/roots/wordpress-no-content`). `php bin/coverage.php` joins the
coverage of both runs (`--coverage-php`).

## License

MIT
