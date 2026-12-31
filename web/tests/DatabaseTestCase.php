<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Project;
use Dbsnag\Address;
use PDO;

/**
 * Tests with a real server. DBSNAG_TEST_SERVER says where, for example mysql://root:root@localhost:3306/mysql
 *
 * @phpstan-import-type Place from Project
 */
abstract class DatabaseTestCase extends TestCase
{
    protected const string SERVER = 'DBSNAG_TEST_SERVER';

    /** @var list<string> */
    private array $made = [];

    private Address $server;

    protected function setUp(): void
    {
        parent::setUp();
        $server = getenv(static::SERVER);
        if ($server === false || $server === '') {
            self::markTestSkipped(static::SERVER.' is not set.');
        }
        $this->server = Address::parse($server);
    }

    protected function tearDown(): void
    {
        foreach ($this->made as $name) {
            $this->pdo()->exec("DROP DATABASE IF EXISTS $name");
        }
        parent::tearDown();
    }

    /** @return Place */
    protected function database(string $sql = ''): array
    {
        $name = 'dbsnag_test_'.bin2hex(random_bytes(6));
        $pdo = $this->pdo();
        $pdo->exec("CREATE DATABASE $name".($this->server->isPostgres ? '' : ' CHARACTER SET utf8mb4'));
        $this->made[] = $name;
        $pdo = $this->pdo($name);
        foreach (array_filter(explode('; ', $sql)) as $statement) {
            $pdo->exec($statement);
        }

        return ['kind' => $this->server->isPostgres ? 'postgres' : 'mysql', 'host' => $this->server->host, 'port' => $this->server->port, 'user' => $this->server->user, 'database' => $name, 'password' => $this->server->password];
    }

    protected function project(string $sql = ''): Project
    {
        return Project::query()->create(['name' => 'Shop', 'source' => $this->database($sql), 'target' => $this->database()]);
    }

    private function pdo(?string $database = null): PDO
    {
        $place = "host={$this->server->host};port={$this->server->port};dbname=".($database ?? $this->server->database);

        return new PDO($this->server->isPostgres ? "pgsql:$place" : "mysql:$place;charset=utf8mb4", $this->server->user, $this->server->password);
    }
}
