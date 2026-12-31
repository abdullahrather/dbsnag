<?php

declare(strict_types=1);

namespace Dbsnag;

use Composer\InstalledVersions;
use Dbsnag\Choose\Chooser;
use Dbsnag\Choose\Links;
use Dbsnag\Find\Finder;
use Dbsnag\Find\Finding;
use Dbsnag\Find\Report;
use Dbsnag\Find\Scan;
use Dbsnag\Prove\Proof;
use Dbsnag\Prove\Prover;
use Dbsnag\Prove\Witness;
use Dbsnag\Replace\Fake;
use Dbsnag\Replace\Key;
use Dbsnag\Replace\Replacer;

final readonly class Cli
{
    private const string HELP = <<<'TEXT'
        Makes a safe test copy of a MySQL, MariaDB or PostgreSQL database.

        Usage: dbsnag scan [--rows=10000] [--settings=dbsnag.json] [--report=F] [--save] [address]
               dbsnag copy [--rows=10000] [--settings=dbsnag.json] [--report=F] [--replace] [address] [address of the copy]

        scan looks for personal data and says where it is. It changes nothing and shows no values.
        copy makes a copy with made-up people into an empty database. It only reads the first one, and
        starts once every question about it is answered: scan --save writes them down. Then it looks for
        the real values in the copy, and ends with 1 if it finds one.

          address        such as mysql://user@localhost:3306/shop or postgres://user@localhost:5432/shop
                         Better in the variables DBSNAG_FROM and DBSNAG_TO when it holds a password:
                         other programs on this computer can see what stands here.
          --rows=N       about how many rows of each table to look at, 0 for all
          --settings=F   the file with what you said about your columns, dbsnag.json if there is one
                         For a smaller copy, write into it where to start: "rows": {"customers": 100}
          --report=F     write the report into a file too, as .json or .html
          --save         write the open questions into that file, for you to answer
          --replace      make an earlier copy anew: empties the second database, but only when it was made
                         with --replace too, and nothing else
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
                return $this->scan(Options::parse(array_slice($arguments, 1), ['DBSNAG_FROM'], '--save'));
            }
            if ($first === 'copy') {
                return $this->copy(Options::parse(array_slice($arguments, 1), ['DBSNAG_FROM', 'DBSNAG_TO'], '--replace'));
            }
            // An address in the wrong place may hold a password.
            throw new Problem((preg_match('/^[\w-]{1,30}$/D', $first) === 1 ? "I don't know \"$first\"." : "I don't know that command.").' See dbsnag --help.');
        } catch (Problem $problem) {
            fwrite($this->err, $problem->getMessage()."\n");

            return 2;
        }
    }

    private function settings(string $file): Settings
    {
        if (! is_file($file)) {
            return Settings::none();
        }

        return Settings::parse((string) file_get_contents($file));
    }

    private function scan(Options $options): int
    {
        $file = $options->settings;
        $settings = $this->settings($file);
        $database = Database::source($options->addresses[0]);
        $schema = Schema::of($database);
        $links = $this->links($settings, $database, $schema);
        $scan = (new Finder($database, $options->rows))->scan($settings->link($schema));
        $open = $settings->apply($scan);
        fwrite($this->out, Report::text($open).Report::links($links));
        self::report($options, $open, $links);
        if ($options->isSaved && ($open->questions !== [] || $links !== [])) {
            if (@file_put_contents($file, $settings->with($scan, $links)) === false) {
                throw new Problem("I can't write the file $file.");
            }
            fwrite($this->out, "\nThe questions are in $file. Write one of these words in place of each text with a ?:\n  ".wordwrap(implode(', ', Settings::allowed()), 100, "\n  ")."\n");
        }

        return 0;
    }

    private function copy(Options $options): int
    {
        [$from, $to] = [$options->addresses[0], $options->addresses[1] ?? $options->addresses[0]];
        if ($from->isPostgres !== $to->isPostgres) {
            throw new Problem('The copy needs the same kind of database: PostgreSQL for PostgreSQL, and MySQL or MariaDB for MySQL or MariaDB.');
        }
        $settings = $this->settings($options->settings);
        $source = Database::source($from);
        $target = Database::target($to);
        $options->isReplaced ? Mark::check($source, $target) : $target->mustBeEmpty();
        $schema = Schema::of($source);
        $links = $this->links($settings, $source, $schema);
        $schema = $settings->link($schema);

        fwrite($this->out, "Looking for personal data in $from\n");
        $scan = $settings->apply((new Finder($source, $options->rows))->scan($schema));
        fwrite($this->out, Report::text($scan).Report::links($links));
        if ($links !== [] || $scan->questions !== []) {
            self::report($options, $scan, $links);
        }
        if ($links !== []) {
            throw new Problem('Nothing was copied, because a smaller copy only fits together when it is known which tables belong together. dbsnag scan --save writes the questions into dbsnag.json for you to answer.');
        }
        if ($scan->questions !== []) {
            throw new Problem('Nothing was copied, because '.count($scan->questions).' of these places may hold personal data. dbsnag scan --save writes the questions into dbsnag.json for you to answer.');
        }
        $replacer = new Replacer($schema, $scan, new Fake(Key::random(), $witness = new Witness), $settings);
        $choice = (new Chooser($source, $schema))->choose($settings->rows);
        $witness->expect(array_sum(array_map(static fn (Finding $finding): int => $choice->count($schema->tables[$finding->table]) ?? $scan->rows[$finding->table]['all'], $scan->findings)));
        fwrite($this->out, "\nCopying to $to\n");

        if ($options->isReplaced) {
            Mark::renew($target);
        }
        $replacer->learn($source);
        $copied = [];
        (new Copier($source, $target, $replacer->row(...), $choice))->copy($schema, function (string $table, int $rows) use ($scan, $choice, $schema, &$copied): void {
            $copied[$table] = $rows;
            $of = $choice->count($schema->tables[$table]) === null ? '' : ' of '.$scan->rows[$table]['all'];
            fwrite($this->out, '  '.Report::clean($table).": $rows$of ".("$rows$of" === '1' ? 'row' : 'rows')."\n");
        });
        foreach ($target->engine->extras($source, $target, $schema) as $reason) {
            fwrite($this->out, 'Left out: '.Report::clean($reason)."\n");
        }
        fwrite($this->out, "\nLooking for real values in the copy\n");
        $proof = (new Prover($target, $witness))->prove($schema, function () use ($source, $schema, $choice, $replacer): void {
            foreach ($schema->tables as $table) {
                foreach ($table->select($source) === [] ? [] : $choice->each($source, $table, $table->select($source)) as $row) {
                    $replacer->row($table, $row);
                }
            }
        })->allow($settings->allowed);
        fwrite($this->out, Report::proof($proof, $replacer->silent()));
        try {
            self::report($options, $scan, $links, $copied, $proof, $replacer->silent());
        } catch (Problem $problem) {
            // What was found in the copy matters more than the file about it.
            fwrite($this->err, $problem->getMessage()."\n");
        }

        return $proof->isClean() ? 0 : 1;
    }

    /**
     * @param  array<string, string>  $links
     * @param  array<string, int>  $copied
     * @param  list<string>  $silent
     */
    private static function report(Options $options, Scan $scan, array $links, array $copied = [], ?Proof $proof = null, array $silent = []): void
    {
        if ($options->report !== null) {
            Document::of($options->addresses[0]->database, $scan, $links, $copied, $proof, $silent)->write($options->report);
        }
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
