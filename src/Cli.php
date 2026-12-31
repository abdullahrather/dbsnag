<?php

declare(strict_types=1);

namespace Dbsnag;

use Composer\InstalledVersions;
use Dbsnag\Choose\Chooser;
use Dbsnag\Choose\Links;
use Dbsnag\Find\Finder;
use Dbsnag\Find\Report;
use Dbsnag\Prove\Prover;
use Dbsnag\Prove\Witness;
use Dbsnag\Replace\Fake;
use Dbsnag\Replace\Key;
use Dbsnag\Replace\Replacer;

final readonly class Cli
{
    private const string HELP = <<<'TEXT'
        Makes a safe test copy of a MySQL or MariaDB database.

        Usage: dbsnag scan [--rows=10000] [--settings=dbsnag.json] [--save] [address]
               dbsnag copy [--rows=10000] [--settings=dbsnag.json] [address] [address of the copy]

        scan looks for personal data and says where it is. It changes nothing and shows no values.
        copy makes a copy with made-up people into an empty database. It only reads the first one, and
        starts once every question about it is answered: scan --save writes them down. Then it looks for
        the real values in the copy, and ends with 1 if it finds one.

          address        such as mysql://user@localhost:3306/shop
                         Better in the variables DBSNAG_FROM and DBSNAG_TO when it holds a password:
                         other programs on this computer can see what stands here.
          --rows=N       about how many rows of each table to look at, 0 for all
          --settings=F   the file with what you said about your columns, dbsnag.json if there is one
                         For a smaller copy, write into it where to start: "rows": {"customers": 100}
          --save         write the open questions into that file, for you to answer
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
                [$file, $rest] = $this->file(array_slice($arguments, 1));
                $isSaved = in_array('--save', $rest, true);
                [$rows, $from] = $this->options(array_values(array_diff($rest, ['--save'])), ['DBSNAG_FROM']);

                return $this->scan($rows, $from, $file, $isSaved);
            }
            if ($first === 'copy') {
                [$file, $rest] = $this->file(array_slice($arguments, 1));
                [$rows, $from, $to] = $this->options($rest, ['DBSNAG_FROM', 'DBSNAG_TO']);

                return $this->copy($rows, $from, $to, $this->settings($file));
            }
            // An address in the wrong place may hold a password.
            throw new Problem((preg_match('/^[\w-]{1,30}$/D', $first) === 1 ? "I don't know \"$first\"." : "I don't know that command.").' See dbsnag --help.');
        } catch (Problem $problem) {
            fwrite($this->err, $problem->getMessage()."\n");

            return 2;
        }
    }

    /**
     * Takes the name of the settings file out of the arguments.
     *
     * @param  list<string>  $arguments
     * @return array{string, list<string>} the file and the other arguments
     */
    private function file(array $arguments): array
    {
        $file = 'dbsnag.json';
        $others = [];
        foreach ($arguments as $argument) {
            if (! str_starts_with($argument, '--settings=')) {
                $others[] = $argument;
            } else {
                $file = substr($argument, strlen('--settings='));
                if (! is_file($file) && ! in_array('--save', $arguments, true)) {
                    throw new Problem("There is no file $file.");
                }
            }
        }

        return [$file, $others];
    }

    private function settings(string $file): Settings
    {
        if (! is_file($file)) {
            return Settings::none();
        }

        return Settings::parse((string) file_get_contents($file));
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

    private function scan(int $rows, Address $from, string $file, bool $isSaved): int
    {
        $settings = $this->settings($file);
        $database = Database::source($from);
        $schema = Schema::of($database);
        $links = $this->links($settings, $database, $schema);
        $scan = (new Finder($database, $rows))->scan($settings->link($schema));
        $open = $settings->apply($scan);
        fwrite($this->out, Report::text($open).Report::links($links));
        if ($isSaved && ($open->questions !== [] || $links !== [])) {
            if (@file_put_contents($file, $settings->with($scan, $links)) === false) {
                throw new Problem("I can't write the file $file.");
            }
            fwrite($this->out, "\nThe questions are in $file. Write one of these words in place of each text with a ?:\n  ".wordwrap(implode(', ', Settings::allowed()), 100, "\n  ")."\n");
        }

        return 0;
    }

    private function copy(int $rows, Address $from, Address $to, Settings $settings): int
    {
        $source = Database::source($from);
        $target = Database::target($to);
        $target->mustBeEmpty();
        $schema = Schema::of($source);
        $links = $this->links($settings, $source, $schema);
        $schema = $settings->link($schema);

        fwrite($this->out, "Looking for personal data in $from\n");
        $scan = $settings->apply((new Finder($source, $rows))->scan($schema));
        fwrite($this->out, Report::text($scan).Report::links($links));
        if ($links !== []) {
            throw new Problem('Nothing was copied, because a smaller copy only fits together when it is known which tables belong together. dbsnag scan --save writes the questions into dbsnag.json for you to answer.');
        }
        if ($scan->questions !== []) {
            throw new Problem('Nothing was copied, because '.count($scan->questions).' of these places may hold personal data. dbsnag scan --save writes the questions into dbsnag.json for you to answer.');
        }
        $replacer = new Replacer($schema, $scan, new Fake(Key::random(), $witness = new Witness), $settings);
        $choice = (new Chooser($source, $schema))->choose($settings->rows);
        fwrite($this->out, "\nCopying to $to\n");

        $replacer->learn($source);
        (new Copier($source, $target, $replacer->row(...), $choice))->copy($schema, function (string $table, int $rows) use ($scan, $choice, $schema): void {
            $of = $choice->count($schema->tables[$table]) === null ? '' : ' of '.$scan->rows[$table]['all'];
            fwrite($this->out, '  '.Report::clean($table).": $rows$of ".("$rows$of" === '1' ? 'row' : 'rows')."\n");
        });
        foreach ((new Extras($source, $target))->copy($schema) as $reason) {
            fwrite($this->out, 'Left out: '.Report::clean($reason)."\n");
        }
        fwrite($this->out, "\nLooking for real values in the copy\n");
        $proof = (new Prover($target, $witness))->prove($schema, function () use ($source, $schema, $choice, $replacer): void {
            foreach ($schema->tables as $table) {
                foreach ($table->select() === [] ? [] : $choice->each($source, $table, $table->select()) as $row) {
                    $replacer->row($table, $row);
                }
            }
        });
        fwrite($this->out, Report::proof($proof, $replacer->silent()));

        return $proof->isClean() ? 0 : 1;
    }

    /**
     * Only a smaller copy needs to know them.
     *
     * @return array<string, string> links that nobody has confirmed yet
     */
    private function links(Settings $settings, Database $database, Schema $schema): array
    {
        return $settings->rows === [] ? [] : $settings->openLinks((new Links($database))->guess($schema));
    }

    private static function version(): string
    {
        return InstalledVersions::getPrettyVersion('abdullahrather/dbsnag') ?? 'unknown';
    }
}
