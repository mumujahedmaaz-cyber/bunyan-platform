-- ==============================================================================
-- Bunyan Platform - MySQL Least-Privilege Security Setup
-- MySQL Version Compatibility: 8.4 LTS / 9.x
-- ==============================================================================
-- This script provisions two distinct database users enforcing separation of duties:
-- 1. 'bunyan_migrator'@'127.0.0.1' : Schema DDL & database migration user.
-- 2. 'bunyan_app_runtime'@'127.0.0.1': Runtime application user with strict table-level
--    immutability guards (audit_logs, points_ledger, and program_form_versions have
--    NO UPDATE or DELETE privileges at the MySQL engine level).
-- 
-- External automation systems (e.g., n8n) have ZERO direct database access.
-- All automation communicates strictly via authenticated HMAC REST endpoints.
-- ==============================================================================

-- 1. Create Migrator User (Schema DDL & Migrations)
CREATE USER IF NOT EXISTS 'bunyan_migrator'@'127.0.0.1' IDENTIFIED BY 'ChangeMe_Migrator_Secure_Pass_2026!';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON `bunyan`.* TO 'bunyan_migrator'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON `bunyan_testing`.* TO 'bunyan_migrator'@'127.0.0.1';

-- 2. Create Application Runtime User (DML with Table-Scoped Immutability)
CREATE USER IF NOT EXISTS 'bunyan_app_runtime'@'127.0.0.1' IDENTIFIED BY 'ChangeMe_App_Runtime_Secure_Pass_2026!';

-- Global read and write access across all Bunyan tables
GRANT SELECT, INSERT ON `bunyan`.* TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT SELECT, INSERT ON `bunyan_testing`.* TO 'bunyan_app_runtime'@'127.0.0.1';

-- Explicit UPDATE and DELETE permissions ONLY on mutable operational tables
-- NOTE: 'audit_logs', 'points_ledger', and 'program_form_versions' are EXCLUDED!
-- This mathematically prevents any application bug, compromised credential, or injection
-- from modifying or deleting immutable audit trails, points ledgers, or form schemas.

GRANT UPDATE, DELETE ON `bunyan`.`users` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`students` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`programs` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`program_runs` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`application_drafts` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`applications` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`access_tokens` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`reviews` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`certificates` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`site_metrics` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`inquiries` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`automation_outbox` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`notification_deliveries` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`api_idempotency_keys` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`bootcamp_stages` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`bootcamp_enrollments` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`enrollment_stage_progress` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`stage_sessions` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`session_attendances` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`stage_tasks` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`task_submissions` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`daily_logs` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`enrollment_shield_logs` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`buddy_pairs` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`active_buddy_memberships` TO 'bunyan_app_runtime'@'127.0.0.1';
GRANT UPDATE, DELETE ON `bunyan`.`knowledge_base_items` TO 'bunyan_app_runtime'@'127.0.0.1';

-- Apply changes
GRANT DELETE ON `bunyan`.`automation_request_nonces` TO 'bunyan_app_runtime'@'127.0.0.1';

FLUSH PRIVILEGES;

-- Verification Queries:
-- SHOW GRANTS FOR 'bunyan_migrator'@'127.0.0.1';
-- SHOW GRANTS FOR 'bunyan_app_runtime'@'127.0.0.1';
