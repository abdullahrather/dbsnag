# Contributing

Thanks for looking at dbsnag. Reports, ideas and pull requests are welcome.

Never put real personal data into an issue, a test or a pull request. Made-up people are enough. Security problems don't belong in an issue: follow [SECURITY.md](SECURITY.md).

## Running it

You need PHP 8.3 or newer with `pdo_mysql`, and Composer.

```bash
composer install
composer check
```

Most tests need a MySQL or MariaDB server or a PostgreSQL server, and are skipped without one. They only touch databases they make themselves, named `dbsnag_test_…`:

```bash
docker run -d -p 3306:3306 -e MYSQL_ROOT_PASSWORD=root mysql:8.4
docker run -d -p 5432:5432 -e POSTGRES_PASSWORD=root postgres:18
DBSNAG_TEST_SERVER=mysql://root:root@127.0.0.1:3306/mysql DBSNAG_TEST_POSTGRES=postgres://postgres:root@127.0.0.1:5432/postgres composer check
```

## Pull requests

1. Open an issue first for anything bigger than a small fix, so we can agree on the approach.
2. Branch from `main`, named `feat/…`, `fix/…` or `docs/…`, and keep the change to one thing.
3. A fix comes with a test that fails without it.

Titles follow [Conventional Commits](https://www.conventionalcommits.org/), such as `fix: keep empty values empty`. Pull requests are squash-merged, so the title becomes the commit on `main`.

## Releases

Every merged pull request becomes a release by itself. The maintainer adds the label `release:minor`, `release:major` or `skip-release` where needed.

## Code of conduct

Taking part means following the [code of conduct](CODE_OF_CONDUCT.md).
