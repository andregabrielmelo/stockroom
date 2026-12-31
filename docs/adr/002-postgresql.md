# 002. PostgreSQL

Status: Accepted (2026-12-26)

## Context

Yii supports several databases. The app needs one to ship with and to test against.

## Decision

PostgreSQL, pinned to major 18 in both Compose files. The app uses its features where they pay off:

- `timestamptz` columns;
- `numeric` for money, summed by the database;
- partial unique indexes (an email is unique among users that aren't deleted);
- CHECK constraints (stock can't go negative);
- `jsonb` for the audit log's values;
- `SELECT … FOR UPDATE` for stock;
- `ILIKE` and the `unaccent` extension, so searches ignore case and accents (`SearchModel::textMatches()`).

Migrations use the query builder and fall back to SQL for these.

## Consequences

- Tests run against PostgreSQL itself, on their own database (`DB_TEST_DSN`), never an in-memory substitute.
- Migrations create the extensions they use (`IF NOT EXISTS`), since production servers don't run the development init scripts.
- A new major version means a dump and restore, so Dependabot never proposes one.
