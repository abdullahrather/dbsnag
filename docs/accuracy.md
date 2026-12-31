# How accurate it is

dbsnag was tried on databases with made-up people from [Faker](https://faker.readthedocs.io). It had never seen their names, streets and towns. For the last three sets, the names of tables and columns come from 19 real open-source applications, among them Koha, OpenEMR, Dolibarr, OrangeHRM, Shopware and GLPI. Each set was written down before the change it was meant to measure, and scanned only afterwards.

| Set | Personal columns recognised | False alarms | Neither recognised nor asked about | Values left in columns nobody was asked about |
|---|---|---|---|---|
| 4 (6 applications) | 197 of 211 (93.4 %) | 1.0 % | 0 | 920 of 43,387 |
| 5 (7 applications) | 136 of 151 (90.1 %) | 2.7 % | 0 | 1 of 36,177 |
| 6 (6 applications) | 114 of 122 (93.4 %) | 1.6 % | 0 | **0 of 25,598** |

These are the first results on each set. Sets 4 and 5 showed mistakes, which were corrected before the next set: a place of birth was taken for a birthday, and an address in the middle of a long text went unnoticed without a word about it.

With version 1.0.0, no planted value is left in such a column in any of the three sets (0 of 105,162). For sets 4 and 5 that says less, because their mistakes were known by then.

**What this means:** it doesn't recognise every column, but it asked about each one it didn't recognise. It also asks about roughly half of the harmless columns.

**What this doesn't show:**

- The people are invented and the tables are a selection, so your database can give other results.
- The questions were answered correctly. A wrong `keep` leaves real people in the copy.
- In set 6, 300 logins stayed in a column that was asked about and answered with `text`, where `filler` was needed. `copy` now mentions columns in which `text` found nothing.

## Tried with real applications

- **WordPress** with 60 made-up users: dbsnag asked 17 questions. WordPress ran on the copy, the administrator kept all rights, and every value written by PHP's `serialize()` could still be read.
- **Three applications of my own on PostgreSQL**, with 23, 26 and 87 tables: `pg_dump --schema-only` gave the same for the copy, except for one pair of brackets and a storage hint in the largest one, which only matters for speed.

The three sets above were measured with MySQL. The search is the same code for PostgreSQL, but it wasn't measured there.
