<?php

declare(strict_types=1);

namespace Dbsnag;

use Composer\InstalledVersions;
use Dbsnag\Find\Finder;
use Dbsnag\Find\Report;

final readonly class Cli
{
    private const string HELP = <<<'TEXT'
        Makes a safe test copy of a MySQL or MariaDB database.

        Usage: dbsnag scan [--rows=10000] [address]

        scan looks for personal data and says where it is. It changes nothing and shows no values.

          address        such as mysql://user@localhost:3306/shop
                         Better in the variable DBSNAG_FROM when it holds a password:
                         other programs on this computer can see what stands here.
          --rows=N       about how many rows of each table to look at, 0 for all
          -h, --help     show this help
          -V, --version  show the version

        TEXT;

    /**
     * @param  resource  $out
     * @param  resource  $err
     */
    public function __construct(private mixed $out, private mixed $err) {}

    /** @param list<string> $arguments */
    public function run(array $arguments): int
    {
        $first = $arguments[0] ?? '--help';
        if ($first === '-h' || $first === '--help') {
            fwrite($this->out, self::HELP);

            return 0;
        }
        if ($first === '-V' || $first === '--version') {
            fwrite($this->out, 'dbsnag '.self::version()."\n");

            return 0;
        }
        try {
            if ($first === 'scan') {
                return $this->scan(array_slice($arguments, 1));
            }
            // An address in the wrong place may hold a password.
            throw new Problem((preg_match('/^[\w-]{1,30}$/D', $first) === 1 ? "I don't know \"$first\"." : "I don't know that command.").' See dbsnag --help.');
        } catch (Problem $problem) {
            fwrite($this->err, $problem->getMessage()."\n");

            return 2;
        }
    }

    /** @param list<string> $arguments */
    private function scan(array $arguments): int
    {
        $address = null;
        $rows = 10_000;
        foreach ($arguments as $argument) {
            if (preg_match('/^--rows=(\d{1,12})$/D', $argument, $match) === 1) {
                $rows = $match[1] === '0' ? PHP_INT_MAX : (int) $match[1];
            } elseif (str_starts_with($argument, '-') || $address !== null) {
                // Not repeated here, because it could be an address with a password.
                throw new Problem('I expect one address and maybe --rows=10000. See dbsnag --help.');
            } else {
                $address = $argument;
            }
        }
        $address ??= getenv('DBSNAG_FROM') ?: throw new Problem('Which database? Give its address or set DBSNAG_FROM. See dbsnag --help.');
        $database = Database::source(Address::parse($address));
        fwrite($this->out, Report::text((new Finder($database, $rows))->scan(Schema::of($database))));

        return 0;
    }

    private static function version(): string
    {
        return InstalledVersions::getPrettyVersion('abdullahrather/dbsnag') ?? 'unknown';
    }
}
