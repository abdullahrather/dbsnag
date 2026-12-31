<?php

declare(strict_types=1);

namespace Dbsnag;

use Composer\InstalledVersions;

final readonly class Cli
{
    private const string HELP = <<<'TEXT'
        Makes a safe test copy of a MySQL or MariaDB database.

        Usage: dbsnag [--help] [--version]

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
        fwrite($this->err, "I don't know \"$first\". See dbsnag --help.\n");

        return 2;
    }

    private static function version(): string
    {
        return InstalledVersions::getPrettyVersion('abdullahrather/dbsnag') ?? 'unknown';
    }
}
