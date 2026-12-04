-- Baseline schema of dotcom_pharma, taken from the live database on 2026-12-04.
-- Structure only: CREATE TABLE IF NOT EXISTS for every table (no rows, no INSERT/UPDATE/DELETE).
-- Loaded by database/migrations/2026_12_04_000000_baseline_schema.php.

CREATE TABLE IF NOT EXISTS `addons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `unique_identifier` varchar(255) DEFAULT NULL,
  `version` varchar(255) DEFAULT NULL,
  `activated` int(11) NOT NULL DEFAULT 1,
  `image` varchar(1000) DEFAULT NULL,
  `purchase_code` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `addresses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `type` enum('billing','shipping') DEFAULT 'billing',
  `contact_person` varchar(191) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `village` varchar(191) DEFAULT NULL,
  `district` varchar(191) DEFAULT NULL,
  `country_id` int(11) DEFAULT NULL,
  `state_id` int(11) DEFAULT NULL,
  `city_id` int(11) DEFAULT NULL,
  `longitude` float(17,15) DEFAULT NULL,
  `latitude` float(17,15) DEFAULT NULL,
  `postal_code` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `set_default` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `airports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `port_id` varchar(50) DEFAULT NULL,
  `country_id` int(10) unsigned DEFAULT NULL,
  `country` varchar(191) NOT NULL,
  `iso2` varchar(2) DEFAULT NULL,
  `iso3` varchar(3) DEFAULT NULL,
  `iata` varchar(3) DEFAULT NULL,
  `icao` varchar(4) DEFAULT NULL,
  `name` varchar(191) NOT NULL,
  `city` varchar(191) DEFAULT NULL,
  `terminal_type` varchar(191) DEFAULT NULL,
  `cargo_airport` varchar(20) DEFAULT NULL,
  `customs_airport` varchar(20) DEFAULT NULL,
  `cold_chain_facility` varchar(20) DEFAULT NULL,
  `authority_name` varchar(191) DEFAULT NULL,
  `authority_designation` varchar(191) DEFAULT NULL,
  `authority_mobile` varchar(30) DEFAULT NULL,
  `authority_whatsapp` varchar(30) DEFAULT NULL,
  `authority_email` varchar(191) DEFAULT NULL,
  `coordinator_name` varchar(191) DEFAULT NULL,
  `coordinator_designation` varchar(191) DEFAULT NULL,
  `coordinator_mobile` varchar(30) DEFAULT NULL,
  `coordinator_whatsapp` varchar(30) DEFAULT NULL,
  `coordinator_email` varchar(191) DEFAULT NULL,
  `authority_contact` text DEFAULT NULL,
  `latitude` decimal(10,6) DEFAULT NULL,
  `longitude` decimal(10,6) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `airports_iata_unique` (`iata`),
  UNIQUE KEY `airports_icao_unique` (`icao`),
  UNIQUE KEY `airports_port_id_unique` (`port_id`),
  KEY `airports_country_id_index` (`country_id`),
  KEY `airports_iso2_index` (`iso2`),
  KEY `airports_name_index` (`name`),
  KEY `airports_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `app_translations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `lang` varchar(10) DEFAULT NULL,
  `lang_key` varchar(255) DEFAULT NULL,
  `lang_value` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `attribute_category` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `attribute_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `attribute_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `attribute_id` bigint(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `attribute_values` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `attribute_id` int(11) NOT NULL,
  `value` varchar(255) NOT NULL,
  `color_code` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `attributes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `batch_adjustments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_master_id` bigint(20) unsigned NOT NULL,
  `new_batch_master_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(20) NOT NULL,
  `qty` decimal(15,3) DEFAULT NULL,
  `reason` varchar(1000) DEFAULT NULL,
  `biowaste_upload_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `batch_adjustments_batch_master_id_index` (`batch_master_id`),
  KEY `batch_adjustments_new_batch_master_id_index` (`new_batch_master_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `batch_masters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned DEFAULT NULL,
  `product_stock_id` bigint(20) unsigned DEFAULT NULL,
  `batch_code` varchar(255) NOT NULL,
  `is_non_batch` tinyint(1) NOT NULL DEFAULT 0,
  `manufacturing_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `mrp_price` decimal(20,4) DEFAULT NULL,
  `qty` decimal(15,3) NOT NULL DEFAULT 0.000,
  `role_price` text DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `drug_name` varchar(255) DEFAULT NULL,
  `marketed_by_id` bigint(20) unsigned DEFAULT NULL,
  `marketed_by_name` varchar(255) DEFAULT NULL,
  `import_by_ids` text DEFAULT NULL,
  `import_by_names` text DEFAULT NULL,
  `manufactured_by_ids` text DEFAULT NULL,
  `manufactured_by_names` text DEFAULT NULL,
  `company_id` bigint(20) unsigned DEFAULT NULL,
  `free_qty` decimal(15,3) DEFAULT NULL,
  `purchase_rate` decimal(20,4) DEFAULT NULL,
  `tax_code` varchar(20) DEFAULT NULL,
  `tax_percent` decimal(12,4) DEFAULT NULL,
  `scheme` decimal(15,3) DEFAULT NULL,
  `batch_discount_percent` decimal(12,4) DEFAULT NULL,
  `product_discount_percent` decimal(12,4) DEFAULT NULL,
  `scheme_discount_percent` decimal(12,4) DEFAULT NULL,
  `coa` bigint(20) unsigned DEFAULT NULL,
  `price_pts` decimal(20,4) DEFAULT NULL,
  `price_ptr` decimal(20,4) DEFAULT NULL,
  `price_ptd` decimal(20,4) DEFAULT NULL,
  `price_gov` decimal(20,4) DEFAULT NULL,
  `price_expo` decimal(20,4) DEFAULT NULL,
  `price_customer` decimal(20,4) DEFAULT NULL,
  `source_purchase_history_id` bigint(20) unsigned DEFAULT NULL,
  `source_product_batch_id` bigint(20) unsigned DEFAULT NULL,
  `copied_at` timestamp NULL DEFAULT NULL,
  `converted_from_id` bigint(20) unsigned DEFAULT NULL,
  `removed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `batch_masters_stock_code_unique` (`product_stock_id`,`batch_code`),
  KEY `batch_masters_product_id_index` (`product_id`),
  KEY `batch_masters_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `blog_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `blogs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `short_description` text DEFAULT NULL,
  `description` longtext DEFAULT NULL,
  `banner` int(11) DEFAULT NULL,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_img` int(11) DEFAULT NULL,
  `meta_description` text DEFAULT NULL,
  `meta_keywords` text DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `booked_to` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `transport_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `branch_name` varchar(191) DEFAULT NULL,
  `branch_address` text DEFAULT NULL,
  `branch_code` varchar(191) DEFAULT NULL,
  `branch_gst_number` varchar(191) DEFAULT NULL,
  `branch_mobile_number` varchar(50) DEFAULT NULL,
  `branch_alternate_mobile_number` varchar(50) DEFAULT NULL,
  `contact_incharge` varchar(191) DEFAULT NULL,
  `branch_email` varchar(191) DEFAULT NULL,
  `scanner` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `transport_id` (`transport_id`),
  KEY `status` (`status`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `brand_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `brand_id` bigint(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `brands` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(50) NOT NULL,
  `logo` varchar(100) DEFAULT NULL,
  `top` int(11) NOT NULL DEFAULT 0,
  `slug` varchar(255) DEFAULT NULL,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `brands_company_id_foreign` (`company_id`),
  CONSTRAINT `brands_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `business_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(255) NOT NULL,
  `value` longtext DEFAULT NULL,
  `lang` varchar(30) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `carrier_range_prices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `carrier_id` int(11) NOT NULL,
  `carrier_range_id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `price` double(8,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `carrier_ranges` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `carrier_id` int(11) NOT NULL,
  `billing_type` varchar(20) NOT NULL,
  `delimiter1` double(25,2) NOT NULL,
  `delimiter2` double(25,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `carriers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `logo` int(11) DEFAULT NULL,
  `transit_time` varchar(255) NOT NULL,
  `free_shipping` tinyint(1) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `carts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `owner_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `temp_user_id` varchar(255) DEFAULT NULL,
  `address_id` int(11) NOT NULL DEFAULT 0,
  `product_id` int(11) DEFAULT NULL,
  `variation` text DEFAULT NULL,
  `id_variant` varchar(191) DEFAULT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `price` decimal(20,3) DEFAULT 0.000,
  `before_productandbatch_discount` decimal(20,3) DEFAULT NULL,
  `mrp_price` decimal(20,3) DEFAULT NULL,
  `sale_price` decimal(20,3) DEFAULT NULL,
  `tax` decimal(20,6) DEFAULT 0.000000,
  `shipping_cost` double(20,2) NOT NULL DEFAULT 0.00,
  `shipping_type` varchar(30) NOT NULL DEFAULT '',
  `pickup_point` int(11) DEFAULT NULL,
  `carrier_id` int(11) DEFAULT NULL,
  `discount` double(10,2) NOT NULL DEFAULT 0.00,
  `product_referral_code` varchar(255) DEFAULT NULL,
  `coupon_code` varchar(255) DEFAULT NULL,
  `coupon_applied` tinyint(4) NOT NULL DEFAULT 0,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `is_scheme` tinyint(1) NOT NULL DEFAULT 0,
  `notify_attempt` int(11) NOT NULL DEFAULT 0,
  `notify_date` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_id` int(11) DEFAULT 0,
  `level` int(11) NOT NULL DEFAULT 0,
  `name` varchar(50) NOT NULL,
  `order_level` int(11) NOT NULL DEFAULT 0,
  `commision_rate` double(8,2) NOT NULL DEFAULT 0.00,
  `banner` varchar(100) DEFAULT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `cover_image` varchar(100) DEFAULT NULL,
  `featured` int(11) NOT NULL DEFAULT 0,
  `top` int(11) NOT NULL DEFAULT 0,
  `digital` int(11) NOT NULL DEFAULT 0,
  `slug` varchar(255) DEFAULT NULL,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `slug` (`slug`),
  KEY `idx_categories_name_btree` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `category_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `category_id` bigint(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `cities` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `state_id` int(11) NOT NULL,
  `cost` double(20,2) NOT NULL DEFAULT 0.00,
  `status` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `city_translations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `city_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `lang` varchar(10) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `colors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(30) DEFAULT NULL,
  `code` varchar(10) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `combined_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `shipping_address` text DEFAULT NULL,
  `grand_total` decimal(20,3) NOT NULL DEFAULT 0.000,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `commission_histories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `order_detail_id` int(11) NOT NULL,
  `seller_id` int(11) NOT NULL,
  `admin_commission` double(25,2) NOT NULL,
  `seller_earning` double(25,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `companies` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `company_name` varchar(191) NOT NULL,
  `full_address` text NOT NULL,
  `country_id` bigint(20) unsigned DEFAULT NULL,
  `state_id` bigint(20) unsigned DEFAULT NULL,
  `city_id` bigint(20) unsigned DEFAULT NULL,
  `district` varchar(255) DEFAULT NULL,
  `post` varchar(255) DEFAULT NULL,
  `village` varchar(255) DEFAULT NULL,
  `pincode` varchar(20) DEFAULT NULL,
  `contact_person` varchar(191) DEFAULT NULL,
  `designation` varchar(191) DEFAULT NULL,
  `mobile` varchar(30) DEFAULT NULL,
  `whatsapp` varchar(30) DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `company_type` varchar(100) NOT NULL,
  `logo` bigint(20) unsigned DEFAULT NULL,
  `stamp` bigint(20) unsigned DEFAULT NULL,
  `sign` bigint(20) unsigned DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `companies_code_unique` (`code`),
  KEY `companies_company_name_index` (`company_name`),
  KEY `companies_contact_person_index` (`contact_person`),
  KEY `companies_mobile_index` (`mobile`),
  KEY `companies_email_index` (`email`),
  KEY `companies_company_type_index` (`company_type`),
  KEY `companies_created_by_index` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_category` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint(20) unsigned NOT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `company_category_company_id_category_id_unique` (`company_id`,`category_id`),
  KEY `company_category_company_id_index` (`company_id`),
  KEY `company_category_category_id_index` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_configuration_category` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_configuration_id` bigint(20) unsigned NOT NULL,
  `category_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `company_configuration_category_unique` (`company_configuration_id`,`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_configurations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `singleton` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `code` varchar(50) NOT NULL,
  `company_name` varchar(255) NOT NULL,
  `full_address` text NOT NULL,
  `country_id` bigint(20) unsigned DEFAULT NULL,
  `state_id` bigint(20) unsigned DEFAULT NULL,
  `city_id` bigint(20) unsigned DEFAULT NULL,
  `district` varchar(255) DEFAULT NULL,
  `post` varchar(255) DEFAULT NULL,
  `village` varchar(255) DEFAULT NULL,
  `pincode` varchar(20) DEFAULT NULL,
  `contact_person` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `mobile` varchar(30) DEFAULT NULL,
  `whatsapp` varchar(30) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `company_type` varchar(100) NOT NULL,
  `logo` bigint(20) unsigned DEFAULT NULL,
  `stamp` bigint(20) unsigned DEFAULT NULL,
  `sign` bigint(20) unsigned DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `company_configurations_singleton_unique` (`singleton`),
  UNIQUE KEY `company_configurations_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `company_files` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `owner_type` varchar(32) NOT NULL,
  `owner_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(20) NOT NULL,
  `name` varchar(255) NOT NULL,
  `valid_until` date DEFAULT NULL,
  `upload_id` bigint(20) unsigned NOT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `company_files_owner_index` (`owner_type`,`owner_id`,`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contact_classifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `kind` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `contact_classifications_parent_id_index` (`parent_id`),
  KEY `contact_classifications_kind_index` (`kind`),
  KEY `contact_classifications_status_index` (`status`),
  KEY `contact_classifications_kind_parent_id_status_index` (`kind`,`parent_id`,`status`),
  CONSTRAINT `contact_classifications_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `contact_classifications` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contacts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(50) NOT NULL DEFAULT 'contacts',
  `name` varchar(255) NOT NULL,
  `email` varchar(191) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `content` text DEFAULT NULL,
  `url` longtext DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `image` varchar(191) DEFAULT NULL,
  `attachment` longtext DEFAULT NULL,
  `reply` text DEFAULT NULL,
  `data` longtext DEFAULT NULL,
  `review` longtext DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `status` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_id_idx` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `conversations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `title` varchar(1000) DEFAULT NULL,
  `sender_viewed` int(11) NOT NULL DEFAULT 1,
  `receiver_viewed` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `countries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(2) NOT NULL DEFAULT '',
  `iso3` varchar(3) DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '',
  `capital` varchar(191) DEFAULT NULL,
  `timezone` varchar(64) DEFAULT NULL,
  `forex_rate` decimal(20,8) DEFAULT NULL,
  `forex_base_currency_code` varchar(3) DEFAULT NULL,
  `forex_rate_updated_at` timestamp NULL DEFAULT NULL,
  `zone_id` int(11) NOT NULL DEFAULT 0,
  `status` int(11) NOT NULL DEFAULT 1,
  `default_currency_id` int(10) unsigned DEFAULT NULL,
  `default_language_id` int(10) unsigned DEFAULT NULL,
  `regional_language` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`regional_language`)),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `countries_default_currency_id_index` (`default_currency_id`),
  KEY `countries_default_language_id_index` (`default_language_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `coupon_usages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `coupon_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `coupons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `type` varchar(255) NOT NULL,
  `code` varchar(255) NOT NULL,
  `details` longtext NOT NULL,
  `discount` double(20,2) NOT NULL,
  `discount_type` varchar(100) NOT NULL,
  `start_date` int(11) DEFAULT NULL,
  `end_date` int(11) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `purpose` varchar(20) NOT NULL,
  `amount` decimal(20,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_details` text DEFAULT NULL,
  `credit_use_ids` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `credit_payments_user_status_index` (`user_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_transactions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `type` varchar(20) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `balance_after` decimal(12,2) NOT NULL,
  `payu_txnid` varchar(100) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `credit_transactions_payu_txnid_unique` (`payu_txnid`),
  UNIQUE KEY `credit_transactions_order_type_unique` (`order_id`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_uses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `combined_order_id` bigint(20) unsigned DEFAULT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `amount` decimal(20,2) NOT NULL DEFAULT 0.00,
  `credit_days` int(11) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'reserved',
  `started_on` timestamp NULL DEFAULT NULL,
  `due_on` timestamp NULL DEFAULT NULL,
  `released_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `kind` varchar(20) NOT NULL DEFAULT 'facility',
  `due_reminder_sent_at` timestamp NULL DEFAULT NULL,
  `overdue_reminder_sent_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `credit_uses_user_status_index` (`user_id`,`status`),
  KEY `credit_uses_order_id_index` (`order_id`),
  KEY `credit_uses_combined_order_id_index` (`combined_order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `currencies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `symbol` varchar(255) NOT NULL,
  `exchange_rate` double(10,5) NOT NULL,
  `status` int(11) NOT NULL DEFAULT 0,
  `code` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `custom_alerts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `status` int(11) NOT NULL DEFAULT 0,
  `type` varchar(191) NOT NULL,
  `banner` varchar(191) DEFAULT NULL,
  `link` varchar(191) NOT NULL,
  `description` text NOT NULL,
  `text_color` varchar(191) DEFAULT NULL,
  `background_color` varchar(191) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_package_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `customer_package_id` int(11) NOT NULL,
  `payment_method` varchar(255) NOT NULL,
  `amount` double(20,2) NOT NULL,
  `payment_details` longtext DEFAULT NULL,
  `approval` int(11) NOT NULL DEFAULT 1,
  `offline_payment` int(11) NOT NULL DEFAULT 2 COMMENT '1=offline payment\r\n2=online paymnet',
  `reciept` varchar(150) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_package_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `customer_package_id` bigint(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_packages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `amount` double(20,2) DEFAULT NULL,
  `product_upload` int(11) DEFAULT NULL,
  `logo` varchar(150) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_product_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `customer_product_id` bigint(20) NOT NULL,
  `name` varchar(200) DEFAULT NULL,
  `unit` varchar(20) DEFAULT NULL,
  `description` longtext DEFAULT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `published` int(11) NOT NULL DEFAULT 0,
  `status` int(11) NOT NULL DEFAULT 0,
  `added_by` varchar(50) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `subcategory_id` int(11) DEFAULT NULL,
  `subsubcategory_id` int(11) DEFAULT NULL,
  `brand_id` int(11) DEFAULT NULL,
  `photos` varchar(255) DEFAULT NULL,
  `thumbnail_img` varchar(150) DEFAULT NULL,
  `conditon` varchar(50) DEFAULT NULL,
  `location` text DEFAULT NULL,
  `video_provider` varchar(100) DEFAULT NULL,
  `video_link` varchar(200) DEFAULT NULL,
  `unit` varchar(200) DEFAULT NULL,
  `tags` varchar(255) DEFAULT NULL,
  `description` mediumtext DEFAULT NULL,
  `unit_price` double(20,2) DEFAULT 0.00,
  `meta_title` varchar(200) DEFAULT NULL,
  `meta_description` varchar(500) DEFAULT NULL,
  `meta_img` varchar(150) DEFAULT NULL,
  `pdf` varchar(200) DEFAULT NULL,
  `slug` varchar(200) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `department_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `department_categories_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `departments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_id` bigint(20) unsigned NOT NULL,
  `name` varchar(191) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `departments_category_id_status_index` (`category_id`,`status`),
  KEY `departments_status_index` (`status`),
  CONSTRAINT `departments_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `department_categories` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `directory_contact_activities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `directory_contact_id` bigint(20) unsigned NOT NULL,
  `activity_type` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `next_followup` datetime DEFAULT NULL,
  `attachments` text DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `activity_type_id` bigint(20) unsigned DEFAULT NULL,
  `expected_value` decimal(15,2) DEFAULT NULL,
  `sub_status_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `directory_contact_activities_contact_id` (`directory_contact_id`),
  KEY `directory_contact_activities_type_fk_idx` (`activity_type_id`),
  KEY `directory_contact_activities_created_by_fk_idx` (`created_by`),
  KEY `directory_contact_activities_sub_status_fk_idx` (`sub_status_id`),
  CONSTRAINT `directory_contact_activities_contact_fk` FOREIGN KEY (`directory_contact_id`) REFERENCES `directory_contacts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `directory_contact_activities_created_by_fk` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `directory_contact_activities_sub_status_fk` FOREIGN KEY (`sub_status_id`) REFERENCES `lead_activity_sub_statuses` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `directory_contact_activities_type_fk` FOREIGN KEY (`activity_type_id`) REFERENCES `lead_activity_types` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `directory_contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `contact_no` varchar(50) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `photo` bigint(20) unsigned DEFAULT NULL,
  `visiting_cards` text DEFAULT NULL,
  `visiting_card_files` text DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `alternate_mobile_number` varchar(50) DEFAULT NULL,
  `whatsapp_number` varchar(50) DEFAULT NULL,
  `social_media_ids` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`social_media_ids`)),
  `address` text DEFAULT NULL,
  `country_id` int(10) unsigned DEFAULT NULL,
  `state_id` int(10) unsigned DEFAULT NULL,
  `region` varchar(255) DEFAULT NULL,
  `district` varchar(255) DEFAULT NULL,
  `post` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `tags` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`tags`)),
  `group_id` bigint(20) unsigned DEFAULT NULL,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `subcategory_id` bigint(20) unsigned DEFAULT NULL,
  `type_id` bigint(20) unsigned DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `industry_id` bigint(20) unsigned DEFAULT NULL,
  `work_profile_id` bigint(20) unsigned DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `purpose_id` bigint(20) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `directory_contacts_contact_no_unique` (`contact_no`),
  KEY `directory_contacts_country_id_index` (`country_id`),
  KEY `directory_contacts_state_id_index` (`state_id`),
  KEY `directory_contacts_group_id_index` (`group_id`),
  KEY `directory_contacts_category_id_index` (`category_id`),
  KEY `directory_contacts_subcategory_id_index` (`subcategory_id`),
  KEY `directory_contacts_type_id_index` (`type_id`),
  KEY `directory_contacts_subject_id_index` (`subject_id`),
  KEY `directory_contacts_industry_id_index` (`industry_id`),
  KEY `directory_contacts_work_profile_id_index` (`work_profile_id`),
  KEY `directory_contacts_department_id_index` (`department_id`),
  KEY `directory_contacts_purpose_id_index` (`purpose_id`),
  KEY `directory_contacts_created_by_index` (`created_by`),
  KEY `directory_contacts_updated_by_index` (`updated_by`),
  CONSTRAINT `directory_contacts_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_group_id_foreign` FOREIGN KEY (`group_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_industry_id_foreign` FOREIGN KEY (`industry_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_purpose_id_foreign` FOREIGN KEY (`purpose_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_subcategory_id_foreign` FOREIGN KEY (`subcategory_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_type_id_foreign` FOREIGN KEY (`type_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `directory_contacts_work_profile_id_foreign` FOREIGN KEY (`work_profile_id`) REFERENCES `contact_classifications` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `discount_master_audits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `discount_master_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `changed_at` timestamp NULL DEFAULT NULL,
  `changes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `discount_master_id` (`discount_master_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `discount_master_roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `discount_master_id` bigint(20) unsigned NOT NULL,
  `role_key` varchar(20) NOT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `discount_master_id` (`discount_master_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `discount_master_slabs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `discount_master_role_id` bigint(20) unsigned NOT NULL,
  `qty_from` decimal(15,3) DEFAULT NULL,
  `qty_to` decimal(15,3) DEFAULT NULL,
  `amount_from` decimal(20,4) DEFAULT NULL,
  `amount_to` decimal(20,4) DEFAULT NULL,
  `value_type` varchar(20) DEFAULT NULL,
  `value_amount` decimal(20,4) DEFAULT NULL,
  `value_percent` decimal(12,4) DEFAULT NULL,
  `points` decimal(15,3) DEFAULT NULL,
  `rate` decimal(20,4) DEFAULT NULL,
  `amount` decimal(20,4) DEFAULT NULL,
  `effective_rate` decimal(20,4) DEFAULT NULL,
  `scheme_free_qty` decimal(15,3) DEFAULT NULL,
  `scheme_percent` decimal(12,4) DEFAULT NULL,
  `scheme_value` decimal(20,4) DEFAULT NULL,
  `scheme_product_is_same` tinyint(1) DEFAULT NULL,
  `scheme_product_stock_id` bigint(20) unsigned DEFAULT NULL,
  `coupon_code` varchar(60) DEFAULT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `discount_master_role_id` (`discount_master_role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `discount_master_targets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `discount_master_id` bigint(20) unsigned NOT NULL,
  `target_type` varchar(30) NOT NULL,
  `target_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `discount_master_id` (`discount_master_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `discount_masters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `applied_on` varchar(30) NOT NULL,
  `product_id` bigint(20) unsigned DEFAULT NULL,
  `product_stock_id` bigint(20) unsigned DEFAULT NULL,
  `batch_id` bigint(20) unsigned DEFAULT NULL,
  `category_id` bigint(20) unsigned DEFAULT NULL,
  `group_id` bigint(20) unsigned DEFAULT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `role_key` varchar(20) DEFAULT NULL,
  `qty_slab_from` decimal(15,3) DEFAULT NULL,
  `qty_slab_to` decimal(15,3) DEFAULT NULL,
  `rate` decimal(20,4) DEFAULT NULL,
  `amount` decimal(20,4) DEFAULT NULL,
  `effective_rate` decimal(20,4) DEFAULT NULL,
  `discount_type` varchar(30) NOT NULL,
  `discount_code` varchar(40) NOT NULL,
  `value_type` varchar(20) DEFAULT NULL,
  `value_amount` decimal(20,4) DEFAULT NULL,
  `value_percent` decimal(12,4) DEFAULT NULL,
  `earn` decimal(15,3) DEFAULT NULL,
  `invoice_amount` decimal(20,4) DEFAULT NULL,
  `scheme_free_qty` decimal(15,3) DEFAULT NULL,
  `scheme_percent` decimal(12,4) DEFAULT NULL,
  `scheme_value` decimal(20,4) DEFAULT NULL,
  `scheme_product_is_same` tinyint(1) DEFAULT NULL,
  `scheme_product_stock_id` bigint(20) unsigned DEFAULT NULL,
  `from_date` date DEFAULT NULL,
  `to_date` date DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `sheet_payload` longtext DEFAULT NULL,
  `coupon_code` varchar(80) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `discount_masters_discount_code_unique` (`discount_code`),
  KEY `discount_masters_applied_on_index` (`applied_on`),
  KEY `discount_masters_product_id_index` (`product_id`),
  KEY `discount_masters_product_stock_id_index` (`product_stock_id`),
  KEY `discount_masters_batch_id_index` (`batch_id`),
  KEY `discount_masters_category_id_index` (`category_id`),
  KEY `discount_masters_group_id_index` (`group_id`),
  KEY `discount_masters_customer_id_index` (`customer_id`),
  KEY `discount_masters_role_key_index` (`role_key`),
  KEY `discount_masters_discount_type_index` (`discount_type`),
  KEY `discount_masters_scheme_product_stock_id_index` (`scheme_product_stock_id`),
  KEY `discount_masters_from_date_index` (`from_date`),
  KEY `discount_masters_to_date_index` (`to_date`),
  KEY `discount_masters_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dynamic_popups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `status` int(11) NOT NULL DEFAULT 0,
  `title` varchar(191) NOT NULL,
  `summary` text NOT NULL,
  `banner` varchar(191) DEFAULT NULL,
  `btn_link` varchar(191) NOT NULL,
  `btn_text` varchar(191) DEFAULT NULL,
  `btn_text_color` varchar(191) DEFAULT NULL,
  `btn_background_color` varchar(191) DEFAULT NULL,
  `show_subscribe_form` varchar(191) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `receiver` varchar(20) NOT NULL,
  `identifier` varchar(100) NOT NULL,
  `email_type` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `default_text` text DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `is_status_changeable` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = changeable ; 0 = non-changeable',
  `is_dafault_text_editable` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = editable ; 0 = non-editable\r\n\r\n',
  `addon` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `financial_archive` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `type` varchar(100) NOT NULL,
  `upload_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_type` (`type`),
  KEY `idx_upload_id` (`upload_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `firebase_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) DEFAULT NULL,
  `text` text DEFAULT NULL,
  `item_type` varchar(255) NOT NULL,
  `item_type_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

CREATE TABLE IF NOT EXISTS `flash_deal_products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `flash_deal_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `discount` double(20,2) DEFAULT 0.00,
  `discount_type` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `flash_deal_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `flash_deal_id` bigint(20) NOT NULL,
  `title` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `flash_deals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) DEFAULT NULL,
  `start_date` int(11) DEFAULT NULL,
  `end_date` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 0,
  `featured` int(11) NOT NULL DEFAULT 0,
  `background_color` varchar(255) DEFAULT NULL,
  `text_color` varchar(255) DEFAULT NULL,
  `banner` varchar(255) DEFAULT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `follow_sellers` (
  `user_id` bigint(20) NOT NULL,
  `shop_id` bigint(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `form_enquiries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL COMMENT 'enquiry|suggestion',
  `form_code` varchar(50) NOT NULL,
  `form_date` date DEFAULT NULL,
  `category` varchar(30) DEFAULT NULL,
  `domestic_type` varchar(50) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `product_name` varchar(191) DEFAULT NULL,
  `drug_role` varchar(191) DEFAULT NULL,
  `product_categories` text DEFAULT NULL,
  `product_group` varchar(191) DEFAULT NULL,
  `brand_name` varchar(191) DEFAULT NULL,
  `description_text` text DEFAULT NULL,
  `composition_text` text DEFAULT NULL,
  `composition_files` text DEFAULT NULL,
  `pack_size` int(11) DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL,
  `gov_tender_no` varchar(191) DEFAULT NULL,
  `gov_state_id` bigint(20) unsigned DEFAULT NULL,
  `gov_department` varchar(191) DEFAULT NULL,
  `gov_start_date` date DEFAULT NULL,
  `gov_end_date` date DEFAULT NULL,
  `gov_tender_files` text DEFAULT NULL,
  `gov_required_docs` text DEFAULT NULL,
  `gov_authorisation_files` text DEFAULT NULL,
  `export_country_id` int(10) unsigned DEFAULT NULL,
  `export_iec_files` text DEFAULT NULL,
  `export_design_files` text DEFAULT NULL,
  `export_required_docs` text DEFAULT NULL,
  `export_authorisation_files` text DEFAULT NULL,
  `tp_brand_name` varchar(191) DEFAULT NULL,
  `tp_trademark_files` text DEFAULT NULL,
  `tp_undertaking_files` text DEFAULT NULL,
  `tp_drug_approval_files` text DEFAULT NULL,
  `tp_design_files` text DEFAULT NULL,
  `loan_brand_name` varchar(191) DEFAULT NULL,
  `loan_trademark_files` text DEFAULT NULL,
  `loan_undertaking_files` text DEFAULT NULL,
  `loan_drug_approval_files` text DEFAULT NULL,
  `loan_design_files` text DEFAULT NULL,
  `common_product_photos` text DEFAULT NULL,
  `common_product_list_files` text DEFAULT NULL,
  `common_drug_licence_files` text DEFAULT NULL,
  `common_gst_no` varchar(20) DEFAULT NULL,
  `common_gst_files` text DEFAULT NULL,
  `common_aadhar_no` varchar(30) DEFAULT NULL,
  `common_aadhar_files` text DEFAULT NULL,
  `special_instruction` text DEFAULT NULL,
  `company_name` varchar(191) DEFAULT NULL,
  `company_address` text DEFAULT NULL,
  `company_post` varchar(191) DEFAULT NULL,
  `company_district` varchar(191) DEFAULT NULL,
  `company_state_id` bigint(20) unsigned DEFAULT NULL,
  `company_pincode` varchar(20) DEFAULT NULL,
  `company_country_id` int(10) unsigned DEFAULT NULL,
  `contact_person` varchar(191) DEFAULT NULL,
  `designation` varchar(191) DEFAULT NULL,
  `mobile_country_code` varchar(10) DEFAULT NULL,
  `mobile_number` varchar(30) DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `website` varchar(191) DEFAULT NULL,
  `visiting_card_files` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `form_enquiries_product_id_foreign` (`product_id`),
  CONSTRAINT `form_enquiries_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `frequently_bought_products` (
  `product_id` int(11) NOT NULL,
  `frequently_bought_product_id` int(11) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `group_translations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `group_id` int(10) unsigned NOT NULL,
  `name` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `group_translations_group_id_fk` (`group_id`),
  CONSTRAINT `group_translations_group_id_fk` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `groups` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int(10) unsigned NOT NULL DEFAULT 0,
  `level` int(11) NOT NULL DEFAULT 0,
  `name` varchar(50) NOT NULL,
  `order_level` int(11) NOT NULL DEFAULT 0,
  `commision_rate` double(8,2) NOT NULL DEFAULT 0.00,
  `banner` varchar(100) DEFAULT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `cover_image` varchar(100) DEFAULT NULL,
  `featured` tinyint(1) NOT NULL DEFAULT 0,
  `top` tinyint(1) NOT NULL DEFAULT 0,
  `digital` tinyint(1) NOT NULL DEFAULT 0,
  `slug` varchar(255) DEFAULT NULL,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `home_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `subsubcategories` varchar(1000) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `hsn_masters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `hsn_code` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `taxable` tinyint(1) DEFAULT NULL,
  `tax_type` varchar(20) DEFAULT NULL,
  `tax_percent` decimal(12,4) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `hsn_masters_hsn_code_unique` (`hsn_code`),
  KEY `hsn_masters_tax_type_index` (`tax_type`),
  KEY `hsn_masters_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ip_locations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `relation_table` varchar(100) NOT NULL,
  `relation_id` bigint(20) unsigned NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `relation_index` (`relation_table`,`relation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `languages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `code` varchar(100) NOT NULL,
  `app_lang_code` varchar(255) DEFAULT 'en',
  `rtl` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `last_viewed_products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lead_activities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `lead_id` bigint(20) unsigned NOT NULL,
  `activity_type` enum('call','email','meeting','whatsapp','note') NOT NULL,
  `activity_type_id` bigint(20) unsigned DEFAULT NULL,
  `activity_sub_status` varchar(50) DEFAULT NULL,
  `sub_status_id` bigint(20) unsigned DEFAULT NULL,
  `description` text DEFAULT NULL,
  `next_followup` datetime DEFAULT NULL,
  `expected_value` decimal(15,2) DEFAULT NULL,
  `attachments` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `lead_activities_lead_id_foreign` (`lead_id`),
  KEY `lead_activities_activity_sub_status_index` (`activity_sub_status`),
  KEY `lead_activities_activity_type_id_index` (`activity_type_id`),
  KEY `lead_activities_sub_status_id_index` (`sub_status_id`),
  CONSTRAINT `lead_activities_activity_type_id_foreign` FOREIGN KEY (`activity_type_id`) REFERENCES `lead_activity_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `lead_activities_lead_id_foreign` FOREIGN KEY (`lead_id`) REFERENCES `leads` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lead_activities_sub_status_id_foreign` FOREIGN KEY (`sub_status_id`) REFERENCES `lead_activity_sub_statuses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lead_activity_sub_statuses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(191) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `lead_activity_sub_statuses_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lead_activity_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(191) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `lead_activity_types_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lead_sources` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `status` tinyint(4) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `lead_statuses` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `color` varchar(20) DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `leads` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `lead_no` varchar(50) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `customer_type` varchar(100) DEFAULT NULL,
  `current_status` varchar(50) DEFAULT NULL,
  `designation` varchar(191) DEFAULT NULL,
  `photo` bigint(20) unsigned DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `work_profile` text DEFAULT NULL,
  `social_media_ids` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`social_media_ids`)),
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `alternate_mobile_number` varchar(50) DEFAULT NULL,
  `whatsapp_number` varchar(50) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `country_id` int(10) unsigned DEFAULT NULL,
  `state_id` int(10) unsigned DEFAULT NULL,
  `city_id` int(10) unsigned DEFAULT NULL,
  `pincode` varchar(20) DEFAULT NULL,
  `source_id` bigint(20) unsigned DEFAULT NULL,
  `status_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `expected_value` decimal(12,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lead_no` (`lead_no`),
  KEY `leads_created_by_index` (`created_by`),
  KEY `leads_country_id_index` (`country_id`),
  KEY `leads_state_id_index` (`state_id`),
  KEY `leads_city_id_index` (`city_id`),
  KEY `leads_department_id_index` (`department_id`),
  CONSTRAINT `leads_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `leads_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `local_delivery_partners` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  KEY `status` (`status`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `measurement_points` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `conversation_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `model_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(191) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(191) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `note_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `note_id` bigint(20) NOT NULL,
  `description` longtext NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `note_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(50) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `note_types_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notes` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `note_type` varchar(50) NOT NULL,
  `description` longtext NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_type_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `notification_type_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `default_text` varchar(255) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_type` varchar(20) NOT NULL DEFAULT 'customer',
  `type` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `image` varchar(100) DEFAULT NULL,
  `default_text` varchar(255) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` char(36) NOT NULL,
  `notification_type_id` int(11) NOT NULL,
  `type` varchar(191) NOT NULL,
  `notifiable_type` varchar(191) NOT NULL,
  `notifiable_id` bigint(20) unsigned NOT NULL,
  `data` text NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `category` varchar(40) NOT NULL,
  `original_name` text NOT NULL,
  `path` varchar(191) NOT NULL,
  `mime_type` varchar(191) DEFAULT NULL,
  `size` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_attachments_order_id_index` (`order_id`),
  KEY `order_attachments_category_index` (`category`),
  CONSTRAINT `order_attachments_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_details` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `seller_id` int(11) DEFAULT NULL,
  `product_id` int(11) NOT NULL,
  `variation` longtext DEFAULT NULL,
  `batch_id` int(11) DEFAULT NULL,
  `price` decimal(20,3) DEFAULT NULL,
  `before_productandbatch_discount` decimal(20,3) DEFAULT NULL,
  `mrp_price` decimal(20,3) DEFAULT NULL,
  `sale_price` decimal(20,3) DEFAULT NULL,
  `tax` decimal(20,3) NOT NULL DEFAULT 0.000,
  `discount_amount` decimal(10,3) NOT NULL DEFAULT 0.000,
  `shipping_cost` decimal(20,3) NOT NULL DEFAULT 0.000,
  `quantity` int(11) DEFAULT NULL,
  `is_scheme` tinyint(1) NOT NULL DEFAULT 0,
  `payment_status` varchar(10) NOT NULL DEFAULT 'unpaid',
  `delivery_status` varchar(20) DEFAULT 'pending',
  `shipping_type` varchar(255) DEFAULT NULL,
  `pickup_point_id` int(11) DEFAULT NULL,
  `product_referral_code` varchar(255) DEFAULT NULL,
  `earn_point` double(25,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_number_sequences` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `brand_short_code` varchar(50) NOT NULL,
  `document_code` varchar(5) NOT NULL DEFAULT 'O',
  `financial_year_start` smallint(5) unsigned NOT NULL,
  `last_sequence` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number_sequences_brand_document_fy_unique` (`brand_short_code`,`document_code`,`financial_year_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_shipments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `shipping_method_id` int(11) DEFAULT NULL,
  `shipping_id` varchar(100) DEFAULT NULL,
  `tracking_url` text DEFAULT NULL,
  `label_path` varchar(255) DEFAULT NULL,
  `shipping_type` varchar(50) DEFAULT NULL,
  `raw_response` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `courier_status` varchar(100) DEFAULT NULL,
  `last_synced_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `shipping_method_id` (`shipping_method_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `combined_order_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `guest_id` int(11) DEFAULT NULL,
  `seller_id` int(11) DEFAULT NULL,
  `billing_address` longtext DEFAULT NULL,
  `shipping_address` longtext DEFAULT NULL,
  `additional_info` longtext DEFAULT NULL,
  `shipping_type` varchar(50) NOT NULL,
  `order_from` varchar(20) NOT NULL DEFAULT 'web',
  `pickup_point_id` int(11) NOT NULL DEFAULT 0,
  `carrier_id` int(11) DEFAULT NULL,
  `delivery_status` varchar(20) DEFAULT 'pending',
  `gift_reward_applied_at` timestamp NULL DEFAULT NULL,
  `gift_reward_applied_tier` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`gift_reward_applied_tier`)),
  `payment_type` varchar(20) DEFAULT NULL,
  `payment_status` varchar(20) DEFAULT 'unpaid',
  `credit_amount` decimal(12,2) DEFAULT NULL,
  `credit_days_snapshot` int(11) DEFAULT NULL,
  `credit_due_date` date DEFAULT NULL,
  `credit_settled_at` timestamp NULL DEFAULT NULL,
  `credit_overdue_at` timestamp NULL DEFAULT NULL,
  `reverse_charge` tinyint(1) DEFAULT NULL,
  `document_type` varchar(100) DEFAULT NULL,
  `document_type_custom` varchar(255) DEFAULT NULL,
  `payment_details` longtext DEFAULT NULL,
  `grand_total` decimal(20,3) DEFAULT NULL,
  `quote_grand_total` varchar(50) DEFAULT NULL,
  `quote_currency_code` varchar(50) DEFAULT NULL,
  `quote_currency_exchange_rate` varchar(50) DEFAULT NULL,
  `coupon_discount` decimal(20,3) NOT NULL DEFAULT 0.000,
  `referral_discount_applied` double(20,2) NOT NULL DEFAULT 0.00,
  `code` varchar(191) DEFAULT NULL,
  `tracking_code` varchar(255) DEFAULT NULL,
  `date` int(11) NOT NULL,
  `order_date` date DEFAULT NULL,
  `order_time` time DEFAULT NULL,
  `viewed` int(11) NOT NULL DEFAULT 0,
  `delivery_viewed` int(11) NOT NULL DEFAULT 1,
  `payment_status_viewed` int(11) DEFAULT 1,
  `commission_calculated` int(11) NOT NULL DEFAULT 0,
  `notified` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `shipping_choice` varchar(55) DEFAULT NULL,
  `fod_mode` varchar(55) DEFAULT NULL,
  `shipping_courier_id` varchar(55) DEFAULT NULL,
  `shipping_by` varchar(55) DEFAULT NULL,
  `transport_id` bigint(20) unsigned DEFAULT NULL,
  `booked_to_id` bigint(20) unsigned DEFAULT NULL,
  `booked_from_id` bigint(20) unsigned DEFAULT NULL,
  `local_delivery_partner_id` bigint(20) unsigned DEFAULT NULL,
  `transport_mode` varchar(30) DEFAULT NULL,
  `transport_surface_mode` varchar(30) DEFAULT NULL,
  `transport_delivery_type` varchar(60) DEFAULT NULL,
  `loading_location_type` varchar(10) DEFAULT NULL,
  `loading_sea_port_id` bigint(20) unsigned DEFAULT NULL,
  `loading_airport_id` bigint(20) unsigned DEFAULT NULL,
  `discharge_location_type` varchar(10) DEFAULT NULL,
  `discharge_sea_port_id` bigint(20) unsigned DEFAULT NULL,
  `discharge_airport_id` bigint(20) unsigned DEFAULT NULL,
  `final_destination` varchar(191) DEFAULT NULL,
  `carrier_tax_number` varchar(191) DEFAULT NULL,
  `challan_number` varchar(191) DEFAULT NULL,
  `cases` varchar(191) DEFAULT NULL,
  `po_number` varchar(191) DEFAULT NULL,
  `po_date` date DEFAULT NULL,
  `attached_file_name` varchar(191) DEFAULT NULL,
  `pm_accountant_name` varchar(191) DEFAULT NULL,
  `lr_number` varchar(191) DEFAULT NULL,
  `lr_date` date DEFAULT NULL,
  `cc_attached_path` varchar(191) DEFAULT NULL,
  `consignee_copy_status` varchar(30) DEFAULT NULL,
  `freight_paid` tinyint(1) NOT NULL DEFAULT 0,
  `freight_type` varchar(30) DEFAULT NULL,
  `free_shipping` tinyint(1) NOT NULL DEFAULT 0,
  `transport_details` text DEFAULT NULL,
  `sales_person_id` bigint(20) unsigned DEFAULT NULL,
  `sales_executive_id` int(10) unsigned DEFAULT NULL,
  `sales_man_code` varchar(191) DEFAULT NULL,
  `packed_by` int(10) unsigned DEFAULT NULL,
  `checked_by` int(10) unsigned DEFAULT NULL,
  `billing_by` int(10) unsigned DEFAULT NULL,
  `weight` varchar(191) DEFAULT NULL,
  `weight_grams` decimal(14,3) DEFAULT NULL,
  `weight_kg` decimal(14,6) DEFAULT NULL,
  `net_weight_kg` decimal(14,6) DEFAULT NULL,
  `gross_weight_kg` decimal(14,6) DEFAULT NULL,
  `total_volume_cbm` decimal(14,6) DEFAULT NULL,
  `dimensions` varchar(191) DEFAULT NULL,
  `length_cm` decimal(12,2) DEFAULT NULL,
  `width_cm` decimal(12,2) DEFAULT NULL,
  `height_cm` decimal(12,2) DEFAULT NULL,
  `packing_cases` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`packing_cases`)),
  `eway_bill_number` varchar(50) DEFAULT NULL,
  `eway_bill_date` date DEFAULT NULL,
  `pack_forwarding_amount` decimal(20,3) NOT NULL DEFAULT 0.000,
  `insurance_amount` decimal(20,3) NOT NULL DEFAULT 0.000,
  `other_charges_amount` decimal(20,3) NOT NULL DEFAULT 0.000,
  `amountwise_discount` decimal(20,3) NOT NULL DEFAULT 0.000,
  `cr_db_adjustment` decimal(20,3) NOT NULL DEFAULT 0.000,
  PRIMARY KEY (`id`),
  UNIQUE KEY `orders_code_unique` (`code`),
  KEY `orders_sales_person_id_index` (`sales_person_id`),
  KEY `orders_sales_executive_id_index` (`sales_executive_id`),
  KEY `orders_packed_by_index` (`packed_by`),
  KEY `orders_checked_by_index` (`checked_by`),
  KEY `orders_billing_by_index` (`billing_by`),
  KEY `orders_loading_sea_port_id_index` (`loading_sea_port_id`),
  KEY `orders_loading_airport_id_index` (`loading_airport_id`),
  KEY `orders_discharge_sea_port_id_index` (`discharge_sea_port_id`),
  KEY `orders_discharge_airport_id_index` (`discharge_airport_id`),
  KEY `orders_booked_from_id_index` (`booked_from_id`),
  CONSTRAINT `orders_billing_by_foreign` FOREIGN KEY (`billing_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_checked_by_foreign` FOREIGN KEY (`checked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_packed_by_foreign` FOREIGN KEY (`packed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_sales_executive_id_foreign` FOREIGN KEY (`sales_executive_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `otp_configurations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(200) DEFAULT NULL,
  `value` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `page_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `page_id` bigint(20) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` longtext NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `pages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(50) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `content` longtext DEFAULT NULL,
  `meta_title` text DEFAULT NULL,
  `meta_description` varchar(1000) DEFAULT NULL,
  `keywords` varchar(1000) DEFAULT NULL,
  `meta_image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `email` varchar(191) NOT NULL,
  `token` varchar(191) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  KEY `password_resets_email_index` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `payku_payments` (
  `transaction_id` varchar(191) NOT NULL,
  `start` date NOT NULL,
  `end` date NOT NULL,
  `media` varchar(191) NOT NULL,
  `transaction_key` varchar(255) DEFAULT NULL,
  `payment_key` varchar(255) DEFAULT NULL,
  `verification_key` varchar(191) NOT NULL,
  `authorization_code` varchar(191) NOT NULL,
  `last_4_digits` int(10) unsigned DEFAULT NULL,
  `installments` varchar(191) DEFAULT NULL,
  `card_type` varchar(191) DEFAULT NULL,
  `additional_parameters` varchar(191) DEFAULT NULL,
  `currency` varchar(191) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  UNIQUE KEY `payku_payments_transaction_id_unique` (`transaction_id`),
  CONSTRAINT `payku_payments_transaction_id_foreign` FOREIGN KEY (`transaction_id`) REFERENCES `payku_transactions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payku_transactions` (
  `id` varchar(191) NOT NULL,
  `status` varchar(191) DEFAULT NULL,
  `order` varchar(191) DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `subject` varchar(191) DEFAULT NULL,
  `url` text DEFAULT NULL,
  `amount` int(10) unsigned DEFAULT NULL,
  `notified_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  UNIQUE KEY `payku_transactions_id_unique` (`id`),
  UNIQUE KEY `payku_transactions_order_unique` (`order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_methods` (
  `id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 0,
  `addon_identifier` varchar(191) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `seller_id` int(11) NOT NULL,
  `amount` double(20,2) NOT NULL DEFAULT 0.00,
  `payment_details` longtext DEFAULT NULL,
  `payment_method` varchar(255) DEFAULT NULL,
  `txn_code` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `section` varchar(50) DEFAULT NULL,
  `guard_name` varchar(191) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(191) NOT NULL,
  `tokenable_id` bigint(20) unsigned NOT NULL,
  `name` varchar(191) NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pickup_point_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `pickup_point_id` bigint(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `address` text NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `pickup_points` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `staff_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `address` mediumtext NOT NULL,
  `phone` varchar(15) NOT NULL,
  `pick_up_status` int(11) DEFAULT NULL,
  `cash_on_pickup_status` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_batches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `product_stock_id` int(11) NOT NULL,
  `batch` varchar(255) NOT NULL,
  `mrp_price` double(20,2) DEFAULT NULL,
  `role_price` varchar(225) DEFAULT NULL,
  `qty` int(11) NOT NULL DEFAULT 0,
  `coa` int(11) DEFAULT NULL,
  `manufacturing_date` date DEFAULT NULL,
  `product_exp_date` varchar(255) DEFAULT NULL,
  `scheme` int(11) NOT NULL DEFAULT 0,
  `discount` decimal(10,2) DEFAULT NULL,
  `discount_type` enum('percent','flat') DEFAULT NULL,
  `discount_active` tinyint(1) NOT NULL DEFAULT 0,
  `discount_start_date` int(11) DEFAULT NULL,
  `discount_end_date` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `product_categories` (
  `product_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  KEY `idx_pc_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_groups` (
  `product_id` bigint(20) unsigned NOT NULL,
  `group_id` int(10) unsigned NOT NULL,
  KEY `product_id` (`product_id`),
  KEY `group_id` (`group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_notify` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `product_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_notify_user_id_product_id_unique` (`user_id`,`product_id`),
  KEY `product_notify_product_id_foreign` (`product_id`),
  CONSTRAINT `product_notify_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_notify_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_queries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `seller_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `question` longtext NOT NULL,
  `reply` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_stock_dimensions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_stock_id` int(11) NOT NULL,
  `piece_gross` decimal(12,3) DEFAULT NULL,
  `outer_net` decimal(12,3) DEFAULT NULL,
  `weight_buffer_per_case` decimal(12,3) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_stock_dimensions_product_stock_id_unique` (`product_stock_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_stocks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `variant` varchar(255) NOT NULL,
  `id_variant` varchar(191) DEFAULT NULL,
  `is_hidden` tinyint(1) NOT NULL DEFAULT 0,
  `sku` varchar(255) DEFAULT NULL,
  `price` double(20,2) NOT NULL DEFAULT 0.00,
  `role_price` varchar(255) DEFAULT NULL,
  `mrp_price` double(20,2) DEFAULT NULL,
  `length` decimal(12,2) DEFAULT NULL COMMENT 'cm',
  `width` decimal(12,2) DEFAULT NULL COMMENT 'cm',
  `height` decimal(12,2) DEFAULT NULL COMMENT 'cm',
  `weight` decimal(12,3) DEFAULT NULL,
  `count` varchar(50) DEFAULT NULL,
  `min_qty` int(11) NOT NULL DEFAULT 1,
  `scheme` int(11) NOT NULL DEFAULT 0,
  `product_exp_date` varchar(255) DEFAULT NULL,
  `qty_per_buffer_box` int(11) DEFAULT NULL,
  `total_qty_per_case` int(11) DEFAULT NULL,
  `weight_buffer_box` decimal(12,3) DEFAULT NULL,
  `weight_case` decimal(12,3) DEFAULT NULL,
  `buffer_length` decimal(12,2) DEFAULT NULL,
  `buffer_width` decimal(12,2) DEFAULT NULL,
  `buffer_height` decimal(12,2) DEFAULT NULL,
  `case_length` decimal(12,2) DEFAULT NULL,
  `case_width` decimal(12,2) DEFAULT NULL,
  `case_height` decimal(12,2) DEFAULT NULL,
  `qty_per_piece` int(11) DEFAULT NULL,
  `qty` int(11) NOT NULL DEFAULT 0,
  `coa` int(11) DEFAULT NULL,
  `image` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ps_sku_idx` (`sku`(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_taxes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `tax_id` int(11) NOT NULL,
  `tax` double(20,2) NOT NULL,
  `tax_type` varchar(10) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) NOT NULL,
  `name` varchar(200) DEFAULT NULL,
  `unit` varchar(20) DEFAULT NULL,
  `description` longtext DEFAULT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_prod_trans_name` (`name`),
  KEY `idx_prod_trans_description` (`description`(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `gem_portal_link` text DEFAULT NULL,
  `added_by` varchar(6) NOT NULL DEFAULT 'admin',
  `user_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `group_id` int(10) unsigned DEFAULT NULL,
  `brand_id` int(11) DEFAULT NULL,
  `photos` varchar(2000) DEFAULT NULL,
  `thumbnail_img` varchar(100) DEFAULT NULL,
  `video_provider` varchar(20) DEFAULT NULL,
  `video_link` varchar(100) DEFAULT NULL,
  `tags` varchar(500) DEFAULT NULL,
  `description` longtext DEFAULT NULL,
  `unit_price` double(20,2) NOT NULL,
  `role_price` varchar(255) DEFAULT NULL,
  `mrp_price` double(20,2) DEFAULT NULL,
  `purchase_price` double(20,2) DEFAULT NULL,
  `variant_product` int(11) NOT NULL DEFAULT 0,
  `attributes` varchar(1000) NOT NULL DEFAULT '[]',
  `choice_options` mediumtext DEFAULT NULL,
  `colors` mediumtext DEFAULT NULL,
  `variations` text DEFAULT NULL,
  `todays_deal` int(11) NOT NULL DEFAULT 0,
  `published` int(11) NOT NULL DEFAULT 1,
  `approved` tinyint(1) NOT NULL DEFAULT 1,
  `stock_visibility_state` varchar(10) NOT NULL DEFAULT 'quantity',
  `cash_on_delivery` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = On, 0 = Off',
  `featured` int(11) NOT NULL DEFAULT 0,
  `seller_featured` int(11) NOT NULL DEFAULT 0,
  `current_stock` int(11) NOT NULL DEFAULT 0,
  `unit` varchar(20) DEFAULT NULL,
  `weight` double(8,2) NOT NULL DEFAULT 0.00,
  `min_qty` int(11) NOT NULL DEFAULT 1,
  `low_stock_quantity` int(11) DEFAULT NULL,
  `discount` double(20,2) NOT NULL DEFAULT 0.00,
  `discount_type` varchar(10) NOT NULL DEFAULT 'amount',
  `discount_start_date` int(11) DEFAULT NULL,
  `discount_end_date` int(11) DEFAULT NULL,
  `tax` double(20,2) DEFAULT NULL,
  `tax_type` varchar(10) DEFAULT NULL,
  `shipping_type` varchar(20) DEFAULT 'flat_rate',
  `shipping_cost` double(20,2) NOT NULL DEFAULT 0.00,
  `is_quantity_multiplied` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = Mutiplied with shipping cost',
  `est_shipping_days` int(11) DEFAULT NULL,
  `num_of_sale` int(11) NOT NULL DEFAULT 0,
  `meta_title` mediumtext DEFAULT NULL,
  `meta_description` longtext DEFAULT NULL,
  `meta_keyword` text DEFAULT NULL,
  `meta_hashtag` text DEFAULT NULL,
  `meta_caption` text DEFAULT NULL,
  `meta_img` varchar(255) DEFAULT NULL,
  `pdf` varchar(255) DEFAULT NULL,
  `slug` mediumtext NOT NULL,
  `refundable` int(11) NOT NULL DEFAULT 0,
  `rating` double(8,2) NOT NULL DEFAULT 0.00,
  `barcode` varchar(255) DEFAULT NULL,
  `digital` int(11) NOT NULL DEFAULT 0,
  `auction_product` int(11) NOT NULL DEFAULT 0,
  `file_name` varchar(255) DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `external_link` varchar(500) DEFAULT NULL,
  `external_link_btn` varchar(255) DEFAULT 'Buy Now',
  `wholesale_product` int(11) NOT NULL DEFAULT 0,
  `frequently_bought_selection_type` varchar(19) DEFAULT 'product',
  `has_warranty` tinyint(4) NOT NULL DEFAULT 0,
  `warranty_id` int(11) DEFAULT NULL,
  `warranty_note_id` int(11) DEFAULT NULL,
  `drug_name` varchar(255) DEFAULT NULL,
  `role_label` varchar(255) DEFAULT NULL,
  `schedule` varchar(255) DEFAULT NULL,
  `product_form` varchar(255) DEFAULT NULL,
  `pharma_categories` longtext DEFAULT NULL,
  `prescription_req` int(11) DEFAULT 0,
  `product_type` varchar(255) DEFAULT NULL,
  `product_material` varchar(255) DEFAULT NULL,
  `product_origin` varchar(255) DEFAULT NULL,
  `product_min_pack_size` varchar(255) DEFAULT NULL,
  `product_exp_date` varchar(255) DEFAULT NULL,
  `product_hsn` varchar(255) DEFAULT NULL,
  `product_hs` varchar(255) DEFAULT NULL,
  `product_weight_vol` varchar(255) DEFAULT NULL,
  `contents` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `marketed_by_id` bigint(20) unsigned DEFAULT NULL,
  `marketed_by_name` varchar(255) DEFAULT NULL,
  `manufactured_by_ids` longtext DEFAULT NULL,
  `manufactured_by_names` longtext DEFAULT NULL,
  `manufactured_by_hidden` tinyint(4) NOT NULL DEFAULT 0,
  `import_by_ids` longtext DEFAULT NULL,
  `import_by_names` longtext DEFAULT NULL,
  `import_by_hidden` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `name` (`name`),
  KEY `tags` (`tags`(255)),
  KEY `unit_price` (`unit_price`),
  KEY `created_at` (`created_at`),
  KEY `products_group_id_fk` (`group_id`),
  KEY `idx_products_name` (`name`),
  KEY `idx_products_drug_role` (`drug_name`,`role_label`),
  KEY `idx_products_tags` (`tags`),
  KEY `idx_products_description` (`description`(255)),
  CONSTRAINT `products_group_id_fk` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `proxypay_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_type` varchar(20) NOT NULL,
  `reference_id` varchar(20) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `package_id` int(11) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `amount` double(25,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchase_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `serial_number` varchar(255) DEFAULT NULL,
  `order_date` varchar(255) DEFAULT NULL,
  `order_number` varchar(255) DEFAULT NULL,
  `invoice_date` varchar(255) DEFAULT NULL,
  `invoice_series` varchar(255) DEFAULT NULL,
  `invoice_number` varchar(255) DEFAULT NULL,
  `ac_number` varchar(255) DEFAULT NULL,
  `product_sku` varchar(255) DEFAULT NULL,
  `batch_number` varchar(255) DEFAULT NULL,
  `expiry_date` varchar(255) DEFAULT NULL,
  `quantity` varchar(255) DEFAULT NULL,
  `free` varchar(255) DEFAULT NULL,
  `sale_rate` varchar(255) DEFAULT NULL,
  `mrp_rate` varchar(255) DEFAULT NULL,
  `discount` varchar(255) DEFAULT NULL,
  `taxable_amount` varchar(255) DEFAULT NULL,
  `tax_code` varchar(255) DEFAULT NULL,
  `gst_percentage` varchar(255) DEFAULT NULL,
  `gst_amount` varchar(255) DEFAULT NULL,
  `final_amount` varchar(255) DEFAULT NULL,
  `sales_man_name` varchar(255) DEFAULT NULL,
  `sales_man_code` varchar(255) DEFAULT NULL,
  `case_value` varchar(255) DEFAULT NULL,
  `packing` varchar(255) DEFAULT NULL,
  `transport` varchar(255) DEFAULT NULL,
  `book_to` varchar(255) DEFAULT NULL,
  `lr_number` varchar(255) DEFAULT NULL,
  `lr_date` varchar(255) DEFAULT NULL,
  `late_by` varchar(255) DEFAULT NULL,
  `country` varchar(255) DEFAULT NULL,
  `state` varchar(255) DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `district` varchar(255) DEFAULT NULL,
  `pincode` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `purchase_history_ac_number_index` (`ac_number`),
  KEY `purchase_history_product_sku_index` (`product_sku`),
  KEY `purchase_history_sales_man_name_index` (`sales_man_name`),
  KEY `purchase_history_state_index` (`state`),
  KEY `purchase_history_city_index` (`city`),
  KEY `ph_order_date_idx` (`order_date`(20)),
  KEY `ph_serial_number_idx` (`serial_number`(64)),
  KEY `ph_invoice_number_idx` (`invoice_number`(64)),
  KEY `ph_order_number_idx` (`order_number`(64)),
  KEY `ph_sales_man_name_idx` (`sales_man_name`(100)),
  KEY `ph_sales_man_code_idx` (`sales_man_code`(64)),
  KEY `ph_lr_number_idx` (`lr_number`(64)),
  KEY `ph_state_city_idx` (`state`(64),`city`(64)),
  KEY `ph_report_filter_idx` (`order_date`(20),`product_sku`(100),`ac_number`(64)),
  KEY `ph_report_group_idx` (`ac_number`(64),`order_number`(64),`invoice_series`(32),`invoice_number`(64),`product_sku`(100),`batch_number`(64)),
  KEY `ph_report_sort_idx` (`order_number`(64),`invoice_number`(64),`product_sku`(100),`batch_number`(64))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `refund_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `order_detail_id` int(11) NOT NULL,
  `seller_id` int(11) NOT NULL,
  `seller_approval` int(11) NOT NULL DEFAULT 0,
  `admin_approval` int(11) NOT NULL DEFAULT 0,
  `refund_amount` double(8,2) NOT NULL DEFAULT 0.00,
  `reason` longtext DEFAULT NULL,
  `admin_seen` int(11) NOT NULL,
  `refund_status` int(11) NOT NULL DEFAULT 0,
  `reject_reason` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `request_docs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `type` enum('tender','bid') NOT NULL,
  `type_input` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `start_date` date NOT NULL,
  `expiry_date` date NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 0,
  `admin_note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(10) NOT NULL DEFAULT 'real',
  `product_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `custom_reviewer_name` varchar(100) DEFAULT NULL,
  `custom_reviewer_image` varchar(100) DEFAULT NULL,
  `rating` int(11) NOT NULL DEFAULT 0,
  `comment` mediumtext NOT NULL,
  `photos` varchar(191) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 1,
  `viewed` int(11) NOT NULL DEFAULT 0,
  `created_at_is_custom` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `role_id` bigint(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `guard_name` varchar(191) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sea_ports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `port_id` varchar(50) DEFAULT NULL,
  `country_id` int(10) unsigned DEFAULT NULL,
  `country` varchar(191) NOT NULL,
  `iso2` varchar(2) DEFAULT NULL,
  `iso3` varchar(3) DEFAULT NULL,
  `continent` varchar(191) DEFAULT NULL,
  `name` varchar(191) NOT NULL,
  `un_locode` varchar(10) DEFAULT NULL,
  `port_type` varchar(191) DEFAULT NULL,
  `terminal_type` varchar(191) DEFAULT NULL,
  `classification` varchar(191) DEFAULT NULL,
  `water_body` varchar(191) DEFAULT NULL,
  `ocean` varchar(191) DEFAULT NULL,
  `state_region` varchar(191) DEFAULT NULL,
  `latitude` decimal(10,6) DEFAULT NULL,
  `longitude` decimal(10,6) DEFAULT NULL,
  `nearest_airport` varchar(191) DEFAULT NULL,
  `customs_port` varchar(20) DEFAULT NULL,
  `export_supported` varchar(20) DEFAULT NULL,
  `import_supported` varchar(20) DEFAULT NULL,
  `container_supported` varchar(20) DEFAULT NULL,
  `bulk_cargo_supported` varchar(20) DEFAULT NULL,
  `liquid_cargo_supported` varchar(20) DEFAULT NULL,
  `ro_ro_supported` varchar(20) DEFAULT NULL,
  `cruise_supported` varchar(20) DEFAULT NULL,
  `ferry_supported` varchar(20) DEFAULT NULL,
  `fishing_supported` varchar(20) DEFAULT NULL,
  `ship_repair_supported` varchar(20) DEFAULT NULL,
  `authority_name` varchar(191) DEFAULT NULL,
  `authority_designation` varchar(191) DEFAULT NULL,
  `authority_mobile` varchar(30) DEFAULT NULL,
  `authority_whatsapp` varchar(30) DEFAULT NULL,
  `authority_email` varchar(191) DEFAULT NULL,
  `coordinator_name` varchar(191) DEFAULT NULL,
  `coordinator_designation` varchar(191) DEFAULT NULL,
  `coordinator_mobile` varchar(30) DEFAULT NULL,
  `coordinator_whatsapp` varchar(30) DEFAULT NULL,
  `coordinator_email` varchar(191) DEFAULT NULL,
  `authority_contact` text DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sea_ports_un_locode_unique` (`un_locode`),
  UNIQUE KEY `sea_ports_port_id_unique` (`port_id`),
  KEY `sea_ports_country_id_index` (`country_id`),
  KEY `sea_ports_iso2_index` (`iso2`),
  KEY `sea_ports_name_index` (`name`),
  KEY `sea_ports_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `searches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `query` varchar(1000) NOT NULL,
  `count` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `seller_withdraw_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `amount` double(20,2) DEFAULT NULL,
  `message` longtext DEFAULT NULL,
  `status` int(11) DEFAULT NULL,
  `viewed` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `sellers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `rating` double(3,2) NOT NULL DEFAULT 0.00,
  `num_of_reviews` int(11) NOT NULL DEFAULT 0,
  `num_of_sale` int(11) NOT NULL DEFAULT 0,
  `verification_status` int(11) NOT NULL DEFAULT 0,
  `verification_info` longtext DEFAULT NULL,
  `cash_on_delivery_status` int(11) NOT NULL DEFAULT 0,
  `admin_to_pay` double(20,2) NOT NULL DEFAULT 0.00,
  `bank_name` varchar(255) DEFAULT NULL,
  `bank_acc_name` varchar(200) DEFAULT NULL,
  `bank_acc_no` varchar(50) DEFAULT NULL,
  `bank_routing_no` int(11) DEFAULT NULL,
  `bank_payment_status` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `series_masters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `code` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `payment_type` varchar(50) DEFAULT NULL,
  `payment_type_custom` varchar(255) DEFAULT NULL,
  `total_bills` int(10) unsigned DEFAULT NULL,
  `from_bill_no` varchar(50) DEFAULT NULL,
  `to_bill_no` varchar(50) DEFAULT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `series_masters_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shipping_methods` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shops` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `name` varchar(200) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `sliders` longtext DEFAULT NULL,
  `top_banner` varchar(191) DEFAULT NULL,
  `banner_full_width_1` varchar(191) DEFAULT NULL,
  `banners_half_width` varchar(191) DEFAULT NULL,
  `banner_full_width_2` varchar(191) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `rating` double(3,2) NOT NULL DEFAULT 0.00,
  `num_of_reviews` int(11) NOT NULL DEFAULT 0,
  `num_of_sale` int(11) NOT NULL DEFAULT 0,
  `seller_package_id` int(11) DEFAULT NULL,
  `product_upload_limit` int(11) NOT NULL DEFAULT 0,
  `package_invalid_at` date DEFAULT NULL,
  `verification_status` int(11) NOT NULL DEFAULT 0,
  `verification_info` longtext DEFAULT NULL,
  `cash_on_delivery_status` int(11) NOT NULL DEFAULT 0,
  `admin_to_pay` double(20,2) NOT NULL DEFAULT 0.00,
  `facebook` varchar(255) DEFAULT NULL,
  `instagram` varchar(255) DEFAULT NULL,
  `google` varchar(255) DEFAULT NULL,
  `twitter` varchar(255) DEFAULT NULL,
  `youtube` varchar(255) DEFAULT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` text DEFAULT NULL,
  `pick_up_point_id` text DEFAULT NULL,
  `shipping_cost` double(20,2) NOT NULL DEFAULT 0.00,
  `commission_percentage` double(8,2) NOT NULL DEFAULT 0.00,
  `delivery_pickup_latitude` float(17,15) DEFAULT NULL,
  `delivery_pickup_longitude` float(17,15) DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `bank_acc_name` varchar(200) DEFAULT NULL,
  `bank_acc_no` varchar(50) DEFAULT NULL,
  `bank_routing_no` int(11) DEFAULT NULL,
  `bank_payment_status` int(11) NOT NULL DEFAULT 0,
  `top_banner_image` longtext DEFAULT NULL,
  `top_banner_link` longtext DEFAULT NULL,
  `slider_images` longtext DEFAULT NULL,
  `slider_links` longtext DEFAULT NULL,
  `banner_full_width_1_images` longtext DEFAULT NULL,
  `banner_full_width_1_links` longtext DEFAULT NULL,
  `banners_half_width_images` longtext DEFAULT NULL,
  `banners_half_width_links` longtext DEFAULT NULL,
  `banner_full_width_2_images` longtext DEFAULT NULL,
  `banner_full_width_2_links` longtext DEFAULT NULL,
  `custom_followers` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `size_chart_details` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `size_chart_id` int(11) NOT NULL,
  `measurement_point_id` int(11) NOT NULL,
  `attribute_value_id` int(11) NOT NULL,
  `inch_value` varchar(191) DEFAULT NULL,
  `cen_value` varchar(191) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `size_charts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `category_id` int(11) NOT NULL,
  `fit_type` varchar(191) DEFAULT NULL,
  `stretch_type` varchar(191) DEFAULT NULL,
  `photos` varchar(191) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `measurement_points` varchar(255) NOT NULL,
  `size_options` varchar(255) NOT NULL,
  `measurement_option` varchar(191) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `identifier` varchar(100) NOT NULL,
  `sms_body` longtext NOT NULL,
  `template_id` varchar(100) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `designation` varchar(255) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `display_email` varchar(191) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `aadhaar_card_no` varchar(12) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `pan_no` varchar(10) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `bank_details` text CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `bank_account_holder_name` varchar(191) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `bank_name` varchar(191) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `bank_branch_name` varchar(191) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `bank_account_number` varchar(34) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `bank_account_type` varchar(20) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `bank_ifsc_code` varchar(11) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `attendance_id` varchar(100) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `attachments` text CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `emergency_contact_name` varchar(191) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `emergency_contact_number` varchar(50) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `religion` varchar(100) CHARACTER SET utf8 COLLATE utf8_unicode_ci DEFAULT NULL,
  `anniversary_date` date DEFAULT NULL,
  `area_assignments` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `staff_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `states` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `country_id` int(11) NOT NULL,
  `status` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscribers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `tax_masters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(20) NOT NULL,
  `tax_code` varchar(20) NOT NULL,
  `description` varchar(1000) DEFAULT NULL,
  `purchase_tax` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `purchase_cgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `purchase_sgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `purchase_igst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `sale_same_as_purchase` tinyint(1) NOT NULL DEFAULT 1,
  `sale_tax` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `sale_cgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `sale_sgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `sale_igst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `purchase_ut_cgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `purchase_utgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `sale_ut_cgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `sale_utgst` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `hsn_code` varchar(50) DEFAULT NULL,
  `hs_code` varchar(50) DEFAULT NULL,
  `applied_on_category` text DEFAULT NULL,
  `applied_on_sku` text DEFAULT NULL,
  `applied_on_product` text DEFAULT NULL,
  `applied_on_variant` text DEFAULT NULL,
  `applied_on_group` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tax_masters_kind_index` (`kind`),
  KEY `tax_masters_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `taxes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `tax_status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 = Inactive, 1 = Active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `tbl_gift_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `gift_id` bigint(20) unsigned NOT NULL,
  `quantity` int(10) unsigned NOT NULL DEFAULT 1,
  `cost_snapshot` decimal(12,2) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `idempotency_key` varchar(255) NOT NULL,
  `processed_by` bigint(20) unsigned DEFAULT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  `refund_txn_id` bigint(20) unsigned DEFAULT NULL,
  `admin_note` text DEFAULT NULL,
  `meta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idempotency_key` (`idempotency_key`),
  KEY `idx_user_gift_status` (`user_id`,`gift_id`,`status`),
  KEY `idx_status_processed_at` (`status`,`processed_at`),
  KEY `fk_gift_requests_gift` (`gift_id`),
  CONSTRAINT `fk_gift_requests_gift` FOREIGN KEY (`gift_id`) REFERENCES `tbl_gifts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gift_requests_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tbl_gifts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `photos` text DEFAULT NULL,
  `thumbnail_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `cost` decimal(12,2) NOT NULL DEFAULT 0.00,
  `stock` int(10) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_active_stock` (`is_active`,`stock`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ticket_replies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `reply` longtext NOT NULL,
  `files` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `tickets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` bigint(20) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `details` longtext DEFAULT NULL,
  `files` longtext DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `viewed` int(11) NOT NULL DEFAULT 0,
  `client_viewed` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `gateway` varchar(255) DEFAULT NULL,
  `payment_type` varchar(255) DEFAULT NULL,
  `additional_content` text DEFAULT NULL,
  `mpesa_request` varchar(255) DEFAULT NULL,
  `mpesa_receipt` varchar(255) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

CREATE TABLE IF NOT EXISTS `translations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `lang` varchar(10) DEFAULT NULL,
  `lang_key` text DEFAULT NULL,
  `lang_value` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `transports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `mode` varchar(20) NOT NULL DEFAULT 'surface',
  `url` varchar(500) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`),
  KEY `created_by` (`created_by`),
  KEY `transports_mode_index` (`mode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `upload_folders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `parent_id` int(11) DEFAULT NULL,
  `name` varchar(190) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `upload_folders_parent_id` (`parent_id`),
  KEY `upload_folders_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `uploads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `file_original_name` varchar(255) DEFAULT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `disk` varchar(255) NOT NULL DEFAULT 'local',
  `user_id` int(11) DEFAULT NULL,
  `folder_id` int(11) DEFAULT NULL,
  `is_hidden` tinyint(1) NOT NULL DEFAULT 0,
  `file_size` int(11) DEFAULT NULL,
  `extension` varchar(10) DEFAULT NULL,
  `type` varchar(15) DEFAULT NULL,
  `external_link` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `uploads_folder_id` (`folder_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_coupons` (
  `user_id` int(11) NOT NULL,
  `coupon_id` int(11) NOT NULL,
  `coupon_code` varchar(255) NOT NULL,
  `min_buy` double(20,2) NOT NULL,
  `validation_days` int(11) NOT NULL,
  `discount` double(20,2) NOT NULL,
  `discount_type` varchar(20) NOT NULL,
  `expiry_date` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_details` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `crm_id` int(11) DEFAULT NULL,
  `opening_balance` decimal(20,3) NOT NULL DEFAULT 0.000,
  `record_file_no` varchar(191) DEFAULT NULL,
  `transport` varchar(155) DEFAULT NULL,
  `booked_to` varchar(255) DEFAULT NULL,
  `salesman` varchar(255) DEFAULT NULL,
  `dl_expiry` varchar(50) DEFAULT NULL,
  `dl1` varchar(255) DEFAULT NULL,
  `dl2` varchar(255) DEFAULT NULL,
  `type_option` varchar(255) DEFAULT NULL,
  `gst_no` varchar(100) DEFAULT NULL,
  `gst_no_file` longtext DEFAULT NULL,
  `iec_no` varchar(100) DEFAULT NULL,
  `iec_no_file` longtext DEFAULT NULL,
  `registration_date` date DEFAULT NULL,
  `const_of_business` varchar(255) DEFAULT NULL,
  `gstin_current_status` varchar(100) DEFAULT NULL,
  `uin_current_status` varchar(100) DEFAULT NULL,
  `con_person_name` varchar(255) DEFAULT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `customer_type` varchar(100) DEFAULT NULL,
  `current_status` varchar(50) DEFAULT NULL,
  `street_add_first_business` varchar(255) DEFAULT NULL,
  `street_add_sec_business` varchar(255) DEFAULT NULL,
  `locality_land_mark_business` varchar(255) DEFAULT NULL,
  `village_business` varchar(255) DEFAULT NULL,
  `post_business` varchar(100) DEFAULT NULL,
  `city_id_business` varchar(255) DEFAULT NULL,
  `district_business` varchar(100) DEFAULT NULL,
  `state_id_business` varchar(255) DEFAULT NULL,
  `pincode_business` varchar(20) DEFAULT NULL,
  `country_id_business` varchar(255) DEFAULT NULL,
  `country_code_business` varchar(10) DEFAULT NULL,
  `prim_mobile_no_business` varchar(20) DEFAULT NULL,
  `prim_mobile_no_business_meta` varchar(255) DEFAULT NULL,
  `alt_mobile_no_business` varchar(20) DEFAULT NULL,
  `alt_mobile_no_business_meta` varchar(255) DEFAULT NULL,
  `prim_whats_app_no_business` varchar(20) DEFAULT NULL,
  `prim_whats_app_no_business_meta` varchar(255) DEFAULT NULL,
  `prim_email_business` varchar(255) DEFAULT NULL,
  `alternate_whats_app_no_business` varchar(255) DEFAULT NULL,
  `alternate_whats_app_no_business_meta` varchar(255) DEFAULT NULL,
  `alt_email_business` varchar(255) DEFAULT NULL,
  `website_business` varchar(255) DEFAULT NULL,
  `business_instagram_id` varchar(255) DEFAULT NULL,
  `business_facebook_id` varchar(255) DEFAULT NULL,
  `business_linkedin_id` varchar(255) DEFAULT NULL,
  `bank_name_business` varchar(255) DEFAULT NULL,
  `account_no_business` varchar(50) DEFAULT NULL,
  `account_name_business` varchar(255) DEFAULT NULL,
  `account_type` text DEFAULT NULL,
  `account_type_custom` text DEFAULT NULL,
  `territory` text DEFAULT NULL,
  `territory_custom` text DEFAULT NULL,
  `international_tax_choice` text DEFAULT NULL,
  `branch_code_business` varchar(50) DEFAULT NULL,
  `branch_name_business` varchar(255) DEFAULT NULL,
  `branch_address_business` varchar(255) DEFAULT NULL,
  `ifsc_code_business` varchar(50) DEFAULT NULL,
  `micr_code_business` varchar(50) DEFAULT NULL,
  `ad_code_business` varchar(50) DEFAULT NULL,
  `aadhaar_no` varchar(20) DEFAULT NULL,
  `aadhaar_no_file` longtext DEFAULT NULL,
  `pan_no` varchar(20) DEFAULT NULL,
  `pan_no_file` longtext DEFAULT NULL,
  `passport_no` varchar(20) DEFAULT NULL,
  `passport_no_file` longtext DEFAULT NULL,
  `photo_file` longtext DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `father_name` varchar(255) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `religion` varchar(50) DEFAULT NULL,
  `anniversary` date DEFAULT NULL,
  `street_add_first` varchar(255) DEFAULT NULL,
  `street_add_sec` varchar(255) DEFAULT NULL,
  `locality_land_mark` varchar(255) DEFAULT NULL,
  `village` varchar(255) DEFAULT NULL,
  `post` varchar(100) DEFAULT NULL,
  `city_id` varchar(255) DEFAULT NULL,
  `district` varchar(100) DEFAULT NULL,
  `state_id` varchar(255) DEFAULT NULL,
  `pincode` varchar(20) DEFAULT NULL,
  `country_id` varchar(255) DEFAULT NULL,
  `country_code` varchar(10) DEFAULT NULL,
  `prim_mobile_no` varchar(20) DEFAULT NULL,
  `prim_mobile_no_meta` varchar(255) DEFAULT NULL,
  `alt_mobile_no` varchar(20) DEFAULT NULL,
  `alt_mobile_no_meta` varchar(255) DEFAULT NULL,
  `prim_whats_app_no` varchar(20) DEFAULT NULL,
  `prim_whats_app_no_meta` varchar(255) DEFAULT NULL,
  `alt_whats_app_no` varchar(20) DEFAULT NULL,
  `alt_whats_app_no_meta` varchar(255) DEFAULT NULL,
  `prim_email_personal` varchar(255) DEFAULT NULL,
  `alt_email_personal` varchar(255) DEFAULT NULL,
  `bank_name_personal` varchar(255) DEFAULT NULL,
  `account_no_personal` varchar(50) DEFAULT NULL,
  `account_name_personal` varchar(255) DEFAULT NULL,
  `branch_code_personal` varchar(50) DEFAULT NULL,
  `branch_name_personal` varchar(255) DEFAULT NULL,
  `branch_address_personal` varchar(255) DEFAULT NULL,
  `ifsc_code_personal` varchar(50) DEFAULT NULL,
  `micr_code_personal` varchar(50) DEFAULT NULL,
  `ad_code_personal` varchar(50) DEFAULT NULL,
  `d_l_no_1` varchar(100) DEFAULT NULL,
  `d_l_no_1_file` longtext DEFAULT NULL,
  `doctor_hospital_reg_no` varchar(100) DEFAULT NULL,
  `doctor_hospital_reg_no_file` longtext DEFAULT NULL,
  `d_l_no_2` varchar(100) DEFAULT NULL,
  `d_l_no_2_file` longtext DEFAULT NULL,
  `dairy_trust_ngo_reg_no` varchar(100) DEFAULT NULL,
  `dairy_trust_ngo_reg_no_file` longtext DEFAULT NULL,
  `d_l_no_3` varchar(100) DEFAULT NULL,
  `d_l_no_3_file` longtext DEFAULT NULL,
  `cc_mdl_reg_no` varchar(100) DEFAULT NULL,
  `cc_mdl_reg_no_file` longtext DEFAULT NULL,
  `other_reg_no` varchar(255) DEFAULT NULL,
  `other_reg_no_file` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `transport_id` bigint(20) unsigned DEFAULT NULL,
  `booked_to_id` bigint(20) unsigned DEFAULT NULL,
  `default_shipping_method` varchar(20) DEFAULT NULL,
  `default_transport_mode` varchar(20) DEFAULT NULL,
  `default_transport_surface_mode` varchar(20) DEFAULT NULL,
  `default_delivery_type` varchar(40) DEFAULT NULL,
  `cash_on_delivery` tinyint(1) NOT NULL DEFAULT 1,
  `free_shipping` tinyint(1) NOT NULL DEFAULT 0,
  `has_warranty` tinyint(1) NOT NULL DEFAULT 0,
  `refundable` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `ud_crm_id_idx` (`crm_id`),
  KEY `ud_company_name_idx` (`company_name`(100)),
  KEY `ud_user_id_idx` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `credit_days` int(11) DEFAULT NULL,
  `credit_status` enum('active','deactive') DEFAULT NULL,
  `credit_limit` int(11) DEFAULT 0,
  `referred_by` int(11) DEFAULT NULL,
  `provider` varchar(255) DEFAULT NULL,
  `provider_id` varchar(50) DEFAULT NULL,
  `refresh_token` text DEFAULT NULL,
  `access_token` longtext DEFAULT NULL,
  `user_type` varchar(20) NOT NULL DEFAULT 'customer',
  `type_option` varchar(255) DEFAULT NULL,
  `user_subtype` varchar(10) DEFAULT NULL COMMENT 'added new filed for customer subtype',
  `name` varchar(191) DEFAULT NULL,
  `email` varchar(191) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `verification_code` text DEFAULT NULL,
  `otp_code` int(11) DEFAULT NULL,
  `otp_sent_time` datetime DEFAULT NULL,
  `new_email_verificiation_code` text DEFAULT NULL,
  `password` varchar(191) DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `device_token` varchar(255) DEFAULT NULL,
  `avatar` varchar(256) DEFAULT NULL,
  `avatar_original` varchar(256) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `balance` double(20,2) NOT NULL DEFAULT 0.00,
  `banned` tinyint(4) NOT NULL DEFAULT 0,
  `referral_code` varchar(255) DEFAULT NULL,
  `customer_package_id` int(11) DEFAULT NULL,
  `remaining_uploads` int(11) DEFAULT 0,
  `address` longtext DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `state` varchar(255) DEFAULT NULL,
  `country` varchar(255) DEFAULT NULL,
  `postal_code` varchar(255) DEFAULT NULL,
  `gst_no` varchar(100) DEFAULT NULL,
  `iec_no` varchar(255) DEFAULT NULL,
  `aadhaar_no` varchar(255) DEFAULT NULL,
  `pan_no` varchar(255) DEFAULT NULL,
  `passport_no` varchar(255) DEFAULT NULL,
  `approval_status` int(11) NOT NULL DEFAULT 0,
  `note` longtext DEFAULT NULL,
  `step` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `credit_prepaid` decimal(20,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `wallets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `amount` double(20,2) NOT NULL,
  `transaction_type` varchar(255) NOT NULL DEFAULT 'recharge',
  `payment_method` varchar(255) DEFAULT NULL,
  `payment_details` longtext DEFAULT NULL,
  `reference_type` varchar(255) DEFAULT NULL,
  `reference_id` bigint(20) unsigned DEFAULT NULL,
  `meta` longtext DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `wallet_ref_tx_unique` (`user_id`,`transaction_type`,`reference_type`,`reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `warranties` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `text` varchar(100) NOT NULL,
  `logo` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `warranty_translations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `warranty_id` bigint(20) NOT NULL,
  `text` varchar(50) NOT NULL,
  `lang` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `wishlists` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `zones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `status` tinyint(1) NOT NULL COMMENT '0 = Inactive, 1 = Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
