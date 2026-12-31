<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Address;
use Dbsnag\Cli;
use Dbsnag\Database;
use PDO;
use PHPUnit\Framework\TestCase;

/** Tests against a real server. DBSNAG_TEST_SERVER says where, for example mysql://root:root@localhost:3306/mysql */
abstract class DatabaseTestCase extends TestCase
{
    /** @var list<string> */
    private array $created = [];

    private PDO $server;

    private Address $address;

    protected function setUp(): void
    {
        $server = getenv('DBSNAG_TEST_SERVER');
        if ($server === false || $server === '') {
            self::markTestSkipped('DBSNAG_TEST_SERVER is not set.');
        }
        $this->address = Address::parse($server);
        $this->server = new PDO("mysql:host={$this->address->host};port={$this->address->port};charset=utf8mb4", $this->address->user, $this->address->password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $name) {
            $this->server->exec('DROP DATABASE IF EXISTS '.Database::name($name));
        }
        $this->created = [];
    }

    /** Makes a database with a name of its own, so tests can run side by side. */
    protected function create(string $sql = ''): Address
    {
        $name = 'dbsnag_test_'.bin2hex(random_bytes(6));
        $this->server->exec('CREATE DATABASE '.Database::name($name).' CHARACTER SET utf8mb4');
        $this->created[] = $name;
        if ($sql !== '') {
            $this->server->exec('USE '.Database::name($name));
            $statement = $this->server->query($sql);
            // Several statements in one go: walk through all of them, or a mistake in a later one goes unnoticed.
            while ($statement !== false && $statement->nextRowset());
        }

        return new Address($this->address->host, $this->address->port, $name, $this->address->user, $this->address->password);
    }

    protected static function url(Address $address): string
    {
        return 'mysql://'.rawurlencode($address->user).':'.rawurlencode($address->password)."@$address->host:$address->port/$address->database";
    }

    /** @return array{int, string, string} exit code, output, errors */
    protected function cli(string ...$arguments): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);
        $code = (new Cli($out, $err))->run(array_values($arguments));

        return [$code, (string) stream_get_contents($out, offset: 0), (string) stream_get_contents($err, offset: 0)];
    }

    protected function is_mariadb(): bool
    {
        $version = $this->server->getAttribute(PDO::ATTR_SERVER_VERSION);

        return is_string($version) && str_contains($version, 'MariaDB');
    }
}
