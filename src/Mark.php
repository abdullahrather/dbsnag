<?php

declare(strict_types=1);

namespace Dbsnag;

/** Marks a database as a copy made with dbsnag. Only such a one is ever emptied, to make it anew. */
final readonly class Mark
{
    public const string TABLE = '_dbsnag_copy';

    /** Makes sure the target may be emptied. Changes nothing. */
    public static function check(Database $source, Database $target): void
    {
        $token = self::token($target);
        if ($token === null) {
            $target->mustBeEmpty();
        } elseif ($token === self::token($source)) {
            throw new Problem('Both addresses lead to the same database.');
        }
    }

    /** Empties the target and marks it, first of all, so that a copy that breaks off can be made anew too. */
    public static function renew(Database $target): void
    {
        $target->engine->clear($target);
        $table = $target->engine->table(self::TABLE);
        $target->run("CREATE TABLE $table (token CHAR(32) NOT NULL PRIMARY KEY, note VARCHAR(90))");
        $target->run("INSERT INTO $table VALUES ('".bin2hex(random_bytes(16))."', 'dbsnag copy --replace may empty this database')");
    }

    private static function token(Database $database): ?string
    {
        return $database->engine->has($database, self::TABLE) ? $database->rows('SELECT token FROM '.$database->engine->table(self::TABLE))[0]['token'] ?? '' : null;
    }
}
