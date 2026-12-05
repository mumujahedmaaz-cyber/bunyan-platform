/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.20-13.1.2-MariaDB, for Linux (x86_64)
--
-- Host: localhost    Database: bunyan
-- ------------------------------------------------------
-- Server version	13.1.2-MariaDB

SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT;
SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS;
SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION;
SET NAMES utf8mb4;
SET @OLD_TIME_ZONE=@@TIME_ZONE;
SET TIME_ZONE='+00:00';
SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;
SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;

--
-- Table structure for table `access_tokens`
--

DROP TABLE IF EXISTS `access_tokens`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) NOT NULL,
  `purpose` varchar(50) NOT NULL,
  `draft_id` bigint(20) unsigned DEFAULT NULL,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `application_id` bigint(20) unsigned DEFAULT NULL,
  `max_uses` int(10) unsigned DEFAULT NULL,
  `uses_count` int(10) unsigned NOT NULL DEFAULT 0,
  `expires_at` timestamp NOT NULL,
  `first_used_at` timestamp NULL DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by` bigint(20) unsigned DEFAULT NULL,
  `revoke_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `access_tokens_token_hash_unique` (`token_hash`),
  KEY `access_tokens_revoked_by_foreign` (`revoked_by`),
  KEY `idx_tokens_student_purpose` (`student_id`,`purpose`,`expires_at`),
  KEY `idx_tokens_app_purpose` (`application_id`,`purpose`,`expires_at`),
  KEY `idx_tokens_draft` (`draft_id`,`purpose`),
  CONSTRAINT `access_tokens_application_id_foreign` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `access_tokens_draft_id_foreign` FOREIGN KEY (`draft_id`) REFERENCES `application_drafts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `access_tokens_revoked_by_foreign` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `access_tokens_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `access_tokens`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `access_tokens` WRITE;
ALTER TABLE `access_tokens` DISABLE KEYS;
ALTER TABLE `access_tokens` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `active_buddy_memberships`
--

DROP TABLE IF EXISTS `active_buddy_memberships`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `active_buddy_memberships` (
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `buddy_pair_id` bigint(20) unsigned NOT NULL,
  `member_slot` varchar(10) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`enrollment_id`),
  UNIQUE KEY `active_buddy_memberships_buddy_pair_id_member_slot_unique` (`buddy_pair_id`,`member_slot`),
  KEY `active_buddy_memberships_program_run_id_foreign` (`program_run_id`),
  CONSTRAINT `active_buddy_memberships_buddy_pair_id_foreign` FOREIGN KEY (`buddy_pair_id`) REFERENCES `buddy_pairs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `active_buddy_memberships_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `active_buddy_memberships`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `active_buddy_memberships` WRITE;
ALTER TABLE `active_buddy_memberships` DISABLE KEYS;
ALTER TABLE `active_buddy_memberships` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `application_drafts`
--

DROP TABLE IF EXISTS `application_drafts`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `application_drafts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `form_version_id` bigint(20) unsigned NOT NULL,
  `submitted_email` varchar(255) NOT NULL,
  `submitted_email_normalized` varchar(255) NOT NULL,
  `applicant_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`applicant_snapshot_json`)),
  `answers_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`answers_json`)),
  `traffic_source` varchar(100) DEFAULT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'pending_verification',
  `verification_send_count` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `last_verification_sent_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `converted_application_id` bigint(20) unsigned DEFAULT NULL,
  `submitter_ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `application_drafts_form_version_id_foreign` (`form_version_id`),
  KEY `idx_drafts_lookup` (`program_run_id`,`submitted_email_normalized`,`status`,`expires_at`),
  CONSTRAINT `application_drafts_form_version_id_foreign` FOREIGN KEY (`form_version_id`) REFERENCES `program_form_versions` (`id`),
  CONSTRAINT `application_drafts_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `application_drafts`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `application_drafts` WRITE;
ALTER TABLE `application_drafts` DISABLE KEYS;
ALTER TABLE `application_drafts` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `applications`
--

DROP TABLE IF EXISTS `applications`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `applications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `form_version_id` bigint(20) unsigned NOT NULL,
  `applicant_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`applicant_snapshot_json`)),
  `answers_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`answers_json`)),
  `email_verified_at` timestamp NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'under_review',
  `interview_confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `decision_reason` text DEFAULT NULL,
  `traffic_source` varchar(100) DEFAULT NULL,
  `meeting_link_opened_at` timestamp NULL DEFAULT NULL,
  `meeting_link_open_count` int(10) unsigned NOT NULL DEFAULT 0,
  `attendance_status` varchar(30) NOT NULL DEFAULT 'unverified',
  `attendance_evidence_source` varchar(40) NOT NULL DEFAULT 'none',
  `attendance_confirmed_by` bigint(20) unsigned DEFAULT NULL,
  `attendance_confirmed_at` timestamp NULL DEFAULT NULL,
  `joined_telegram_group_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_app_one_per_student_run` (`program_run_id`,`student_id`),
  KEY `applications_form_version_id_foreign` (`form_version_id`),
  KEY `applications_reviewed_by_foreign` (`reviewed_by`),
  KEY `applications_attendance_confirmed_by_foreign` (`attendance_confirmed_by`),
  KEY `idx_app_screening` (`program_run_id`,`status`,`created_at`),
  KEY `idx_app_student_lookup` (`student_id`,`status`),
  CONSTRAINT `applications_attendance_confirmed_by_foreign` FOREIGN KEY (`attendance_confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `applications_form_version_id_foreign` FOREIGN KEY (`form_version_id`) REFERENCES `program_form_versions` (`id`),
  CONSTRAINT `applications_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`),
  CONSTRAINT `applications_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `applications_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `applications`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `applications` WRITE;
ALTER TABLE `applications` DISABLE KEYS;
INSERT INTO `applications` VALUES
(1,1,2,1,'{\"full_name\":\"\\u0633\\u0627\\u0631\\u0629 \\u0623\\u062d\\u0645\\u062f \\u0627\\u0644\\u062a\\u0645\\u064a\\u0645\\u064a\",\"email\":\"student.demo@bunyan.team\"}','{\"q_experience_level\":\"\\u0645\\u062a\\u0648\\u0633\\u0637\"}','2026-12-01 10:22:46','accepted',0,NULL,NULL,NULL,NULL,NULL,0,'confirmed_present','manual_moderator_verify',1,'2026-12-02 10:22:46',NULL,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `applications` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_type` varchar(30) NOT NULL,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `target_type` varchar(50) NOT NULL,
  `target_id` bigint(20) unsigned NOT NULL,
  `old_values_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_values_json`)),
  `new_values_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_values_json`)),
  `reason` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `request_id` varchar(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_target` (`target_type`,`target_id`,`created_at`),
  KEY `idx_audit_action_date` (`action`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `audit_logs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `audit_logs` WRITE;
ALTER TABLE `audit_logs` DISABLE KEYS;
ALTER TABLE `audit_logs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `automation_outbox`
--

DROP TABLE IF EXISTS `automation_outbox`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `automation_outbox` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` char(36) NOT NULL,
  `event_type` varchar(100) NOT NULL,
  `aggregate_type` varchar(50) NOT NULL,
  `aggregate_id` bigint(20) unsigned NOT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload_json`)),
  `status` varchar(30) NOT NULL DEFAULT 'pending',
  `available_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `locked_at` timestamp NULL DEFAULT NULL,
  `locked_by` varchar(100) DEFAULT NULL,
  `lease_token` char(36) DEFAULT NULL,
  `lease_expires_at` timestamp NULL DEFAULT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  `attempts` smallint(5) unsigned NOT NULL DEFAULT 0,
  `max_attempts` smallint(5) unsigned NOT NULL DEFAULT 5,
  `last_error` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `automation_outbox_event_id_unique` (`event_id`),
  KEY `idx_outbox_claim` (`status`,`available_at`,`lease_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `automation_outbox`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `automation_outbox` WRITE;
ALTER TABLE `automation_outbox` DISABLE KEYS;
ALTER TABLE `automation_outbox` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `bootcamp_enrollments`
--

DROP TABLE IF EXISTS `bootcamp_enrollments`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `bootcamp_enrollments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `application_id` bigint(20) unsigned NOT NULL,
  `current_stage_id` bigint(20) unsigned NOT NULL,
  `academic_status` varchar(30) NOT NULL DEFAULT 'active',
  `leave_status` varchar(30) NOT NULL DEFAULT 'none',
  `shield_or_leave_until_date` date DEFAULT NULL,
  `shields_remaining_in_stage` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `cached_total_points` int(11) NOT NULL DEFAULT 0,
  `current_streak_days` int(10) unsigned NOT NULL DEFAULT 0,
  `longest_streak_days` int(10) unsigned NOT NULL DEFAULT 0,
  `last_counted_study_date` date DEFAULT NULL,
  `assigned_mentor_id` bigint(20) unsigned DEFAULT NULL,
  `graduated_at` timestamp NULL DEFAULT NULL,
  `eliminated_at` timestamp NULL DEFAULT NULL,
  `withdrawn_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bootcamp_enrollments_application_id_unique` (`application_id`),
  KEY `bootcamp_enrollments_current_stage_id_foreign` (`current_stage_id`),
  KEY `bootcamp_enrollments_assigned_mentor_id_foreign` (`assigned_mentor_id`),
  KEY `bootcamp_enrollments_program_run_id_academic_status_index` (`program_run_id`,`academic_status`),
  CONSTRAINT `bootcamp_enrollments_application_id_foreign` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`),
  CONSTRAINT `bootcamp_enrollments_assigned_mentor_id_foreign` FOREIGN KEY (`assigned_mentor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bootcamp_enrollments_current_stage_id_foreign` FOREIGN KEY (`current_stage_id`) REFERENCES `bootcamp_stages` (`id`),
  CONSTRAINT `bootcamp_enrollments_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `bootcamp_enrollments`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `bootcamp_enrollments` WRITE;
ALTER TABLE `bootcamp_enrollments` DISABLE KEYS;
ALTER TABLE `bootcamp_enrollments` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `bootcamp_stages`
--

DROP TABLE IF EXISTS `bootcamp_stages`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `bootcamp_stages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `stage_number` int(10) unsigned NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `starts_at` timestamp NOT NULL,
  `ends_at` timestamp NOT NULL,
  `shield_refill_quota` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `is_published` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `bootcamp_stages_program_run_id_stage_number_unique` (`program_run_id`,`stage_number`),
  CONSTRAINT `bootcamp_stages_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `bootcamp_stages`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `bootcamp_stages` WRITE;
ALTER TABLE `bootcamp_stages` DISABLE KEYS;
INSERT INTO `bootcamp_stages` VALUES
(1,2,1,'المرحلة الأولى: هندسة قواعد البيانات ونمذجة النطاق','بناء أسس قواعد البيانات العلائقية الصارمة وخدمات المعاملات الآمنة.','2026-11-27 10:22:46','2026-12-18 10:22:46',2,1,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `bootcamp_stages` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `buddy_pairs`
--

DROP TABLE IF EXISTS `buddy_pairs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `buddy_pairs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `enrollment_low_id` bigint(20) unsigned NOT NULL,
  `enrollment_high_id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `shared_streak_days` int(10) unsigned NOT NULL DEFAULT 0,
  `started_at` timestamp NOT NULL,
  `ended_at` timestamp NULL DEFAULT NULL,
  `ended_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `buddy_pairs_enrollment_low_id_foreign` (`enrollment_low_id`),
  KEY `buddy_pairs_enrollment_high_id_foreign` (`enrollment_high_id`),
  KEY `buddy_pairs_program_run_id_status_index` (`program_run_id`,`status`),
  CONSTRAINT `buddy_pairs_enrollment_high_id_foreign` FOREIGN KEY (`enrollment_high_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `buddy_pairs_enrollment_low_id_foreign` FOREIGN KEY (`enrollment_low_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `buddy_pairs_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `buddy_pairs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `buddy_pairs` WRITE;
ALTER TABLE `buddy_pairs` DISABLE KEYS;
ALTER TABLE `buddy_pairs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `cache`
--

DROP TABLE IF EXISTS `cache`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` bigint(20) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `cache`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `cache` WRITE;
ALTER TABLE `cache` DISABLE KEYS;
ALTER TABLE `cache` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `cache_locks`
--

DROP TABLE IF EXISTS `cache_locks`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` bigint(20) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `cache_locks`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `cache_locks` WRITE;
ALTER TABLE `cache_locks` DISABLE KEYS;
ALTER TABLE `cache_locks` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `certificates`
--

DROP TABLE IF EXISTS `certificates`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `certificates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `verification_code` varchar(64) NOT NULL,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `application_id` bigint(20) unsigned NOT NULL,
  `enrollment_id` bigint(20) unsigned DEFAULT NULL,
  `certificate_type` varchar(40) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `recipient_name_on_certificate` varchar(150) NOT NULL,
  `final_project_github_url` varchar(500) DEFAULT NULL,
  `is_project_url_public` tinyint(1) NOT NULL DEFAULT 0,
  `issued_by` bigint(20) unsigned NOT NULL,
  `issued_at` timestamp NOT NULL,
  `revoked_by` bigint(20) unsigned DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revocation_reason` text DEFAULT NULL,
  `replaces_certificate_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `certificates_verification_code_unique` (`verification_code`),
  KEY `certificates_program_run_id_foreign` (`program_run_id`),
  KEY `certificates_application_id_foreign` (`application_id`),
  KEY `certificates_issued_by_foreign` (`issued_by`),
  KEY `certificates_revoked_by_foreign` (`revoked_by`),
  KEY `idx_cert_lookup` (`student_id`,`program_run_id`,`certificate_type`,`status`),
  CONSTRAINT `certificates_application_id_foreign` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`),
  CONSTRAINT `certificates_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`),
  CONSTRAINT `certificates_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`),
  CONSTRAINT `certificates_revoked_by_foreign` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `certificates_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `certificates`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `certificates` WRITE;
ALTER TABLE `certificates` DISABLE KEYS;
INSERT INTO `certificates` VALUES
(1,'sample',1,2,1,NULL,'workshop_attendance','active','سارة أحمد التميمي',NULL,0,1,'2026-12-03 10:22:46',NULL,NULL,NULL,NULL,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `certificates` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `daily_logs`
--

DROP TABLE IF EXISTS `daily_logs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `daily_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `log_date` date NOT NULL,
  `hours_studied` decimal(4,2) NOT NULL,
  `accomplishment_summary` text NOT NULL,
  `has_blocker` tinyint(1) NOT NULL DEFAULT 0,
  `blocker_details` text DEFAULT NULL,
  `blocker_status` varchar(20) NOT NULL DEFAULT 'none',
  `is_late_backfill` tinyint(1) NOT NULL DEFAULT 0,
  `approved_by_follow_up_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `daily_logs_enrollment_id_log_date_unique` (`enrollment_id`,`log_date`),
  KEY `daily_logs_approved_by_follow_up_id_foreign` (`approved_by_follow_up_id`),
  KEY `idx_daily_log_blockers` (`program_run_id`,`has_blocker`,`blocker_status`),
  CONSTRAINT `daily_logs_approved_by_follow_up_id_foreign` FOREIGN KEY (`approved_by_follow_up_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `daily_logs_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `daily_logs_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `daily_logs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `daily_logs` WRITE;
ALTER TABLE `daily_logs` DISABLE KEYS;
ALTER TABLE `daily_logs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `enrollment_shield_logs`
--

DROP TABLE IF EXISTS `enrollment_shield_logs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `enrollment_shield_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `action_type` varchar(40) NOT NULL,
  `covered_start_date` date DEFAULT NULL,
  `covered_end_date` date DEFAULT NULL,
  `shields_delta` tinyint(4) NOT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `enrollment_shield_logs_program_run_id_foreign` (`program_run_id`),
  KEY `enrollment_shield_logs_stage_id_foreign` (`stage_id`),
  KEY `enrollment_shield_logs_approved_by_foreign` (`approved_by`),
  KEY `idx_shield_logs_dates` (`enrollment_id`,`covered_start_date`,`covered_end_date`),
  CONSTRAINT `enrollment_shield_logs_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `enrollment_shield_logs_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `enrollment_shield_logs_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `enrollment_shield_logs_stage_id_foreign` FOREIGN KEY (`stage_id`) REFERENCES `bootcamp_stages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `enrollment_shield_logs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `enrollment_shield_logs` WRITE;
ALTER TABLE `enrollment_shield_logs` DISABLE KEYS;
ALTER TABLE `enrollment_shield_logs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `enrollment_stage_progress`
--

DROP TABLE IF EXISTS `enrollment_stage_progress`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `enrollment_stage_progress` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'in_progress',
  `entered_at` timestamp NOT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `decided_by` bigint(20) unsigned DEFAULT NULL,
  `decision_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `enrollment_stage_progress_enrollment_id_stage_id_unique` (`enrollment_id`,`stage_id`),
  KEY `enrollment_stage_progress_program_run_id_foreign` (`program_run_id`),
  KEY `enrollment_stage_progress_decided_by_foreign` (`decided_by`),
  KEY `enrollment_stage_progress_stage_id_status_index` (`stage_id`,`status`),
  CONSTRAINT `enrollment_stage_progress_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `enrollment_stage_progress_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `enrollment_stage_progress_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `enrollment_stage_progress_stage_id_foreign` FOREIGN KEY (`stage_id`) REFERENCES `bootcamp_stages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `enrollment_stage_progress`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `enrollment_stage_progress` WRITE;
ALTER TABLE `enrollment_stage_progress` DISABLE KEYS;
ALTER TABLE `enrollment_stage_progress` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `failed_jobs`
--

DROP TABLE IF EXISTS `failed_jobs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` varchar(255) NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `failed_jobs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `failed_jobs` WRITE;
ALTER TABLE `failed_jobs` DISABLE KEYS;
ALTER TABLE `failed_jobs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `inquiries`
--

DROP TABLE IF EXISTS `inquiries`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `inquiries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `inquiry_type` varchar(30) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_normalized` varchar(255) NOT NULL,
  `phone_or_telegram` varchar(100) NOT NULL,
  `organization_name` varchar(150) DEFAULT NULL,
  `role_or_specialty` varchar(150) DEFAULT NULL,
  `weekly_availability_hours` smallint(5) unsigned DEFAULT NULL,
  `portfolio_or_linkedin_url` varchar(500) DEFAULT NULL,
  `message_or_proposal` text NOT NULL,
  `extra_payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`extra_payload_json`)),
  `status` varchar(30) NOT NULL DEFAULT 'new',
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `internal_notes` text DEFAULT NULL,
  `next_follow_up_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inquiries_inquiry_type_status_created_at_index` (`inquiry_type`,`status`,`created_at`),
  KEY `inquiries_assigned_to_status_index` (`assigned_to`,`status`),
  CONSTRAINT `inquiries_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `inquiries`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `inquiries` WRITE;
ALTER TABLE `inquiries` DISABLE KEYS;
ALTER TABLE `inquiries` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `job_batches`
--

DROP TABLE IF EXISTS `job_batches`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `job_batches`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `job_batches` WRITE;
ALTER TABLE `job_batches` DISABLE KEYS;
ALTER TABLE `job_batches` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `jobs`
--

DROP TABLE IF EXISTS `jobs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` smallint(5) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `jobs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `jobs` WRITE;
ALTER TABLE `jobs` DISABLE KEYS;
ALTER TABLE `jobs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `knowledge_base_items`
--

DROP TABLE IF EXISTS `knowledge_base_items`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `knowledge_base_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_id` bigint(20) unsigned DEFAULT NULL,
  `program_run_id` bigint(20) unsigned DEFAULT NULL,
  `category` varchar(40) NOT NULL DEFAULT 'general_faq',
  `question_or_title` varchar(300) NOT NULL,
  `answer_markdown` longtext NOT NULL,
  `source_reference_url` varchar(500) DEFAULT NULL,
  `visibility_scope` varchar(40) NOT NULL DEFAULT 'public_bot_and_web',
  `status` varchar(40) NOT NULL DEFAULT 'draft_from_telegram',
  `version_number` int(10) unsigned NOT NULL DEFAULT 1,
  `owner_user_id` bigint(20) unsigned NOT NULL,
  `documented_by` bigint(20) unsigned NOT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `last_reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `knowledge_base_items_program_id_foreign` (`program_id`),
  KEY `knowledge_base_items_program_run_id_foreign` (`program_run_id`),
  KEY `knowledge_base_items_owner_user_id_foreign` (`owner_user_id`),
  KEY `knowledge_base_items_documented_by_foreign` (`documented_by`),
  KEY `knowledge_base_items_approved_by_foreign` (`approved_by`),
  KEY `idx_kb_lookup` (`status`,`visibility_scope`,`program_id`,`category`),
  CONSTRAINT `knowledge_base_items_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `knowledge_base_items_documented_by_foreign` FOREIGN KEY (`documented_by`) REFERENCES `users` (`id`),
  CONSTRAINT `knowledge_base_items_owner_user_id_foreign` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `knowledge_base_items_program_id_foreign` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `knowledge_base_items_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `knowledge_base_items`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `knowledge_base_items` WRITE;
ALTER TABLE `knowledge_base_items` DISABLE KEYS;
ALTER TABLE `knowledge_base_items` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `migrations`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `migrations` WRITE;
ALTER TABLE `migrations` DISABLE KEYS;
INSERT INTO `migrations` VALUES
(1,'0001_create_users_table',1),
(2,'0002_create_students_table',1),
(3,'0003_create_programs_table',1),
(4,'0004_create_program_runs_table',1),
(5,'0005_create_program_form_versions_table',1),
(6,'0006_create_application_drafts_table',1),
(7,'0007_create_applications_table',1),
(8,'0008_create_access_tokens_table',1),
(9,'0009_create_reviews_table',1),
(10,'0010_create_certificates_table',1),
(11,'0011_create_site_metrics_table',1),
(12,'0012_create_inquiries_table',1),
(13,'0013_create_automation_and_audit_tables',1),
(14,'0014_create_bootcamp_tables',1),
(15,'0015_create_knowledge_and_saddad_tables',1),
(16,'0016_create_framework_tables',1);
ALTER TABLE `migrations` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `notification_deliveries`
--

DROP TABLE IF EXISTS `notification_deliveries`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `notification_deliveries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `idempotency_key` varchar(190) NOT NULL,
  `outbox_event_id` bigint(20) unsigned DEFAULT NULL,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `application_id` bigint(20) unsigned DEFAULT NULL,
  `draft_id` bigint(20) unsigned DEFAULT NULL,
  `channel` varchar(20) NOT NULL,
  `recipient_address` varchar(255) NOT NULL,
  `message_type` varchar(50) NOT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'queued',
  `provider_name` varchar(50) DEFAULT NULL,
  `provider_message_id` varchar(255) DEFAULT NULL,
  `provider_request_json` longtext DEFAULT NULL,
  `provider_first_attempt_at` timestamp NULL DEFAULT NULL,
  `attempts_count` smallint(5) unsigned NOT NULL DEFAULT 0,
  `last_attempt_at` timestamp NULL DEFAULT NULL,
  `provider_accepted_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `last_error` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notification_deliveries_idempotency_key_unique` (`idempotency_key`),
  KEY `notification_deliveries_outbox_event_id_foreign` (`outbox_event_id`),
  KEY `notification_deliveries_student_id_foreign` (`student_id`),
  KEY `notification_deliveries_draft_id_foreign` (`draft_id`),
  KEY `idx_notif_status_channel` (`status`,`channel`,`created_at`),
  KEY `idx_notif_app` (`application_id`,`message_type`),
  CONSTRAINT `notification_deliveries_application_id_foreign` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notification_deliveries_draft_id_foreign` FOREIGN KEY (`draft_id`) REFERENCES `application_drafts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notification_deliveries_outbox_event_id_foreign` FOREIGN KEY (`outbox_event_id`) REFERENCES `automation_outbox` (`id`) ON DELETE SET NULL,
  CONSTRAINT `notification_deliveries_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `notification_deliveries`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `notification_deliveries` WRITE;
ALTER TABLE `notification_deliveries` DISABLE KEYS;
ALTER TABLE `notification_deliveries` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `password_reset_tokens`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `password_reset_tokens` WRITE;
ALTER TABLE `password_reset_tokens` DISABLE KEYS;
ALTER TABLE `password_reset_tokens` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `points_ledger`
--

DROP TABLE IF EXISTS `points_ledger`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `points_ledger` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `idempotency_grant_key` varchar(150) NOT NULL,
  `points_delta` int(11) NOT NULL,
  `reason_type` varchar(50) NOT NULL,
  `task_id` bigint(20) unsigned DEFAULT NULL,
  `submission_id` bigint(20) unsigned DEFAULT NULL,
  `reverses_ledger_id` bigint(20) unsigned DEFAULT NULL,
  `note_or_justification` varchar(500) NOT NULL,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `effective_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `points_ledger_idempotency_grant_key_unique` (`idempotency_grant_key`),
  UNIQUE KEY `points_ledger_reverses_ledger_id_unique` (`reverses_ledger_id`),
  KEY `points_ledger_task_id_foreign` (`task_id`),
  KEY `points_ledger_submission_id_foreign` (`submission_id`),
  KEY `points_ledger_actor_user_id_foreign` (`actor_user_id`),
  KEY `idx_ledger_weekly` (`program_run_id`,`effective_at`,`enrollment_id`),
  KEY `idx_ledger_enroll_history` (`enrollment_id`,`created_at`),
  CONSTRAINT `points_ledger_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `points_ledger_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `points_ledger_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `points_ledger_submission_id_foreign` FOREIGN KEY (`submission_id`) REFERENCES `task_submissions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `points_ledger_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `stage_tasks` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `points_ledger`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `points_ledger` WRITE;
ALTER TABLE `points_ledger` DISABLE KEYS;
ALTER TABLE `points_ledger` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `program_form_versions`
--

DROP TABLE IF EXISTS `program_form_versions`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `program_form_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `version_number` int(10) unsigned NOT NULL,
  `schema_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`schema_snapshot_json`)),
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `program_form_versions_program_run_id_version_number_unique` (`program_run_id`,`version_number`),
  KEY `program_form_versions_created_by_foreign` (`created_by`),
  CONSTRAINT `program_form_versions_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `program_form_versions_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `program_form_versions`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `program_form_versions` WRITE;
ALTER TABLE `program_form_versions` DISABLE KEYS;
INSERT INTO `program_form_versions` VALUES
(1,1,1,'{\"questions\":[{\"question_uid\":\"q_experience_level\",\"label_ar\":\"\\u0645\\u0627 \\u0647\\u0648 \\u0645\\u0633\\u062a\\u0648\\u0627\\u0643 \\u0627\\u0644\\u062d\\u0627\\u0644\\u064a \\u0641\\u064a \\u0644\\u063a\\u0629 PHP \\u0648\\u0647\\u0646\\u062f\\u0633\\u0629 \\u0627\\u0644\\u0628\\u0631\\u0645\\u062c\\u064a\\u0627\\u062a\\u061f\",\"type\":\"single_select\",\"required\":true,\"options\":[\"\\u0645\\u0628\\u062a\\u062f\\u0626\",\"\\u0645\\u062a\\u0648\\u0633\\u0637\",\"\\u0645\\u062a\\u0642\\u062f\\u0645\"]}]}',1,'2026-12-04 10:22:46'),
(2,2,1,'{\"questions\":[{\"question_uid\":\"q_github_profile\",\"label_ar\":\"\\u0631\\u0627\\u0628\\u0637 \\u062d\\u0633\\u0627\\u0628\\u0643 \\u0639\\u0644\\u0649 GitHub \\u0623\\u0648 \\u0645\\u0639\\u0631\\u0636 \\u0645\\u0634\\u0627\\u0631\\u064a\\u0639\\u0643 \\u0627\\u0644\\u0628\\u0631\\u0645\\u062c\\u064a\\u0629\",\"type\":\"url\",\"required\":true},{\"question_uid\":\"q_weekly_commitment_hours\",\"label_ar\":\"\\u0639\\u062f\\u062f \\u0627\\u0644\\u0633\\u0627\\u0639\\u0627\\u062a \\u0627\\u0644\\u0623\\u0633\\u0628\\u0648\\u0639\\u064a\\u0629 \\u0627\\u0644\\u0645\\u062a\\u0627\\u062d\\u0629 \\u0644\\u0644\\u062a\\u0641\\u0631\\u063a \\u0627\\u0644\\u062a\\u0627\\u0645 \\u0644\\u0644\\u062a\\u062f\\u0631\\u064a\\u0628\",\"type\":\"number\",\"required\":true}]}',1,'2026-12-04 10:22:46');
ALTER TABLE `program_form_versions` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `program_runs`
--

DROP TABLE IF EXISTS `program_runs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `program_runs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_id` bigint(20) unsigned NOT NULL,
  `program_type` varchar(30) NOT NULL,
  `run_code` varchar(50) NOT NULL,
  `cohort_title` varchar(200) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'draft',
  `instructor_or_lead_name` varchar(150) DEFAULT NULL,
  `registration_starts_at` timestamp NULL DEFAULT NULL,
  `registration_ends_at` timestamp NULL DEFAULT NULL,
  `starts_at` timestamp NULL DEFAULT NULL,
  `ends_at` timestamp NULL DEFAULT NULL,
  `timezone_name` varchar(64) NOT NULL DEFAULT 'Asia/Damascus',
  `study_day_cutoff_hour` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `capacity_limit` int(10) unsigned DEFAULT NULL,
  `active_form_version_id` bigint(20) unsigned DEFAULT NULL,
  `email_templates_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`email_templates_json`)),
  `live_meeting_url` varchar(500) DEFAULT NULL,
  `recorded_video_url` varchar(500) DEFAULT NULL,
  `telegram_channel_post_url` varchar(500) DEFAULT NULL,
  `telegram_group_id` bigint(20) DEFAULT NULL,
  `google_drive_folder_id` varchar(150) DEFAULT NULL,
  `page_views_total` bigint(20) unsigned NOT NULL DEFAULT 0,
  `form_starts_total` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `program_runs_run_code_unique` (`run_code`),
  KEY `program_runs_program_id_foreign` (`program_id`),
  KEY `idx_runs_status_dates` (`status`,`registration_starts_at`,`registration_ends_at`),
  CONSTRAINT `program_runs_program_id_foreign` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `program_runs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `program_runs` WRITE;
ALTER TABLE `program_runs` DISABLE KEYS;
INSERT INTO `program_runs` VALUES
(1,1,'workshop','WS-CLEAN-2026','الدفعة الأولى 2026','registration_open','م. أحمد السالم','2026-11-29 10:22:46','2026-12-09 10:22:46','2026-12-11 10:22:46','2026-12-11 13:22:46','Asia/Damascus',0,150,1,NULL,'https://meet.google.com/bunyan-clean-code',NULL,NULL,NULL,NULL,0,0,'2026-12-04 10:22:46','2026-12-04 10:22:46'),
(2,2,'bootcamp','BC-FULLSTACK-2026','الدفعة الرائدة 2026','ongoing','فريق إرشاد بنيان','2026-11-13 10:22:46','2026-11-27 10:22:46','2026-11-27 10:22:46','2027-02-19 10:22:46','Asia/Damascus',4,60,2,NULL,NULL,NULL,NULL,-100123456789,NULL,0,0,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `program_runs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `programs`
--

DROP TABLE IF EXISTS `programs`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `programs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(30) NOT NULL,
  `slug` varchar(150) NOT NULL,
  `title` varchar(200) NOT NULL,
  `short_description` text NOT NULL,
  `full_content` longtext NOT NULL,
  `cover_image_path` varchar(255) DEFAULT NULL,
  `is_published_on_catalog` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `programs_slug_unique` (`slug`),
  KEY `programs_created_by_foreign` (`created_by`),
  KEY `programs_is_published_on_catalog_type_index` (`is_published_on_catalog`,`type`),
  CONSTRAINT `programs_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `programs`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `programs` WRITE;
ALTER TABLE `programs` DISABLE KEYS;
INSERT INTO `programs` VALUES
(1,'workshop','clean-code-workshop','ورشة عمل: كتابة شيفرات نظيفة وقابلة للصيانة (Clean Code)','دليل عملي لتطبيق مبادئ SOLID وأفضل ممارسات هندسة البرمجيات.','ورشة مكثفة لمهندسي البرمجيات تركز على كتابة شيفرات برمجية متينة، سهلة الصيانة، وتطبيق مبادئ التصميم النظيف واختبارات الوحدة.',NULL,1,1,'2026-12-04 10:22:46','2026-12-04 10:22:46'),
(2,'bootcamp','fullstack-software-engineering','معسكر هندسة البرمجيات المتكاملة والأنظمة الموزعة','معسكر احترافي مكثف مبني على مشاريع واقعية وتصفية مرحلية عادلة.','معسكر شامل مدته 12 أسبوعاً يغطي هندسة النظم الخلفية المتقدمة بلغة PHP وLaravel، وقواعد بيانات MySQL المتطورة، والواجهات الأمامية، وتصميم المعماريات الموزعة.',NULL,1,1,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `programs` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `reviews` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `application_id` bigint(20) unsigned NOT NULL,
  `program_run_id` bigint(20) unsigned DEFAULT NULL,
  `review_target_key` varchar(64) NOT NULL,
  `verified_badge_type` varchar(40) NOT NULL,
  `rating` tinyint(3) unsigned NOT NULL,
  `comment` text NOT NULL,
  `moderation_status` varchar(30) NOT NULL DEFAULT 'pending',
  `is_featured_on_home` tinyint(1) NOT NULL DEFAULT 0,
  `moderated_by` bigint(20) unsigned DEFAULT NULL,
  `moderated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reviews_one_per_target` (`student_id`,`review_target_key`),
  KEY `reviews_application_id_foreign` (`application_id`),
  KEY `reviews_moderated_by_foreign` (`moderated_by`),
  KEY `idx_reviews_public_run` (`program_run_id`,`moderation_status`,`created_at`),
  KEY `idx_reviews_home_featured` (`moderation_status`,`is_featured_on_home`,`created_at`),
  CONSTRAINT `reviews_application_id_foreign` FOREIGN KEY (`application_id`) REFERENCES `applications` (`id`),
  CONSTRAINT `reviews_moderated_by_foreign` FOREIGN KEY (`moderated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reviews_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reviews_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `reviews`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `reviews` WRITE;
ALTER TABLE `reviews` DISABLE KEYS;
ALTER TABLE `reviews` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `saddad_ai_gate`
--

DROP TABLE IF EXISTS `saddad_ai_gate`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `saddad_ai_gate` (
  `id` tinyint(3) unsigned NOT NULL,
  `window` bigint(20) unsigned NOT NULL DEFAULT 0,
  `admitted` tinyint(3) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `saddad_ai_gate`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `saddad_ai_gate` WRITE;
ALTER TABLE `saddad_ai_gate` DISABLE KEYS;
INSERT INTO `saddad_ai_gate` VALUES
(1,0,0);
ALTER TABLE `saddad_ai_gate` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `saddad_ai_providers`
--

DROP TABLE IF EXISTS `saddad_ai_providers`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `saddad_ai_providers` (
  `name` varchar(20) NOT NULL,
  `state` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`state`)),
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `saddad_ai_providers`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `saddad_ai_providers` WRITE;
ALTER TABLE `saddad_ai_providers` DISABLE KEYS;
INSERT INTO `saddad_ai_providers` VALUES
('gemini','{}'),
('groq','{}'),
('ollama','{}'),
('openrouter','{}');
ALTER TABLE `saddad_ai_providers` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `session_attendances`
--

DROP TABLE IF EXISTS `session_attendances`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `session_attendances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `session_id` bigint(20) unsigned NOT NULL,
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `meeting_link_opened_at` timestamp NULL DEFAULT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'unverified',
  `evidence_source` varchar(40) NOT NULL DEFAULT 'none',
  `verified_by` bigint(20) unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `session_attendances_session_id_enrollment_id_unique` (`session_id`,`enrollment_id`),
  KEY `session_attendances_program_run_id_foreign` (`program_run_id`),
  KEY `session_attendances_verified_by_foreign` (`verified_by`),
  KEY `session_attendances_enrollment_id_status_index` (`enrollment_id`,`status`),
  CONSTRAINT `session_attendances_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `session_attendances_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `session_attendances_session_id_foreign` FOREIGN KEY (`session_id`) REFERENCES `stage_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `session_attendances_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `session_attendances`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `session_attendances` WRITE;
ALTER TABLE `session_attendances` DISABLE KEYS;
ALTER TABLE `session_attendances` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `site_metrics`
--

DROP TABLE IF EXISTS `site_metrics`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `site_metrics` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `metric_key` varchar(60) NOT NULL,
  `label_ar` varchar(150) NOT NULL,
  `historical_base_value` bigint(20) unsigned NOT NULL DEFAULT 0,
  `cached_live_value` bigint(20) unsigned NOT NULL DEFAULT 0,
  `is_visible_on_home` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `last_recalculated_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `site_metrics_metric_key_unique` (`metric_key`),
  KEY `site_metrics_updated_by_foreign` (`updated_by`),
  KEY `site_metrics_is_visible_on_home_display_order_index` (`is_visible_on_home`,`display_order`),
  CONSTRAINT `site_metrics_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `site_metrics`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `site_metrics` WRITE;
ALTER TABLE `site_metrics` DISABLE KEYS;
INSERT INTO `site_metrics` VALUES
(1,'page_views_total','إجمالي مشاهدات الصفحات',0,0,1,1,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(2,'total_applications_submitted','إجمالي طلبات التسجيل المقدّمة',0,0,1,2,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(3,'unique_applicants_count','عدد المتقدمين الفريدين',0,0,1,3,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(4,'total_accepted_seats','إجمالي المقاعد المقبولة',0,0,1,4,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(5,'unique_beneficiaries_count','عدد المستفيدين الفريدين',0,0,1,5,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(6,'bootcamp_graduates_count','عدد خريجي المعسكرات',0,0,1,6,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(7,'verified_workshop_attendances','إجمالي حالات حضور الورش الموثّقة',0,0,1,7,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(8,'completed_bootcamp_runs','عدد دفعات المعسكرات المكتملة',0,0,1,8,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45'),
(9,'completed_workshop_runs','عدد الورش المكتملة',0,0,1,9,NULL,NULL,'2026-12-04 10:22:45','2026-12-04 10:22:45');
ALTER TABLE `site_metrics` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `stage_sessions`
--

DROP TABLE IF EXISTS `stage_sessions`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `stage_sessions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `title` varchar(150) NOT NULL,
  `scheduled_at` timestamp NOT NULL,
  `meeting_url` varchar(500) DEFAULT NULL,
  `recording_or_summary_url` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stage_sessions_program_run_id_foreign` (`program_run_id`),
  KEY `stage_sessions_stage_id_scheduled_at_index` (`stage_id`,`scheduled_at`),
  CONSTRAINT `stage_sessions_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stage_sessions_stage_id_foreign` FOREIGN KEY (`stage_id`) REFERENCES `bootcamp_stages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `stage_sessions`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `stage_sessions` WRITE;
ALTER TABLE `stage_sessions` DISABLE KEYS;
INSERT INTO `stage_sessions` VALUES
(1,2,1,'جلسة نقاش معمارية: نمذجة النطاق ومعاملات ACID','2026-12-06 10:22:46','https://meet.google.com/bootcamp-arch-session',NULL,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `stage_sessions` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `stage_tasks`
--

DROP TABLE IF EXISTS `stage_tasks`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `stage_tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `acceptance_criteria` text NOT NULL,
  `is_mandatory_stage_project` tinyint(1) NOT NULL DEFAULT 0,
  `base_points_reward` int(10) unsigned NOT NULL DEFAULT 10,
  `improvement_points_reward` int(10) unsigned NOT NULL DEFAULT 5,
  `deadline_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stage_tasks_program_run_id_foreign` (`program_run_id`),
  KEY `stage_tasks_stage_id_deadline_at_index` (`stage_id`,`deadline_at`),
  CONSTRAINT `stage_tasks_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stage_tasks_stage_id_foreign` FOREIGN KEY (`stage_id`) REFERENCES `bootcamp_stages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `stage_tasks`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `stage_tasks` WRITE;
ALTER TABLE `stage_tasks` DISABLE KEYS;
INSERT INTO `stage_tasks` VALUES
(1,2,1,'مشروع تصفية: تصميم مخطط قاعدة بيانات التجارة الإلكترونية','تصميم مخطط قاعدة بيانات متكامل باستخدام القيود المركبة ومؤشرات الأداء.','تطبيق قيود المفاتيح الأجنبية المركبة، وأعمدة التوليد الافتراضية، ومطابقة التشفير.',1,25,10,'2026-12-09 10:22:46','2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `stage_tasks` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `students`
--

DROP TABLE IF EXISTS `students`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `students` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_normalized` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `telegram_chat_id` bigint(20) DEFAULT NULL,
  `telegram_username_cached` varchar(100) DEFAULT NULL,
  `telegram_linked_at` timestamp NULL DEFAULT NULL,
  `github_url` varchar(255) DEFAULT NULL,
  `linkedin_url` varchar(255) DEFAULT NULL,
  `is_bot_blocked` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `students_email_normalized_unique` (`email_normalized`),
  UNIQUE KEY `students_user_id_unique` (`user_id`),
  UNIQUE KEY `students_telegram_chat_id_unique` (`telegram_chat_id`),
  CONSTRAINT `students_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `students`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `students` WRITE;
ALTER TABLE `students` DISABLE KEYS;
INSERT INTO `students` VALUES
(1,2,'طالب تجريبي — بنيان','student@bunyan.team','student@bunyan.team','2026-12-04 10:22:46',NULL,NULL,NULL,NULL,NULL,NULL,0,'2026-12-04 10:22:46','2026-12-04 10:22:46'),
(2,NULL,'سارة أحمد التميمي','student.demo@bunyan.team','student.demo@bunyan.team',NULL,'+963912345678',NULL,'sara_tamimi',NULL,NULL,NULL,0,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `students` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `task_submissions`
--

DROP TABLE IF EXISTS `task_submissions`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `task_submissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `program_run_id` bigint(20) unsigned NOT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `enrollment_id` bigint(20) unsigned NOT NULL,
  `version_number` int(10) unsigned NOT NULL,
  `github_repo_url` varchar(500) NOT NULL,
  `commit_sha` varchar(64) DEFAULT NULL,
  `explanation_text` text DEFAULT NULL,
  `explanation_voice_telegram_file_id` varchar(255) DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'pending_review',
  `reviewer_id` bigint(20) unsigned DEFAULT NULL,
  `reviewer_feedback_text` text DEFAULT NULL,
  `reviewer_feedback_voice_telegram_file_id` varchar(255) DEFAULT NULL,
  `submitted_at` timestamp NOT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sub_task_enroll_ver` (`task_id`,`enrollment_id`,`version_number`),
  KEY `task_submissions_reviewer_id_foreign` (`reviewer_id`),
  KEY `idx_sub_review_queue` (`program_run_id`,`status`,`submitted_at`),
  KEY `idx_sub_enrollment` (`enrollment_id`,`task_id`),
  CONSTRAINT `task_submissions_enrollment_id_foreign` FOREIGN KEY (`enrollment_id`) REFERENCES `bootcamp_enrollments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_submissions_program_run_id_foreign` FOREIGN KEY (`program_run_id`) REFERENCES `program_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_submissions_reviewer_id_foreign` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_submissions_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `stage_tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `task_submissions`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `task_submissions` WRITE;
ALTER TABLE `task_submissions` DISABLE KEYS;
ALTER TABLE `task_submissions` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_normalized` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(30) NOT NULL DEFAULT 'student',
  `telegram_chat_id` bigint(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `deactivated_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_normalized_unique` (`email_normalized`),
  UNIQUE KEY `users_telegram_chat_id_unique` (`telegram_chat_id`),
  KEY `users_role_is_active_index` (`role`,`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `users`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `users` WRITE;
ALTER TABLE `users` DISABLE KEYS;
INSERT INTO `users` VALUES
(1,'مدير منصة بنيان','admin@bunyan.team','admin@bunyan.team','$2y$12$HbFkjryOdgiC.IUVPU7fKOqjifv84V6K81h1bg6VuGjNiUJj7v3TK','admin',123456789,1,NULL,NULL,'2026-12-04 10:22:46','2026-12-04 10:22:46'),
(2,'طالب تجريبي — بنيان','student@bunyan.team','student@bunyan.team','$2y$12$TvzaXqMT3/htL/O7TcKS8.Tf1k0yhZHj95h7WVOhL/P.IFDMAU.6S','student',NULL,1,NULL,NULL,'2026-12-04 10:22:46','2026-12-04 10:22:46');
ALTER TABLE `users` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;
SET TIME_ZONE=@OLD_TIME_ZONE;

SET SQL_MODE=@OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;
SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT;
SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS;
SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

-- Dump completed on 2026-12-04 19:45:04
