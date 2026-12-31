<?php

declare(strict_types=1);

namespace Dbsnag;

use Composer\InstalledVersions;
use Dbsnag\Find\Finder;
use Dbsnag\Find\Report;
use Dbsnag\Replace\Fake;
use Dbsnag\Replace\Key;
use Dbsnag\Replace\Replacer;

final readonly class Cli
{
    private const string HELP = <<<'TEXT'
        Makes a safe test copy of a MySQL or MariaDB database.

        Usage: dbsnag scan [--rows=10000] [address]
               dbsnag copy [--rows=10000] [address] [address of the copy]

        scan looks for personal data and says where it is. It changes nothing and shows no values.
        copy makes a copy with made-up people into an empty database. It only reads the first one.

          address        such as mysql://user@localhost:3306/shop
                         Better in the variables DBSNAG_FROM and DBSNAG_TO when it holds a password:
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
                [$rows, $from] = $this->options(array_slice($arguments, 1), ['DBSNAG_FROM']);

                return $this->scan($rows, $from);
            }
            if ($first === 'copy') {
                [$rows, $from, $to] = $this->options(array_slice($arguments, 1), ['DBSNAG_FROM', 'DBSNAG_TO']);

                return $this->copy($rows, $from, $to);
            }
            // An address in the wrong place may hold a password.
            throw new Problem((preg_match('/^[\w-]{1,30}$/D', $first) === 1 ? "I don't know \"$first\"." : "I don't know that command.").' See dbsnag --help.');
        } catch (Problem $problem) {
            fwrite($this->err, $problem->getMessage()."\n");

            return 2;
        }
    }

    /**
     * @param  list<string>  $arguments
     * @param  non-empty-list<string>  $variables  where the addresses are when they aren't given
     * @return array{int, Address, Address} the second address is the first one again when only one is asked for
     */
    private function options(array $arguments, array $variables): array
    {
        $addresses = [];
        $rows = 10_000;
        foreach ($arguments as $argument) {
            if (preg_match('/^--rows=(\d{1,12})$/D', $argument, $match) === 1) {
                $rows = $match[1] === '0' ? PHP_INT_MAX : (int) $match[1];
            } elseif (str_starts_with($argument, '-') || count($addresses) === count($variables)) {
                // Not repeated here, because it could be an address with a password.
                throw new Problem('I expect '.(count($variables) === 1 ? 'one address' : 'two addresses').' and maybe --rows=10000. See dbsnag --help.');
            } else {
                $addresses[] = $argument;
            }
        }
        foreach (array_slice($variables, count($addresses)) as $variable) {
            $addresses[] = getenv($variable) ?: throw new Problem("Which database? Give its address or set $variable. See dbsnag --help.");
        }
        $addresses = array_map(Address::parse(...), $addresses);

        return [$rows, $addresses[0], $addresses[count($addresses) - 1]];
    }

    private function scan(int $rows, Address $from): int
    {
        $database = Database::source($from);
        fwrite($this->out, Report::text((new Finder($database, $rows))->scan(Schema::of($database))));

        return 0;
    }

    private function copy(int $rows, Address $from, Address $to): int
    {
        $source = Database::source($from);
        $target = Database::target($to);
        $target->mustBeEmpty();
        $schema = Schema::of($source);

        fwrite($this->out, "Looking for personal data in $from\n");
        $scan = (new Finder($source, $rows))->scan($schema);
        fwrite($this->out, Report::text($scan)."\nCopying to $to\n");

        $replacer = new Replacer($schema, $scan, new Fake(Key::random()));
        $replacer->learn($source);
        (new Copier($source, $target, $replacer->row(...)))->copy($schema, function (string $table, int $rows): void {
            fwrite($this->out, '  '.Report::clean($table).": $rows ".($rows === 1 ? 'row' : 'rows')."\n");
        });
        foreach ((new Extras($source, $target))->copy($schema) as $reason) {
            fwrite($this->out, 'Left out: '.Report::clean($reason)."\n");
        }
        fwrite($this->out, "Done. Look at the copy before you pass it on: no search finds everything.\n");

        return 0;
    }

    private static function version(): string
    {
        return InstalledVersions::getPrettyVersion('abdullahrather/dbsnag') ?? 'unknown';
    }
}
