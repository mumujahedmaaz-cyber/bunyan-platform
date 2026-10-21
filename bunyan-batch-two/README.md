# Bunyan — Batch 2 extension

إضافة إلى مشروع Laravel الحالي، وليست مشروعًا جديدًا. تحتوي المهاجرات 0011–0018، ثمانية موديلات، SiteMetricsSeeder، واختبار DatabaseBatchTwoIntegrityTest (14 حالة).

## دمج الملفات في مشروعك الحالي

1. انسخ محتويات `overlay/` إلى جذر مشروع Laravel الحالي مع الحفاظ على المسارات. لا تستخدم مُثبّت Batch 1 مرة أخرى.
2. في `database/seeders/DatabaseSeeder.php` أضف داخل `run()`:

```php
$this->call(\Database\Seeders\SiteMetricsSeeder::class);
```

يوجد مثال في `integration/DatabaseSeeder.php.example`. ادمج الاستدعاء مع الـseeders الموجودة؛ لا تستبدلها تلقائيًا. أزل استدعاء مصنع المستخدم التجريبي الافتراضي إن بقي من هيكل Laravel، لأنه لا يطابق مخطط users المعتمد.

3. احتفظ بإصدار MySQL المثبّت وبإعدادات `.env` و`.env.testing` وPHP وComposer الحالية. تأكد أن `config/app.php` يستخدم UTC وأن اتصال MySQL يستخدم `timezone => '+00:00'`. تبقى قاعدة الاختبار منفصلة وينتهي اسمها بـ `_testing`.
4. من جذر المشروع:

```sh
composer dump-autoload
php artisan config:clear
php artisan migrate
php artisan db:seed --class=SiteMetricsSeeder
php artisan test --configuration=phpunit.batch-two.xml
```

ملف الاختبارات يشغّل اختبارات الدفعتين معًا. لا تستخدم `--parallel` لهذه الحزمة. الاختبارات تتحقق من اسم قاعدة الاختبار قبل إعادة بنائها بـ migrate:fresh.

### إعادة البناء المطلوبة في البرومبت

على قاعدة تطوير محلية قابلة للمسح فقط، وبعد ربط DatabaseSeeder:

```sh
php artisan migrate:fresh --seed
php artisan test --configuration=phpunit.batch-two.xml
```

**migrate:fresh يمسح جميع جداول القاعدة المحددة.** احتفظ ببياناتك إن كانت مهمة واستخدم `migrate` للترقية الإضافية.

لفحص rollback للدفعة الثانية: إذا كانت آخر عملية migrate قد ثبّتت المهاجرات الثماني الجديدة فقط، شغّل `php artisan migrate:rollback` ثم `php artisan migrate` و`php artisan db:seed --class=SiteMetricsSeeder` على قاعدة تطوير. إذا أُنشئت الدفعتان معًا بـ migrate:fresh فإن rollback للدفعة الأخيرة سيزيل الدفعتين، لذا لا تفترض أنه سيزيل 0011–0018 فقط.

## Compatibility with your installed setup

No MySQL installation, upgrade, connection change, Composer dependency change, or Batch 1 rewrite is included. Each new migration inherits the actual collation of `program_runs.program_type`, accepting `utf8mb4_0900_ai_ci` (the new prompt) or `utf8mb4_unicode_ci` (the original batch). This keeps `fk_cert_run_type_match` compatible with the already-installed parent ENUM. If that column is absent or has another collation, migration stops before creating its table. InnoDB and utf8mb4 remain explicit. This is the only adaptation to the supplied DDL, following your latest instruction to retain the working database setup.

Changing a database or connection default alone does not convert existing column collations. No existing tables are altered by this extension. If you later choose to standardize the entire database on a different collation, handle that as an explicit migration rather than silently rewriting existing tables.

## What is enforced now

- Reviews: matching application/student; matching application/run/student when run is present; rating 1–5; one review per student per run or general organization target, including NULL run IDs.
- Certificates: generated expected program type; matching application/run/student; one active certificate per student/run/type; complete revocation fields; replacement restricted to the same student/run/type.
- Enrollment requirement CHECK remains present. `fk_cert_enrollment_exact_match` is deliberately absent until Phase 2; no fake enrollment model or table is added.
- Notification history survives outbox/draft deletion via SET NULL; user/student/application restrictions match the supplied schema.
- Metrics: nine canonical Arabic-labelled rows. Re-seeding inserts missing rows without resetting edited labels, historical values, cached live values, visibility or order.
- All specified generated columns, composite keys, named checks, indexes and referential actions are retained. Down methods drop foreign keys first (including the certificate self-reference), then checks, then tables. No foreign-key-check disabling is used in down methods.

## Model behavior

JSON columns use array casts, datetime columns use immutable_datetime, integer/boolean casts are explicit. Generated columns are not fillable; call refresh() to read computed values/defaults after inserts. AuditLog has UPDATED_AT = null. AutomationOutbox explicitly uses the singular `automation_outbox` table name.

Relationships use globally unique scalar IDs; the database composite FKs enforce the full owner/run/type identity. `Certificate::replacements()` is HasMany because the given schema does not require a one-to-one replacement chain. AuditLog resolves user/student actors with `resolveActor()`; system actor IDs and target IDs remain historical identifiers. No global polymorphic map or fictitious FK is imposed.

Use authorized, validated input for fillable fields. Do not mass-assign request bodies to moderation, issuance, counters, lease fields, audit fields or recipient addresses. Existing app/connection UTC settings apply; convert timezone-bearing user input to UTC before assigning it, and do not pass local wall-clock strings as UTC.

## Business logic still belonging to the next service layer

These are schema/model tests, not an implementation of the complete workflows:

- A valid application FK does not prove graduation, participation or verified attendance. The review/issuance service must derive badges and eligibility from authoritative attendance/enrollment state. Public queries must filter approved reviews.
- Keep bootcamp certificate issuance disabled until Phase 2 adds enrollment identity protection and graduation rules. A non-null enrollment ID alone is not proof that an enrollment exists.
- The replacement FK checks identity only. The service must require a revoked predecessor, reject self/cyclic chains, and keep immutable issuance/replacement history. The test demonstrates revoke + insert within one transaction; it does not claim every business transition is prohibited by DDL.
- Outbox fields alone do not implement leasing. Create the event in the business transaction; claim eligible rows atomically (for example FOR UPDATE SKIP LOCKED), assign a new lease_token per claim, and require the same current, unexpired token for completion/retry/heartbeat. Do not perform provider calls while holding the claim transaction. Apply attempts/max_attempts policy in the worker.
- Notification idempotency does not guarantee exactly-once delivery across a remote provider. Persist provider IDs, deduplicate callbacks and handle ambiguous sends. Optional student/application/draft references have individual FKs, not an unrequested composite identity constraint.
- API idempotency must bind the authenticated client, endpoint/method and canonical request hash; reject reuse with a different request and replay only completed responses. Coordinate takeover/expiry transactionally. Its table alone is not middleware.
- Audit rows are not tamper-proof or append-only merely because they have no updated_at. Record them in the same business transaction, redact secrets, and restrict updates/deletes in the service and database access policy.
- Metric live-count calculation and historical/live overlap rules are not invented in the seeder. Canonical rows start at zero until the aggregation service is implemented.

## Validation status

PHP, Composer, MySQL and Docker are unavailable in the delivery environment. Therefore migrations, PHP lint and PHPUnit have **not been executed here**. Static checks compared every requested column/key/constraint with the generated migrations, checked reverse constraint drops, and verified package structure. Run the supplied commands against your installed MySQL and retain the actual terminal output before considering Batch 2 runtime-verified.

Tests isolate the intended failure: the cross-student review uses a NULL run so only the app/student FK fails; the bootcamp-on-workshop test supplies a non-null synthetic enrollment ID to satisfy its CHECK and exercise the program-type FK. This test ID is not production enrollment data.

Reference: https://dev.mysql.com/doc/refman/9.7/en/create-table-foreign-keys.html
