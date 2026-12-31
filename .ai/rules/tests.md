---
paths:
  - "app/Modules/*/Tests/**"
  - "phpunit.xml"
  - "tests/**"
---

# Tests

- A change of behaviour comes with its test; copy, styling and layout do not need
  one. The `testing-best-practices` skill has the criteria.
- PHPUnit, with factories. The tests of a module live in the module; `tests/` is for
  what crosses modules.
- A listing has a test with `assertQueriesDoNotGrowWithRows()`: it goes red when a
  cell queries once per row. A relation read without loading it breaks any test by
  itself, but only when the query brought two records or more.
- A test that asserts nothing, or that raises a warning, turns the suite red.
- Run the narrowest set that covers the change, and `scripts/check.sh` at the end.

`phpunit.xml` fixes the database (`laravel_testing`), never the engine: the suite
runs on the project's own. To see it on MySQL from a Postgres checkout:

```bash
cp .ddev/docker-compose.mysql.yaml.example .ddev/docker-compose.mysql.yaml   # once
ddev restart                                                                 # once
ddev exec 'DB_CONNECTION=mysql DB_HOST=mysql DB_PORT=3306 DB_USERNAME=testing DB_PASSWORD=testing php artisan test --compact'
```

MariaDB is the same with `image: mariadb:11.4` and its `healthcheck.sh --connect` in
that file, and `DB_CONNECTION=mariadb`.
