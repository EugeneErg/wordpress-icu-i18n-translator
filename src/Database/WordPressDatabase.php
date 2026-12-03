<?php

declare(strict_types=1);

namespace EugeneErg\WordPressIcuI18nTranslator\Database;

use Doctrine\DBAL\Driver\Mysqli\Connection as Mysqli;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\DbalIcuI18nTranslator\Tables;
use EugeneErg\DbalIcuI18nTranslator\TranslatorSchema;
use mysqli_driver;
use wpdb;

use function constant;
use function ctype_digit;
use function defined;
use function is_int;
use function is_string;
use function mysqli_report;

use const MYSQLI_REPORT_ERROR;
use const MYSQLI_REPORT_STRICT;

/**
 * The translator's tables in the database of the site: next to the site's own, under its prefix
 * ("wp_icu_i18n_groups", "wp_2_icu_i18n_groups" on the second site of a network).
 *
 * The translator reaches them through Doctrine DBAL, on a connection of its own opened as wpdb opens its:
 * from DB_HOST, DB_USER, DB_PASSWORD, DB_NAME and MYSQL_CLIENT_FLAGS of wp-config.php, in the charset of
 * $wpdb. So it needs MySQL or MariaDB, as WordPress does without a database drop-in.
 */
final readonly class WordPressDatabase
{
    public const PREFIX = 'icu_i18n_';

    public function __construct(private wpdb $wpdb)
    {
    }

    /**
     * @throws DatabaseException
     */
    private static function setting(string $name): string
    {
        $value = defined($name) ? constant($name) : null;

        return is_string($value) ? $value : throw new DatabaseException("{$name} is not set in wp-config.php: the translator connects to the database of the site with it.");
    }

    /**
     * The repositories of the current site.
     *
     * @throws DatabaseException without the settings of the database
     * @throws Exception
     */
    public function storage(): DbalStorage
    {
        $host = $this->wpdb->parse_db_host(self::setting('DB_HOST'));

        if ($host === false) {
            throw new DatabaseException('DB_HOST of wp-config.php is not a host the translator can connect to.');
        }

        [$hostname, $port, $socket] = $host;
        $flags = defined('MYSQL_CLIENT_FLAGS') ? constant('MYSQL_CLIENT_FLAGS') : 0;
        $params = [
            'driver' => 'mysqli',
            'host' => $hostname !== '' ? $hostname : 'localhost',
            'user' => self::setting('DB_USER'),
            'password' => self::setting('DB_PASSWORD'),
            'dbname' => self::setting('DB_NAME'),
            'charset' => $this->wpdb->charset !== '' ? $this->wpdb->charset : 'utf8mb4',
            'driverOptions' => [Mysqli::OPTION_FLAGS => is_int($flags) ? $flags : 0],
        ];

        if ($port !== null && ctype_digit($port)) {
            $params['port'] = (int) $port;
        }

        if ($socket !== null) {
            $params['unix_socket'] = $socket;
        }

        $connection = DriverManager::getConnection($params);
        $reporting = (new mysqli_driver())->report_mode;

        // DBAL learns of a failed connection from mysqli's exceptions, which WordPress turns off
        mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);

        try {
            $connection->getNativeConnection();
        } finally {
            mysqli_report($reporting);
        }

        return new DbalStorage($connection, new Tables($this->wpdb->prefix . self::PREFIX));
    }

    /**
     * The tables as WordPress makes its own: its charset and collation.
     */
    public function schema(DbalStorage $storage): TranslatorSchema
    {
        $options = ['charset' => $this->wpdb->charset !== '' ? $this->wpdb->charset : 'utf8mb4'];

        if ($this->wpdb->collate !== '') {
            $options['collation'] = $this->wpdb->collate;
        }

        return $storage->schema($options);
    }
}
