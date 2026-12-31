<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Address;
use PDO;

/** Tests against a real PostgreSQL server. DBSNAG_TEST_POSTGRES says where, for example postgres://postgres:root@localhost/postgres */
abstract class PostgresTestCase extends DatabaseTestCase
{
    protected const string SERVER = 'DBSNAG_TEST_POSTGRES';

    protected function connect(Address $address): PDO
    {
        return new PDO("pgsql:host=$address->host;port=$address->port;dbname=$address->database", $address->user, $address->password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    protected function fill(string $name, string $sql): void
    {
        $this->connect($this->address($name))->exec($sql);
    }
}
