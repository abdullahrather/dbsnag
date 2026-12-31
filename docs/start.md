# The first copy

You need the database, a user who may read it, and an empty database for the copy. dbsnag only reads the first one: the server itself refuses every write on that connection.

## Install

With PHP 8.3 or newer, download one file:

```bash
curl -LO https://github.com/abdullahrather/dbsnag/releases/latest/download/dbsnag.phar
php dbsnag.phar --version
```

Or with Composer, after which the command is `dbsnag`:

```bash
composer global require abdullahrather/dbsnag
```

Or with Docker, which needs no PHP and is the fastest:

```bash
docker run --rm --network host -u "$(id -u)" -v "$PWD:/work" -e DBSNAG_FROM -e DBSNAG_TO ghcr.io/abdullahrather/dbsnag --version
```

If you prefer a browser, take [the web interface](web.md).

## 1. Say where the databases are

```bash
export DBSNAG_FROM='mysql://reader:password@localhost/shop'
export DBSNAG_TO='mysql://root:password@localhost/shop_test'
```

For PostgreSQL, the addresses start with `postgres://`. Both databases have to be of the same kind.

## 2. Look for personal data

```bash
dbsnag scan --save
```

It lists what it recognised and asks about the rest. You see the form of a value, never the value:

```text
Only you can say whether these hold personal data:
  customers.poblacion: nothing recognised, such as "Xxxxxxxxxxx"
  customers.tier: nothing recognised, such as "xxxx"
```

## 3. Answer the questions

They are in `dbsnag.json` now, each with a `?`. Replace it with what the column holds:

```json
{"tables": {"customers": {"poblacion": "city", "tier": "keep"}}}
```

`keep` copies a column as it is. [All answers](settings.md#tables-what-is-in-a-column)

Commit the file: it holds names of columns, but no values. Later you are only asked about new columns.

## 4. Make the copy

```bash
dbsnag copy
```

At the end it reads the whole copy and looks for the values it replaced:

```text
Looking for real values in the copy
None of the 18 real values that were replaced is in the copy. What you said to keep was copied as it is.
```

If one is left, it names the column and ends with an error.

## Next

- [A smaller copy](settings.md#rows-a-smaller-copy), such as 100 customers and everything that belongs to them
- [The same copy every night](use.md#the-same-copy-every-night)
- [What it finds by itself, and what it doesn't](accuracy.md)
