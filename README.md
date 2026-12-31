# <img src="assets/logo.svg" width="40" alt=""> dbsnag

[![CI](https://github.com/abdullahrather/dbsnag/actions/workflows/ci.yml/badge.svg)](https://github.com/abdullahrather/dbsnag/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/abdullahrather/dbsnag)](https://github.com/abdullahrather/dbsnag/releases/latest)
[![Packagist](https://img.shields.io/packagist/v/abdullahrather/dbsnag)](https://packagist.org/packages/abdullahrather/dbsnag)
[![License: MIT](https://img.shields.io/github/license/abdullahrather/dbsnag)](./LICENSE)
[![Last commit](https://img.shields.io/github/last-commit/abdullahrather/dbsnag)](https://github.com/abdullahrather/dbsnag/commits/main)

![PHP 8.3+](https://img.shields.io/badge/PHP-8.3+-777BB4?logo=php&logoColor=white)
![MySQL 8+](https://img.shields.io/badge/MySQL-8+-4479A1?logo=mysql&logoColor=white)
![MariaDB 10.11+](https://img.shields.io/badge/MariaDB-10.11+-003545?logo=mariadb&logoColor=white)
![PostgreSQL 13+](https://img.shields.io/badge/PostgreSQL-13+-4169E1?logo=postgresql&logoColor=white)

Makes a test copy of a MySQL, MariaDB or PostgreSQL database without the real people in it. It finds the personal data, asks about what it can't judge, replaces it, and then looks for real values in the finished copy.

A row before and after:

| first_name | email | phone | note |
|---|---|---|---|
| Marlene | marlene@falkenrath.example | +49 151 23456789 | Please call Marlene Falkenrath on +49 151 23456789 |
| Zelodric | coridra.thornenby.i6gs6rhs4g@example.org | +49 0380 57752996 | Please call Zelodric Kestenowald on +49 0380 57752996 |

The same person gets the same made-up name everywhere, also inside texts and JSON, and tables still fit together.

**Documentation, with a table to try:** [dbsnag.abdullahrather.com](https://dbsnag.abdullahrather.com)

## Use

You need PHP 8.3 or newer and an empty database for the copy.

```bash
curl -LO https://github.com/abdullahrather/dbsnag/releases/latest/download/dbsnag.phar

export DBSNAG_FROM='mysql://reader:password@localhost/shop'
export DBSNAG_TO='mysql://root:password@localhost/shop_test'

php dbsnag.phar scan --save   # what is personal? writes its questions into dbsnag.json
php dbsnag.phar copy          # once the questions are answered
```

For PostgreSQL, the addresses start with `postgres://`.

Or with Composer: `composer global require abdullahrather/dbsnag`. Or with Docker, which is also the fastest:

```bash
docker run --rm --network host -u "$(id -u)" -v "$PWD:/work" -e DBSNAG_FROM -e DBSNAG_TO ghcr.io/abdullahrather/dbsnag scan --save
```

`scan` lists what it found and asks about the rest. It shows the form of a value, never the value:

```text
Only you can say whether these hold personal data:
  customers.poblacion: nothing recognised, such as "Xxxxxxxxxxx"
  customers.tier: nothing recognised, such as "xxxx"
```

You answer once, in `dbsnag.json`:

```json
{"tables": {"customers": {"poblacion": "city", "tier": "keep"}}}
```

`copy` refuses to start while a question is open. At the end it reads the copy and ends with an error if a value it replaced is still in it:

```text
Looking for real values in the copy
None of the 18 real values that were replaced is in the copy. What you said to keep was copied as it is.
```

**It only reads your database:** the server refuses every write on that connection. dbsnag sends nothing anywhere else.

## In the browser

The same with a web interface, for one person on their own computer or server:

```bash
docker run -d --name dbsnag -p 127.0.0.1:8080:8080 -v dbsnag:/data ghcr.io/abdullahrather/dbsnag-web
```

![What was found in a made-up web shop, with a choice for each column](assets/web.png)

Then open http://localhost:8080. [More about it](docs/web.md)

## A smaller copy

Say where to start, and it takes everything that belongs to these rows and everything they need:

```json
{"rows": {"customers": 100}, "tables": {}}
```

## What it can't do

- **It doesn't find everything by itself.** On the tables of 19 real applications, filled with made-up people, it recognised 90 to 93 % of the personal columns. It asked about all the others. The price is that it also asks about half of the harmless ones: [how this was measured](docs/accuracy.md).
- **A wrong answer stays wrong.** If you say `keep` for a column with people in it, they are in the copy.
- **Free texts:** `text` replaces what it recognises, and an unusual spelling can stay. `filler` replaces every word.
- Whether a copy counts as anonymous in the sense of the GDPR depends on the rest of your data too. Someone who knows that a customer ordered at 14:03 for 49.90 can still find that order.

## More

- [The first copy, step by step](docs/start.md)
- [A fresh copy every night with the GitHub Action](docs/action.md)
- [Settings: all answers, smaller copies, links, exceptions](docs/settings.md)
- [The web interface](docs/web.md)
- [All options and exit codes](docs/use.md)
- [How accurate it is](docs/accuracy.md)

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). dbsnag is free under the [MIT license](LICENSE).
