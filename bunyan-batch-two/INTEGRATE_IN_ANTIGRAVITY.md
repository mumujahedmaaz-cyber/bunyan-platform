# Integration instructions

Integrate this Batch 2 extension into the CURRENT Bunyan Laravel project.

- Preserve the already-working MySQL version, connection credentials/port, UTC settings, Laravel/Composer dependencies and Batch 1 code. Do not reinstall XAMPP, MySQL, Laravel or Boost.
- Inspect existing files before merging. Add all overlay files in their corresponding project paths; do not overwrite unrelated code or existing customizations.
- Register SiteMetricsSeeder in the existing DatabaseSeeder without erasing other legitimate seeders. Remove only the unused skeleton demo-user seeder if it is still present and incompatible with the actual users schema.
- The new migrations inherit the real program_runs.program_type collation. Do not replace or weaken any generated column, composite key, named CHECK or FK. Keep fk_cert_enrollment_exact_match deferred to Phase 2.
- Use the current development database for incremental migrate + SiteMetricsSeeder. Use migrate:fresh --seed only on an explicitly disposable local development/test database; do not erase important data.
- Run PHP lint, migrate, seeding and BOTH integrity suites using phpunit.batch-two.xml; the Batch 2 test prepares its isolated database ending in _testing with migrate:fresh --seed. Clear stale config first.
- Verify rollback on a disposable database. Distinguish a Batch 2-only migration batch from a fresh combined Batch 1+2 batch.
- Report actual commands, terminal outputs, failed constraint names and exit codes. Do not label code-copying or syntax checks as successful database migration or passing tests.
- If a test fails, preserve its expected MySQL constraint semantics. Diagnose the real error before editing the schema or weakening the assertion.
