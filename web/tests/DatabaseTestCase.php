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
    /** @var list<string> */
    private array $made = [];

    private Address $server;

    protected function setUp(): void
    {
        parent::setUp();
        $server = getenv('DBSNAG_TEST_SERVER');
        if ($server === false || $server === '') {
            self::markTestSkipped('DBSNAG_TEST_SERVER is not set.');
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
        $pdo->exec("CREATE DATABASE $name CHARACTER SET utf8mb4");
        $this->made[] = $name;
        $pdo->exec("USE $name");
        foreach (array_filter(explode('; ', $sql)) as $statement) {
            $pdo->exec($statement);
        }

        return ['host' => $this->server->host, 'port' => $this->server->port, 'user' => $this->server->user, 'database' => $name, 'password' => $this->server->password];
    }

    protected function project(string $sql = ''): Project
    {
        return Project::query()->create(['name' => 'Shop', 'source' => $this->database($sql), 'target' => $this->database()]);
    }

    private function pdo(): PDO
    {
        return new PDO("mysql:host={$this->server->host};port={$this->server->port};charset=utf8mb4", $this->server->user, $this->server->password);
    }
}
