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
        $target->run('CREATE TABLE '.self::TABLE." (token CHAR(32) NOT NULL PRIMARY KEY) COMMENT 'dbsnag copy --replace may empty this database'");
        $target->run('INSERT INTO '.self::TABLE." VALUES ('".bin2hex(random_bytes(16))."')");
    }

    private static function token(Database $database): ?string
    {
        $has = $database->rows("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '".self::TABLE."'") !== [];

        return $has ? $database->rows('SELECT token FROM '.self::TABLE)[0]['token'] ?? '' : null;
    }
}
