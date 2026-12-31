# As a GitHub Action

Makes a fresh test copy on a schedule. The job fails when a question about a new column is open, before anything is copied, and when a real value is left in the copy.

```yaml
name: Test copy
on:
  schedule: [{cron: '0 3 * * *'}]
  workflow_dispatch:

permissions:
  contents: read

jobs:
  copy:
    runs-on: self-hosted # one that can reach your database
    services:
      copy:
        image: mysql:8.4
        env: {MYSQL_ROOT_PASSWORD: root, MYSQL_DATABASE: shop_test}
        ports: ['3307:3306']
        options: --health-cmd "mysqladmin ping -h127.0.0.1 -proot" --health-interval 3s --health-retries 40
    steps:
      - uses: actions/checkout@v7
      - uses: abdullahrather/dbsnag@v1
        with:
          from: ${{ secrets.DBSNAG_FROM }}
          to: mysql://root:root@127.0.0.1:3307/shop_test
      - run: mysqldump -h127.0.0.1 -P3307 -uroot -proot shop_test | gzip > shop_test.sql.gz
      - uses: actions/upload-artifact@v7
        with: {name: shop_test, path: shop_test.sql.gz}
```

| Input | |
|---|---|
| `from` | The database to copy, such as `mysql://user:password@host:3306/shop` or `postgres://user:password@host:5432/shop`. Keep it in a secret. |
| `to` | The empty database the copy goes into. |
| `settings` | [The settings file](settings.md), `dbsnag.json` if you don't say. |
| `replace` | `true` makes a copy anew that was made with `replace` before. |

For PostgreSQL, use the image `postgres:18` with `POSTGRES_PASSWORD`, `POSTGRES_DB` and port 5432, and `pg_dump` instead of `mysqldump`.

The output `report` is the path of the report as HTML.

- Answer the questions on your own computer first, with `dbsnag scan --save`, and commit `dbsnag.json`.
- The log and the report name your tables and columns and show the form of some values, such as `"Xxxxx 99"`. In a public repository, everyone can read them, and download the copy too.
- The runner needs PHP 8.3 or newer with `pdo_mysql` or `pdo_pgsql`, and Composer. GitHub's own Ubuntu runners have both.
