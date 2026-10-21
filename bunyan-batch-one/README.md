# Bunyan — Laravel 12 / Batch One

Includes the exact ten ordered migrations, eight Eloquent models, MySQL configuration, and DatabaseBatchOneIntegrityTest. This is a core database/model batch, not a completed production application or authentication UI. Composer downloads the Laravel 12 skeleton and dependencies locally; vendor dependencies are not bundled.

## Install (Windows / Linux / macOS)

Prerequisites: 64-bit PHP 8.2+ with Laravel-required extensions and pdo_mysql, Composer 2, and genuine MySQL 8.0.32+ (not MariaDB or SQLite). Internet is required for Composer. Use MySQL 8.0.x for the requested baseline.

Extract the ZIP, open a terminal in the extracted folder, then run:

```sh
php install.php
cd bunyan
```

The installer creates a NEW `bunyan` project, refuses to overwrite an existing directory, removes only its fresh skeleton migrations, installs this batch, and generates separate application keys. If Composer fails, inspect/remove the partially created new directory before retrying.

## Databases

As a local MySQL administrator, execute (change the password):

```sql
CREATE DATABASE bunyan CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE bunyan_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'bunyan'@'localhost' IDENTIFIED BY 'change-this-local-password';
GRANT ALL PRIVILEGES ON bunyan.* TO 'bunyan'@'localhost';
GRANT ALL PRIVILEGES ON bunyan_testing.* TO 'bunyan'@'localhost';
```

Configure matching host, username and password in `.env` and `.env.testing`. Keep the test database name ending in `_testing`; leave DB_URL unset. These development grants include DDL for migrations; use separate migration/runtime credentials for deployment.

```sh
php artisan config:clear
php artisan migrate:fresh
php artisan test --configuration=phpunit.bunyan.xml
```

**migrate:fresh deletes every table in the selected database. Use only these new local databases.** The test suite checks MySQL/version/test-database suffix before calling migrate:fresh itself on the test connection. It never silently substitutes SQLite. Do not run it against real data. The custom XML avoids the skeleton's SQLite test settings. Do not use cached configuration when switching environments.

Rollback verification on the empty development database:

```sh
php artisan migrate:rollback
php artisan migrate
```

All ten migrations install in one batch. Rollback removes the two circular FKs in reverse order, then explicitly removes each table's outbound FKs/CHECKs before dropping that table. No foreign-key disabling is used in down(). MySQL DDL is not transactionally rolled back across migrations.

## Implementation notes

- Raw CREATE TABLE SQL preserves every requested type, named key, generated expression, CHECK, referential action, engine and collation. Additional FK-supporting indexes may be created automatically by InnoDB.
- Both PHP application time and MySQL connection time are pinned to UTC (`UTC` and `+00:00`). `timezone_name` is display/study-day metadata only. Convert user-entered local times using their IANA timezone to UTC before assigning them; plain datetime strings are interpreted in application UTC.
- Generated normalized-email columns are excluded from fillable. Reload with refresh() after insert/update to read database-generated values/defaults.
- JSON uses array casts; dates use immutable_datetime; booleans/integers are cast. Telegram BIGINTs require 64-bit PHP. User passwords use Laravel's hashed cast and are hidden. Token hashes are hidden.
- Models with created_at only use UPDATED_AT = null. Relationships use unique scalar IDs; SQL composite FKs enforce same-run membership, including eager loading. Eloquent does not claim native composite-key support.
- Fillable is a persistence allowlist, not an authorization layer. Pass validated, authorized data. Do not mass-assign raw requests or expose role/status/token counters to clients.
- This batch intentionally does not add unspecified token-owner/purpose CHECKs, expiry enforcement, token consumption services, permissions, queues, or submission workflows. Implement atomic consumption and authorization in the next service layer; CHECKs alone do not enforce expiry or revocation.
- Skeleton user factories/password-reset features assume fields/tables not in this schema. This suite uses explicit fixtures; adapt those features before using them. File sessions/cache and synchronous queues avoid unrequested infrastructure tables.

## Verification status

The delivery environment had no PHP, Composer, MySQL or Docker. Therefore PHP lint, `php artisan migrate:fresh`, rollback, and the Feature Tests **were not executed here**. The tests are supplied to execute on your real local MySQL instance; this is not a claim of a passing runtime build.

The suite verifies MySQL error 3819 with the exact token CHECK name for null and 2; error 1452 with the exact active-form FK name for cross-run activation; successful create/form/activate in a transaction; generated-email uniqueness; and single-use acceptance/overuse rejection.

References:
- https://laravel.com/docs/12.x
- https://dev.mysql.com/doc/refman/8.0/en/create-table-generated-columns.html
- https://dev.mysql.com/doc/refman/8.0/en/create-table-check-constraints.html
