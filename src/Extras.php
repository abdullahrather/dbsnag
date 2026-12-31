<?php

declare(strict_types=1);

namespace Dbsnag;

/** Copies what isn't a table: functions, procedures, views and triggers. */
final readonly class Extras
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
        $views = [];
        foreach ($this->routines() as [$kind, $name]) {
            $this->create($kind, $name, $leftOut);
        }
        // A view can use other views. So try all of them, and those that failed once more, as long as that gets further.
        $open = $schema->views;
        do {
            $before = count($open);
            $views = [];
            foreach ($open as $name) {
                $this->create('VIEW', $name, $views);
            }
            $open = array_values(array_intersect($open, array_keys($views)));
        } while ($open !== [] && count($open) < $before);
        foreach ($this->source->rows('SELECT TRIGGER_NAME AS name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY EVENT_OBJECT_TABLE, ACTION_ORDER') as $row) {
            $this->create('TRIGGER', (string) $row['name'], $leftOut);
        }
        foreach ($this->source->rows('SELECT EVENT_NAME AS name FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE() ORDER BY EVENT_NAME') as $row) {
            $leftOut[] = "event {$row['name']}: a test copy shouldn't start jobs by itself";
        }

        return array_values([...$leftOut, ...array_values($views)]);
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

    /** @param array<int|string, string> $leftOut */
    private function create(string $kind, string $name, array &$leftOut): void
    {
        $row = $this->source->rows("SHOW CREATE $kind ".Database::name($name))[0] ?? [];
        $sql = $row['Create '.ucfirst(strtolower($kind))] ?? $row['SQL Original Statement'] ?? null;
        $label = strtolower($kind)." $name";
        if ($sql === null) {
            $leftOut[$name] = "$label: the user of the source database may not read it";

            return;
        }
        // The account it belongs to often doesn't exist on the other server. Without it, it belongs to whoever makes the copy.
        $sql = (string) preg_replace('/ DEFINER\s*=\s*`(?:[^`]|``)*`@`(?:[^`]|``)*`/', '', $sql, 1);
        if (preg_match('/(?<![\w$`])`?'.preg_quote(str_replace('`', '``', $this->source->address->database), '/').'`?\s*\.\s*[`\w$]/iu', $sql) === 1) {
            $leftOut[$name] = "$label: it names the source database, so in the copy it would still use the real data";

            return;
        }
        $mode = $row['sql_mode'] ?? null;
        try {
            if ($mode !== null) {
                $this->target->run('SET SESSION sql_mode = '.$this->target->quote($mode));
            }
            $this->target->run($sql);
            unset($leftOut[$name]);
        } catch (Problem $e) {
            $leftOut[$name] = "$label: {$e->getMessage()}";
        } finally {
            $this->target->run('SET SESSION sql_mode = '.$this->target->quote(Database::SQL_MODE));
        }
    }
}
