<?php

declare(strict_types=1);

namespace Dbsnag\Tests\Engine;

use Dbsnag\Address;
use Dbsnag\Choose\Links;
use Dbsnag\Copier;
use Dbsnag\Database;
use Dbsnag\Problem;
use Dbsnag\Schema;
use Dbsnag\Settings;
use Dbsnag\Tests\PostgresTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PostgresTest extends PostgresTestCase
{
    public function test_the_source_refuses_every_write_and_shows_one_moment(): void
    {
        $address = $this->create('CREATE TABLE people (id int); INSERT INTO people VALUES (1)');
        $source = Database::source($address);
        self::assertCount(1, $source->rows('SELECT id FROM public.people'));
        Database::target($address)->run('INSERT INTO public.people VALUES (2)');
        self::assertCount(1, $source->rows('SELECT id FROM public.people'));

        foreach (['DELETE FROM public.people', 'INSERT INTO public.people VALUES (3)', 'DROP TABLE public.people', 'CREATE TABLE public.more (id int)'] as $write) {
            try {
                Database::source($address)->run($write);
                self::fail("$write went through.");
            } catch (Problem $e) {
                self::assertStringContainsString('read-only transaction', $e->getMessage());
            }
        }
    }

    public function test_a_failed_connection_says_why_without_the_password(): void
    {
        $address = $this->create();
        $this->expectException(Problem::class);
        $this->expectExceptionMessageMatches('/^(?!.*topsecret).*password authentication failed/');

        Database::source(new Address($address->host, $address->port, $address->database, 'nobody', 'topsecret', true));
    }

    #[DataProvider('failing')]
    public function test_an_error_never_shows_a_value(string $sql, string $still): void
    {
        $target = Database::target($this->create("CREATE TABLE people (mail varchar(20), born date, size int, CONSTRAINT one_mail UNIQUE (mail), CHECK (size < 9)); INSERT INTO people (mail) VALUES ('mia@example.org')"));
        try {
            $target->run($sql);
            self::fail('It went through.');
        } catch (Problem $e) {
            self::assertStringNotContainsString('mia', $e->getMessage());
            self::assertStringContainsString($still, $e->getMessage());
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function failing(): iterable
    {
        yield 'twice the same' => ["INSERT INTO public.people (mail) VALUES ('mia@example.org')", 'one_mail'];
        yield 'wrong date' => ["INSERT INTO public.people (born) VALUES ('mia@example.org')", '(value hidden)'];
        yield 'quotes in the value' => ["INSERT INTO public.people (born) VALUES ('a\" mia \"b')", '(value hidden)'];
        yield 'several lines in the value' => ["INSERT INTO public.people (born) VALUES ('a\nmia')", 'invalid input syntax'];
        yield 'a number that is none' => ["INSERT INTO public.people (size) VALUES ('mia')", '(value hidden)'];
        yield 'too long' => ["INSERT INTO public.people (mail) VALUES ('mia.with.a.long.name@example.org')", 'too long'];
        yield 'against a condition' => ["INSERT INTO public.people (mail, size) VALUES ('mia', 12)", 'people_size_check'];
        yield 'mistake in the statement' => ["INSERT INTO public.people (mail) VALUES ('mia@example.org' 'x' oops", 'syntax error'];
    }

    public function test_a_failing_question_leaves_the_connection_usable(): void
    {
        $source = Database::source($this->create('CREATE TABLE people (id int); INSERT INTO people VALUES (1)'));
        try {
            $source->rows('SELECT id FROM public.people WHERE id = now()');
            self::fail('It went through.');
        } catch (Problem) {
        }

        self::assertCount(1, $source->rows('SELECT id FROM public.people'));
    }

    public function test_a_large_table_does_not_have_to_fit_into_memory(): void
    {
        $address = $this->create("CREATE TABLE files (id serial, body text); INSERT INTO files (body) SELECT repeat('x', 200000) FROM generate_series(1, 300)");
        $source = Database::source($address);
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $count = 0;
        foreach ($source->each('SELECT body FROM public.files') as $row) {
            $count += strlen((string) $row['body']) === 200_000 ? 1 : 0;
        }

        self::assertSame(300, $count);
        self::assertLessThan(45_000_000, memory_get_peak_usage() - $before, 'All rows together have 60 million bytes.');
    }

    public function test_it_reads_tables_keys_and_relations(): void
    {
        $schema = Schema::of(Database::source($this->create(<<<'SQL'
            CREATE SCHEMA crm;
            CREATE DOMAIN crm.mail AS varchar(80) CHECK (VALUE LIKE '%@%');
            CREATE TYPE mood AS ENUM ('good', 'bad');
            CREATE TABLE crm.regions (country char(2), code varchar(5), PRIMARY KEY (country, code));
            CREATE TABLE people (
                id int GENERATED ALWAYS AS IDENTITY PRIMARY KEY, mail varchar(120) NOT NULL, other crm.mail, dropped int, invited_by int, country char(2), region varchar(5), mood mood, tags text[], place point,
                net inet, mail_length int GENERATED ALWAYS AS (length(mail)) STORED, login text, nick text, gone date,
                CONSTRAINT one_mail UNIQUE (mail),
                CONSTRAINT inviter FOREIGN KEY (invited_by) REFERENCES people (id),
                CONSTRAINT place FOREIGN KEY (country, region) REFERENCES crm.regions (country, code)
            );
            ALTER TABLE people DROP COLUMN dropped;
            COMMENT ON COLUMN people.mail IS 'login';
            CREATE UNIQUE INDEX one_login ON people (lower(login));
            CREATE UNIQUE INDEX one_nick ON people (nick) WHERE gone IS NULL;
            CREATE TABLE "odd ""name" ("a b" text);
            CREATE TABLE days (day date, note text) PARTITION BY RANGE (day);
            CREATE TABLE days_2026 PARTITION OF days FOR VALUES FROM ('2026-01-01') TO ('2027-01-01');
            CREATE VIEW mails AS SELECT mail FROM people;
            SQL)));

        self::assertSame(['days', 'odd "name', 'people', 'crm.regions'], array_keys($schema->tables));
        self::assertSame(['mails'], $schema->views);
        $people = $schema->tables['people'];
        self::assertSame(['id' => 'int', 'mail' => 'varchar', 'other' => 'varchar', 'invited_by' => 'int', 'country' => 'char', 'region' => 'varchar', 'mood' => 'enum', 'tags' => 'json', 'place' => 'other', 'net' => 'varchar', 'mail_length' => 'int', 'login' => 'text', 'nick' => 'text', 'gone' => 'date'], array_map(static fn ($column): string => $column->type, $people->columns));
        self::assertSame(['id'], $people->primaryKey);
        self::assertSame(['one_mail' => ['mail']], $people->uniqueKeys);
        self::assertSame(['login', 'nick', 'gone'], $people->different);
        $mail = $people->columns['mail'];
        self::assertSame([120, false, false, 'login'], [$mail->length, $mail->nullable, $mail->generated, $mail->comment]);
        self::assertSame([80, true, 'text[]'], [$people->columns['other']->length, $people->columns['mail_length']->generated, $people->columns['tags']->native]);
        [$inviter, $place] = $people->foreignKeys;
        self::assertSame(['inviter', ['invited_by'], 'people', ['id']], [$inviter->name, $inviter->columns, $inviter->otherTable, $inviter->otherColumns]);
        self::assertSame(['place', ['country', 'region'], 'crm.regions', ['country', 'code']], [$place->name, $place->columns, $place->otherTable, $place->otherColumns]);
        self::assertSame(['country', 'code'], $schema->tables['crm.regions']->primaryKey);
    }

    public function test_it_says_what_it_cannot_copy(): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionMessage('The table cities inherits from another one.');

        Schema::of(Database::source($this->create('CREATE TABLE places (id int); CREATE TABLE cities (mayor text) INHERITS (places)')));
    }

    public function test_every_value_arrives_as_it_was(): void
    {
        $from = $this->create(<<<'SQL'
            CREATE EXTENSION citext; CREATE EXTENSION hstore;
            CREATE TYPE mood AS ENUM ('good', 'it''s bad'); CREATE TYPE pair AS (a int, b text);
            CREATE TABLE t (
                id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, a smallint, b numeric(30, 10), c real, d double precision, e boolean, f char(6), g varchar(40), h text, i citext, j json, k jsonb, l bytea, m date, n timestamp, o timestamptz, p time, q timetz,
                r interval, s inet, t cidr, u macaddr, v uuid, w mood, x text[], y int[], z varchar(20)[], aa hstore, bb pair, cc point, dd int4range, ee tsvector, ff xml, gg bit(3), hh money, ii mood[], jj boolean[], kk timestamptz[], "odd ""name" text, ll text[][], mm float8[], nn char(3)[]
            );
            INSERT INTO t (a, b, c, d, e, f, g, h, i, j, k, l, m, n, o, p, q, r, s, t, u, v, w, x, y, z, aa, bb, cc, dd, ee, ff, gg, hh, ii, jj, kk, "odd ""name", ll, mm, nn) VALUES
                (-5, 12345678901234567890.0123456789, 0.1, 0.1::float8 + 0.2, true, 'ab', E'O''Neil \\ "x"', E'two\nlines Ü 🙂 ?', 'MiXed', '{"b": 1, "a":  [1.50]}', '{"b": 1, "a": [1.50]}', '\x00ff275c', '1980-02-29', '2026-01-02 03:04:05.678901', '2026-07-02 03:04:05.1+02', '23:59:59.5', '23:59:59+02',
                 '1 year -2 days 03:04:05', '10.0.0.7/24', '10.0.0.0/24', '08:00:2b:01:02:03', '3f2504e0-4f89-41d3-9a0c-0305e82c3301', 'it''s bad', ARRAY['a "quoted" \ one', 'NULL', NULL, '', '{x,y}', 'Ü'], '{1,NULL,3}', '{a,"b c"}', 'a=>1, "b c"=>NULL', '(1,"x, y")', '(1.5,2)', '[1,5)', 'fat:2 cat:3', '<a>b</a>', B'101', 12.5, ARRAY['good']::mood[], '{t,f}', '{"2026-01-01 00:00:00+01"}', 'x', '{{a,b},{c,"d e"}}', '{0.1,NaN}', '{ab,c}'),
                (NULL, 'NaN', 'Infinity', '-Infinity', false, '', '', '', '', 'null', '"x"', '', 'infinity', '0044-03-15 12:00:00 BC', '-infinity', '00:00', '00:00+00', '0', '::1', '::/0', NULL, NULL, 'good', '{}', '{}', NULL, '', '(,)', NULL, 'empty', '', NULL, NULL, -1, '{}', '{}', '{}', NULL, '{}', '{}', '{}');
            INSERT INTO t DEFAULT VALUES;
            SQL);
        $to = $this->create();
        $source = Database::source($from);
        $target = Database::target($to);

        (new Copier($source, $target))->copy(Schema::of($source));

        $all = 'SELECT md5(t::text) AS sum, t::text AS row FROM public.t ORDER BY id';
        self::assertSame($source->rows($all), $target->rows($all));
        self::assertCount(3, $target->rows($all));
        $target->run('INSERT INTO public.t DEFAULT VALUES');
        self::assertSame('4', $target->rows('SELECT max(id) AS id FROM public.t')[0]['id']);
    }

    public function test_the_structure_arrives_as_it_was(): void
    {
        $from = $this->create(<<<'SQL'
            CREATE SCHEMA "my crm"; CREATE COLLATION natural_order (provider = icu, locale = 'und-u-kn'); CREATE COLLATION no_case (provider = icu, locale = 'und-u-ks-level2', deterministic = false);
            CREATE UNLOGGED TABLE hits (word text COLLATE no_case, page text COLLATE natural_order);
            CREATE SEQUENCE numbers INCREMENT 5 START 100 MAXVALUE 100000 CYCLE; SELECT nextval('numbers'), nextval('numbers');
            CREATE FUNCTION next_number() RETURNS bigint LANGUAGE sql AS $$ SELECT nextval('public.numbers') $$;
            CREATE DOMAIN positive AS int DEFAULT 1 NOT NULL CONSTRAINT above CHECK (VALUE > 0);
            CREATE TYPE "my crm".state AS ENUM ('b', 'a');
            CREATE TABLE "my crm".people (id serial PRIMARY KEY, number bigint DEFAULT next_number(), size positive, state "my crm".state DEFAULT 'a', name varchar(50) COLLATE "C" NOT NULL, upper_name text GENERATED ALWAYS AS (upper(name)) STORED, CONSTRAINT named CHECK (name <> ''));
            CREATE UNIQUE INDEX one_name ON "my crm".people (lower(name)) WHERE size > 3; CREATE INDEX by_state ON "my crm".people USING btree (state DESC, id);
            CREATE TABLE orders (id int, day date NOT NULL, person int REFERENCES "my crm".people ON DELETE CASCADE DEFERRABLE, during tsrange, PRIMARY KEY (id, day), CHECK (id > 0)) PARTITION BY RANGE (day);
            CREATE TABLE orders_a PARTITION OF orders FOR VALUES FROM (MINVALUE) TO ('2026-01-01') PARTITION BY HASH (id);
            CREATE TABLE orders_a1 PARTITION OF orders_a FOR VALUES WITH (MODULUS 1, REMAINDER 0);
            CREATE TABLE orders_b PARTITION OF orders DEFAULT; CREATE INDEX only_here ON orders_b (person, id); CREATE INDEX by_person ON orders (person);
            CREATE TABLE rooms (during tsrange, EXCLUDE USING gist (during WITH &&));
            COMMENT ON TABLE orders IS 'what''s bought'; COMMENT ON COLUMN orders.day IS 'when';
            CREATE FUNCTION touch() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN NEW.id := NEW.id + 1000; RETURN NEW; END $$;
            CREATE TRIGGER touching BEFORE INSERT ON orders FOR EACH ROW EXECUTE FUNCTION touch();
            CREATE VIEW a_names AS SELECT 1 AS x; CREATE VIEW z_names AS SELECT id, name FROM "my crm".people; CREATE OR REPLACE VIEW a_names AS SELECT id AS x FROM z_names;
            CREATE MATERIALIZED VIEW counts AS SELECT count(*) AS n FROM orders; CREATE UNIQUE INDEX one_count ON counts (n);
            CREATE FUNCTION of_view(z_names) RETURNS text LANGUAGE sql AS 'SELECT $1.name';
            CREATE PROCEDURE nothing() LANGUAGE sql AS 'SELECT 1';
            INSERT INTO "my crm".people (name, size) VALUES ('Mia', 4), ('Ben', 5);
            INSERT INTO orders VALUES (1, '2025-05-05', 1), (2, '2026-05-05', 2); REFRESH MATERIALIZED VIEW counts;
            CREATE POLICY own_rows ON orders AS RESTRICTIVE FOR UPDATE TO pg_monitor, CURRENT_USER USING (id > 1) WITH CHECK (id > 2); CREATE POLICY all_rows ON rooms USING (true); ALTER TABLE rooms ENABLE ROW LEVEL SECURITY; ALTER TABLE rooms FORCE ROW LEVEL SECURITY;
            SQL);
        $source = Database::source($from);
        $target = Database::target($this->create());
        $schema = Schema::of($source);

        (new Copier($source, $target))->copy($schema);
        $leftOut = $target->engine->extras($source, $target, $schema);

        self::assertSame([], $leftOut);
        foreach ([
            'SELECT schemaname, tablename, policyname, permissive, roles::text AS roles, cmd, qual, with_check FROM pg_policies ORDER BY 1, 2, 3',
            "SELECT collname, collprovider, collisdeterministic::int AS exact FROM pg_collation WHERE collnamespace = 'public'::regnamespace ORDER BY 1",
            "SELECT n.nspname, c.relname, c.relkind, c.relpersistence, c.relrowsecurity::int AS has_rules, c.relforcerowsecurity::int AS forced, pg_get_expr(c.relpartbound, c.oid) AS part, obj_description(c.oid, 'pg_class') AS comment FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname IN ('public', 'my crm') AND c.relkind <> 'c' ORDER BY 1, 2",
            "SELECT c.relname, a.attname, format_type(a.atttypid, a.atttypmod) AS type, a.attnotnull::int AS filled, a.attcollation::regcollation::text AS collation, pg_get_expr(f.adbin, f.adrelid) AS standard, col_description(c.oid, a.attnum) AS comment FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid JOIN pg_namespace n ON n.oid = c.relnamespace LEFT JOIN pg_attrdef f ON f.adrelid = c.oid AND f.adnum = a.attnum WHERE n.nspname IN ('public', 'my crm') AND a.attnum > 0 AND c.relkind IN ('r', 'p', 'v', 'm') ORDER BY 1, a.attnum",
            "SELECT conname, conrelid::regclass::text AS tab, pg_get_constraintdef(oid) AS def, convalidated::int AS valid FROM pg_constraint WHERE connamespace::regnamespace::text IN ('public', '\"my crm\"') ORDER BY 1, 2",
            "SELECT schemaname, indexname, indexdef FROM pg_indexes WHERE schemaname IN ('public', 'my crm') ORDER BY 1, 2",
            'SELECT schemaname, sequencename, start_value, increment_by, max_value, cycle::int AS cycle, last_value FROM pg_sequences ORDER BY 1, 2',
            'SELECT tgname, tgrelid::regclass::text AS tab, pg_get_triggerdef(oid) AS def FROM pg_trigger WHERE NOT tgisinternal ORDER BY 1, 2',
            "SELECT p.oid::regprocedure::text AS name, pg_get_functiondef(p.oid) AS def FROM pg_proc p WHERE p.pronamespace = 'public'::regnamespace ORDER BY 1",
            "SELECT viewname, definition FROM pg_views WHERE schemaname = 'public' ORDER BY 1",
            'SELECT tableoid::regclass::text AS part, id, day, person FROM public.orders ORDER BY id',
            "SELECT pg_get_serial_sequence('\"my crm\".people', 'id') AS sequence",
            'SELECT n FROM public.counts',
        ] as $sql) {
            $expected = $source->rows($sql);
            self::assertNotSame([], $expected);
            self::assertSame($expected, $target->rows($sql));
        }
    }

    public function test_what_does_not_fit_or_belong_into_a_copy_is_listed(): void
    {
        $source = Database::source($this->create("CREATE TABLE people (name text CONSTRAINT short CHECK (length(name) < 5)); INSERT INTO people VALUES ('Mia'); CREATE RULE nothing AS ON DELETE TO people DO INSTEAD NOTHING;
            CREATE AGGREGATE total(int) (sfunc = int4pl, stype = int); CREATE OPERATOR ### (leftarg = int, rightarg = int, function = int4pl); CREATE TEXT SEARCH CONFIGURATION ours (copy = simple); CREATE TYPE pair AS (a int); CREATE CAST (pair AS text) WITH INOUT; CREATE FUNCTION f() RETURNS event_trigger LANGUAGE plpgsql AS 'BEGIN END'; CREATE EVENT TRIGGER watching ON sql_drop EXECUTE FUNCTION f(); SELECT lo_create(0)"));
        $target = Database::target($this->create());
        $schema = Schema::of($source);
        (new Copier($source, $target, static fn ($table, array $row): array => ['name' => 'Marlene']))->copy($schema);

        self::assertSame([
            "condition short: some made-up values don't fit it, so it counts for new rows only",
            "operator ###: dbsnag doesn't copy operators",
            "text search ours: dbsnag doesn't copy its settings",
            "cast from public.pair to text: dbsnag doesn't copy casts",
            "large objects: dbsnag doesn't copy them",
            "event trigger watching: a test copy shouldn't start jobs by itself",
            "rule nothing: dbsnag doesn't copy rules",
            "function total: dbsnag doesn't copy functions over several rows",
        ], $target->engine->extras($source, $target, $schema));
        self::assertSame('Marlene', $target->rows('SELECT name FROM public.people')[0]['name']);
    }

    public function test_rules_for_an_account_that_is_missing_are_listed_and_hide_nothing(): void
    {
        $source = Database::source($this->create('CREATE TABLE people (id int); INSERT INTO people VALUES (1); CREATE POLICY own_rows ON people USING (id = 1); ALTER TABLE people ENABLE ROW LEVEL SECURITY'));
        $target = Database::target($this->create());
        $schema = Schema::of($source);
        (new Copier($source, $target))->copy($schema);
        // A rule that can't be made, as with an account that only the other server has
        $target->run('CREATE POLICY own_rows ON public.people USING (true)');

        self::assertCount(1, preg_grep('/^rule for rows own_rows on people: .*already exists/', $target->engine->extras($source, $target, $schema)) ?: []);
        self::assertSame([['has_rules' => '0']], $target->rows("SELECT relrowsecurity::int AS has_rules FROM pg_class WHERE oid = 'public.people'::regclass"));
    }

    public function test_links_between_uuids_are_found(): void
    {
        $source = Database::source($this->create('CREATE TABLE people (id uuid PRIMARY KEY); CREATE TABLE orders (id int PRIMARY KEY, person_id uuid, people_id uuid, note_id text);
            INSERT INTO people SELECT gen_random_uuid() FROM generate_series(1, 20); INSERT INTO orders SELECT row_number() OVER (), NULL, id FROM people'));

        self::assertSame(['orders.people_id' => 'people.id'], (new Links($source))->guess(Schema::of($source)));
    }

    public function test_links_into_other_schemas_are_found_and_kept(): void
    {
        $source = Database::source($this->create('CREATE SCHEMA crm; CREATE TABLE crm.people (id int PRIMARY KEY); CREATE TABLE crm.orders (id int PRIMARY KEY, people_id int, number text); CREATE UNIQUE INDEX ON crm.orders (lower(number));
            INSERT INTO crm.people VALUES (1), (2); INSERT INTO crm.orders VALUES (1, 1), (2, 2)'));
        $schema = Schema::of($source);

        self::assertSame(['crm.orders.people_id' => 'crm.people.id'], (new Links($source))->guess($schema));
        $orders = Settings::parse('{"links": {"crm.orders.people_id": "crm.people.id"}}')->link($schema)->tables['crm.orders'];
        self::assertSame('crm.people', $orders->foreignKeys[0]->otherTable);
        self::assertSame(['number'], $orders->different);
    }
}
