<?php

declare(strict_types=1);

namespace Dbsnag\Engine;

use Dbsnag\Database;
use Dbsnag\Problem;
use Dbsnag\Schema;

/** Copies what isn't a table: functions, procedures, views and triggers. */
final readonly class MySqlExtras
{
    public function __construct(private Database $source, private Database $target) {}

    /**
     * Runs after the rows are in, so that no trigger fires while copying.
     *
     * @return list<string> what was left out, and why
     */
    public function copy(Schema $schema): array
    {
        $leftOut = [];
        foreach ($this->routines() as [$kind, $name]) {
            $leftOut[] = $this->create($kind, $name);
        }
        // A view can use other views. So try all of them, and those that failed once more, as long as that gets further.
        $views = array_fill_keys($schema->views, '');
        do {
            $before = count($views);
            foreach (array_keys($views) as $name) {
                $views[$name] = $this->create('VIEW', (string) $name);
            }
            $views = array_filter($views, is_string(...));
        } while ($views !== [] && count($views) < $before);
        foreach ($this->source->rows('SELECT TRIGGER_NAME AS name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY EVENT_OBJECT_TABLE, ACTION_ORDER') as $row) {
            $leftOut[] = $this->create('TRIGGER', (string) $row['name']);
        }
        foreach ($this->source->rows('SELECT EVENT_NAME AS name FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE() ORDER BY EVENT_NAME') as $row) {
            $leftOut[] = "event {$row['name']}: a test copy shouldn't start jobs by itself";
        }

        return array_values(array_filter([...$leftOut, ...array_values($views)], is_string(...)));
    }

    /** @return list<array{string, string}> */
    private function routines(): array
    {
        return array_map(
            static fn (array $row): array => [(string) $row['kind'], (string) $row['name']],
            // Functions first: procedures don't need them to exist, but views do.
            $this->source->rows('SELECT ROUTINE_TYPE AS kind, ROUTINE_NAME AS name FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() ORDER BY ROUTINE_TYPE, ROUTINE_NAME'),
        );
    }

    /** @return string|null why it was left out */
    private function create(string $kind, string $name): ?string
    {
        $row = $this->source->rows("SHOW CREATE $kind ".$this->source->name($name))[0] ?? [];
        $sql = $row['Create '.ucfirst(strtolower($kind))] ?? $row['SQL Original Statement'] ?? null;
        $label = strtolower($kind)." $name";
        if ($sql === null) {
            return "$label: the user of the source database may not read it";
        }
        // The account it belongs to often doesn't exist on the other server. Without it, it belongs to whoever makes the copy.
        $sql = (string) preg_replace('/ DEFINER\s*=\s*`(?:[^`]|``)*`@`(?:[^`]|``)*`/', '', $sql, 1);
        if (preg_match('/(?<![\w$`])`?'.preg_quote(str_replace('`', '``', $this->source->address->database), '/').'`?\s*\.\s*[`\w$]/iu', $sql) === 1) {
            return "$label: it names the source database, so in the copy it would still use the real data";
        }
        $mode = $row['sql_mode'] ?? null;
        try {
            if ($mode !== null) {
                $this->target->run('SET SESSION sql_mode = '.$this->target->quote($mode));
            }
            $this->target->run($sql);

            return null;
        } catch (Problem $e) {
            return "$label: {$e->getMessage()}";
        } finally {
            $this->target->run('SET SESSION sql_mode = '.$this->target->quote(MySql::SQL_MODE));
        }
    }
}
