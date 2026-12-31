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
        $target->run('SET SESSION foreign_key_checks = 0');
        $names = array_column($target->rows("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'VIEW'"), 'name');
        foreach ($names as $name) {
            $target->run('DROP VIEW '.Database::name((string) $name));
        }
        foreach ($target->rows('SELECT ROUTINE_TYPE AS kind, ROUTINE_NAME AS name FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()') as $row) {
            $target->run("DROP {$row['kind']} ".Database::name((string) $row['name']));
        }
        // The mark goes last, so that this can be started again when it breaks off.
        $names = array_column($target->rows("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME = '".self::TABLE."'"), 'name');
        foreach ($names as $name) {
            $target->run('DROP TABLE '.Database::name((string) $name));
        }
        $target->run('SET SESSION foreign_key_checks = 1');
        $target->run('CREATE TABLE '.self::TABLE." (token CHAR(32) NOT NULL PRIMARY KEY) COMMENT 'dbsnag copy --replace may empty this database'");
        $target->run('INSERT INTO '.self::TABLE." VALUES ('".bin2hex(random_bytes(16))."')");
    }

    private static function token(Database $database): ?string
    {
        $has = $database->rows("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '".self::TABLE."'") !== [];

        return $has ? $database->rows('SELECT token FROM '.self::TABLE)[0]['token'] ?? '' : null;
    }
}
