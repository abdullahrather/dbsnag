<?php

declare(strict_types=1);

namespace Dbsnag;

use Dbsnag\Engine\Engine;
use Dbsnag\Engine\MySql;
use Dbsnag\Engine\Postgres;
use SensitiveParameter;

/** Where a database is: mysql://user:password@host:3306/name */
final readonly class Address
{
    public function __construct(
        public string $host,
        public int $port,
        public string $database,
        public string $user,
        #[SensitiveParameter] public string $password,
        public bool $isPostgres = false,
    ) {}

    public static function parse(#[SensitiveParameter] string $address): self
    {
        $parts = parse_url($address);
        $database = is_array($parts) ? rawurldecode(ltrim($parts['path'] ?? '', '/')) : '';
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['mysql', 'mariadb', 'postgres', 'postgresql', 'pgsql'], true) || ($parts['host'] ?? '') === '' || $database === '') {
            throw new Problem('An address looks like this: mysql://user:password@localhost:3306/shop, or postgres:// for PostgreSQL. Characters such as @, / and # in the password are written as %40, %2F and %23.');
        }

        $isPostgres = str_starts_with($parts['scheme'], 'p');

        return new self(
            trim($parts['host'], '[]'),
            $parts['port'] ?? ($isPostgres ? 5432 : 3306),
            $database,
            rawurldecode($parts['user'] ?? ($isPostgres ? 'postgres' : 'root')),
            rawurldecode($parts['pass'] ?? ''),
            $isPostgres,
        );
    }

    public function engine(): Engine
    {
        return $this->isPostgres ? new Postgres : new MySql;
    }

    /** For messages: never with the password. */
    public function __toString(): string
    {
        return "$this->database on $this->host:$this->port";
    }

    /** @return array<string, string|int> what var_dump and error reports show */
    public function __debugInfo(): array
    {
        return ['host' => $this->host, 'port' => $this->port, 'database' => $this->database, 'user' => $this->user, 'password' => '(hidden)'];
    }
}
