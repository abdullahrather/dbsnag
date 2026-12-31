# Options and exit codes

```text
dbsnag scan [--rows=10000] [--settings=dbsnag.json] [--report=F] [--save] [address]
dbsnag copy [--rows=10000] [--settings=dbsnag.json] [--report=F] [--replace] [address] [address of the copy]
```

An address looks like `mysql://user:password@localhost:3306/shop`, or `postgres://user:password@localhost:5432/shop` for PostgreSQL. Both have to be of the same kind. Other programs on the same computer can see what stands on the command line, so an address with a password is better kept in `DBSNAG_FROM` and `DBSNAG_TO`.

| Option | |
|---|---|
| `--rows=N` | About how many rows of each table to look at, spread over the whole table. 10,000 if you don't say, 0 for all. `copy` always replaces in all rows. |
| `--settings=F` | [The settings file](settings.md), `dbsnag.json` if you don't say. |
| `--report=F` | Writes the report into a file too, as `.json` for programs or `.html` for people. |
| `--save` | Writes the open questions into the settings file. |
| `--replace` | Makes an earlier copy anew: [see below](#the-same-copy-every-night). |

| Exit code of `copy` | |
|---|---|
| 0 | The copy is made, and none of the replaced values is in it. |
| 1 | The copy is made, but it still holds real values. Don't pass it on. |
| 2 | Nothing was copied, or it broke off: an open question, no connection, a target that isn't empty. |

## The same copy every night

`copy` only writes into an empty database. With `--replace` it empties the target first, but only one that was made with `--replace` too. It knows such a one by the table `_dbsnag_copy`, which it adds to the copy. Every other database that isn't empty is refused.

It empties the target once all questions are answered, so an open question leaves the old copy as it is. Everything in the target goes, also tables you added.

## What it needs

- PHP 8.3 or newer with `mbstring` and `pdo_mysql` or `pdo_pgsql`, and about 130 MB of memory. Very large tables need more for the check at the end.
- MySQL 8.0, MariaDB 10.11 or PostgreSQL 13, or newer.
- A user who may read the source. MySQL: `SELECT`, `SHOW VIEW` and `TRIGGER`. PostgreSQL: the role `pg_read_all_data`, or `USAGE` on the schemas and `SELECT` on all tables and sequences, and `BYPASSRLS` if tables have policies.
- An empty database for the copy, and a user who may do everything there. It can be on another server.

3 million rows took 4 minutes on a laptop.

## What it copies

Tables with all keys, views, functions, procedures and triggers. Events are left out, because a test copy shouldn't start jobs by itself. So is code that names the source database, because it would still use the real data. What was left out is listed.

### PostgreSQL

- Tables outside of the schema `public` are called `schema.table`, also in the settings.
- Schemas, extensions, types, collations, sequences and partitions are copied too. Owners and rights aren't, so everything in the copy belongs to the user who makes it.
- Policies (`CREATE POLICY`) are copied when the accounts they name exist on the server of the copy. If one is missing, it is listed, and the table shows all its rows.
- Left out and listed: rules, operators, casts, text search settings, foreign tables, event triggers, aggregates and large objects.
- A condition (`CHECK`) that made-up values don't fit counts for new rows only.
- `--replace` also drops the extensions in the copy and installs them again. The user needs the right to do that.
- Tables with `INHERITS` can't be copied yet. Partitions can.

Every copy is made up anew: the key that decides who becomes whom is random and never stored.
