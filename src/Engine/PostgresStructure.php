<?php

declare(strict_types=1);

namespace Dbsnag\Engine;

use Dbsnag\Database;
use Dbsnag\Mark;
use Dbsnag\Problem;

/** Makes everything around the rows in the copy. The server writes most of the statements itself. */
final readonly class PostgresStructure
{
    public function __construct(private Database $source, private Database $target) {}

    /** Everything that has to be there before the rows */
    public function tables(): void
    {
        $this->each("SELECT format('CREATE SCHEMA IF NOT EXISTS %I', n.nspname) AS sql FROM pg_namespace n WHERE ".Postgres::OWN.' AND '.Postgres::noExtension('pg_namespace', 'n.oid'), $this->target->run(...));
        // One that can't be installed only matters when a table needs it, and is listed in the end.
        $this->each("SELECT format('CREATE EXTENSION IF NOT EXISTS %I SCHEMA %I CASCADE', x.extname, n.nspname) AS sql FROM pg_extension x JOIN pg_namespace n ON n.oid = x.extnamespace WHERE x.extname <> 'plpgsql'", $this->try(...));

        // Types, functions and tables can need each other in any order. So try all, and those that failed once more, as long as that gets further.
        $needed = [...$this->collations(), ...$this->sequences(), ...$this->types(), ...$this->source->rows($this->tableSql())];
        $others = array_map(static fn (array $row): array => [...$row, 'isOptional' => '1'], $this->functions());
        $waiting = [...$needed, ...$others];
        do {
            $before = count($waiting);
            $problem = null;
            $failed = [];
            foreach ($waiting as $row) {
                $reason = $this->try((string) $row['sql']);
                if ($reason !== null) {
                    $failed[] = $row;
                    $problem ??= isset($row['isOptional']) ? null : $reason;
                }
            }
            $waiting = $failed;
        } while ($waiting !== [] && count($waiting) < $before);
        if ($problem !== null) {
            throw new Problem("The structure can't be copied: $problem");
        }
        $this->partitions();
    }

    /** What would only slow down writing the rows, or fail until all of them are there */
    public function keys(): void
    {
        foreach ($this->source->rows(
            "SELECT format('ALTER TABLE %I.%I ADD CONSTRAINT %I ', n.nspname, c.relname, k.conname) || pg_get_constraintdef(k.oid) AS sql, (k.contype = 'c')::int AS checks
            FROM pg_constraint k JOIN pg_class c ON c.oid = k.conrelid JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE k.contype IN ('p', 'u', 'x', 'c', 'f') AND k.conparentid = 0 AND k.conislocal AND c.relkind IN ('r', 'p') AND ".Postgres::OWN.' AND '.Postgres::noExtension('pg_class', 'c.oid')."
            ORDER BY array_position('{p,u,x,c,f}', k.contype), k.oid"
        ) as $row) {
            $sql = (string) $row['sql'];
            // Made-up values may not fit a condition on real ones. Then it counts for new rows only.
            if ($row['checks'] !== '1' || ($this->try($sql) !== null && $this->try("$sql NOT VALID") !== null)) {
                $this->target->run($sql);
            }
        }
        // "ONLY" would leave the parts of a large table without it.
        $this->each("SELECT replace(pg_get_indexdef(i.indexrelid), format(' ON ONLY %I.%I ', n.nspname, c.relname), format(' ON %I.%I ', n.nspname, c.relname)) AS sql FROM pg_index i JOIN pg_class c ON c.oid = i.indrelid JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE i.indisvalid AND NOT EXISTS (SELECT 1 FROM pg_inherits h WHERE h.inhrelid = i.indexrelid) AND c.relkind IN ('r', 'p') AND NOT EXISTS (SELECT 1 FROM pg_constraint k WHERE k.conindid = i.indexrelid AND k.contype IN ('p', 'u', 'x')) AND ".Postgres::OWN.' AND '.Postgres::noExtension('pg_class', 'c.oid').' ORDER BY i.indexrelid', $this->target->run(...));
        $this->each("SELECT format('SELECT setval(%L::regclass, %s)', format('%I.%I', s.schemaname, s.sequencename), s.last_value) AS sql FROM pg_sequences s WHERE s.last_value IS NOT NULL", $this->try(...));
        $this->each("SELECT format('ALTER SEQUENCE %I.%I OWNED BY %I.%I.%I', sn.nspname, s.relname, tn.nspname, t.relname, a.attname) AS sql
            FROM pg_depend d JOIN pg_class s ON s.oid = d.objid AND s.relkind = 'S' JOIN pg_namespace sn ON sn.oid = s.relnamespace JOIN pg_class t ON t.oid = d.refobjid JOIN pg_namespace tn ON tn.oid = t.relnamespace JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = d.refobjsubid
            WHERE d.classid = 'pg_class'::regclass AND d.refclassid = 'pg_class'::regclass AND d.deptype = 'a'", $this->try(...));
        $this->each("SELECT format('COMMENT ON TABLE %I.%I IS %L', n.nspname, c.relname, d.description) AS sql FROM pg_description d JOIN pg_class c ON c.oid = d.objoid AND d.classoid = 'pg_class'::regclass JOIN pg_namespace n ON n.oid = c.relnamespace WHERE d.objsubid = 0 AND c.relkind IN ('r', 'p') AND ".Postgres::OWN, $this->try(...));
        $this->each("SELECT format('COMMENT ON COLUMN %I.%I.%I IS %L', n.nspname, c.relname, a.attname, d.description) AS sql FROM pg_description d JOIN pg_class c ON c.oid = d.objoid AND d.classoid = 'pg_class'::regclass JOIN pg_namespace n ON n.oid = c.relnamespace JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum = d.objsubid WHERE d.objsubid > 0 AND c.relkind IN ('r', 'p') AND ".Postgres::OWN, $this->try(...));
    }

    /**
     * What works on finished tables. Runs last, so that no trigger fires while copying.
     *
     * @return list<string> what was left out, and why
     */
    public function extras(): array
    {
        $leftOut = [];
        // Functions that needed a view, and views that need a function
        $waiting = array_map(static fn (array $row): array => [...$row, 'reason' => ''], [...$this->functions(), ...$this->views()]);
        do {
            $before = count($waiting);
            foreach ($waiting as $i => $row) {
                $waiting[$i]['reason'] = $this->try((string) $row['sql']);
            }
            $waiting = array_filter($waiting, static fn (array $row): bool => $row['reason'] !== null);
        } while ($waiting !== [] && count($waiting) < $before);
        foreach ($waiting as $row) {
            $leftOut[] = "{$row['label']}: {$row['reason']}";
        }
        $this->each("SELECT pg_get_indexdef(i.indexrelid) AS sql FROM pg_index i JOIN pg_class c ON c.oid = i.indrelid WHERE c.relkind = 'm'", $this->try(...));
        foreach ($this->source->rows(
            "SELECT 'trigger ' || t.tgname AS label, pg_get_triggerdef(t.oid) AS sql FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE NOT t.tgisinternal AND t.tgparentid = 0 AND ".Postgres::OWN.' ORDER BY t.tgname'
        ) as $row) {
            $reason = $this->try((string) $row['sql']);
            if ($reason !== null) {
                $leftOut[] = "{$row['label']}: $reason";
            }
        }
        $missing = "'extension ' || extname || ': it can''t be installed on the other server'";
        $leftOut = [...$leftOut, ...array_diff($this->labels("SELECT $missing AS label FROM pg_extension ORDER BY 1"), $this->labels("SELECT $missing AS label FROM pg_extension", true))];
        $unchecked = "SELECT 'condition ' || conname || ': some made-up values don''t fit it, so it counts for new rows only' AS label FROM pg_constraint WHERE contype = 'c' AND NOT convalidated ORDER BY 1";

        return [
            ...$leftOut,
            ...array_diff($this->labels($unchecked, true), $this->labels($unchecked)),
            ...$this->policies(),
            ...$this->labels("SELECT 'operator ' || o.oprname || ': dbsnag doesn''t copy operators' AS label FROM pg_operator o JOIN pg_namespace n ON n.oid = o.oprnamespace WHERE ".Postgres::OWN.' AND '.Postgres::noExtension('pg_operator', 'o.oid').' ORDER BY 1'),
            ...$this->labels("SELECT 'text search ' || t.cfgname || ': dbsnag doesn''t copy its settings' AS label FROM pg_ts_config t JOIN pg_namespace n ON n.oid = t.cfgnamespace WHERE ".Postgres::OWN.' AND '.Postgres::noExtension('pg_ts_config', 't.oid').' ORDER BY 1'),
            ...$this->labels("SELECT 'cast from ' || format_type(k.castsource, NULL) || ' to ' || format_type(k.casttarget, NULL) || ': dbsnag doesn''t copy casts' AS label FROM pg_cast k WHERE k.oid >= 16384 AND ".Postgres::noExtension('pg_cast', 'k.oid').' ORDER BY 1'),
            ...$this->labels("SELECT 'foreign table ' || c.relname || ': the copy would still use the real data' AS label FROM pg_class c WHERE c.relkind = 'f' ORDER BY 1"),
            ...$this->labels("SELECT 'large objects: dbsnag doesn''t copy them' AS label WHERE EXISTS (SELECT 1 FROM pg_largeobject_metadata)"),
            ...$this->labels("SELECT 'event trigger ' || evtname || ': a test copy shouldn''t start jobs by itself' AS label FROM pg_event_trigger v WHERE ".Postgres::noExtension('pg_event_trigger', 'v.oid').' ORDER BY 1'),
            ...$this->labels("SELECT 'rule ' || r.rulename || ': dbsnag doesn''t copy rules' AS label FROM pg_rewrite r JOIN pg_class c ON c.oid = r.ev_class JOIN pg_namespace n ON n.oid = c.relnamespace WHERE r.rulename <> '_RETURN' AND ".Postgres::OWN.' ORDER BY 1'),
            ...$this->labels("SELECT 'function ' || p.proname || ': dbsnag doesn''t copy functions over several rows' AS label FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE p.prokind IN ('a', 'w') AND ".Postgres::OWN.' AND '.Postgres::noExtension('pg_proc', 'p.oid').' ORDER BY 1'),
        ];
    }

    /** @return list<array<string, string|null>> */
    private function collations(): array
    {
        // The locale moved into other columns twice since version 13.
        return $this->source->rows("SELECT format('CREATE COLLATION %I.%I (', n.nspname, l.collname) || CASE l.collprovider
                    WHEN 'c' THEN format('LC_COLLATE = %L, LC_CTYPE = %L', l.collcollate, l.collctype)
                    ELSE format('PROVIDER = %s, LOCALE = %L', CASE l.collprovider WHEN 'i' THEN 'icu' ELSE 'builtin' END, coalesce(to_jsonb(l)->>'colllocale', to_jsonb(l)->>'colliculocale', l.collcollate)) END
                || coalesce(', RULES = ' || quote_literal(to_jsonb(l)->>'collicurules'), '') || CASE WHEN l.collisdeterministic THEN '' ELSE ', DETERMINISTIC = false' END || ')' AS sql
            FROM pg_collation l JOIN pg_namespace n ON n.oid = l.collnamespace WHERE ".Postgres::OWN.' AND '.Postgres::noExtension('pg_collation', 'l.oid'));
    }

    /**
     * Which rows an account may see. Without them, an application that relies on it would show too much.
     *
     * @return list<string> what was left out
     */
    private function policies(): array
    {
        $leftOut = $open = [];
        foreach ($this->source->rows("SELECT c.oid, format('%s on %s', p.polname, c.relname) AS label, format('CREATE POLICY %I ON %I.%I AS %s FOR %s TO %s', p.polname, n.nspname, c.relname, CASE WHEN p.polpermissive THEN 'PERMISSIVE' ELSE 'RESTRICTIVE' END,
                    CASE p.polcmd WHEN 'r' THEN 'SELECT' WHEN 'a' THEN 'INSERT' WHEN 'w' THEN 'UPDATE' WHEN 'd' THEN 'DELETE' ELSE 'ALL' END,
                    (SELECT string_agg(CASE WHEN r = 0 THEN 'PUBLIC' ELSE quote_ident(pg_get_userbyid(r)) END, ', ') FROM unnest(p.polroles) r))
                || coalesce(' USING (' || pg_get_expr(p.polqual, p.polrelid) || ')', '') || coalesce(' WITH CHECK (' || pg_get_expr(p.polwithcheck, p.polrelid) || ')', '') AS sql
            FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid JOIN pg_namespace n ON n.oid = c.relnamespace ORDER BY c.relname, p.polname") as $row) {
            $reason = $this->try((string) $row['sql']);
            if ($reason !== null) {
                $leftOut[] = "rule for rows {$row['label']}: $reason";
                $open[(string) $row['oid']] = true;
            }
        }
        // The search for real values at the end has to see every row.
        $seesAll = $this->target->rows('SELECT (rolsuper OR rolbypassrls)::int AS yes FROM pg_roles WHERE rolname = current_user') === [['yes' => '1']];
        foreach ($this->source->rows("SELECT c.oid, c.relname AS name, format('ALTER TABLE %I.%I ', n.nspname, c.relname) AS sql, c.relforcerowsecurity::int AS forced FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE c.relrowsecurity ORDER BY c.relname") as $row) {
            if (isset($open[(string) $row['oid']])) {
                continue; // Nobody would see a single row then.
            }
            $this->target->run($row['sql'].'ENABLE ROW LEVEL SECURITY');
            if ($row['forced'] === '1' && $seesAll) {
                $this->target->run($row['sql'].'FORCE ROW LEVEL SECURITY');
            } elseif ($row['forced'] === '1') {
                $leftOut[] = "rules for rows on {$row['name']} also for its owner: this account couldn't check the copy then";
            }
        }

        return $leftOut;
    }

    /** @return list<array<string, string|null>> */
    private function sequences(): array
    {
        return $this->source->rows(
            "SELECT format('CREATE SEQUENCE %I.%I AS %s', n.nspname, c.relname, format_type(s.seqtypid, NULL)) || ".self::options()." AS sql
            FROM pg_sequence s JOIN pg_class c ON c.oid = s.seqrelid JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.classid = 'pg_class'::regclass AND d.objid = c.oid AND d.deptype IN ('i', 'e')) AND ".Postgres::OWN
        );
    }

    /** What a sequence counts like. Needs s for pg_sequence. */
    private static function options(): string
    {
        return "format(' INCREMENT %s MINVALUE %s MAXVALUE %s START %s CACHE %s', s.seqincrement, s.seqmin, s.seqmax, s.seqstart, s.seqcache) || CASE WHEN s.seqcycle THEN ' CYCLE' ELSE '' END";
    }

    /** @return list<array<string, string|null>> */
    private function types(): array
    {
        $own = Postgres::OWN.' AND '.Postgres::noExtension('pg_type', 't.oid');

        return [
            ...$this->source->rows("SELECT format('CREATE TYPE %I.%I AS ENUM (%s)', n.nspname, t.typname, (SELECT string_agg(quote_literal(e.enumlabel), ', ' ORDER BY e.enumsortorder) FROM pg_enum e WHERE e.enumtypid = t.oid)) AS sql
                FROM pg_type t JOIN pg_namespace n ON n.oid = t.typnamespace WHERE t.typtype = 'e' AND $own"),
            ...$this->source->rows("SELECT format('CREATE DOMAIN %I.%I AS %s', n.nspname, t.typname, format_type(t.typbasetype, t.typtypmod)) || coalesce(' DEFAULT ' || t.typdefault, '') || CASE WHEN t.typnotnull THEN ' NOT NULL' ELSE '' END
                    || coalesce((SELECT string_agg(format(' CONSTRAINT %I ', k.conname) || pg_get_constraintdef(k.oid), '') FROM pg_constraint k WHERE k.contypid = t.oid AND k.contype = 'c'), '') AS sql
                FROM pg_type t JOIN pg_namespace n ON n.oid = t.typnamespace WHERE t.typtype = 'd' AND $own"),
            ...$this->source->rows("SELECT format('CREATE TYPE %I.%I AS (%s)', n.nspname, t.typname, (SELECT string_agg(format('%I %s', a.attname, format_type(a.atttypid, a.atttypmod)), ', ' ORDER BY a.attnum) FROM pg_attribute a WHERE a.attrelid = t.typrelid AND a.attnum > 0 AND NOT a.attisdropped)) AS sql
                FROM pg_type t JOIN pg_namespace n ON n.oid = t.typnamespace JOIN pg_class c ON c.oid = t.typrelid AND c.relkind = 'c' WHERE $own"),
        ];
    }

    private function tableSql(): string
    {
        return "SELECT format('CREATE %sTABLE %I.%I (', CASE c.relpersistence WHEN 'u' THEN 'UNLOGGED ' ELSE '' END, n.nspname, c.relname) || coalesce((
                SELECT string_agg(format('%I %s', a.attname, format_type(a.atttypid, a.atttypmod))
                    || CASE WHEN a.attcollation NOT IN (0, t.typcollation) THEN (SELECT format(' COLLATE %I.%I', cn.nspname, co.collname) FROM pg_collation co JOIN pg_namespace cn ON cn.oid = co.collnamespace WHERE co.oid = a.attcollation) ELSE '' END
                    || CASE WHEN a.attidentity <> '' THEN format(' GENERATED %s AS IDENTITY (', CASE a.attidentity WHEN 'a' THEN 'ALWAYS' ELSE 'BY DEFAULT' END) || (
                            SELECT format('SEQUENCE NAME %I.%I', sn.nspname, sc.relname) || ".self::options()." FROM pg_depend d JOIN pg_sequence s ON s.seqrelid = d.objid JOIN pg_class sc ON sc.oid = d.objid JOIN pg_namespace sn ON sn.oid = sc.relnamespace
                            WHERE d.classid = 'pg_class'::regclass AND d.refclassid = 'pg_class'::regclass AND d.refobjid = c.oid AND d.refobjsubid = a.attnum AND d.deptype = 'i') || ')'
                        WHEN a.attgenerated <> '' THEN format(' GENERATED ALWAYS AS (%s) %s', pg_get_expr(f.adbin, f.adrelid), CASE a.attgenerated WHEN 's' THEN 'STORED' ELSE 'VIRTUAL' END)
                        WHEN f.adbin IS NOT NULL THEN ' DEFAULT ' || pg_get_expr(f.adbin, f.adrelid) ELSE '' END
                    || CASE WHEN a.attnotnull THEN ' NOT NULL' ELSE '' END, ', ' ORDER BY a.attnum)
                FROM pg_attribute a JOIN pg_type t ON t.oid = a.atttypid LEFT JOIN pg_attrdef f ON f.adrelid = a.attrelid AND f.adnum = a.attnum
                WHERE a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped), '') || ')' || CASE WHEN c.relkind = 'p' THEN ' PARTITION BY ' || pg_get_partkeydef(c.oid) ELSE '' END AS sql
            FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind IN ('r', 'p') AND NOT c.relispartition AND NOT (n.nspname = 'public' AND c.relname = '".Mark::TABLE."') AND ".Postgres::OWN.' AND '.Postgres::noExtension('pg_class', 'c.oid').' ORDER BY c.oid';
    }

    /** The parts of large tables, from the outside to the inside */
    private function partitions(): void
    {
        $this->each("WITH RECURSIVE part AS (
                SELECT i.inhrelid AS oid, i.inhparent AS parent, 1 AS depth FROM pg_inherits i JOIN pg_class c ON c.oid = i.inhparent WHERE c.relkind = 'p' AND NOT c.relispartition
                UNION ALL SELECT i.inhrelid, i.inhparent, part.depth + 1 FROM pg_inherits i JOIN part ON part.oid = i.inhparent)
            SELECT format('CREATE %sTABLE %I.%I PARTITION OF %I.%I ', CASE c.relpersistence WHEN 'u' THEN 'UNLOGGED ' ELSE '' END, n.nspname, c.relname, pn.nspname, p.relname) || pg_get_expr(c.relpartbound, c.oid) || CASE WHEN c.relkind = 'p' THEN ' PARTITION BY ' || pg_get_partkeydef(c.oid) ELSE '' END AS sql
            FROM part JOIN pg_class c ON c.oid = part.oid JOIN pg_namespace n ON n.oid = c.relnamespace JOIN pg_class p ON p.oid = part.parent JOIN pg_namespace pn ON pn.oid = p.relnamespace
            WHERE c.relkind IN ('r', 'p') ORDER BY part.depth, c.oid", $this->target->run(...));
    }

    /** @return list<array<string, string|null>> */
    private function functions(): array
    {
        return $this->source->rows("SELECT CASE p.prokind WHEN 'p' THEN 'procedure ' ELSE 'function ' END || p.proname AS label, pg_get_functiondef(p.oid) AS sql
            FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE p.prokind IN ('f', 'p') AND ".Postgres::OWN.' AND '.Postgres::noExtension('pg_proc', 'p.oid').' ORDER BY p.oid');
    }

    /** @return list<array<string, string|null>> */
    private function views(): array
    {
        return $this->source->rows("SELECT 'view ' || c.relname AS label, format('CREATE %s %I.%I AS ', CASE c.relkind WHEN 'm' THEN 'MATERIALIZED VIEW' ELSE 'VIEW' END, n.nspname, c.relname) || pg_get_viewdef(c.oid) AS sql
            FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE c.relkind IN ('v', 'm') AND ".Postgres::OWN.' AND '.Postgres::noExtension('pg_class', 'c.oid').' ORDER BY c.oid');
    }

    /** @return list<string> */
    private function labels(string $sql, bool $isTarget = false): array
    {
        return array_map(static fn (array $row): string => (string) $row['label'], ($isTarget ? $this->target : $this->source)->rows($sql));
    }

    /** @param callable(string): mixed $do */
    private function each(string $sql, callable $do): void
    {
        foreach ($this->source->rows($sql) as $row) {
            $do((string) $row['sql']);
        }
    }

    /** @return string|null why it didn't work */
    private function try(string $sql): ?string
    {
        try {
            $this->target->run($sql);

            return null;
        } catch (Problem $problem) {
            return $problem->getMessage();
        }
    }
}
