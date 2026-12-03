<?php

declare(strict_types=1);

namespace Tests;

use wpdb;

/**
 * The database of the tests, connected as usual, whose DB_HOST the translator then reads as a test says.
 *
 * @internal
 */
final class DatabaseAt extends wpdb
{
    /**
     * @var array{string, string|null, string|null, bool}|false|null what parse_db_host() gives, once connected
     */
    private array|false|null $host = null;

    /**
     * @param array{string, string|null, string|null, bool}|false $host
     */
    public function __construct(array|false $host)
    {
        parent::__construct(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $this->host = $host;
    }

    public function parse_db_host($host): array|false
    {
        return $this->host ?? parent::parse_db_host($host);
    }
}
