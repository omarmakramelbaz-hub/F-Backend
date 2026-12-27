-- The tables of a new restaurant's copy (php artisan erp:install), without a single row. Taken from the live
-- structure on 2026-12-27, after the migrations named in migrations.txt; later migrations run on top of it.

CREATE TABLE `advertisings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `from_date` timestamp NOT NULL,
  `to_date` timestamp NOT NULL,
  `added_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `resturant_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `banners_added_by_foreign` (`added_by`),
  KEY `resturant_id` (`resturant_id`),
  CONSTRAINT `advertisings_ibfk_1` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `advertisings_ibfk_2` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `areas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned DEFAULT NULL,
  `title_ar` varchar(255) NOT NULL,
  `title_en` varchar(255) DEFAULT NULL,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cairo_id` bigint(20) unsigned DEFAULT NULL,
  `geo_boundary` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `areas_added_by_foreign` (`added_by`),
  KEY `areas_parent_id_foreign` (`parent_id`),
  KEY `cairo_id` (`cairo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `banners` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `title_ar` varchar(255) NOT NULL,
  `title_en` varchar(255) NOT NULL,
  `status` enum('show','hide') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `banners_added_by_foreign` (`added_by`),
  CONSTRAINT `banners_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_attendance_rules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `shift` varchar(20) NOT NULL,
  `starts_at` time NOT NULL,
  `ends_at` time NOT NULL,
  `late_half_hour_cents` bigint(20) NOT NULL,
  `early_half_hour_cents` bigint(20) NOT NULL,
  `absence_cents` bigint(20) NOT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_attendance_rules_branch_shift_unique` (`branch`,`shift`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_basic_recipes` (
  `id` bigint(20) unsigned NOT NULL,
  `source_branch` varchar(30) NOT NULL,
  `source_name` varchar(255) NOT NULL,
  `snapshot` longtext NOT NULL,
  `snapshot_hash` char(64) NOT NULL,
  `frozen_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_customers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `phone_key` varchar(30) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `name` varchar(100) NOT NULL,
  `address` varchar(500) NOT NULL,
  `area` varchar(150) DEFAULT NULL,
  `delivery_notes` varchar(500) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_customers_branch_phone_key_unique` (`branch`,`phone_key`),
  KEY `branch_customers_branch_name_index` (`branch`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_delivery_companies` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `name` varchar(150) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `contact_name` varchar(100) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `branch_delivery_companies_branch_active_index` (`branch`,`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_employee_commissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `employee_id` bigint(20) unsigned NOT NULL,
  `effective_month` varchar(7) NOT NULL,
  `serves_invoices` tinyint(1) NOT NULL DEFAULT 0,
  `rate_bps` smallint(5) unsigned NOT NULL DEFAULT 0,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_employee_commissions_employee_id_effective_month_unique` (`employee_id`,`effective_month`),
  KEY `branch_employee_commissions_branch_effective_month_index` (`branch`,`effective_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_employee_days` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `employee_id` bigint(20) unsigned NOT NULL,
  `day` date NOT NULL,
  `status` varchar(30) NOT NULL,
  `check_in` time DEFAULT NULL,
  `check_out` time DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `checked_in_at` timestamp NULL DEFAULT NULL,
  `checked_out_at` timestamp NULL DEFAULT NULL,
  `attendance_rule_snapshot` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_employee_days_employee_id_day_unique` (`employee_id`,`day`),
  KEY `branch_employee_days_branch_day_index` (`branch`,`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_employee_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `employee_id` bigint(20) unsigned NOT NULL,
  `day` date NOT NULL,
  `kind` varchar(20) NOT NULL,
  `amount_cents` bigint(20) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `notes` text DEFAULT NULL,
  `voided_at` timestamp NULL DEFAULT NULL,
  `voided_by` bigint(20) unsigned DEFAULT NULL,
  `void_reason` varchar(500) DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `source_key` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_auto_deduction_unique` (`employee_id`,`day`,`source_key`),
  KEY `employee_entries_period_index` (`branch`,`employee_id`,`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_employee_pay_hours` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `employee_id` bigint(20) unsigned NOT NULL,
  `effective_month` varchar(7) NOT NULL,
  `scheduled_minutes` smallint(5) unsigned DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_employee_pay_hours_employee_id_effective_month_unique` (`employee_id`,`effective_month`),
  KEY `branch_employee_pay_hours_branch_effective_month_index` (`branch`,`effective_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_employee_salaries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `employee_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(30) NOT NULL,
  `effective_month` varchar(7) NOT NULL,
  `amount_cents` bigint(20) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_salary_month_unique` (`employee_id`,`effective_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_employee_suspensions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `employee_id` bigint(20) unsigned NOT NULL,
  `starts_on` date NOT NULL,
  `ends_on` date DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `ended_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `branch_employee_suspensions_employee_id_starts_on_index` (`employee_id`,`starts_on`),
  KEY `branch_employee_suspensions_branch_starts_on_index` (`branch`,`starts_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_employees` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `name` varchar(100) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `job_title` varchar(100) NOT NULL,
  `shift` varchar(100) DEFAULT NULL,
  `hired_on` date NOT NULL,
  `left_on` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `wallet_phone` varchar(11) DEFAULT NULL,
  `schedule_type` varchar(20) NOT NULL DEFAULT 'branch',
  `attendance_start` time DEFAULT NULL,
  `attendance_end` time DEFAULT NULL,
  `attendance_shift` varchar(20) DEFAULT NULL,
  `id_front_path` varchar(300) DEFAULT NULL,
  `id_front_hash` char(64) DEFAULT NULL,
  `id_front_mime` varchar(20) DEFAULT NULL,
  `id_back_path` varchar(300) DEFAULT NULL,
  `id_back_hash` char(64) DEFAULT NULL,
  `id_back_mime` varchar(20) DEFAULT NULL,
  `regulation_version` varchar(20) DEFAULT NULL,
  `regulation_accepted_at` timestamp NULL DEFAULT NULL,
  `regulation_accepted_by` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `branch_employees_branch_active_index` (`branch`,`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_expense_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `name_hash` char(64) NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `origin_branch` varchar(30) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_expense_categories_name_hash_unique` (`name_hash`),
  UNIQUE KEY `branch_expense_categories_request_key_unique` (`request_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_expense_category_commands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `request_key` char(36) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `action` varchar(16) NOT NULL,
  `snapshot` text NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_expense_category_commands_request_key_unique` (`request_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_expense_category_overrides` (
  `branch` varchar(30) NOT NULL,
  `category_key` varchar(60) NOT NULL,
  `name` varchar(80) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  UNIQUE KEY `expense_category_branch_key_unique` (`branch`,`category_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_expense_category_settings` (
  `category_key` varchar(60) NOT NULL,
  `name` varchar(80) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`category_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_expense_commands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `expense_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(20) NOT NULL,
  `revision` int(10) unsigned NOT NULL,
  `snapshot` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_expense_request_unique` (`branch`,`actor_id`,`request_key`),
  KEY `branch_expense_commands_expense_id_foreign` (`expense_id`),
  CONSTRAINT `branch_expense_commands_expense_id_foreign` FOREIGN KEY (`expense_id`) REFERENCES `branch_expenses` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_expenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `occurred_on` date NOT NULL,
  `category` varchar(40) NOT NULL,
  `description` varchar(500) NOT NULL,
  `amount_cents` bigint(20) unsigned NOT NULL,
  `payment_method` varchar(20) NOT NULL,
  `payment_reference` varchar(150) DEFAULT NULL,
  `supplier` varchar(150) DEFAULT NULL,
  `cost_center` varchar(150) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `reviewer_id` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_reason` varchar(500) DEFAULT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `attachment_name` varchar(255) DEFAULT NULL,
  `attachment_mime` varchar(100) DEFAULT NULL,
  `attachment_hash` char(64) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `branch_expenses_branch_occurred_on_index` (`branch`,`occurred_on`),
  KEY `branch_expenses_branch_status_category_index` (`branch`,`status`,`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_fixed_costs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `rent_monthly_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_fixed_costs_branch_unique` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_inventory` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `ingredient_id` bigint(20) unsigned NOT NULL,
  `quantity_units` bigint(20) NOT NULL DEFAULT 0,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_inventory_branch_ingredient_id_unique` (`branch`,`ingredient_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_inventory_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `stock_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(30) NOT NULL,
  `ingredient_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `unit` varchar(10) NOT NULL,
  `quantity_units` bigint(20) NOT NULL,
  `balance_units` bigint(20) NOT NULL,
  `source_type` varchar(16) NOT NULL,
  `source_id` varchar(60) NOT NULL,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `supplier` varchar(150) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ingredient_movement_source_unique` (`stock_id`,`source_type`,`source_id`),
  KEY `branch_inventory_movements_branch_id_index` (`branch`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_operation_commands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` varchar(64) NOT NULL,
  `kind` varchar(40) NOT NULL,
  `result` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_operation_request_unique` (`branch`,`actor_id`,`request_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_order_sequences` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `channel` varchar(12) NOT NULL,
  `shift_sequence` int(10) unsigned NOT NULL,
  `last_number` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_order_sequence_unique` (`branch`,`channel`,`shift_sequence`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_payrolls` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `employee_id` bigint(20) unsigned NOT NULL,
  `month` varchar(7) NOT NULL,
  `net_cents` bigint(20) NOT NULL,
  `snapshot` longtext NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'closed',
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned NOT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `paid_by` bigint(20) unsigned DEFAULT NULL,
  `payment_method` varchar(30) DEFAULT NULL,
  `payment_reference` varchar(150) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_payrolls_employee_id_month_unique` (`employee_id`,`month`),
  KEY `branch_payrolls_branch_month_index` (`branch`,`month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_recipe_sales` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `source_type` varchar(16) NOT NULL,
  `source_id` varchar(60) NOT NULL,
  `snapshot` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `recipe_sale_source_unique` (`branch`,`source_type`,`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_shift_closings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `sequence` int(10) unsigned NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `activated_at` timestamp NOT NULL,
  `started_at` timestamp NOT NULL,
  `closed_at` timestamp NOT NULL,
  `counted_cents` bigint(20) NOT NULL,
  `expected_cents` bigint(20) NOT NULL,
  `variance_cents` bigint(20) NOT NULL,
  `till_balance_cents` bigint(20) NOT NULL,
  `snapshot` longtext NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_shift_closings_branch_sequence_unique` (`branch`,`sequence`),
  UNIQUE KEY `branch_shift_request_unique` (`branch`,`actor_id`,`request_key`),
  KEY `branch_shift_closings_branch_index` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_shift_print_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `closing_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `claim_token` char(36) DEFAULT NULL,
  `claimed_by` bigint(20) unsigned DEFAULT NULL,
  `claimed_at` timestamp NULL DEFAULT NULL,
  `invoked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `shift_print_request_unique` (`actor_id`,`request_key`),
  KEY `branch_shift_print_jobs_branch_status_index` (`branch`,`status`),
  KEY `branch_shift_print_jobs_branch_index` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_shift_sources` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `closing_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `source` varchar(20) NOT NULL,
  `source_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_shift_source_unique` (`branch`,`source`,`source_id`),
  KEY `branch_shift_sources_closing_id_foreign` (`closing_id`),
  CONSTRAINT `branch_shift_sources_closing_id_foreign` FOREIGN KEY (`closing_id`) REFERENCES `branch_shift_closings` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_stock` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `unit` varchar(10) NOT NULL,
  `quantity_units` bigint(20) NOT NULL DEFAULT 0,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_stock_branch_product_id_unique` (`branch`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_stock_minimum_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `minimum_id` bigint(20) unsigned NOT NULL,
  `episode` bigint(20) unsigned NOT NULL,
  `branch_name` varchar(255) NOT NULL,
  `item_name` varchar(255) NOT NULL,
  `unit` varchar(10) NOT NULL,
  `balance_units` bigint(20) NOT NULL,
  `minimum_units` bigint(20) unsigned NOT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `next_attempt_at` timestamp NULL DEFAULT NULL,
  `lease_token` varchar(64) DEFAULT NULL,
  `lease_until` timestamp NULL DEFAULT NULL,
  `last_error_code` varchar(64) DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_minimum_episode_unique` (`minimum_id`,`episode`),
  KEY `stock_minimum_dispatch_index` (`sent_at`,`cancelled_at`,`next_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_stock_minimums` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `stock_type` varchar(16) NOT NULL,
  `stock_item_id` bigint(20) unsigned NOT NULL,
  `unit` varchar(10) NOT NULL,
  `minimum_units` bigint(20) unsigned DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `updated_by` bigint(20) unsigned NOT NULL,
  `active_low` tinyint(1) NOT NULL DEFAULT 0,
  `episode` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_minimum_item_unique` (`branch`,`stock_type`,`stock_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_stock_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `stock_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(30) NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `unit` varchar(10) NOT NULL,
  `quantity_units` bigint(20) NOT NULL,
  `balance_units` bigint(20) NOT NULL,
  `source_type` varchar(16) NOT NULL,
  `source_id` varchar(60) NOT NULL,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `supplier` varchar(150) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_source_unique` (`stock_id`,`source_type`,`source_id`),
  KEY `branch_stock_movements_branch_id_index` (`branch`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_stock_recipes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `unit` varchar(10) NOT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `variants` longtext NOT NULL,
  `updated_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_stock_recipes_branch_product_id_unique` (`branch`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branch_work_hours` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `effective_month` varchar(7) NOT NULL,
  `full_time_minutes` smallint(5) unsigned NOT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branch_work_hours_branch_effective_month_unique` (`branch`,`effective_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `carts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `is_order` tinyint(1) NOT NULL DEFAULT 0,
  `user_id` bigint(20) unsigned NOT NULL,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `resturant_product_id` bigint(20) unsigned NOT NULL,
  `price` decimal(8,2) NOT NULL,
  `qty` decimal(24,3) NOT NULL DEFAULT 1.000,
  `product_clean` varchar(255) DEFAULT NULL,
  `product_feature` bigint(20) unsigned DEFAULT NULL,
  `updated_total` decimal(10,0) DEFAULT NULL,
  `reason_update_total` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `carts_order_id_foreign` (`order_id`),
  KEY `carts_user_id_foreign` (`user_id`),
  KEY `carts_resturant_id_foreign` (`resturant_id`),
  KEY `resturant_product_id` (`resturant_product_id`),
  KEY `product_feature` (`product_feature`),
  CONSTRAINT `carts_ibfk_1` FOREIGN KEY (`product_feature`) REFERENCES `product_features` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `carts_ibfk_2` FOREIGN KEY (`resturant_product_id`) REFERENCES `resturant_products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `carts_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `carts_resturant_id_foreign` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `carts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `name_ar` varchar(255) NOT NULL,
  `name_en` varchar(255) NOT NULL,
  `status` enum('show','hide') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `order` bigint(20) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `categories_added_by_foreign` (`added_by`),
  KEY `categories_parent_id_foreign` (`parent_id`),
  CONSTRAINT `categories_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `categories_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `chat_menu_links` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) NOT NULL,
  `channel` varchar(10) NOT NULL,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `expires_at` timestamp NOT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `summary` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `auto_status` varchar(20) DEFAULT NULL,
  `auto_reason` varchar(60) DEFAULT NULL,
  `auto_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `phone_key` varchar(20) DEFAULT NULL,
  `ticket_id` bigint(20) unsigned DEFAULT NULL,
  `auto_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chat_menu_links_token_hash_unique` (`token_hash`),
  KEY `chat_menu_links_channel_conversation_id_index` (`channel`,`conversation_id`),
  KEY `chat_menu_links_auto_idx` (`auto_status`,`submitted_at`),
  KEY `chat_menu_links_phone_idx` (`phone_key`,`auto_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `commissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `delegate_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `commission` decimal(8,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `commissions_order_id_foreign` (`order_id`),
  KEY `commissions_delegate_id_foreign` (`delegate_id`),
  KEY `commissions_user_id_foreign` (`user_id`),
  CONSTRAINT `commissions_delegate_id_foreign` FOREIGN KEY (`delegate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `commissions_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `commissions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `contacts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contracts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `template` longtext NOT NULL,
  `type` enum('vendor','delegate') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `contracts_added_by_foreign` (`added_by`),
  CONSTRAINT `contracts_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `receiver` bigint(20) unsigned NOT NULL,
  `message` text DEFAULT NULL,
  `read` tinyint(4) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `conversations_user_id_foreign` (`user_id`),
  KEY `conversations_receiver_foreign` (`receiver`),
  CONSTRAINT `conversations_receiver_foreign` FOREIGN KEY (`receiver`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `conversations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coupon_subscripes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `user_coupon_code` varchar(255) NOT NULL,
  `price` decimal(8,2) NOT NULL,
  `amount` decimal(8,2) NOT NULL,
  `status` enum('loser','winner') DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `coupon_wheel_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `entry_key` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `coupon_subscripes_entry_key_unique` (`entry_key`),
  KEY `coupon_subscripes_user_id_foreign` (`user_id`),
  KEY `coupon_wheel_id` (`coupon_wheel_id`),
  CONSTRAINT `coupon_subscripes_ibfk_1` FOREIGN KEY (`coupon_wheel_id`) REFERENCES `coupon_wheels` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `coupon_subscripes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coupon_wheel_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `coupon_wheel_id` bigint(20) unsigned NOT NULL,
  `item_key` varchar(190) NOT NULL,
  `item_name` varchar(190) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `coupon_wheel_items_unique` (`coupon_wheel_id`,`item_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coupon_wheel_products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `coupon_wheel_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `coupon_wheel_products_unique` (`coupon_wheel_id`,`product_id`),
  KEY `coupon_wheel_products_product_id_index` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `coupon_wheel_resturants` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `coupon_wheel_id` bigint(20) unsigned NOT NULL,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `coupon_wheel_id` (`coupon_wheel_id`),
  KEY `resturant_id` (`resturant_id`),
  CONSTRAINT `coupon_wheel_resturants_ibfk_1` FOREIGN KEY (`coupon_wheel_id`) REFERENCES `coupon_wheels` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `coupon_wheel_resturants_ibfk_2` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `coupon_wheels` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `price` decimal(8,2) NOT NULL DEFAULT 0.00,
  `prize_amount` decimal(10,2) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `amount` decimal(8,2) DEFAULT 0.00,
  `status` enum('show','hide') NOT NULL DEFAULT 'show',
  `policy` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reviews_user_id_foreign` (`added_by`),
  CONSTRAINT `coupon_wheels_ibfk_1` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_customer_feedback_replies` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `delivery_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `inbox_message_id` bigint(20) unsigned DEFAULT NULL,
  `provider_message_id` varchar(512) NOT NULL,
  `body` longtext NOT NULL,
  `replied_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_feedback_reply_message_unique` (`provider_message_id`),
  KEY `crm_customer_feedback_replies_delivery_id_index` (`delivery_id`),
  KEY `crm_customer_feedback_replies_customer_id_index` (`customer_id`),
  KEY `crm_customer_feedback_replies_inbox_message_id_index` (`inbox_message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_customer_sources` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(30) NOT NULL,
  `channel` varchar(20) NOT NULL,
  `first_seen_at` timestamp NOT NULL,
  `last_seen_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_customer_source_unique` (`customer_id`,`branch`,`channel`),
  KEY `crm_source_branch_channel` (`branch`,`channel`,`customer_id`),
  CONSTRAINT `crm_customer_sources_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `crm_customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_customer_sync_states` (
  `source` varchar(40) NOT NULL,
  `cursor_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `bootstrap_max_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `activated_at` timestamp NOT NULL,
  `bootstrapped_at` timestamp NULL DEFAULT NULL,
  `change_cursor_at` timestamp NULL DEFAULT NULL,
  `change_cursor_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`source`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_customers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `phone` varchar(20) NOT NULL,
  `phone_key` varchar(20) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `area` varchar(150) DEFAULT NULL,
  `delivery_notes` varchar(500) DEFAULT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `service_consent` tinyint(1) NOT NULL DEFAULT 0,
  `marketing_consent` tinyint(1) NOT NULL DEFAULT 0,
  `service_consented_at` timestamp NULL DEFAULT NULL,
  `marketing_consented_at` timestamp NULL DEFAULT NULL,
  `service_consent_evidence` varchar(500) DEFAULT NULL,
  `marketing_consent_evidence` varchar(500) DEFAULT NULL,
  `service_consented_by` bigint(20) unsigned DEFAULT NULL,
  `marketing_consented_by` bigint(20) unsigned DEFAULT NULL,
  `opted_out_at` timestamp NULL DEFAULT NULL,
  `first_seen_at` timestamp NOT NULL,
  `last_seen_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_customers_phone_unique` (`phone`),
  KEY `crm_customers_phone_key_index` (`phone_key`),
  KEY `go_crm_customers_name` (`name`),
  KEY `go_crm_customers_service` (`service_consent`,`opted_out_at`),
  KEY `go_crm_customers_marketing` (`marketing_consent`,`opted_out_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_purchases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(30) NOT NULL,
  `channel` varchar(20) NOT NULL,
  `source_type` varchar(40) NOT NULL,
  `source_id` varchar(64) NOT NULL,
  `paid_at` timestamp NOT NULL,
  `feedback_due_at` timestamp NOT NULL,
  `feedback_status` varchar(24) NOT NULL DEFAULT 'pending',
  `feedback_sent_at` timestamp NULL DEFAULT NULL,
  `message_id` varchar(512) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_purchase_source_unique` (`source_type`,`source_id`),
  KEY `crm_feedback_due` (`feedback_status`,`feedback_due_at`,`id`),
  KEY `crm_customer_purchases` (`customer_id`,`paid_at`),
  CONSTRAINT `crm_purchases_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `crm_customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_whatsapp_campaigns` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_hash` char(64) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `template_name` varchar(512) NOT NULL,
  `language` varchar(20) NOT NULL,
  `parameters` longtext NOT NULL,
  `template_hash` char(64) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'queued',
  `recipient_count` int(10) unsigned NOT NULL DEFAULT 0,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_whatsapp_campaigns_request_hash_unique` (`request_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_whatsapp_deliveries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(16) NOT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `user_contact_id` bigint(20) unsigned DEFAULT NULL,
  `purchase_id` bigint(20) unsigned DEFAULT NULL,
  `campaign_id` bigint(20) unsigned DEFAULT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'queued',
  `provider_message_id` varchar(512) DEFAULT NULL,
  `delivery_status` varchar(20) DEFAULT NULL,
  `accepted_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `send_started_at` timestamp NULL DEFAULT NULL,
  `next_attempt_at` timestamp NULL DEFAULT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `last_error` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_wa_campaign_customer` (`campaign_id`,`customer_id`),
  UNIQUE KEY `crm_whatsapp_deliveries_purchase_id_unique` (`purchase_id`),
  UNIQUE KEY `crm_wa_campaign_user_contact` (`campaign_id`,`user_contact_id`),
  KEY `crm_wa_dispatch_due` (`state`,`next_attempt_at`,`id`),
  KEY `crm_whatsapp_deliveries_customer_id_index` (`customer_id`),
  KEY `crm_wa_provider_message` (`provider_message_id`),
  KEY `crm_whatsapp_deliveries_user_contact_id_index` (`user_contact_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_whatsapp_dispatch_gate` (
  `id` tinyint(3) unsigned NOT NULL,
  `window_started_at` timestamp NULL DEFAULT NULL,
  `window_count` int(10) unsigned NOT NULL DEFAULT 0,
  `blocked_until` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_whatsapp_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `feedback_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `feedback_template_name` varchar(512) NOT NULL DEFAULT '',
  `feedback_language` varchar(20) NOT NULL DEFAULT 'ar',
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_whatsapp_status_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `provider_message_id` varchar(512) NOT NULL,
  `recipient_hash` char(64) DEFAULT NULL,
  `delivery_status` varchar(20) NOT NULL,
  `status_at` timestamp NOT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `received_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_wa_status_message_unique` (`provider_message_id`),
  KEY `crm_whatsapp_status_receipts_received_at_index` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `crm_whatsapp_user_contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` varchar(140) NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `service_consent` tinyint(1) NOT NULL DEFAULT 0,
  `marketing_consent` tinyint(1) NOT NULL DEFAULT 0,
  `service_consented_at` timestamp NULL DEFAULT NULL,
  `marketing_consented_at` timestamp NULL DEFAULT NULL,
  `service_consent_evidence` varchar(500) DEFAULT NULL,
  `marketing_consent_evidence` varchar(500) DEFAULT NULL,
  `service_consented_by` bigint(20) unsigned DEFAULT NULL,
  `marketing_consented_by` bigint(20) unsigned DEFAULT NULL,
  `opted_out_at` timestamp NULL DEFAULT NULL,
  `first_seen_at` timestamp NOT NULL,
  `last_seen_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `crm_whatsapp_user_contacts_user_id_unique` (`user_id`),
  KEY `crm_whatsapp_user_contacts_customer_id_index` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `dashboard_devices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL,
  `label` varchar(120) NOT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `grandfathered` tinyint(1) NOT NULL DEFAULT 0,
  `decided_by` bigint(20) unsigned DEFAULT NULL,
  `decided_at` timestamp NULL DEFAULT NULL,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dashboard_devices_token_hash_unique` (`token_hash`),
  KEY `dashboard_devices_status_created_at_index` (`status`,`created_at`),
  KEY `dashboard_devices_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `dashboard_push_campaigns` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` varchar(64) NOT NULL,
  `actor_scope` varchar(64) NOT NULL,
  `account_type` varchar(30) NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'queued',
  `invalid` int(10) unsigned NOT NULL DEFAULT 0,
  `reason` varchar(40) DEFAULT NULL,
  `claim` char(36) DEFAULT NULL,
  `claimed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dashboard_push_request_unique` (`actor_id`,`request_key`),
  KEY `dashboard_push_campaigns_status_id_index` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `dashboard_push_devices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `campaign_id` bigint(20) unsigned NOT NULL,
  `token_hash` varchar(64) NOT NULL,
  `token` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `reason` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dashboard_push_device_unique` (`campaign_id`,`token_hash`),
  KEY `dashboard_push_device_pending` (`campaign_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `delegate_notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `delegate_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `status` varchar(200) DEFAULT NULL,
  `offer_price` decimal(10,2) DEFAULT NULL,
  `commission_amount` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `payments_user_id_foreign` (`delegate_id`),
  KEY `payments_order_id_foreign` (`order_id`),
  CONSTRAINT `delegate_notifications_ibfk_1` FOREIGN KEY (`delegate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `delegate_notifications_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_archived_commands` (
  `device_id` char(36) NOT NULL,
  `command_id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `route_name` varchar(150) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `source_database` varchar(64) NOT NULL,
  PRIMARY KEY (`device_id`,`command_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_commands` (
  `sequence` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` char(36) NOT NULL,
  `command_id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `route_name` varchar(150) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `command_cipher` longtext NOT NULL,
  `local_result_cipher` longtext NOT NULL,
  `dependencies` longtext NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `last_error` text DEFAULT NULL,
  `server_result_cipher` longtext DEFAULT NULL,
  `acknowledged_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`sequence`),
  UNIQUE KEY `desktop_dashboard_commands_device_id_command_id_unique` (`device_id`,`command_id`),
  KEY `desktop_dashboard_commands_status_sequence_index` (`status`,`sequence`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_created_scopes` (
  `grant_id` char(64) NOT NULL,
  `device_id` char(36) NOT NULL,
  `enrollment_id` char(64) NOT NULL,
  `command_id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `route_name` varchar(150) NOT NULL,
  `capability` varchar(24) NOT NULL,
  `entity` varchar(40) NOT NULL,
  `entity_id` bigint(20) unsigned NOT NULL,
  `origin_entity_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `descriptor_hash` char(64) NOT NULL,
  `evidence_cipher` longtext NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`grant_id`),
  UNIQUE KEY `desktop_created_scope_origin_unique` (`device_id`,`enrollment_id`,`command_id`,`entity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_devices` (
  `id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `enrollment_hash` char(64) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `branches` longtext NOT NULL,
  `enrolled_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_dashboard_devices_token_hash_unique` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_entities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` char(36) NOT NULL,
  `entity` varchar(40) NOT NULL,
  `local_id` bigint(20) unsigned NOT NULL,
  `command_id` char(36) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_dashboard_entity_unique` (`device_id`,`entity`,`local_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_local_state` (
  `device_id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `snapshot_id` char(36) NOT NULL,
  `schema_hash` char(64) NOT NULL,
  `branches` longtext NOT NULL,
  `coverage` longtext NOT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'ready',
  `refresh_id` char(36) DEFAULT NULL,
  `refresh_token_hash` char(64) DEFAULT NULL,
  `fenced_sequence` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_media_manifest` (
  `device_id` char(36) NOT NULL,
  `snapshot_id` char(36) NOT NULL,
  `sha256` char(64) NOT NULL,
  `files` longtext NOT NULL,
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_print_ownership` (
  `effect_id` char(64) NOT NULL,
  `device_id` char(36) NOT NULL,
  `command_id` char(36) NOT NULL,
  `enrollment_id` char(64) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `kind` varchar(24) NOT NULL,
  `revision` int(10) unsigned NOT NULL,
  `descriptor_hash` char(64) NOT NULL,
  `local_references` longtext NOT NULL,
  `server_references` longtext NOT NULL,
  `outcome` longtext DEFAULT NULL,
  `outcome_hash` char(64) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`effect_id`),
  UNIQUE KEY `desktop_print_owner_unique` (`device_id`,`command_id`,`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_refreshes` (
  `refresh_id` char(36) NOT NULL,
  `device_id` char(36) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `state` varchar(16) NOT NULL,
  `result` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`refresh_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_remote_attempts` (
  `id` char(36) NOT NULL,
  `device_id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `method` varchar(10) NOT NULL,
  `path` varchar(200) NOT NULL,
  `status` varchar(20) NOT NULL,
  `request_hash` char(64) DEFAULT NULL,
  `response_cipher` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `operation_id` char(36) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_dashboard_remote_attempts_device_id_operation_id_unique` (`device_id`,`operation_id`),
  KEY `desktop_dashboard_remote_attempts_device_id_status_index` (`device_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_source_manifest` (
  `device_id` char(36) NOT NULL,
  `snapshot_id` char(36) NOT NULL,
  `sha256` char(64) NOT NULL,
  `source` text NOT NULL,
  PRIMARY KEY (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_workspace_manifests` (
  `workspace_id` char(36) NOT NULL,
  `revision` bigint(20) unsigned NOT NULL,
  `roster_sha256` char(64) NOT NULL,
  `signature` char(64) NOT NULL,
  `manifest_json` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`workspace_id`,`revision`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_workspace_members` (
  `workspace_id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `enabled` tinyint(1) NOT NULL,
  `manifest_revision` bigint(20) unsigned NOT NULL,
  `grant_hash` char(64) NOT NULL,
  `member_json` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`workspace_id`,`actor_id`),
  KEY `desktop_workspace_member_actor` (`actor_id`,`enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_workspaces` (
  `id` char(36) NOT NULL,
  `custodian_actor_id` bigint(20) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `enrollment_hash` char(64) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `manifest_revision` bigint(20) unsigned NOT NULL DEFAULT 0,
  `membership_fingerprint` char(64) DEFAULT NULL,
  `manifest_json` longtext DEFAULT NULL,
  `enrolled_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_dashboard_workspaces_token_hash_unique` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_dashboard_ws_command_auth` (
  `workspace_id` char(36) NOT NULL,
  `command_id` char(36) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `root_fingerprint` char(64) NOT NULL,
  `manifest_revision` bigint(20) unsigned NOT NULL,
  `grant_hash` char(64) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `proof_json` text NOT NULL,
  `proof_sha256` char(64) NOT NULL,
  `proof_mac` char(64) NOT NULL,
  `accepted_database` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`workspace_id`,`command_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_pos_devices` (
  `id` char(36) NOT NULL,
  `branch` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `pair_hash` char(64) DEFAULT NULL,
  `pair_expires_at` timestamp NULL DEFAULT NULL,
  `token_hash` char(64) DEFAULT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_pos_devices_pair_hash_unique` (`pair_hash`),
  UNIQUE KEY `desktop_pos_devices_token_hash_unique` (`token_hash`),
  KEY `desktop_pos_devices_branch_index` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_pos_operations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` char(36) NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `local_id` char(36) NOT NULL,
  `branch` varchar(40) NOT NULL,
  `kind` varchar(20) NOT NULL,
  `revision` int(10) unsigned NOT NULL,
  `result` longtext NOT NULL,
  `occurred_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_pos_operations_device_id_request_key_unique` (`device_id`,`request_key`),
  KEY `desktop_pos_operations_branch_index` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_pos_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` char(36) NOT NULL,
  `local_id` char(36) NOT NULL,
  `snapshot_id` char(36) NOT NULL,
  `branch` varchar(40) NOT NULL,
  `channel` varchar(10) NOT NULL,
  `status` varchar(20) NOT NULL,
  `revision` int(10) unsigned NOT NULL,
  `data` longtext NOT NULL,
  `paid_order_id` bigint(20) unsigned DEFAULT NULL,
  `occurred_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_pos_orders_device_id_local_id_unique` (`device_id`,`local_id`),
  KEY `desktop_pos_orders_branch_index` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_pos_snapshots` (
  `id` char(36) NOT NULL,
  `device_id` char(36) NOT NULL,
  `payload` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `desktop_pos_snapshots_device_id_index` (`device_id`),
  CONSTRAINT `desktop_pos_snapshots_device_id_foreign` FOREIGN KEY (`device_id`) REFERENCES `desktop_pos_devices` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_sync_devices` (
  `id` char(36) NOT NULL,
  `name` varchar(100) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `enrolled_by` bigint(20) unsigned NOT NULL,
  `branches` text NOT NULL,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_sync_devices_token_hash_unique` (`token_hash`),
  KEY `desktop_sync_devices_enrolled_by_index` (`enrolled_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_sync_operations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_id` char(36) NOT NULL,
  `op_id` char(36) NOT NULL,
  `kind` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `status` varchar(20) NOT NULL,
  `result` text NOT NULL,
  `occurred_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `desktop_sync_operation_unique` (`device_id`,`op_id`),
  KEY `desktop_sync_operation_branch` (`branch`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `desktop_sync_snapshots` (
  `id` char(36) NOT NULL,
  `device_id` char(36) NOT NULL,
  `branch` varchar(40) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `payload` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `desktop_sync_snapshot_lookup` (`device_id`,`branch`,`payload_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `expense_inventory_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `expense_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(30) NOT NULL,
  `category_key` varchar(40) NOT NULL,
  `ingredient_id` bigint(20) unsigned NOT NULL,
  `item_name` varchar(255) NOT NULL,
  `quantity_units` bigint(20) NOT NULL,
  `receipt_movement_id` bigint(20) unsigned NOT NULL,
  `reversal_movement_id` bigint(20) unsigned DEFAULT NULL,
  `reversed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `expense_inventory_receipts_expense_id_unique` (`expense_id`),
  KEY `expense_inventory_receipts_branch_ingredient_id_index` (`branch`,`ingredient_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `features` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `title_ar` varchar(255) NOT NULL,
  `title_en` varchar(255) NOT NULL,
  `text_ar` text DEFAULT NULL,
  `text_en` text DEFAULT NULL,
  `status` enum('show','hide') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `banners_added_by_foreign` (`added_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_order_payment_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `transaction_id` varchar(64) NOT NULL,
  `payment_id` bigint(20) unsigned NOT NULL,
  `amount_cents` bigint(20) unsigned NOT NULL,
  `status` varchar(32) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_order_payment_receipts_transaction_id_unique` (`transaction_id`),
  KEY `go_order_payment_receipts_payment_id_index` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_order_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `partner_id` bigint(20) unsigned DEFAULT NULL,
  `reference` char(36) NOT NULL,
  `method` varchar(24) NOT NULL,
  `status` varchar(32) NOT NULL,
  `amount_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `integration_id` bigint(20) unsigned DEFAULT NULL,
  `is_live` tinyint(1) NOT NULL DEFAULT 0,
  `gateway_order_id` varchar(64) DEFAULT NULL,
  `checkout_secret` text DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_order_payments_order_id_unique` (`order_id`),
  UNIQUE KEY `go_order_payments_reference_unique` (`reference`),
  UNIQUE KEY `go_order_payments_gateway_order_id_unique` (`gateway_order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_assignments` (
  `partner_id` bigint(20) unsigned NOT NULL,
  `job_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`partner_id`),
  UNIQUE KEY `go_service_assignments_job_id_unique` (`job_id`),
  CONSTRAINT `go_service_assignments_job_id_foreign` FOREIGN KEY (`job_id`) REFERENCES `go_service_jobs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) unsigned NOT NULL,
  `request_key` varchar(64) NOT NULL,
  `payload_hash` varchar(64) NOT NULL,
  `profession_key` varchar(80) NOT NULL,
  `description` text NOT NULL,
  `area` varchar(150) NOT NULL,
  `address` varchar(500) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lng` decimal(11,7) NOT NULL,
  `photos` text DEFAULT NULL,
  `scheduled_at` timestamp NULL DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'searching',
  `partner_id` bigint(20) unsigned DEFAULT NULL,
  `accepted_offer_id` bigint(20) unsigned DEFAULT NULL,
  `price_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `commission_bps` int(10) unsigned NOT NULL DEFAULT 0,
  `commission_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `payment_method` varchar(30) DEFAULT NULL,
  `payment_status` varchar(30) NOT NULL DEFAULT 'unpaid',
  `held_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `payment_due_at` timestamp NULL DEFAULT NULL,
  `search_until` timestamp NOT NULL,
  `next_dispatch_at` timestamp NOT NULL,
  `dispatch_round` int(10) unsigned NOT NULL DEFAULT 0,
  `accepted_at` timestamp NULL DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `close_reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_service_jobs_customer_id_request_key_unique` (`customer_id`,`request_key`),
  KEY `go_service_jobs_customer_id_index` (`customer_id`),
  KEY `go_service_jobs_profession_key_index` (`profession_key`),
  KEY `go_service_jobs_status_index` (`status`),
  KEY `go_service_jobs_partner_id_index` (`partner_id`),
  KEY `go_service_jobs_search_until_index` (`search_until`),
  KEY `go_service_jobs_next_dispatch_at_index` (`next_dispatch_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_ledger` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` bigint(20) unsigned NOT NULL,
  `event_key` varchar(100) NOT NULL,
  `kind` varchar(32) NOT NULL,
  `from_user` bigint(20) unsigned DEFAULT NULL,
  `to_user` bigint(20) unsigned DEFAULT NULL,
  `amount_cents` bigint(20) unsigned NOT NULL,
  `wallet_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_service_ledger_event_key_unique` (`event_key`),
  KEY `go_service_ledger_job_id_index` (`job_id`),
  CONSTRAINT `go_service_ledger_job_id_foreign` FOREIGN KEY (`job_id`) REFERENCES `go_service_jobs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_offers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` bigint(20) unsigned NOT NULL,
  `partner_id` bigint(20) unsigned NOT NULL,
  `price_cents` bigint(20) unsigned NOT NULL,
  `commission_bps` int(10) unsigned NOT NULL,
  `scope` text NOT NULL,
  `materials_included` tinyint(1) NOT NULL DEFAULT 0,
  `arrival_minutes` int(10) unsigned NOT NULL,
  `duration_minutes` int(10) unsigned NOT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'offered',
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_service_offers_job_id_partner_id_unique` (`job_id`,`partner_id`),
  CONSTRAINT `go_service_offers_job_id_foreign` FOREIGN KEY (`job_id`) REFERENCES `go_service_jobs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_outbox` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `event_key` varchar(140) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `job_id` bigint(20) unsigned NOT NULL,
  `message` varchar(500) NOT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `available_at` timestamp NOT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_service_outbox_event_key_unique` (`event_key`),
  KEY `go_service_outbox_user_id_index` (`user_id`),
  KEY `go_service_outbox_available_at_index` (`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_payment_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `transaction_id` varchar(80) NOT NULL,
  `job_id` bigint(20) unsigned NOT NULL,
  `amount_cents` bigint(20) unsigned NOT NULL,
  `status` varchar(24) NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_service_payment_receipts_transaction_id_unique` (`transaction_id`),
  KEY `go_service_payment_receipts_job_id_index` (`job_id`),
  CONSTRAINT `go_service_payment_receipts_job_id_foreign` FOREIGN KEY (`job_id`) REFERENCES `go_service_jobs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` bigint(20) unsigned NOT NULL,
  `reference` char(36) NOT NULL,
  `integration_id` bigint(20) unsigned NOT NULL,
  `amount_cents` bigint(20) unsigned NOT NULL,
  `gateway_order_id` varchar(80) DEFAULT NULL,
  `checkout_secret` text DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'creating',
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_service_payments_job_id_unique` (`job_id`),
  UNIQUE KEY `go_service_payments_reference_unique` (`reference`),
  UNIQUE KEY `go_service_payments_gateway_order_id_unique` (`gateway_order_id`),
  CONSTRAINT `go_service_payments_job_id_foreign` FOREIGN KEY (`job_id`) REFERENCES `go_service_jobs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_service_recipients` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` bigint(20) unsigned NOT NULL,
  `partner_id` bigint(20) unsigned NOT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'invited',
  `round` int(10) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_service_recipients_job_id_partner_id_unique` (`job_id`,`partner_id`),
  KEY `go_service_recipients_partner_id_status_index` (`partner_id`,`status`),
  CONSTRAINT `go_service_recipients_job_id_foreign` FOREIGN KEY (`job_id`) REFERENCES `go_service_jobs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_store_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) unsigned NOT NULL,
  `store_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` varchar(64) NOT NULL,
  `snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`snapshot`)),
  `fulfillment` varchar(20) NOT NULL,
  `status` varchar(24) NOT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `subtotal_cents` bigint(20) unsigned NOT NULL,
  `delivery_cents` bigint(20) unsigned NOT NULL,
  `total_cents` bigint(20) unsigned NOT NULL,
  `commission_bps` int(10) unsigned NOT NULL,
  `commission_cents` bigint(20) unsigned NOT NULL,
  `payment_method` varchar(24) NOT NULL,
  `payment_status` varchar(24) NOT NULL,
  `payment_reference` char(36) NOT NULL,
  `gateway_order_id` varchar(255) DEFAULT NULL,
  `integration_id` int(10) unsigned DEFAULT NULL,
  `is_live` tinyint(1) DEFAULT NULL,
  `checkout_secret` text DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_store_orders_customer_id_request_key_unique` (`customer_id`,`request_key`),
  UNIQUE KEY `go_store_orders_payment_reference_unique` (`payment_reference`),
  UNIQUE KEY `go_store_orders_gateway_order_id_unique` (`gateway_order_id`),
  KEY `go_store_orders_customer_id_id_index` (`customer_id`,`id`),
  KEY `go_store_orders_store_id_status_id_index` (`store_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_store_payment_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `transaction_id` varchar(30) NOT NULL,
  `amount_cents` bigint(20) unsigned NOT NULL,
  `status` varchar(24) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_store_payment_receipts_transaction_id_unique` (`transaction_id`),
  KEY `go_store_payment_receipts_order_id_index` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_store_products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `unit` varchar(40) NOT NULL,
  `price_cents` bigint(20) unsigned NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `available` tinyint(1) NOT NULL DEFAULT 1,
  `options` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`options`)),
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `go_store_products_user_id_request_key_unique` (`user_id`,`request_key`),
  KEY `go_store_products_user_id_index` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `go_stores` (
  `user_id` bigint(20) unsigned NOT NULL,
  `name` varchar(150) NOT NULL,
  `kind` varchar(20) NOT NULL,
  `address` varchar(500) NOT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `last_searches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `search` varchar(255) NOT NULL,
  `searchable_type` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `resturant_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `last_searches_user_id_foreign` (`user_id`),
  KEY `resturant_id` (`resturant_id`),
  CONSTRAINT `last_searches_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `last_searches_ibfk_2` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `legacy_customer_import_customers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `dataset_id` bigint(20) unsigned NOT NULL,
  `source_id` varchar(191) NOT NULL,
  `raw_json` longtext NOT NULL,
  `raw_sha256` char(64) NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `legacy_customer_raw_unique` (`dataset_id`,`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `legacy_customer_import_datasets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `schema_version` int(10) unsigned NOT NULL,
  `data_sha256` char(64) NOT NULL,
  `backup_sha256` char(64) NOT NULL,
  `source_database` varchar(255) NOT NULL,
  `backup_finished_at` varchar(100) NOT NULL,
  `source_json` longtext NOT NULL,
  `branch` varchar(30) NOT NULL,
  `raw_count` bigint(20) unsigned NOT NULL,
  `profile_count` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `legacy_customer_import_datasets_data_sha256_unique` (`data_sha256`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `legacy_customer_import_profiles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `dataset_id` bigint(20) unsigned NOT NULL,
  `source_id` varchar(191) NOT NULL,
  `profile_key` char(64) NOT NULL,
  `profile_sha256` char(64) NOT NULL,
  `profile_json` longtext NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `phone_key` varchar(20) DEFAULT NULL,
  `phone_raw` text NOT NULL,
  `name` text NOT NULL,
  `address` longtext NOT NULL,
  `area` text NOT NULL,
  `delivery_notes` longtext NOT NULL,
  `flags_json` longtext NOT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `lookup_eligible` tinyint(1) NOT NULL DEFAULT 0,
  `crm_customer_id` bigint(20) unsigned DEFAULT NULL,
  `branch` varchar(30) NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `legacy_customer_profile_unique` (`dataset_id`,`profile_key`),
  KEY `legacy_customer_profile_lookup` (`branch`,`phone_key`),
  KEY `legacy_customer_profile_source` (`dataset_id`,`source_id`),
  KEY `legacy_customer_profile_phone_key` (`phone_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `media` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `model_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  `uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `collection_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `disk` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `conversions_disk` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `size` bigint(20) unsigned NOT NULL,
  `manipulations` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `custom_properties` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `generated_conversions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `responsive_images` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `order_column` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `media_uuid_unique` (`uuid`),
  KEY `media_model_type_model_id_index` (`model_type`,`model_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `menu_price_release_20260923` (
  `menu_id` bigint(20) unsigned NOT NULL,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `before_values` text NOT NULL,
  `after_values` text NOT NULL,
  `applied_at` timestamp NOT NULL,
  `rolled_back_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`menu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `message_conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sender` bigint(20) unsigned NOT NULL,
  `reciever` bigint(20) unsigned NOT NULL,
  `conv_id` bigint(20) unsigned NOT NULL,
  `message` text NOT NULL,
  `read` tinyint(4) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `message_conversations_sender_foreign` (`sender`),
  KEY `message_conversations_reciever_foreign` (`reciever`),
  KEY `message_conversations_conv_id_foreign` (`conv_id`),
  CONSTRAINT `message_conversations_conv_id_foreign` FOREIGN KEY (`conv_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `message_conversations_reciever_foreign` FOREIGN KEY (`reciever`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `message_conversations_sender_foreign` FOREIGN KEY (`sender`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_ai_controls` (
  `id` tinyint(3) unsigned NOT NULL,
  `policy` text NOT NULL,
  `activations` text NOT NULL,
  `handoff` text DEFAULT NULL,
  `revision` bigint(20) unsigned NOT NULL DEFAULT 0,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_comment_ai_poll_states` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_key` char(64) NOT NULL,
  `state` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_comment_ai_poll_account` (`account_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_comment_ai_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `mode` varchar(12) NOT NULL DEFAULT 'always',
  `days` text NOT NULL,
  `start` varchar(5) NOT NULL DEFAULT '10:00',
  `end` varchar(5) NOT NULL DEFAULT '23:00',
  `revision` int(10) unsigned NOT NULL DEFAULT 0,
  `enabled_at` timestamp NULL DEFAULT NULL,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `worker_seen_at` timestamp NULL DEFAULT NULL,
  `last_reason` varchar(40) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_comment_ai_targets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `account_key` char(64) NOT NULL,
  `target_hash` char(64) NOT NULL,
  `post_key` char(64) NOT NULL,
  `comment_created_at` timestamp NULL DEFAULT NULL,
  `state` varchar(20) NOT NULL,
  `source` varchar(10) NOT NULL,
  `request_id` varchar(36) DEFAULT NULL,
  `revision` int(10) unsigned DEFAULT NULL,
  `reason` varchar(40) DEFAULT NULL,
  `response_id` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_comment_ai_target_unique` (`target_hash`),
  KEY `meta_comment_ai_account_state` (`account_key`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_comment_reply_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) unsigned NOT NULL,
  `account_key` char(64) NOT NULL,
  `target_hash` char(64) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `pending_key` char(64) DEFAULT NULL,
  `state` varchar(16) NOT NULL,
  `reason` varchar(40) DEFAULT NULL,
  `response_details` longtext DEFAULT NULL,
  `send_started_at` timestamp NOT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_comment_request_unique` (`request_hash`),
  UNIQUE KEY `meta_comment_pending_unique` (`pending_key`),
  KEY `meta_comment_target_lookup` (`actor_id`,`account_key`,`target_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_inbox_conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `waba_id` varchar(32) NOT NULL,
  `phone_number_id` varchar(32) NOT NULL,
  `peer_hash` char(64) NOT NULL,
  `customer` longtext NOT NULL,
  `first_message_at` timestamp NULL DEFAULT NULL,
  `last_message_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_inbox_peer_unique` (`waba_id`,`phone_number_id`,`peer_hash`),
  KEY `meta_inbox_recent` (`last_message_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_inbox_ingestion_failures` (
  `event_id` bigint(20) unsigned NOT NULL,
  `reason` varchar(32) NOT NULL,
  `attempts` int(10) unsigned NOT NULL,
  `last_attempted_at` timestamp NOT NULL,
  PRIMARY KEY (`event_id`),
  CONSTRAINT `meta_inbox_failure_event_fk` FOREIGN KEY (`event_id`) REFERENCES `meta_webhook_events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_inbox_messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `message_key` char(64) NOT NULL,
  `type` varchar(40) NOT NULL,
  `direction` varchar(16) NOT NULL,
  `source` varchar(32) NOT NULL,
  `content` longtext NOT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_inbox_message_unique` (`message_key`),
  KEY `meta_inbox_thread_messages` (`conversation_id`,`id`),
  KEY `meta_inbox_thread_recent` (`conversation_id`,`sent_at`,`id`),
  KEY `go_meta_messages_thread_time` (`conversation_id`,`created_at`),
  CONSTRAINT `meta_inbox_message_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_inbox_reactions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `message_key` char(64) NOT NULL,
  `direction` varchar(8) NOT NULL,
  `emoji` varchar(32) DEFAULT NULL,
  `reacted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_inbox_reaction_unique` (`conversation_id`,`message_key`,`direction`),
  CONSTRAINT `meta_inbox_reaction_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_inbox_reads` (
  `actor_id` bigint(20) unsigned NOT NULL,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `seen_message_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`actor_id`,`conversation_id`),
  KEY `meta_inbox_read_thread_fk` (`conversation_id`),
  CONSTRAINT `meta_inbox_read_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_inbox_reply_links` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `message_key` char(64) NOT NULL,
  `quoted_key` char(64) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_inbox_reply_link_unique` (`conversation_id`,`message_key`),
  CONSTRAINT `meta_inbox_reply_link_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_message_hides` (
  `actor_id` bigint(20) unsigned NOT NULL,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `message_id` bigint(20) unsigned NOT NULL,
  `message_key` char(64) NOT NULL,
  `hidden_at` timestamp NOT NULL,
  PRIMARY KEY (`actor_id`,`message_id`),
  KEY `meta_message_hide_message_fk` (`message_id`),
  KEY `meta_message_hide_thread_fk` (`conversation_id`),
  CONSTRAINT `meta_message_hide_message_fk` FOREIGN KEY (`message_id`) REFERENCES `meta_inbox_messages` (`id`),
  CONSTRAINT `meta_message_hide_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_order_drafts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `evidence_floor` bigint(20) unsigned NOT NULL DEFAULT 0,
  `evidence_ceiling` bigint(20) unsigned NOT NULL,
  `evidence_hash` char(64) NOT NULL,
  `confirmation_key` char(64) DEFAULT NULL,
  `status` varchar(24) NOT NULL,
  `reason` varchar(40) DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `extraction` longtext DEFAULT NULL,
  `sealed_payload` longtext DEFAULT NULL,
  `customer_command_key` char(36) NOT NULL,
  `ticket_command_key` char(36) NOT NULL,
  `ticket_id` bigint(20) unsigned DEFAULT NULL,
  `dispatch_actor_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_branch` varchar(32) DEFAULT NULL,
  `dispatched_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_order_draft_ceiling_unique` (`conversation_id`,`evidence_ceiling`),
  UNIQUE KEY `meta_order_confirmation_unique` (`confirmation_key`),
  KEY `meta_order_draft_pending` (`status`,`id`),
  CONSTRAINT `meta_order_draft_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_order_scans` (
  `conversation_id` bigint(20) unsigned NOT NULL,
  `analyzed_ceiling` bigint(20) unsigned NOT NULL DEFAULT 0,
  `claimed_ceiling` bigint(20) unsigned NOT NULL DEFAULT 0,
  `auto_floor` bigint(20) unsigned DEFAULT NULL,
  `claim_nonce` char(64) DEFAULT NULL,
  `lease_until` timestamp NULL DEFAULT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `next_attempt_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`conversation_id`),
  CONSTRAINT `meta_order_scan_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_reply_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `waba_id` varchar(32) NOT NULL,
  `phone_number_id` varchar(32) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `inbound_message_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(16) NOT NULL,
  `state` varchar(16) NOT NULL,
  `audit` longtext NOT NULL,
  `response_details` longtext DEFAULT NULL,
  `remote_message_key` char(64) DEFAULT NULL,
  `reason` varchar(40) DEFAULT NULL,
  `claimed_at` timestamp NOT NULL,
  `send_started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_reply_request_unique` (`request_hash`),
  KEY `meta_reply_unresolved` (`conversation_id`,`state`),
  KEY `meta_reply_recent` (`conversation_id`,`id`),
  CONSTRAINT `meta_reply_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `meta_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_webhook_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payload_hash` varchar(64) NOT NULL,
  `payload` longtext NOT NULL,
  `received_at` timestamp NOT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_webhook_events_payload_hash_unique` (`payload_hash`),
  KEY `meta_webhook_events_processed_at_index` (`processed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `meta_website_purchases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `event_id` varchar(96) NOT NULL,
  `dataset_id` varchar(32) NOT NULL,
  `event_time` bigint(20) unsigned NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `next_attempt_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `failed_at` datetime DEFAULT NULL,
  `last_error_code` varchar(40) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `meta_website_purchases_ticket_id_unique` (`ticket_id`),
  UNIQUE KEY `meta_website_purchases_event_id_unique` (`event_id`),
  KEY `meta_web_purchase_pending` (`sent_at`,`failed_at`,`next_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `model_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `id` char(36) NOT NULL,
  `type` varchar(255) NOT NULL,
  `notifiable_type` varchar(255) NOT NULL,
  `notifiable_id` bigint(20) unsigned NOT NULL,
  `data` text NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`),
  KEY `notifications_notifiable_created_idx` (`notifiable_type`,`notifiable_id`,`created_at`),
  KEY `go_notifications_unread` (`notifiable_type`,`notifiable_id`,`read_at`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_activity_subscriptions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `activity_id` varchar(255) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `activity_token` text NOT NULL,
  `fcm_token` text NOT NULL,
  `last_status` varchar(60) DEFAULT NULL,
  `last_sent_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `ended_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_activity_subscriptions_token_hash_unique` (`token_hash`),
  KEY `order_activity_subscriptions_order_id_user_id_index` (`order_id`,`user_id`),
  KEY `order_activity_subscriptions_ended_at_expires_at_index` (`ended_at`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_board_clocks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `source` varchar(16) NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `accepted_at` datetime NOT NULL,
  `courier_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_board_clocks_source_order_id_unique` (`source`,`order_id`),
  KEY `order_board_clocks_closed_at_accepted_at_index` (`closed_at`,`accepted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_live_activities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `activity_id_hash` char(64) NOT NULL,
  `activity_token` text NOT NULL,
  `fcm_token` text NOT NULL,
  `token_hash` char(64) NOT NULL,
  `fcm_token_hash` char(64) NOT NULL,
  `state_hash` char(64) DEFAULT NULL,
  `last_timestamp` bigint(20) unsigned NOT NULL DEFAULT 0,
  `attempts` smallint(5) unsigned NOT NULL DEFAULT 0,
  `next_attempt_at` timestamp NULL DEFAULT NULL,
  `ended_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_live_activity_identity` (`order_id`,`user_id`,`activity_id_hash`),
  KEY `order_live_activities_next_attempt_at_index` (`next_attempt_at`),
  KEY `order_live_activities_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `order_no` varchar(255) DEFAULT NULL,
  `type` enum('current','schedule','wallet','shipping') NOT NULL,
  `status` enum('pending','another_delegate','accepted','shipped','completed','declined','cancelled','new_order') DEFAULT NULL COMMENT 'new_order->الطلب اتاخر عند المندوب واتحمل تكلفته والمطعم هيكريت اوردر جديد',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `user_address_id` bigint(20) unsigned DEFAULT NULL,
  `schedule_date` timestamp NULL DEFAULT NULL,
  `payment_type` enum('online','wallet','cash','v_cash') DEFAULT NULL,
  `delivery_price` double(8,2) DEFAULT 0.00,
  `tax` double(8,2) DEFAULT NULL COMMENT '14% public user tax from 10% vendor tax',
  `vendor_tax` double(8,2) DEFAULT 0.00 COMMENT '10%',
  `order_type` enum('schedule','another_zone','shipping','default') DEFAULT 'default',
  `delegate_id` bigint(20) unsigned DEFAULT NULL,
  `resturant_id` bigint(20) unsigned DEFAULT NULL,
  `wallet_id` bigint(20) unsigned DEFAULT NULL,
  `transfer_price_by` enum('vendor','delegate','admin') DEFAULT NULL,
  `user_tax` double(8,2) DEFAULT 0.00 COMMENT '14% from order_total',
  `delegate_from_out` enum('in_resturant','out_resturant') DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `shipping_cancelled_block` date DEFAULT NULL,
  `coupon_wheel_id` bigint(20) unsigned DEFAULT NULL,
  `declined_by` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `accepted_notify` enum('yes','no') DEFAULT 'no',
  `shift_sequence` int(10) unsigned DEFAULT NULL,
  `shift_order_number` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `orders_user_id_foreign` (`user_id`),
  KEY `user_address_id` (`user_address_id`),
  KEY `delegate_id` (`delegate_id`),
  KEY `resturant_id` (`resturant_id`),
  KEY `wallet_id` (`wallet_id`),
  KEY `coupon_wheel_id` (`coupon_wheel_id`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_address_id`) REFERENCES `user_address` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`delegate_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `orders_ibfk_3` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `orders_ibfk_4` FOREIGN KEY (`coupon_wheel_id`) REFERENCES `coupon_wheels` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `orders_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `owner_profit_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `payload` text NOT NULL,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `owner_profit_settings_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `partner_service_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `partner_id` bigint(20) unsigned NOT NULL,
  `profession_key` varchar(80) NOT NULL,
  `description` text NOT NULL,
  `customer_phone` varchar(30) DEFAULT NULL,
  `customer_lat` decimal(10,7) NOT NULL,
  `customer_lng` decimal(10,7) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `scheduled_at` timestamp NULL DEFAULT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'pending',
  `accepted_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `partner_service_requests_user_id_foreign` (`user_id`),
  KEY `partner_service_requests_partner_id_foreign` (`partner_id`),
  KEY `partner_service_requests_profession_key_index` (`profession_key`),
  KEY `partner_service_requests_status_index` (`status`),
  CONSTRAINT `partner_service_requests_partner_id_foreign` FOREIGN KEY (`partner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `partner_service_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_resets` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  KEY `password_resets_email_index` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `status` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `transaction_id` varchar(255) DEFAULT NULL,
  `intention_order_id` int(11) DEFAULT NULL,
  `total_price` decimal(15,2) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `payments_user_id_foreign` (`user_id`),
  KEY `payments_order_id_foreign` (`order_id`),
  CONSTRAINT `payments_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `payments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pending_vendors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned DEFAULT NULL,
  `full_name` varchar(255) NOT NULL,
  `owner_name` varchar(255) DEFAULT NULL,
  `branches_no` varchar(255) DEFAULT NULL,
  `national_id` varchar(255) DEFAULT NULL,
  `commercial_registration_no` varchar(255) DEFAULT NULL,
  `driving_license_no` varchar(255) DEFAULT NULL,
  `tax_no` varchar(255) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `mobile` varchar(255) NOT NULL,
  `another_mobile` varchar(255) DEFAULT NULL,
  `vodafone_cash_mobile` varchar(255) DEFAULT NULL,
  `type` enum('vendor','delegate') NOT NULL,
  `status` enum('pending','accepted','declined') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `decline_reason` text DEFAULT NULL,
  `application_kind` varchar(30) DEFAULT NULL,
  `age` tinyint(3) unsigned DEFAULT NULL,
  `profession_key` varchar(80) DEFAULT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `work_radius_km` tinyint(3) unsigned DEFAULT NULL,
  `payment_method` varchar(30) DEFAULT NULL,
  `payment_identifier` varchar(120) DEFAULT NULL,
  `terms_accepted_at` timestamp NULL DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `partner_activated_at` timestamp NULL DEFAULT NULL,
  `source_app` varchar(32) NOT NULL DEFAULT 'fasakhansta',
  `partner_type` varchar(50) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pending_vendors_added_by_foreign` (`added_by`),
  KEY `pending_vendors_application_kind_index` (`application_kind`),
  KEY `pending_vendors_profession_key_index` (`profession_key`),
  KEY `pending_vendors_source_app_index` (`source_app`),
  KEY `pending_vendors_partner_type_index` (`partner_type`),
  CONSTRAINT `pending_vendors_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `phone_delivery_batch_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint(20) unsigned NOT NULL,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  `total_cents` bigint(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone_delivery_batch_items_ticket_id_unique` (`ticket_id`),
  KEY `phone_delivery_batch_items_batch_id_index` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `phone_delivery_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(30) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `total_cents` bigint(20) NOT NULL,
  `snapshot` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone_batch_request_unique` (`branch`,`actor_id`,`request_key`),
  KEY `phone_delivery_batches_branch_created_at_index` (`branch`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `phone_delivery_dispatches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(30) NOT NULL,
  `company_id` bigint(20) unsigned NOT NULL,
  `company_snapshot` text NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone_delivery_dispatches_ticket_id_unique` (`ticket_id`),
  KEY `phone_delivery_dispatches_branch_company_id_index` (`branch`,`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pos_branch_print_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(32) NOT NULL,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `kitchen_id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `claim_token` char(36) DEFAULT NULL,
  `claimed_by` bigint(20) unsigned DEFAULT NULL,
  `claimed_at` timestamp NULL DEFAULT NULL,
  `invoked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_branch_print_jobs_kitchen_id_unique` (`kitchen_id`),
  KEY `pos_branch_print_jobs_branch_status_id_index` (`branch`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pos_service_commands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `kind` varchar(30) NOT NULL,
  `ticket_id` bigint(20) unsigned DEFAULT NULL,
  `table_id` bigint(20) unsigned DEFAULT NULL,
  `revision` int(10) unsigned DEFAULT NULL,
  `metadata` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_service_commands_branch_actor_id_request_key_unique` (`branch`,`actor_id`,`request_key`),
  KEY `pos_service_commands_ticket_id_foreign` (`ticket_id`),
  KEY `pos_service_commands_table_id_foreign` (`table_id`),
  CONSTRAINT `pos_service_commands_table_id_foreign` FOREIGN KEY (`table_id`) REFERENCES `pos_service_tables` (`id`),
  CONSTRAINT `pos_service_commands_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `pos_service_tickets` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pos_service_kitchen_tickets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `revision` int(10) unsigned NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `snapshot` mediumtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_service_kitchen_tickets_ticket_id_revision_unique` (`ticket_id`,`revision`),
  KEY `pos_service_kitchen_tickets_branch_index` (`branch`),
  CONSTRAINT `pos_service_kitchen_tickets_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `pos_service_tickets` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pos_service_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `service_bps` int(10) unsigned NOT NULL DEFAULT 0,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_service_settings_branch_unique` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pos_service_tables` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `name` varchar(100) NOT NULL,
  `capacity` int(10) unsigned NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `active_ticket_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_service_tables_branch_name_unique` (`branch`,`name`),
  UNIQUE KEY `pos_service_tables_active_ticket_id_unique` (`active_ticket_id`),
  KEY `pos_service_tables_branch_index` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `pos_service_tickets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `channel` varchar(10) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `table_id` bigint(20) unsigned DEFAULT NULL,
  `table_snapshot` text DEFAULT NULL,
  `status` varchar(30) NOT NULL,
  `payment_status` varchar(10) NOT NULL DEFAULT 'unpaid',
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `waiter_name` varchar(100) DEFAULT NULL,
  `guest_count` int(10) unsigned DEFAULT NULL,
  `customer_name` varchar(100) DEFAULT NULL,
  `customer_phone` varchar(30) DEFAULT NULL,
  `phone_key` varchar(30) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `area` varchar(150) DEFAULT NULL,
  `delivery_notes` varchar(500) DEFAULT NULL,
  `delivery_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `notes` varchar(500) DEFAULT NULL,
  `cancel_reason` varchar(500) DEFAULT NULL,
  `cart_snapshot` mediumtext NOT NULL,
  `quote_snapshot` mediumtext NOT NULL,
  `paid_order_id` bigint(20) unsigned DEFAULT NULL,
  `last_kitchen_id` bigint(20) unsigned DEFAULT NULL,
  `business_date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `bill_issued_at` timestamp NULL DEFAULT NULL,
  `bill_issued_by` bigint(20) unsigned DEFAULT NULL,
  `bill_issued_revision` int(10) unsigned DEFAULT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `delivery_company_id` bigint(20) unsigned DEFAULT NULL,
  `delivery_company_snapshot` text DEFAULT NULL,
  `delivery_snapshot` text DEFAULT NULL,
  `shift_sequence` int(10) unsigned DEFAULT NULL,
  `shift_order_number` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pos_service_tickets_paid_order_id_unique` (`paid_order_id`),
  KEY `pos_service_tickets_branch_channel_status_index` (`branch`,`channel`,`status`),
  KEY `pos_service_tickets_branch_phone_key_index` (`branch`,`phone_key`),
  KEY `pos_service_tickets_table_id_foreign` (`table_id`),
  KEY `pos_service_tickets_branch_index` (`branch`),
  KEY `pos_service_tickets_phone_key_index` (`phone_key`),
  KEY `pos_delivery_company_index` (`branch`,`delivery_company_id`),
  CONSTRAINT `pos_service_tickets_paid_order_id_foreign` FOREIGN KEY (`paid_order_id`) REFERENCES `takeaway_orders` (`id`),
  CONSTRAINT `pos_service_tickets_table_id_foreign` FOREIGN KEY (`table_id`) REFERENCES `pos_service_tables` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `product_features` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_features_added_by_foreign` (`added_by`),
  KEY `product_features_product_id_foreign` (`product_id`),
  CONSTRAINT `product_features_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `product_features_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `subcategory_id` bigint(20) unsigned DEFAULT NULL,
  `name_ar` varchar(255) NOT NULL,
  `status` enum('show','hide') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `has_clean` tinyint(4) DEFAULT 0,
  `name_en` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `products_added_by_foreign` (`added_by`),
  KEY `products_category_id_foreign` (`category_id`),
  KEY `products_subcategory_id_foreign` (`subcategory_id`),
  CONSTRAINT `products_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `products_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `products_subcategory_id_foreign` FOREIGN KEY (`subcategory_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `question_answers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `question_ar` varchar(255) NOT NULL,
  `question_en` varchar(255) NOT NULL,
  `answer_ar` text NOT NULL,
  `answer_en` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `question_answers_added_by_foreign` (`added_by`),
  CONSTRAINT `question_answers_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `resturant_areas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `expected_delivery` varchar(200) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `area_id` bigint(20) unsigned DEFAULT NULL,
  `type` enum('kilo','day') DEFAULT NULL,
  `lng` varchar(255) DEFAULT NULL,
  `lat` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `added_by` (`added_by`),
  KEY `resturant_id` (`resturant_id`),
  KEY `area_id` (`area_id`),
  CONSTRAINT `resturant_areas_ibfk_1` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `resturant_areas_ibfk_3` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `resturant_products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned DEFAULT NULL,
  `price` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `product_name` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_price` decimal(8,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('show','hide') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'show',
  `highest_rated` enum('yes','no') DEFAULT 'no',
  PRIMARY KEY (`id`),
  KEY `added_by` (`added_by`),
  KEY `resturant_id` (`resturant_id`),
  KEY `product_id` (`product_id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `resturant_products_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `resturant_products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `resturant_products_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `resturant_products_resturant_id_foreign` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `resturants` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `status` enum('opened','disabled','busy','closed','hide') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `address` text DEFAULT NULL,
  `avg_rate` double(8,2) NOT NULL DEFAULT 0.00,
  `lat` varchar(200) DEFAULT NULL,
  `lng` varchar(200) DEFAULT NULL,
  `delivery_time` varchar(200) DEFAULT NULL,
  `country_name` varchar(255) DEFAULT NULL,
  `city_name` varchar(255) DEFAULT NULL,
  `is_featured` enum('yes','no') DEFAULT NULL,
  `resturant_phone` varchar(50) DEFAULT NULL,
  `area_id` bigint(20) unsigned DEFAULT NULL,
  `under_contract` enum('yes','no') NOT NULL DEFAULT 'no',
  `open_at` time DEFAULT NULL,
  `close_at` time DEFAULT NULL,
  `min_order_price` decimal(8,2) DEFAULT NULL,
  `service_fees` decimal(8,2) DEFAULT NULL,
  `km_price` decimal(8,2) DEFAULT NULL,
  `sortby_is_featured` bigint(20) DEFAULT NULL,
  `control` enum('show','hide') NOT NULL DEFAULT 'hide',
  `default_0_1` int(11) DEFAULT NULL,
  `default_1_2` int(11) DEFAULT NULL,
  `default_2_3` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `resturants_added_by_foreign` (`added_by`),
  KEY `resturants_user_id_foreign` (`user_id`),
  KEY `parent_id` (`parent_id`),
  KEY `area_id` (`area_id`),
  CONSTRAINT `resturants_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `resturants_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `resturants` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `resturants_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reviews` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `rate` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `order_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `reviews_resturant_id_foreign` (`resturant_id`),
  KEY `reviews_user_id_foreign` (`user_id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `reviews_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `reviews_resturant_id_foreign` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `reviews_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `group` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `locked` tinyint(1) NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `settings_group_index` (`group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `shippings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `from_lat` varchar(200) NOT NULL,
  `from_lng` varchar(200) NOT NULL,
  `from_address` varchar(255) NOT NULL,
  `to_lat` varchar(200) NOT NULL,
  `to_lng` varchar(200) NOT NULL,
  `to_address` varchar(255) NOT NULL,
  `actual_price` decimal(10,0) NOT NULL,
  `expected_price` decimal(10,0) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `shippings_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `shippings_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `slidears` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned NOT NULL,
  `restraunt_id` bigint(20) unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `slidears_added_by_foreign` (`added_by`),
  KEY `slidears_restraunt_id_foreign` (`restraunt_id`),
  CONSTRAINT `slidears_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `slidears_restraunt_id_foreign` FOREIGN KEY (`restraunt_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `social_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `provider_user_id` varchar(255) NOT NULL,
  `provider` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `social_accounts_user_id_foreign` (`user_id`),
  CONSTRAINT `social_accounts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_ingredient_prices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ingredient_id` bigint(20) unsigned NOT NULL,
  `cost_cents` bigint(20) unsigned DEFAULT NULL,
  `price_cents` bigint(20) unsigned DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stock_ingredient_prices_ingredient_id_unique` (`ingredient_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stock_ingredients` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `unit` varchar(10) NOT NULL,
  `position` smallint(5) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `store_delivery_release_20260923` (
  `resturant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `before_values` text NOT NULL,
  `after_values` text NOT NULL,
  `applied_at` timestamp NOT NULL,
  `rolled_back_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`resturant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `takeaway_order_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `option_id` varchar(80) DEFAULT NULL,
  `option_label` varchar(255) DEFAULT NULL,
  `unit` varchar(40) DEFAULT NULL,
  `quantity_mode` varchar(10) NOT NULL,
  `quantity_millis` int(10) unsigned NOT NULL,
  `unit_price_cents` bigint(20) unsigned NOT NULL,
  `total_cents` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `takeaway_order_items_order_id_index` (`order_id`),
  CONSTRAINT `takeaway_order_items_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `takeaway_orders` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `takeaway_order_voids` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `cashier_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `number` varchar(60) NOT NULL,
  `business_date` date NOT NULL,
  `total_cents` bigint(20) unsigned NOT NULL,
  `cash_cents` bigint(20) NOT NULL,
  `voided_by` bigint(20) unsigned NOT NULL,
  `reason` varchar(300) NOT NULL,
  `snapshot` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `takeaway_void_request_unique` (`branch`,`cashier_id`,`request_key`),
  UNIQUE KEY `takeaway_order_voids_order_id_unique` (`order_id`),
  KEY `takeaway_order_voids_branch_business_date_index` (`branch`,`business_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `takeaway_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `till_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `quote_hash` char(64) NOT NULL,
  `business_date` date NOT NULL,
  `payment_method` varchar(20) NOT NULL,
  `payment_reference` varchar(150) DEFAULT NULL,
  `payment_confirmed` tinyint(1) NOT NULL DEFAULT 1,
  `subtotal_cents` bigint(20) unsigned NOT NULL,
  `discount_cents` bigint(20) unsigned NOT NULL,
  `tax_cents` bigint(20) unsigned NOT NULL,
  `total_cents` bigint(20) unsigned NOT NULL,
  `cash_received_cents` bigint(20) unsigned NOT NULL,
  `change_cents` bigint(20) unsigned NOT NULL,
  `tax_bps` int(10) unsigned NOT NULL,
  `discount_reason` varchar(500) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `branch_snapshot` text NOT NULL,
  `cashier_snapshot` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `channel` varchar(10) NOT NULL DEFAULT 'takeaway',
  `ticket_id` bigint(20) unsigned DEFAULT NULL,
  `service_bps` int(10) unsigned NOT NULL DEFAULT 0,
  `service_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `delivery_cents` bigint(20) unsigned NOT NULL DEFAULT 0,
  `context_snapshot` text DEFAULT NULL,
  `tenders_snapshot` text DEFAULT NULL,
  `shift_sequence` int(10) unsigned DEFAULT NULL,
  `shift_order_number` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `takeaway_order_request_unique` (`branch`,`actor_id`,`request_key`),
  UNIQUE KEY `takeaway_orders_ticket_id_unique` (`ticket_id`),
  KEY `takeaway_orders_branch_business_date_index` (`branch`,`business_date`),
  KEY `takeaway_orders_till_id_index` (`till_id`),
  KEY `takeaway_orders_branch_index` (`branch`),
  KEY `takeaway_orders_actor_id_index` (`actor_id`),
  KEY `takeaway_orders_business_date_index` (`business_date`),
  CONSTRAINT `takeaway_orders_till_id_foreign` FOREIGN KEY (`till_id`) REFERENCES `takeaway_tills` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `takeaway_till_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `till_id` bigint(20) unsigned NOT NULL,
  `branch` varchar(40) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `request_key` char(36) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `kind` varchar(20) NOT NULL,
  `amount_cents` bigint(20) NOT NULL,
  `balance_cents` bigint(20) NOT NULL,
  `business_date` date NOT NULL,
  `note` varchar(500) NOT NULL,
  `metadata` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `takeaway_entry_request_unique` (`till_id`,`actor_id`,`request_key`),
  UNIQUE KEY `takeaway_till_entries_order_id_unique` (`order_id`),
  KEY `takeaway_till_entries_branch_business_date_index` (`branch`,`business_date`),
  KEY `takeaway_till_entries_till_id_index` (`till_id`),
  KEY `takeaway_till_entries_branch_index` (`branch`),
  CONSTRAINT `takeaway_till_entries_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `takeaway_orders` (`id`),
  CONSTRAINT `takeaway_till_entries_till_id_foreign` FOREIGN KEY (`till_id`) REFERENCES `takeaway_tills` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `takeaway_tills` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `branch` varchar(40) NOT NULL,
  `balance_cents` bigint(20) NOT NULL DEFAULT 0,
  `tax_bps` int(10) unsigned NOT NULL DEFAULT 0,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `takeaway_tills_branch_unique` (`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_address` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `area_name` varchar(255) DEFAULT NULL,
  `apartment_no` varchar(255) DEFAULT NULL,
  `floor_no` varchar(255) DEFAULT NULL,
  `street_name` varchar(255) DEFAULT NULL,
  `badge` varchar(255) DEFAULT NULL,
  `mobile` varchar(255) DEFAULT NULL,
  `address_name` varchar(255) DEFAULT NULL,
  `type` enum('office','home','apartment') DEFAULT NULL,
  `lat` varchar(255) DEFAULT NULL,
  `lng` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `country_name` varchar(255) DEFAULT NULL,
  `city_name` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `area_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_address_user_id_foreign` (`user_id`),
  KEY `area_id` (`area_id`),
  KEY `go_user_address_updated` (`updated_at`,`id`),
  CONSTRAINT `user_address_ibfk_1` FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `user_address_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_tokens_user_id_foreign` (`user_id`),
  CONSTRAINT `user_tokens_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `added_by` bigint(20) unsigned DEFAULT NULL,
  `country_code` int(11) NOT NULL DEFAULT 20,
  `mobile` varchar(255) DEFAULT NULL,
  `mobile_code` varchar(255) DEFAULT NULL,
  `account_type` enum('admin','vendor','user','delegate','resturant_owner') NOT NULL,
  `app_scope` varchar(32) NOT NULL DEFAULT 'fasakhansta',
  `status` enum('pending','accepted','declined','disabled') NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `roles_name` varchar(255) DEFAULT NULL,
  `balance` decimal(8,2) NOT NULL DEFAULT 0.00,
  `mobile_verified_at` timestamp NULL DEFAULT NULL,
  `area_id` bigint(20) unsigned DEFAULT NULL,
  `fcm_id` varchar(255) DEFAULT NULL,
  `pending_vendor_id` bigint(20) unsigned DEFAULT NULL,
  `gender` enum('male','female') DEFAULT 'male',
  `lat` varchar(200) DEFAULT NULL COMMENT 'for delegate',
  `lng` varchar(200) DEFAULT NULL COMMENT 'for delegate',
  `connected` enum('active','inactive') NOT NULL DEFAULT 'inactive',
  `expiration_date` timestamp NULL DEFAULT NULL,
  `device_token` text DEFAULT NULL,
  `delegate_fees` decimal(8,2) DEFAULT NULL,
  `min_wallet` int(11) DEFAULT NULL,
  `decline_reason` text DEFAULT NULL,
  `owner_resturant_id` bigint(20) unsigned DEFAULT NULL,
  `otp_first_order` tinyint(1) DEFAULT 0 COMMENT '0 => mean no otp done\r\n1 => mean make one order and otp is done',
  `otp_first_no` int(11) DEFAULT NULL,
  `email_code` int(11) DEFAULT NULL,
  `forget_password` tinyint(4) DEFAULT NULL,
  `partner_auth_email` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_mobile_type_scope_unique` (`mobile`,`account_type`,`app_scope`),
  KEY `users_added_by_foreign` (`added_by`),
  KEY `users_area_id_foreign` (`area_id`),
  KEY `pending_vendor_id` (`pending_vendor_id`),
  KEY `owner_resturant_id` (`owner_resturant_id`),
  KEY `users_app_scope_index` (`app_scope`),
  KEY `go_users_updated` (`updated_at`,`id`),
  CONSTRAINT `users_added_by_foreign` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`pending_vendor_id`) REFERENCES `pending_vendors` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `users_ibfk_2` FOREIGN KEY (`owner_resturant_id`) REFERENCES `resturants` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `wallets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `to_user` bigint(20) unsigned DEFAULT NULL COMMENT 'if null sent to app go to setting app_balance',
  `from_user` bigint(20) unsigned DEFAULT NULL COMMENT ' null mean transfer from admin',
  `amount` double NOT NULL,
  `type` enum('shipping','transfer','charging','withdraw') NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `payment` enum('visa','v_cash','wallet') NOT NULL DEFAULT 'visa',
  `status` enum('pending','completed') NOT NULL DEFAULT 'pending',
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `transfer_reference` char(36) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wallets_transfer_reference_unique` (`transfer_reference`),
  KEY `wallets_to_user_foreign` (`to_user`),
  KEY `wallets_from_user_foreign` (`from_user`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `wallets_from_user_foreign` FOREIGN KEY (`from_user`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE SET NULL,
  CONSTRAINT `wallets_to_user_foreign` FOREIGN KEY (`to_user`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `web_storefront_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `session_hash` varchar(64) NOT NULL,
  `request_key` char(36) NOT NULL,
  `payload_hash` varchar(64) NOT NULL,
  `branch_id` bigint(20) unsigned NOT NULL,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `web_storefront_request_unique` (`session_hash`,`request_key`),
  UNIQUE KEY `web_storefront_orders_payload_hash_unique` (`payload_hash`),
  UNIQUE KEY `web_storefront_orders_ticket_id_unique` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_inbox_conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `waba_id` varchar(32) NOT NULL,
  `phone_number_id` varchar(32) NOT NULL,
  `peer_hash` char(64) NOT NULL,
  `customer` longtext NOT NULL,
  `first_message_at` timestamp NULL DEFAULT NULL,
  `last_message_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wa_inbox_peer_unique` (`waba_id`,`phone_number_id`,`peer_hash`),
  KEY `wa_inbox_recent` (`last_message_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_inbox_hidden_messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) unsigned NOT NULL,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `message_id` bigint(20) unsigned DEFAULT NULL,
  `reply_id` bigint(20) unsigned DEFAULT NULL,
  `item_key` varchar(32) NOT NULL,
  `native_message_key` char(64) DEFAULT NULL,
  `message_cutoff` bigint(20) unsigned DEFAULT NULL,
  `projection_cutoff` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wa_hidden_actor_item` (`actor_id`,`conversation_id`,`item_key`),
  KEY `wa_hidden_actor_thread` (`actor_id`,`conversation_id`),
  KEY `wa_hidden_actor_native` (`actor_id`,`conversation_id`,`native_message_key`),
  KEY `wa_hidden_message_fk` (`message_id`),
  KEY `wa_hidden_thread_fk` (`conversation_id`),
  KEY `wa_hidden_reply_fk` (`reply_id`),
  CONSTRAINT `wa_hidden_message_fk` FOREIGN KEY (`message_id`) REFERENCES `whatsapp_inbox_messages` (`id`),
  CONSTRAINT `wa_hidden_reply_fk` FOREIGN KEY (`reply_id`) REFERENCES `whatsapp_reply_requests` (`id`),
  CONSTRAINT `wa_hidden_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_inbox_ingestion_failures` (
  `event_id` bigint(20) unsigned NOT NULL,
  `reason` varchar(32) NOT NULL,
  `attempts` int(10) unsigned NOT NULL,
  `last_attempted_at` timestamp NOT NULL,
  PRIMARY KEY (`event_id`),
  CONSTRAINT `wa_inbox_failure_event_fk` FOREIGN KEY (`event_id`) REFERENCES `whatsapp_webhook_events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_inbox_messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `message_key` char(64) NOT NULL,
  `type` varchar(40) NOT NULL,
  `direction` varchar(16) NOT NULL,
  `source` varchar(32) NOT NULL,
  `content` longtext NOT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wa_inbox_message_unique` (`message_key`),
  KEY `wa_inbox_thread_messages` (`conversation_id`,`id`),
  KEY `wa_inbox_thread_recent` (`conversation_id`,`sent_at`,`id`),
  KEY `wa_inbox_thread_direction` (`conversation_id`,`direction`,`id`),
  KEY `go_wa_messages_thread_time` (`conversation_id`,`created_at`),
  KEY `wa_inbox_inbound_recent` (`direction`,`sent_at`,`conversation_id`),
  CONSTRAINT `wa_inbox_message_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_inbox_reads` (
  `actor_id` bigint(20) unsigned NOT NULL,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `seen_message_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`actor_id`,`conversation_id`),
  KEY `wa_inbox_read_thread_fk` (`conversation_id`),
  CONSTRAINT `wa_inbox_read_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_order_drafts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `evidence_floor` bigint(20) unsigned NOT NULL DEFAULT 0,
  `evidence_ceiling` bigint(20) unsigned NOT NULL,
  `evidence_hash` char(64) NOT NULL,
  `confirmation_key` char(64) DEFAULT NULL,
  `status` varchar(24) NOT NULL,
  `reason` varchar(40) DEFAULT NULL,
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `extraction` longtext DEFAULT NULL,
  `sealed_payload` longtext DEFAULT NULL,
  `customer_command_key` char(36) NOT NULL,
  `ticket_command_key` char(36) NOT NULL,
  `ticket_id` bigint(20) unsigned DEFAULT NULL,
  `dispatch_actor_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_branch` varchar(32) DEFAULT NULL,
  `dispatched_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wa_order_draft_ceiling_unique` (`conversation_id`,`evidence_ceiling`),
  UNIQUE KEY `wa_order_confirmation_unique` (`confirmation_key`),
  KEY `wa_order_draft_pending` (`status`,`id`),
  CONSTRAINT `wa_order_draft_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_order_scans` (
  `conversation_id` bigint(20) unsigned NOT NULL,
  `analyzed_ceiling` bigint(20) unsigned NOT NULL DEFAULT 0,
  `claimed_ceiling` bigint(20) unsigned NOT NULL DEFAULT 0,
  `auto_floor` bigint(20) unsigned DEFAULT NULL,
  `claim_nonce` char(64) DEFAULT NULL,
  `lease_until` timestamp NULL DEFAULT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `next_attempt_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`conversation_id`),
  CONSTRAINT `wa_order_scan_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_reply_projection_keys` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reply_id` bigint(20) unsigned NOT NULL,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `waba_id` varchar(32) NOT NULL,
  `phone_number_id` varchar(32) NOT NULL,
  `kind` varchar(16) NOT NULL,
  `message_key` char(64) DEFAULT NULL,
  `receipt_hash` char(64) NOT NULL,
  `valid` tinyint(1) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `whatsapp_reply_projection_keys_reply_id_unique` (`reply_id`),
  UNIQUE KEY `wa_projection_native_unique` (`waba_id`,`phone_number_id`,`message_key`),
  KEY `wa_projection_thread_reply` (`conversation_id`,`reply_id`),
  CONSTRAINT `wa_projection_reply_fk` FOREIGN KEY (`reply_id`) REFERENCES `whatsapp_reply_requests` (`id`),
  CONSTRAINT `wa_projection_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_reply_reaction_targets` (
  `reply_id` bigint(20) unsigned NOT NULL,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `waba_id` varchar(32) NOT NULL,
  `phone_number_id` varchar(32) NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `message_id` bigint(20) unsigned DEFAULT NULL,
  `target_reply_id` bigint(20) unsigned DEFAULT NULL,
  `message_key` char(64) DEFAULT NULL,
  `valid` tinyint(1) NOT NULL,
  `emoji` varchar(32) NOT NULL,
  `accepted_at` timestamp NOT NULL,
  `receipt_hash` char(64) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`reply_id`),
  KEY `wa_reaction_target_latest` (`conversation_id`,`message_key`,`accepted_at`,`reply_id`),
  CONSTRAINT `wa_reaction_request_fk` FOREIGN KEY (`reply_id`) REFERENCES `whatsapp_reply_requests` (`id`),
  CONSTRAINT `wa_reaction_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_reply_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `waba_id` varchar(32) NOT NULL,
  `phone_number_id` varchar(32) NOT NULL,
  `request_hash` char(64) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `inbound_message_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(16) NOT NULL,
  `state` varchar(16) NOT NULL,
  `audit` longtext NOT NULL,
  `response_details` longtext DEFAULT NULL,
  `remote_message_key` char(64) DEFAULT NULL,
  `reason` varchar(40) DEFAULT NULL,
  `claimed_at` timestamp NOT NULL,
  `send_started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `wa_reply_request_unique` (`request_hash`),
  KEY `wa_reply_unresolved` (`conversation_id`,`state`),
  KEY `wa_reply_recent` (`conversation_id`,`id`),
  CONSTRAINT `wa_reply_thread_fk` FOREIGN KEY (`conversation_id`) REFERENCES `whatsapp_inbox_conversations` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `whatsapp_webhook_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payload_hash` varchar(64) NOT NULL,
  `payload` longtext NOT NULL,
  `received_at` timestamp NOT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `whatsapp_webhook_events_payload_hash_unique` (`payload_hash`),
  KEY `whatsapp_webhook_events_processed_at_index` (`processed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `wishlists` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `wishlists_resturant_id_foreign` (`resturant_id`),
  KEY `wishlists_user_id_foreign` (`user_id`),
  CONSTRAINT `wishlists_resturant_id_foreign` FOREIGN KEY (`resturant_id`) REFERENCES `resturants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `wishlists_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `zayed_price_release_20260923` (
  `menu_id` bigint(20) unsigned NOT NULL,
  `resturant_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `before_values` text NOT NULL,
  `after_values` text NOT NULL,
  `applied_at` timestamp NOT NULL,
  `rolled_back_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`menu_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
