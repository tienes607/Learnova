-- Learnova MySQL 8.0 schema from supplied Mermaid ERD
-- Inferred physical types: VARCHAR(255/100), DECIMAL(18,2), rate DECIMAL(9,6), CHAR(3) currency, CHAR(64) hashes.
-- Nullable/default choices are pragmatic assumptions (ERD does not specify full nullability).
-- No DROP statements: run on an empty database. Foreign keys are added after all tables to support circular references.
CREATE DATABASE IF NOT EXISTS `learnova` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `learnova`;

CREATE TABLE `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `avatar` VARCHAR(255) NULL DEFAULT NULL,
  `phone` VARCHAR(255) NULL DEFAULT NULL,
  `bio` TEXT NULL DEFAULT NULL,
  `experience` TEXT NULL DEFAULT NULL,
  `role` VARCHAR(100) NOT NULL,
  `status` VARCHAR(100) NOT NULL,
  `payouts_blocked` TINYINT(1) NOT NULL DEFAULT 0,
  `remember_token` VARCHAR(255) NULL DEFAULT NULL,
  `email_verified_at` DATETIME NULL DEFAULT NULL,
  `deleted_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_reset_tokens` (
  `email` VARCHAR(255) NOT NULL,
  `token` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sessions` (
  `id` VARCHAR(255) NOT NULL,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `ip_address` VARCHAR(255) NULL DEFAULT NULL,
  `user_agent` TEXT NULL DEFAULT NULL,
  `payload` LONGTEXT NOT NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `name` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(255) NOT NULL,
  `description` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `courses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `instructor_id` BIGINT UNSIGNED NOT NULL,
  `category_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(255) NOT NULL,
  `short_description` TEXT NULL DEFAULT NULL,
  `description` LONGTEXT NULL DEFAULT NULL,
  `objectives` TEXT NULL DEFAULT NULL,
  `prerequisites` TEXT NULL DEFAULT NULL,
  `level` VARCHAR(100) NOT NULL,
  `price` DECIMAL(18,2) NOT NULL,
  `currency` CHAR(3) NOT NULL,
  `thumbnail` VARCHAR(255) NULL DEFAULT NULL,
  `status` VARCHAR(100) NOT NULL,
  `content_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `published_at` DATETIME NULL DEFAULT NULL,
  `deleted_at` DATETIME NULL DEFAULT NULL,
  `published_revision_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_courses_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `sections` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NULL DEFAULT NULL,
  `order_index` INT UNSIGNED NOT NULL,
  `archived_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sections_id_course_id` (`id`, `course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lessons` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `section_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `content` LONGTEXT NULL DEFAULT NULL,
  `media_type` VARCHAR(100) NOT NULL,
  `duration` INT UNSIGNED NULL DEFAULT NULL,
  `order_index` INT UNSIGNED NOT NULL,
  `archived_at` DATETIME NULL DEFAULT NULL,
  `course_id` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lesson_assets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lesson_id` BIGINT UNSIGNED NOT NULL,
  `kind` VARCHAR(100) NOT NULL,
  `storage_disk` VARCHAR(255) NOT NULL,
  `object_key` VARCHAR(255) NOT NULL,
  `object_version` VARCHAR(255) NULL DEFAULT NULL,
  `original_name` VARCHAR(255) NULL DEFAULT NULL,
  `mime_type` VARCHAR(255) NULL DEFAULT NULL,
  `size_bytes` BIGINT UNSIGNED NULL DEFAULT NULL,
  `sha256` CHAR(64) NULL DEFAULT NULL,
  `order_index` INT UNSIGNED NOT NULL,
  `archived_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `course_submissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id` BIGINT UNSIGNED NOT NULL,
  `submitted_by` BIGINT UNSIGNED NOT NULL,
  `status` VARCHAR(100) NOT NULL,
  `submitted_at` DATETIME NOT NULL,
  `reviewed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `reviewed_at` DATETIME NULL DEFAULT NULL,
  `reason` TEXT NULL DEFAULT NULL,
  `revision_id` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_course_submissions_revision_id` (`revision_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `course_revisions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `course_id` BIGINT UNSIGNED NOT NULL,
  `version_no` INT UNSIGNED NOT NULL,
  `source_edit_version` INT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `category_id` BIGINT UNSIGNED NOT NULL,
  `level` VARCHAR(100) NOT NULL,
  `thumbnail` VARCHAR(255) NULL DEFAULT NULL,
  `content_snapshot` JSON NOT NULL,
  `snapshot_hash` CHAR(64) NOT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_course_revisions_course_id_id` (`course_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `course_id` BIGINT UNSIGNED NOT NULL,
  `enrolled_at` DATETIME NOT NULL,
  `started_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `enrollment_grants` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` BIGINT UNSIGNED NOT NULL,
  `payment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `source` VARCHAR(100) NOT NULL,
  `source_key` VARCHAR(255) NOT NULL,
  `granted_at` DATETIME NOT NULL,
  `granted_revision_id` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_enrollment_grants_enrollment_id` (`enrollment_id`),
  UNIQUE KEY `uq_enrollment_grants_payment_id` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `lesson_progress` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` BIGINT UNSIGNED NOT NULL,
  `lesson_id` BIGINT UNSIGNED NOT NULL,
  `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
  `completed_at` DATETIME NULL DEFAULT NULL,
  `completion_method` VARCHAR(100) NULL DEFAULT NULL,
  `last_accessed_at` DATETIME NULL DEFAULT NULL,
  `last_position_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_revision_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `completed_revision_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` BIGINT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `comment` TEXT NULL DEFAULT NULL,
  `status` VARCHAR(100) NOT NULL,
  `deleted_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reviews_enrollment_id` (`enrollment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `review_reports` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `review_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `reason` TEXT NOT NULL,
  `status` VARCHAR(100) NOT NULL,
  `resolved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `resolved_at` DATETIME NULL DEFAULT NULL,
  `resolution` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `course_id` BIGINT UNSIGNED NOT NULL,
  `instructor_id` BIGINT UNSIGNED NOT NULL,
  `order_number` VARCHAR(255) NOT NULL,
  `checkout_key` VARCHAR(255) NULL DEFAULT NULL,
  `course_title` VARCHAR(255) NOT NULL,
  `list_price` DECIMAL(18,2) NOT NULL,
  `discount_amount` DECIMAL(18,2) NOT NULL,
  `amount` DECIMAL(18,2) NOT NULL,
  `currency` CHAR(3) NOT NULL,
  `status` VARCHAR(100) NOT NULL,
  `expires_at` DATETIME NULL DEFAULT NULL,
  `settled_payment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `paid_at` DATETIME NULL DEFAULT NULL,
  `cancelled_at` DATETIME NULL DEFAULT NULL,
  `expired_at` DATETIME NULL DEFAULT NULL,
  `purchased_revision_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_order_number` (`order_number`),
  UNIQUE KEY `uq_orders_settled_payment_id` (`settled_payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `provider` VARCHAR(100) NOT NULL,
  `environment` VARCHAR(100) NOT NULL,
  `merchant_account` VARCHAR(255) NOT NULL,
  `request_id` VARCHAR(255) NOT NULL,
  `provider_order_id` VARCHAR(255) NULL DEFAULT NULL,
  `provider_transaction_id` VARCHAR(255) NULL DEFAULT NULL,
  `amount` DECIMAL(18,2) NOT NULL,
  `currency` CHAR(3) NOT NULL,
  `status` VARCHAR(100) NOT NULL,
  `result_code` VARCHAR(100) NULL DEFAULT NULL,
  `verified_at` DATETIME NULL DEFAULT NULL,
  `succeeded_at` DATETIME NULL DEFAULT NULL,
  `provider_paid_at` DATETIME NULL DEFAULT NULL,
  `verification_source` VARCHAR(100) NULL DEFAULT NULL,
  `reconciliation_status` VARCHAR(100) NOT NULL,
  `next_reconcile_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payment_notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `provider` VARCHAR(100) NOT NULL,
  `environment` VARCHAR(100) NOT NULL,
  `merchant_account` VARCHAR(255) NOT NULL,
  `delivery_key` CHAR(64) NOT NULL,
  `source` VARCHAR(100) NOT NULL,
  `payload` JSON NOT NULL,
  `payload_hash` CHAR(64) NOT NULL,
  `verification_status` VARCHAR(100) NOT NULL,
  `processing_status` VARCHAR(100) NOT NULL,
  `received_at` DATETIME NOT NULL,
  `processed_at` DATETIME NULL DEFAULT NULL,
  `error_reason` TEXT NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `revenue_policies` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version` VARCHAR(255) NOT NULL,
  `effective_from` DATETIME NOT NULL,
  `effective_to` DATETIME NULL DEFAULT NULL,
  `instructor_rate` DECIMAL(9,6) NOT NULL,
  `basis_rule` VARCHAR(100) NOT NULL,
  `fee_rule` VARCHAR(100) NOT NULL,
  `rounding_rule` VARCHAR(100) NOT NULL,
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,
  `waiting_period_days` INT UNSIGNED NOT NULL,
  `eligibility_basis` VARCHAR(100) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_revenue_policies_version` (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `revenue_allocations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id` BIGINT UNSIGNED NOT NULL,
  `instructor_id` BIGINT UNSIGNED NOT NULL,
  `policy_id` BIGINT UNSIGNED NOT NULL,
  `basis_amount` DECIMAL(18,2) NOT NULL,
  `gateway_fee_amount` DECIMAL(18,2) NULL DEFAULT NULL,
  `instructor_rate` DECIMAL(9,6) NOT NULL,
  `instructor_amount` DECIMAL(18,2) NOT NULL,
  `platform_amount` DECIMAL(18,2) NOT NULL,
  `rounding_delta` DECIMAL(18,2) NOT NULL,
  `currency` CHAR(3) NOT NULL,
  `recognized_at` DATETIME NOT NULL,
  `eligible_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_revenue_allocations_payment_id` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `financial_adjustments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `allocation_id` BIGINT UNSIGNED NOT NULL,
  `reverses_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `idempotency_key` VARCHAR(255) NOT NULL,
  `kind` VARCHAR(100) NOT NULL,
  `instructor_delta` DECIMAL(18,2) NOT NULL,
  `platform_delta` DECIMAL(18,2) NOT NULL,
  `basis_delta` DECIMAL(18,2) NOT NULL,
  `gateway_fee_delta` DECIMAL(18,2) NOT NULL,
  `reason` TEXT NOT NULL,
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` DATETIME NULL DEFAULT NULL,
  `effective_at` DATETIME NOT NULL,
  `evidence_key` VARCHAR(255) NULL DEFAULT NULL,
  `evidence_hash` CHAR(64) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_financial_adjustments_reverses_id` (`reverses_id`),
  UNIQUE KEY `uq_financial_adjustments_idempotency_key` (`idempotency_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payouts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `instructor_id` BIGINT UNSIGNED NOT NULL,
  `currency` CHAR(3) NOT NULL,
  `environment` VARCHAR(100) NOT NULL,
  `payout_number` VARCHAR(255) NOT NULL,
  `idempotency_key` VARCHAR(255) NOT NULL,
  `amount` DECIMAL(18,2) NOT NULL,
  `method` VARCHAR(100) NOT NULL,
  `channel_account` VARCHAR(255) NULL DEFAULT NULL,
  `external_reference` VARCHAR(255) NULL DEFAULT NULL,
  `destination_snapshot` TEXT NULL DEFAULT NULL,
  `status` VARCHAR(100) NOT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `confirmed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `confirmed_at` DATETIME NULL DEFAULT NULL,
  `paid_at` DATETIME NULL DEFAULT NULL,
  `evidence_key` VARCHAR(255) NULL DEFAULT NULL,
  `failure_reason` TEXT NULL DEFAULT NULL,
  `evidence_hash` CHAR(64) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payouts_payout_number` (`payout_number`),
  UNIQUE KEY `uq_payouts_idempotency_key` (`idempotency_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payout_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payout_id` BIGINT UNSIGNED NOT NULL,
  `allocation_id` BIGINT UNSIGNED NOT NULL,
  `amount` DECIMAL(18,2) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `event_kind` VARCHAR(100) NOT NULL,
  `action` VARCHAR(100) NOT NULL,
  `course_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `submission_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `enrollment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `lesson_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `order_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `payment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `payout_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `notification_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `subject_type` VARCHAR(255) NULL DEFAULT NULL,
  `subject_id` VARCHAR(255) NULL DEFAULT NULL,
  `from_status` VARCHAR(255) NULL DEFAULT NULL,
  `to_status` VARCHAR(255) NULL DEFAULT NULL,
  `position_seconds` INT UNSIGNED NULL DEFAULT NULL,
  `reason` TEXT NULL DEFAULT NULL,
  `evidence_key` VARCHAR(255) NULL DEFAULT NULL,
  `before_data` JSON NULL DEFAULT NULL,
  `after_data` JSON NULL DEFAULT NULL,
  `idempotency_key` VARCHAR(255) NULL DEFAULT NULL,
  `correlation_key` VARCHAR(255) NULL DEFAULT NULL,
  `occurred_at` DATETIME NOT NULL,
  `revision_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `grant_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `allocation_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `adjustment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audit_logs_idempotency_key` (`idempotency_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `sessions` ADD CONSTRAINT `fk_sessions_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `categories` ADD CONSTRAINT `fk_categories_parent_id` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `courses` ADD CONSTRAINT `fk_courses_instructor_id` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `courses` ADD CONSTRAINT `fk_courses_category_id` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `sections` ADD CONSTRAINT `fk_sections_course_id` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `lessons` ADD CONSTRAINT `fk_lessons_course_id` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `lesson_assets` ADD CONSTRAINT `fk_lesson_assets_lesson_id` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `course_revisions` ADD CONSTRAINT `fk_course_revisions_course_id` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `course_revisions` ADD CONSTRAINT `fk_course_revisions_category_id` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `course_revisions` ADD CONSTRAINT `fk_course_revisions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `course_submissions` ADD CONSTRAINT `fk_course_submissions_course_id` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `course_submissions` ADD CONSTRAINT `fk_course_submissions_submitted_by` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `course_submissions` ADD CONSTRAINT `fk_course_submissions_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_course_id` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `enrollment_grants` ADD CONSTRAINT `fk_enrollment_grants_enrollment_id` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `enrollment_grants` ADD CONSTRAINT `fk_enrollment_grants_payment_id` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `enrollment_grants` ADD CONSTRAINT `fk_enrollment_grants_granted_revision_id` FOREIGN KEY (`granted_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `lesson_progress` ADD CONSTRAINT `fk_lesson_progress_enrollment_id` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `lesson_progress` ADD CONSTRAINT `fk_lesson_progress_lesson_id` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `lesson_progress` ADD CONSTRAINT `fk_lesson_progress_last_revision_id` FOREIGN KEY (`last_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `lesson_progress` ADD CONSTRAINT `fk_lesson_progress_completed_revision_id` FOREIGN KEY (`completed_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `reviews` ADD CONSTRAINT `fk_reviews_enrollment_id` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `review_reports` ADD CONSTRAINT `fk_review_reports_review_id` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `review_reports` ADD CONSTRAINT `fk_review_reports_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `review_reports` ADD CONSTRAINT `fk_review_reports_resolved_by` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_course_id` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_instructor_id` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_settled_payment_id` FOREIGN KEY (`settled_payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_purchased_revision_id` FOREIGN KEY (`purchased_revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `payments` ADD CONSTRAINT `fk_payments_order_id` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `payment_notifications` ADD CONSTRAINT `fk_payment_notifications_payment_id` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `revenue_policies` ADD CONSTRAINT `fk_revenue_policies_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `revenue_allocations` ADD CONSTRAINT `fk_revenue_allocations_payment_id` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `revenue_allocations` ADD CONSTRAINT `fk_revenue_allocations_instructor_id` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `revenue_allocations` ADD CONSTRAINT `fk_revenue_allocations_policy_id` FOREIGN KEY (`policy_id`) REFERENCES `revenue_policies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `financial_adjustments` ADD CONSTRAINT `fk_financial_adjustments_allocation_id` FOREIGN KEY (`allocation_id`) REFERENCES `revenue_allocations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `financial_adjustments` ADD CONSTRAINT `fk_financial_adjustments_reverses_id` FOREIGN KEY (`reverses_id`) REFERENCES `financial_adjustments` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `financial_adjustments` ADD CONSTRAINT `fk_financial_adjustments_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `payouts` ADD CONSTRAINT `fk_payouts_instructor_id` FOREIGN KEY (`instructor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `payouts` ADD CONSTRAINT `fk_payouts_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `payouts` ADD CONSTRAINT `fk_payouts_confirmed_by` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `payout_items` ADD CONSTRAINT `fk_payout_items_payout_id` FOREIGN KEY (`payout_id`) REFERENCES `payouts` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `payout_items` ADD CONSTRAINT `fk_payout_items_allocation_id` FOREIGN KEY (`allocation_id`) REFERENCES `revenue_allocations` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_actor_id` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_course_id` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_submission_id` FOREIGN KEY (`submission_id`) REFERENCES `course_submissions` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_enrollment_id` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_lesson_id` FOREIGN KEY (`lesson_id`) REFERENCES `lessons` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_order_id` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_payment_id` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_payout_id` FOREIGN KEY (`payout_id`) REFERENCES `payouts` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_notification_id` FOREIGN KEY (`notification_id`) REFERENCES `payment_notifications` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_revision_id` FOREIGN KEY (`revision_id`) REFERENCES `course_revisions` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_grant_id` FOREIGN KEY (`grant_id`) REFERENCES `enrollment_grants` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_allocation_id` FOREIGN KEY (`allocation_id`) REFERENCES `revenue_allocations` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;
ALTER TABLE `audit_logs` ADD CONSTRAINT `fk_audit_logs_adjustment_id` FOREIGN KEY (`adjustment_id`) REFERENCES `financial_adjustments` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT;

-- Cross-table consistency constraints specified in ERD comments:
ALTER TABLE `courses` ADD CONSTRAINT `fk_courses_published_revision_same_course` FOREIGN KEY (`id`, `published_revision_id`) REFERENCES `course_revisions` (`course_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `course_submissions` ADD CONSTRAINT `fk_submissions_revision_same_course` FOREIGN KEY (`course_id`, `revision_id`) REFERENCES `course_revisions` (`course_id`, `id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE `lessons` ADD CONSTRAINT `fk_lessons_section_same_course` FOREIGN KEY (`section_id`, `course_id`) REFERENCES `sections` (`id`, `course_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

-- End of schema. Application-level business rules (statuses, roles, ownership, financial balancing) require separate checks or service logic.
