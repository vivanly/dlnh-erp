/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `accessories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `accessories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `classification` varchar(255) DEFAULT NULL,
  `sku` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `unit` varchar(255) DEFAULT NULL,
  `scientific_name_reference` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `accessories_sku_unique` (`sku`),
  UNIQUE KEY `accessories_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `customers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `license_number` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customers_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `delivery_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `delivery_assignments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `vehicle_plate` varchar(30) NOT NULL,
  `driver_id` bigint(20) unsigned DEFAULT NULL,
  `driver_name` varchar(255) DEFAULT NULL,
  `driver_phone` varchar(30) DEFAULT NULL,
  `scheduled_date` date NOT NULL,
  `note` text DEFAULT NULL,
  `assigned_by` bigint(20) unsigned DEFAULT NULL,
  `shipped_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `fleet_trip_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `delivery_assignments_driver_id_foreign` (`driver_id`),
  KEY `delivery_assignments_assigned_by_foreign` (`assigned_by`),
  KEY `delivery_assignments_order_id_shipped_at_index` (`order_id`,`shipped_at`),
  KEY `delivery_assignments_fleet_trip_id_foreign` (`fleet_trip_id`),
  CONSTRAINT `delivery_assignments_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `delivery_assignments_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `delivery_assignments_fleet_trip_id_foreign` FOREIGN KEY (`fleet_trip_id`) REFERENCES `fleet_trips` (`id`),
  CONSTRAINT `delivery_assignments_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `departments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `code` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `departments_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `excipients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `excipients` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `classification` varchar(255) DEFAULT NULL,
  `sku` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `unit` varchar(255) DEFAULT NULL,
  `scientific_name_reference` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `excipients_sku_unique` (`sku`),
  UNIQUE KEY `excipients_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fleet_fuel_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_fuel_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` bigint(20) unsigned NOT NULL,
  `filled_on` date NOT NULL,
  `odometer_km` bigint(20) unsigned NOT NULL,
  `litres` decimal(12,3) NOT NULL,
  `unit_price` decimal(14,2) NOT NULL,
  `total_cost` decimal(16,2) NOT NULL,
  `note` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fleet_fuel_entries_created_by_foreign` (`created_by`),
  KEY `fleet_fuel_entries_vehicle_id_filled_on_index` (`vehicle_id`,`filled_on`),
  CONSTRAINT `fleet_fuel_entries_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fleet_fuel_entries_vehicle_id_foreign` FOREIGN KEY (`vehicle_id`) REFERENCES `fleet_vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fleet_services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_services` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` bigint(20) unsigned NOT NULL,
  `type` varchar(20) NOT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime NOT NULL,
  `description` varchar(255) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'planned',
  `cost` decimal(16,2) DEFAULT NULL,
  `odometer_km` bigint(20) unsigned DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fleet_services_created_by_foreign` (`created_by`),
  KEY `fleet_services_vehicle_id_starts_at_ends_at_index` (`vehicle_id`,`starts_at`,`ends_at`),
  CONSTRAINT `fleet_services_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fleet_services_vehicle_id_foreign` FOREIGN KEY (`vehicle_id`) REFERENCES `fleet_vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fleet_trips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_trips` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vehicle_id` bigint(20) unsigned NOT NULL,
  `driver_id` bigint(20) unsigned NOT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime NOT NULL,
  `stops` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'planned',
  `note` text DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fleet_trips_driver_id_foreign` (`driver_id`),
  KEY `fleet_trips_created_by_foreign` (`created_by`),
  KEY `fleet_trips_vehicle_id_starts_at_ends_at_index` (`vehicle_id`,`starts_at`,`ends_at`),
  CONSTRAINT `fleet_trips_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fleet_trips_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fleet_trips_vehicle_id_foreign` FOREIGN KEY (`vehicle_id`) REFERENCES `fleet_vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fleet_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_vehicles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `plate` varchar(30) NOT NULL,
  `name` varchar(255) NOT NULL,
  `driver_id` bigint(20) unsigned DEFAULT NULL,
  `odometer_km` bigint(20) unsigned NOT NULL DEFAULT 0,
  `inspection_due_date` date DEFAULT NULL,
  `maintenance_due_date` date DEFAULT NULL,
  `maintenance_due_km` bigint(20) unsigned DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fleet_vehicles_plate_unique` (`plate`),
  KEY `fleet_vehicles_driver_id_foreign` (`driver_id`),
  CONSTRAINT `fleet_vehicles_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `goods_receipt_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `goods_receipt_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `goods_receipt_id` bigint(20) unsigned NOT NULL,
  `purchase_order_item_id` bigint(20) unsigned NOT NULL,
  `herb_id` bigint(20) unsigned NOT NULL,
  `ordered_quantity` decimal(10,2) NOT NULL,
  `received_quantity` decimal(10,2) NOT NULL,
  `returned_quantity` decimal(10,2) NOT NULL DEFAULT 0.00,
  `return_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `goods_receipt_items_goods_receipt_id_foreign` (`goods_receipt_id`),
  KEY `goods_receipt_items_herb_id_foreign` (`herb_id`),
  KEY `goods_receipt_items_purchase_order_item_id_herb_id_index` (`purchase_order_item_id`,`herb_id`),
  CONSTRAINT `goods_receipt_items_goods_receipt_id_foreign` FOREIGN KEY (`goods_receipt_id`) REFERENCES `goods_receipts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `goods_receipt_items_herb_id_foreign` FOREIGN KEY (`herb_id`) REFERENCES `products` (`id`),
  CONSTRAINT `goods_receipt_items_purchase_order_item_id_foreign` FOREIGN KEY (`purchase_order_item_id`) REFERENCES `purchase_order_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `goods_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `goods_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_order_id` bigint(20) unsigned NOT NULL,
  `receipt_code` varchar(255) NOT NULL,
  `receipt_date` date NOT NULL,
  `receiver_id` bigint(20) unsigned NOT NULL,
  `qc_status` enum('pending','passed','failed','partially_passed') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `goods_receipts_receipt_code_unique` (`receipt_code`),
  KEY `goods_receipts_receiver_id_foreign` (`receiver_id`),
  KEY `goods_receipts_purchase_order_id_receipt_date_index` (`purchase_order_id`,`receipt_date`),
  CONSTRAINT `goods_receipts_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`),
  CONSTRAINT `goods_receipts_receiver_id_foreign` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ingredients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ingredients` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `classification` varchar(255) DEFAULT NULL,
  `sku` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `unit` varchar(255) DEFAULT NULL,
  `scientific_name_reference` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ingredients_sku_unique` (`sku`),
  UNIQUE KEY `ingredients_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `supplier_batch_id` bigint(20) unsigned DEFAULT NULL,
  `production_finished_batch_id` bigint(20) unsigned DEFAULT NULL,
  `movement_type` varchar(32) NOT NULL,
  `direction` varchar(8) NOT NULL,
  `quantity` decimal(15,4) NOT NULL,
  `unit` varchar(32) NOT NULL,
  `reference_type` varchar(64) DEFAULT NULL,
  `reference_id` bigint(20) unsigned DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inventory_movements_supplier_batch_id_foreign` (`supplier_batch_id`),
  KEY `inventory_movements_production_finished_batch_id_foreign` (`production_finished_batch_id`),
  KEY `inventory_movements_created_by_foreign` (`created_by`),
  KEY `inventory_movements_reference_type_reference_id_index` (`reference_type`,`reference_id`),
  KEY `inventory_movements_product_id_movement_type_created_at_index` (`product_id`,`movement_type`,`created_at`),
  CONSTRAINT `inventory_movements_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_movements_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `inventory_movements_production_finished_batch_id_foreign` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`),
  CONSTRAINT `inventory_movements_supplier_batch_id_foreign` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_label_deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_label_deliveries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `manual_label_print_id` bigint(20) unsigned NOT NULL,
  `quantity` int(10) unsigned NOT NULL,
  `kind` varchar(10) NOT NULL DEFAULT 'out',
  `received_by` varchar(255) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `delivered_by` bigint(20) unsigned DEFAULT NULL,
  `delivered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `manual_label_deliveries_manual_label_print_id_foreign` (`manual_label_print_id`),
  KEY `manual_label_deliveries_delivered_by_foreign` (`delivered_by`),
  CONSTRAINT `manual_label_deliveries_delivered_by_foreign` FOREIGN KEY (`delivered_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `manual_label_deliveries_manual_label_print_id_foreign` FOREIGN KEY (`manual_label_print_id`) REFERENCES `manual_label_prints` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_label_prints`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_label_prints` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `label_type` varchar(16) NOT NULL,
  `traditional_medicine_name` tinyint(1) NOT NULL DEFAULT 0,
  `product_name` varchar(255) NOT NULL,
  `batch` varchar(255) NOT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `mfg_date` varchar(32) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `exp_date` varchar(32) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `net_weight` varchar(64) DEFAULT NULL,
  `hide_net_weight` tinyint(1) NOT NULL DEFAULT 0,
  `registration` varchar(255) DEFAULT NULL,
  `standard` varchar(255) DEFAULT NULL,
  `storage` varchar(255) DEFAULT NULL,
  `qr_content` text DEFAULT NULL,
  `include_packaging_control` tinyint(1) NOT NULL DEFAULT 0,
  `packaging_controller` varchar(60) DEFAULT NULL,
  `packaging_performer` varchar(60) DEFAULT NULL,
  `watermark` tinyint(1) NOT NULL DEFAULT 0,
  `copies_count` int(10) unsigned NOT NULL,
  `delivered_count` int(10) unsigned NOT NULL DEFAULT 0,
  `returned_count` int(10) unsigned NOT NULL DEFAULT 0,
  `customer` varchar(255) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `order_code` varchar(32) DEFAULT NULL,
  `label_code` varchar(32) DEFAULT NULL,
  `printed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `manual_label_prints_printed_by_foreign` (`printed_by`),
  KEY `manual_label_prints_order_code_index` (`order_code`),
  KEY `manual_label_prints_label_code_index` (`label_code`),
  CONSTRAINT `manual_label_prints_printed_by_foreign` FOREIGN KEY (`printed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_label_production_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_label_production_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `label_code` varchar(32) NOT NULL,
  `order_date` date DEFAULT NULL,
  `production_order` varchar(64) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `batch` varchar(100) DEFAULT NULL,
  `mfg_date` date DEFAULT NULL,
  `exp_date` date DEFAULT NULL,
  `pack_spec` varchar(64) DEFAULT NULL,
  `quantity` varchar(64) DEFAULT NULL,
  `label_count` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label_type` varchar(16) DEFAULT NULL,
  `traditional_medicine_name` tinyint(1) DEFAULT NULL,
  `qr_content` text DEFAULT NULL,
  `storage` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `manual_label_production_orders_label_code_unique` (`label_code`),
  KEY `manual_label_production_orders_production_order_index` (`production_order`),
  KEY `manual_label_production_orders_name_index` (`name`),
  KEY `manual_label_production_orders_batch_index` (`batch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_label_products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_label_products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name_key` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `category` varchar(64) DEFAULT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `standard` varchar(255) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `registration` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `manual_label_products_name_key_unique` (`name_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manual_label_sequences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `manual_label_sequences` (
  `id` bigint(20) unsigned NOT NULL,
  `last_number` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material_lot_inspections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material_lot_inspections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `material_lot_id` bigint(20) unsigned NOT NULL,
  `checked_by` bigint(20) unsigned DEFAULT NULL,
  `result` varchar(24) NOT NULL,
  `note` text DEFAULT NULL,
  `checked_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `inspection_stage` varchar(255) NOT NULL DEFAULT 'qc_inspection',
  `detailed_findings` text DEFAULT NULL,
  `corrective_action` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `report_number` varchar(255) DEFAULT NULL,
  `report_date` date DEFAULT NULL,
  `report_file` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `material_lot_inspections_material_lot_id_foreign` (`material_lot_id`),
  KEY `material_lot_inspections_checked_by_foreign` (`checked_by`),
  CONSTRAINT `material_lot_inspections_checked_by_foreign` FOREIGN KEY (`checked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_lot_inspections_material_lot_id_foreign` FOREIGN KEY (`material_lot_id`) REFERENCES `material_lots` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material_lots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material_lots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_order_item_id` bigint(20) unsigned NOT NULL,
  `material_receipt_id` bigint(20) unsigned DEFAULT NULL,
  `material_type` varchar(255) NOT NULL,
  `material_id` bigint(20) unsigned NOT NULL,
  `quantity` decimal(15,4) NOT NULL,
  `unit` varchar(255) DEFAULT NULL,
  `batch_number` varchar(255) DEFAULT NULL,
  `mfg_date` date DEFAULT NULL,
  `exp_date` date DEFAULT NULL,
  `coa_file` varchar(255) DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'pending_qa',
  `temporary_location_code` varchar(255) DEFAULT NULL,
  `temporary_stored_at` timestamp NULL DEFAULT NULL,
  `temporary_stored_by` bigint(20) unsigned DEFAULT NULL,
  `received_by` bigint(20) unsigned DEFAULT NULL,
  `qc_by` bigint(20) unsigned DEFAULT NULL,
  `qc_at` timestamp NULL DEFAULT NULL,
  `qa_reviewed_at` timestamp NULL DEFAULT NULL,
  `qa_reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `qc_note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `stock_receipt_code` varchar(255) DEFAULT NULL,
  `stock_received_by` bigint(20) unsigned DEFAULT NULL,
  `stock_received_at` timestamp NULL DEFAULT NULL,
  `parent_lot_id` bigint(20) unsigned DEFAULT NULL,
  `qc_passed_quantity` decimal(15,4) DEFAULT NULL,
  `qc_failure_stage` varchar(32) DEFAULT NULL,
  `return_resolution` varchar(16) DEFAULT NULL,
  `return_decided_by` bigint(20) unsigned DEFAULT NULL,
  `return_decided_at` timestamp NULL DEFAULT NULL,
  `material_stock_receipt_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `material_lots_stock_receipt_code_unique` (`stock_receipt_code`),
  KEY `material_lots_purchase_order_item_id_foreign` (`purchase_order_item_id`),
  KEY `material_lots_received_by_foreign` (`received_by`),
  KEY `material_lots_qc_by_foreign` (`qc_by`),
  KEY `material_lots_temporary_stored_by_foreign` (`temporary_stored_by`),
  KEY `material_lots_qa_reviewed_by_foreign` (`qa_reviewed_by`),
  KEY `material_lots_material_receipt_id_foreign` (`material_receipt_id`),
  KEY `material_lots_stock_received_by_foreign` (`stock_received_by`),
  KEY `material_lots_parent_lot_id_foreign` (`parent_lot_id`),
  KEY `material_lots_return_decided_by_foreign` (`return_decided_by`),
  KEY `material_lots_material_stock_receipt_id_foreign` (`material_stock_receipt_id`),
  CONSTRAINT `material_lots_material_receipt_id_foreign` FOREIGN KEY (`material_receipt_id`) REFERENCES `material_receipts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_lots_material_stock_receipt_id_foreign` FOREIGN KEY (`material_stock_receipt_id`) REFERENCES `material_stock_receipts` (`id`),
  CONSTRAINT `material_lots_parent_lot_id_foreign` FOREIGN KEY (`parent_lot_id`) REFERENCES `material_lots` (`id`),
  CONSTRAINT `material_lots_purchase_order_item_id_foreign` FOREIGN KEY (`purchase_order_item_id`) REFERENCES `purchase_order_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `material_lots_qa_reviewed_by_foreign` FOREIGN KEY (`qa_reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_lots_qc_by_foreign` FOREIGN KEY (`qc_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_lots_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_lots_return_decided_by_foreign` FOREIGN KEY (`return_decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_lots_stock_received_by_foreign` FOREIGN KEY (`stock_received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_lots_temporary_stored_by_foreign` FOREIGN KEY (`temporary_stored_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `receipt_code` varchar(255) DEFAULT NULL,
  `purchase_order_id` bigint(20) unsigned NOT NULL,
  `received_by` bigint(20) unsigned DEFAULT NULL,
  `preliminary_qa_by` bigint(20) unsigned DEFAULT NULL,
  `preliminary_qc_by` bigint(20) unsigned DEFAULT NULL,
  `preliminary_note` text DEFAULT NULL,
  `received_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `material_receipts_receipt_code_unique` (`receipt_code`),
  KEY `material_receipts_purchase_order_id_foreign` (`purchase_order_id`),
  KEY `material_receipts_received_by_foreign` (`received_by`),
  KEY `material_receipts_preliminary_qa_by_foreign` (`preliminary_qa_by`),
  KEY `material_receipts_preliminary_qc_by_foreign` (`preliminary_qc_by`),
  CONSTRAINT `material_receipts_preliminary_qa_by_foreign` FOREIGN KEY (`preliminary_qa_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_receipts_preliminary_qc_by_foreign` FOREIGN KEY (`preliminary_qc_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_receipts_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`),
  CONSTRAINT `material_receipts_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material_stock_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material_stock_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `material_type` varchar(30) NOT NULL,
  `material_id` bigint(20) unsigned NOT NULL,
  `movement_type` varchar(30) NOT NULL,
  `direction` varchar(10) NOT NULL,
  `quantity` decimal(14,4) NOT NULL,
  `unit` varchar(30) DEFAULT NULL,
  `batch_number` varchar(255) DEFAULT NULL,
  `mfg_date` date DEFAULT NULL,
  `exp_date` date DEFAULT NULL,
  `purchase_order_item_id` bigint(20) unsigned DEFAULT NULL,
  `order_item_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `reference_type` varchar(100) DEFAULT NULL,
  `reference_id` bigint(20) unsigned DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `material_receipt_id` bigint(20) unsigned DEFAULT NULL,
  `material_lot_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `material_stock_movements_purchase_order_item_id_foreign` (`purchase_order_item_id`),
  KEY `material_stock_movements_order_item_id_foreign` (`order_item_id`),
  KEY `material_stock_movements_user_id_foreign` (`user_id`),
  KEY `material_stock_movements_material_type_material_id_index` (`material_type`,`material_id`),
  KEY `material_stock_movements_material_receipt_id_foreign` (`material_receipt_id`),
  KEY `material_stock_movements_material_lot_id_foreign` (`material_lot_id`),
  KEY `material_stock_movement_reference_idx` (`reference_type`,`reference_id`),
  CONSTRAINT `material_stock_movements_material_lot_id_foreign` FOREIGN KEY (`material_lot_id`) REFERENCES `material_lots` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_stock_movements_material_receipt_id_foreign` FOREIGN KEY (`material_receipt_id`) REFERENCES `material_receipts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_stock_movements_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_stock_movements_purchase_order_item_id_foreign` FOREIGN KEY (`purchase_order_item_id`) REFERENCES `purchase_order_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `material_stock_movements_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `material_stock_receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `material_stock_receipts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `receipt_code` varchar(255) NOT NULL,
  `purchase_order_id` bigint(20) unsigned NOT NULL,
  `received_by` bigint(20) unsigned DEFAULT NULL,
  `received_at` timestamp NULL DEFAULT NULL,
  `is_historical_group` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `material_stock_receipts_receipt_code_unique` (`receipt_code`),
  KEY `material_stock_receipts_purchase_order_id_foreign` (`purchase_order_id`),
  KEY `material_stock_receipts_received_by_foreign` (`received_by`),
  CONSTRAINT `material_stock_receipts_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`),
  CONSTRAINT `material_stock_receipts_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned DEFAULT NULL,
  `raw_material_id` bigint(20) unsigned DEFAULT NULL,
  `quantity` decimal(12,2) NOT NULL,
  `packaging_spec` varchar(255) DEFAULT NULL,
  `finished_quantity` decimal(12,2) DEFAULT NULL,
  `ppcb_id` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `actual_quantity` decimal(12,2) DEFAULT NULL,
  `packed_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `warehouse_stock_available_quantity` decimal(12,4) DEFAULT NULL,
  `warehouse_stock_confirmed_quantity` decimal(12,4) DEFAULT NULL,
  `raw_material_packed_lots` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`raw_material_packed_lots`)),
  PRIMARY KEY (`id`),
  KEY `order_items_product_id_foreign` (`product_id`),
  KEY `order_items_ppcb_id_foreign` (`ppcb_id`),
  KEY `order_items_order_id_product_id_index` (`order_id`,`product_id`),
  CONSTRAINT `order_items_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_ppcb_id_foreign` FOREIGN KEY (`ppcb_id`) REFERENCES `ppcb` (`id`) ON DELETE SET NULL,
  CONSTRAINT `order_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_code` varchar(255) NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `order_type` varchar(255) NOT NULL,
  `order_date` date NOT NULL,
  `delivery_date` date NOT NULL,
  `province_city` varchar(255) NOT NULL,
  `contact_person` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'draft',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `warehouse_confirmed_at` timestamp NULL DEFAULT NULL,
  `warehouse_packed_at` timestamp NULL DEFAULT NULL,
  `qa_confirmed_at` timestamp NULL DEFAULT NULL,
  `warehouse_stock_checked_at` timestamp NULL DEFAULT NULL,
  `sales_approved_at` timestamp NULL DEFAULT NULL,
  `sales_approved_by` bigint(20) unsigned DEFAULT NULL,
  `sales_rejection_reason` text DEFAULT NULL,
  `production_plan_approved_at` timestamp NULL DEFAULT NULL,
  `production_plan_approved_by` bigint(20) unsigned DEFAULT NULL,
  `production_plan_rejection_reason` text DEFAULT NULL,
  `production_packaged_at` timestamp NULL DEFAULT NULL,
  `production_packaged_by` bigint(20) unsigned DEFAULT NULL,
  `warehouse_stock_checked_by` bigint(20) unsigned DEFAULT NULL,
  `delivery_confirmed_at` timestamp NULL DEFAULT NULL,
  `delivery_confirmed_by` bigint(20) unsigned DEFAULT NULL,
  `delivery_issue_note` text DEFAULT NULL,
  `delivery_issue_reported_at` timestamp NULL DEFAULT NULL,
  `locked_at` timestamp NULL DEFAULT NULL,
  `locked_by` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `orders_order_code_unique` (`order_code`),
  KEY `orders_customer_id_foreign` (`customer_id`),
  KEY `orders_sales_approved_user_fk` (`sales_approved_by`),
  KEY `orders_production_plan_approved_by_foreign` (`production_plan_approved_by`),
  KEY `orders_production_packaged_by_foreign` (`production_packaged_by`),
  KEY `orders_warehouse_stock_checked_by_foreign` (`warehouse_stock_checked_by`),
  KEY `orders_delivery_confirmed_by_foreign` (`delivery_confirmed_by`),
  KEY `orders_locked_by_foreign` (`locked_by`),
  CONSTRAINT `orders_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `orders_delivery_confirmed_by_foreign` FOREIGN KEY (`delivery_confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_locked_by_foreign` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_production_packaged_by_foreign` FOREIGN KEY (`production_packaged_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_production_plan_approved_by_foreign` FOREIGN KEY (`production_plan_approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_sales_approved_user_fk` FOREIGN KEY (`sales_approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orders_warehouse_stock_checked_by_foreign` FOREIGN KEY (`warehouse_stock_checked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `packaging_materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `packaging_materials` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `classification` varchar(255) DEFAULT NULL,
  `sku` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `unit` varchar(255) DEFAULT NULL,
  `scientific_name_reference` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `packaging_materials_sku_unique` (`sku`),
  UNIQUE KEY `packaging_materials_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ppcb`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ppcb` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ma` varchar(255) NOT NULL,
  `ten_ppcb` varchar(255) NOT NULL,
  `chi_tiet_ppcb` text DEFAULT NULL,
  `ghi_chu` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ppcb_ma_unique` (`ma`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_bom_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_bom_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_bom_id` bigint(20) unsigned NOT NULL,
  `component_product_id` bigint(20) unsigned DEFAULT NULL,
  `component_type` varchar(255) DEFAULT NULL,
  `component_id` bigint(20) unsigned DEFAULT NULL,
  `quantity` decimal(15,4) NOT NULL,
  `unit` varchar(32) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_bom_items_component_product_id_foreign` (`component_product_id`),
  KEY `product_bom_items_product_bom_id_component_product_id_index` (`product_bom_id`,`component_product_id`),
  KEY `product_bom_items_component_idx` (`component_type`,`component_id`),
  CONSTRAINT `product_bom_items_component_product_id_foreign` FOREIGN KEY (`component_product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `product_bom_items_product_bom_id_foreign` FOREIGN KEY (`product_bom_id`) REFERENCES `product_boms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_boms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_boms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `version` int(10) unsigned NOT NULL DEFAULT 1,
  `output_quantity` decimal(15,4) NOT NULL DEFAULT 1.0000,
  `output_unit` varchar(32) NOT NULL,
  `yield_rate` decimal(8,5) NOT NULL DEFAULT 1.00000,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `status` varchar(32) NOT NULL DEFAULT 'approved',
  `submitted_by` bigint(20) unsigned DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_boms_product_id_version_unique` (`product_id`,`version`),
  KEY `product_boms_product_id_is_active_index` (`product_id`,`is_active`),
  KEY `product_boms_submitted_by_foreign` (`submitted_by`),
  KEY `product_boms_approved_by_foreign` (`approved_by`),
  KEY `product_boms_product_id_status_index` (`product_id`,`status`),
  CONSTRAINT `product_boms_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_boms_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `product_boms_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_quality_standards`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_quality_standards` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `standard_type` varchar(255) NOT NULL,
  `indicator` varchar(255) NOT NULL,
  `requirement` text NOT NULL,
  `method` text NOT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_quality_standards_product_id_standard_type_index` (`product_id`,`standard_type`),
  CONSTRAINT `product_quality_standards_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_regulatory_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_regulatory_documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `document_type` varchar(20) NOT NULL,
  `document_number` varchar(255) NOT NULL,
  `document_date` date NOT NULL,
  `document_form` varchar(80) NOT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `prd_type_number_unique` (`document_type`,`document_number`),
  KEY `prd_product_type_index` (`product_id`,`document_type`),
  CONSTRAINT `product_regulatory_documents_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_storage_methods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_storage_methods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `storage_method` text NOT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_storage_methods_product_id_index` (`product_id`),
  CONSTRAINT `product_storage_methods_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `product_unit_conversions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_unit_conversions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `unit` varchar(32) NOT NULL,
  `to_base_factor` decimal(20,10) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_unit_conversions_product_id_unit_unique` (`product_id`,`unit`),
  CONSTRAINT `product_unit_conversions_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_batch_code_histories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_batch_code_histories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_finished_batch_id` bigint(20) unsigned NOT NULL,
  `old_batch_number` varchar(255) NOT NULL,
  `new_batch_number` varchar(255) NOT NULL,
  `changed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `prod_batch_code_hist_batch_fk` (`production_finished_batch_id`),
  KEY `production_batch_code_histories_changed_by_foreign` (`changed_by`),
  CONSTRAINT `prod_batch_code_hist_batch_fk` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_batch_code_histories_changed_by_foreign` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_batch_inputs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_batch_inputs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_finished_batch_id` bigint(20) unsigned NOT NULL,
  `production_material_lot_id` bigint(20) unsigned NOT NULL,
  `consumed_quantity` decimal(15,4) NOT NULL,
  `unit` varchar(32) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `prod_batch_inputs_finished_lot_unique` (`production_finished_batch_id`,`production_material_lot_id`),
  KEY `production_batch_inputs_production_material_lot_id_foreign` (`production_material_lot_id`),
  CONSTRAINT `production_batch_inputs_production_finished_batch_id_foreign` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_batch_inputs_production_material_lot_id_foreign` FOREIGN KEY (`production_material_lot_id`) REFERENCES `production_material_lots` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_finished_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_finished_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_order_id` bigint(20) unsigned DEFAULT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `batch_number` varchar(255) NOT NULL,
  `provisional_batch_number` varchar(255) DEFAULT NULL,
  `planned_quantity` decimal(15,4) DEFAULT NULL,
  `initial_quantity` decimal(15,4) NOT NULL,
  `current_quantity` decimal(15,4) NOT NULL,
  `pending_warehouse_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `unit` varchar(32) NOT NULL,
  `mfg_date` date DEFAULT NULL,
  `exp_date` date DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `received_by` bigint(20) unsigned DEFAULT NULL,
  `qa_approved_at` timestamp NULL DEFAULT NULL,
  `qa_approved_by` bigint(20) unsigned DEFAULT NULL,
  `qc_test_report` varchar(255) DEFAULT NULL,
  `qc_date` date DEFAULT NULL,
  `qc_test_report_file` varchar(255) DEFAULT NULL,
  `qc_result` varchar(16) DEFAULT NULL,
  `qc_approved_at` timestamp NULL DEFAULT NULL,
  `qc_approved_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `warehouse_received_at` timestamp NULL DEFAULT NULL,
  `warehouse_received_by` bigint(20) unsigned DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `ppcb_id` bigint(20) unsigned DEFAULT NULL,
  `license_number` varchar(255) DEFAULT NULL,
  `batch_number_assigned_at` timestamp NULL DEFAULT NULL,
  `batch_number_assigned_by` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `production_finished_batches_batch_number_unique` (`batch_number`),
  KEY `production_finished_batches_received_by_foreign` (`received_by`),
  KEY `production_finished_batches_product_id_status_exp_date_index` (`product_id`,`status`,`exp_date`),
  KEY `production_finished_batches_qa_approved_by_foreign` (`qa_approved_by`),
  KEY `prod_finished_recv_user_fk` (`warehouse_received_by`),
  KEY `production_finished_batches_production_order_id_foreign` (`production_order_id`),
  KEY `production_finished_batches_ppcb_id_foreign` (`ppcb_id`),
  KEY `production_finished_batches_batch_number_assigned_by_foreign` (`batch_number_assigned_by`),
  KEY `production_finished_batches_qc_approved_by_foreign` (`qc_approved_by`),
  CONSTRAINT `prod_finished_recv_user_fk` FOREIGN KEY (`warehouse_received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_finished_batches_batch_number_assigned_by_foreign` FOREIGN KEY (`batch_number_assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_finished_batches_ppcb_id_foreign` FOREIGN KEY (`ppcb_id`) REFERENCES `ppcb` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_finished_batches_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `production_finished_batches_production_order_id_foreign` FOREIGN KEY (`production_order_id`) REFERENCES `production_orders` (`id`),
  CONSTRAINT `production_finished_batches_qa_approved_by_foreign` FOREIGN KEY (`qa_approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_finished_batches_qc_approved_by_foreign` FOREIGN KEY (`qc_approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_finished_batches_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_label_deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_label_deliveries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_label_print_id` bigint(20) unsigned NOT NULL,
  `quantity` int(10) unsigned NOT NULL,
  `kind` varchar(8) NOT NULL DEFAULT 'out',
  `received_by` varchar(255) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `delivered_by` bigint(20) unsigned DEFAULT NULL,
  `delivered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `production_label_deliveries_production_label_print_id_foreign` (`production_label_print_id`),
  KEY `production_label_deliveries_delivered_by_foreign` (`delivered_by`),
  CONSTRAINT `production_label_deliveries_delivered_by_foreign` FOREIGN KEY (`delivered_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_label_deliveries_production_label_print_id_foreign` FOREIGN KEY (`production_label_print_id`) REFERENCES `production_label_prints` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_label_packagings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_label_packagings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_label_request_line_id` bigint(20) unsigned NOT NULL,
  `quantity` int(10) unsigned NOT NULL,
  `packaged_by` bigint(20) unsigned DEFAULT NULL,
  `packaged_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pl_pack_request_line_fk` (`production_label_request_line_id`),
  KEY `production_label_packagings_packaged_by_foreign` (`packaged_by`),
  CONSTRAINT `pl_pack_request_line_fk` FOREIGN KEY (`production_label_request_line_id`) REFERENCES `production_label_request_lines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_label_packagings_packaged_by_foreign` FOREIGN KEY (`packaged_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_label_prints`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_label_prints` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_label_request_line_id` bigint(20) unsigned NOT NULL,
  `copies_count` int(10) unsigned NOT NULL,
  `label_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`label_data`)),
  `printed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pl_prints_request_line_fk` (`production_label_request_line_id`),
  KEY `production_label_prints_printed_by_foreign` (`printed_by`),
  CONSTRAINT `pl_prints_request_line_fk` FOREIGN KEY (`production_label_request_line_id`) REFERENCES `production_label_request_lines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_label_prints_printed_by_foreign` FOREIGN KEY (`printed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_label_request_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_label_request_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_label_request_id` bigint(20) unsigned NOT NULL,
  `pack_spec` varchar(64) NOT NULL,
  `labels_requested` int(10) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pl_request_lines_request_fk` (`production_label_request_id`),
  CONSTRAINT `pl_request_lines_request_fk` FOREIGN KEY (`production_label_request_id`) REFERENCES `production_label_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_label_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_label_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_order_id` bigint(20) unsigned NOT NULL,
  `requested_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `production_label_requests_requested_by_foreign` (`requested_by`),
  KEY `production_label_requests_production_order_id_created_at_index` (`production_order_id`,`created_at`),
  CONSTRAINT `production_label_requests_production_order_id_foreign` FOREIGN KEY (`production_order_id`) REFERENCES `production_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_label_requests_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_makeup_plan_demands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_makeup_plan_demands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_makeup_plan_line_id` bigint(20) unsigned NOT NULL,
  `order_item_id` bigint(20) unsigned NOT NULL,
  `planned_quantity` decimal(15,4) NOT NULL,
  `allocated_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `makeup_demands_line_item_unique` (`production_makeup_plan_line_id`,`order_item_id`),
  KEY `production_makeup_plan_demands_order_item_id_foreign` (`order_item_id`),
  CONSTRAINT `makeup_demands_line_fk` FOREIGN KEY (`production_makeup_plan_line_id`) REFERENCES `production_makeup_plan_lines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_makeup_plan_demands_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_makeup_plan_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_makeup_plan_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_makeup_plan_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `ppcb_id` bigint(20) unsigned DEFAULT NULL,
  `planned_quantity` decimal(15,4) NOT NULL,
  `unit` varchar(32) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `makeup_plan_lines_plan_product_unique` (`production_makeup_plan_id`,`product_id`),
  KEY `production_makeup_plan_lines_product_id_foreign` (`product_id`),
  KEY `production_makeup_plan_lines_ppcb_id_foreign` (`ppcb_id`),
  CONSTRAINT `makeup_lines_plan_fk` FOREIGN KEY (`production_makeup_plan_id`) REFERENCES `production_makeup_plans` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_makeup_plan_lines_ppcb_id_foreign` FOREIGN KEY (`ppcb_id`) REFERENCES `ppcb` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_makeup_plan_lines_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_makeup_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_makeup_plans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `plan_code` varchar(255) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending_approval',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `production_makeup_plans_plan_code_unique` (`plan_code`),
  KEY `production_makeup_plans_created_by_foreign` (`created_by`),
  KEY `production_makeup_plans_approved_by_foreign` (`approved_by`),
  KEY `production_makeup_plans_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `production_makeup_plans_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_makeup_plans_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_material_lots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_material_lots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_order_material_id` bigint(20) unsigned NOT NULL,
  `supplier_batch_id` bigint(20) unsigned DEFAULT NULL,
  `batch_number` varchar(255) DEFAULT NULL,
  `allocated_quantity` decimal(15,4) NOT NULL,
  `issued_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `issued_at` timestamp NULL DEFAULT NULL,
  `assigned_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `returned_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `reported_returned_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `material_lot_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `production_material_lots_production_order_material_id_foreign` (`production_order_material_id`),
  KEY `production_material_lots_supplier_batch_id_foreign` (`supplier_batch_id`),
  KEY `production_material_lots_assigned_by_foreign` (`assigned_by`),
  KEY `production_material_lots_material_lot_id_foreign` (`material_lot_id`),
  CONSTRAINT `production_material_lots_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_material_lots_material_lot_id_foreign` FOREIGN KEY (`material_lot_id`) REFERENCES `material_lots` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_material_lots_production_order_material_id_foreign` FOREIGN KEY (`production_order_material_id`) REFERENCES `production_order_materials` (`id`) ON DELETE CASCADE,
  CONSTRAINT `production_material_lots_supplier_batch_id_foreign` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_monthly_plan_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_monthly_plan_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_monthly_plan_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `ppcb_id` bigint(20) unsigned DEFAULT NULL,
  `product_bom_id` bigint(20) unsigned DEFAULT NULL,
  `planned_quantity` decimal(15,4) NOT NULL,
  `unit` varchar(32) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `monthly_plan_product_unique` (`production_monthly_plan_id`,`product_id`),
  KEY `production_monthly_plan_lines_product_id_foreign` (`product_id`),
  KEY `production_monthly_plan_lines_product_bom_id_foreign` (`product_bom_id`),
  KEY `production_monthly_plan_lines_ppcb_id_foreign` (`ppcb_id`),
  CONSTRAINT `production_monthly_plan_lines_ppcb_id_foreign` FOREIGN KEY (`ppcb_id`) REFERENCES `ppcb` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_monthly_plan_lines_product_bom_id_foreign` FOREIGN KEY (`product_bom_id`) REFERENCES `product_boms` (`id`),
  CONSTRAINT `production_monthly_plan_lines_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `production_monthly_plan_lines_production_monthly_plan_id_foreign` FOREIGN KEY (`production_monthly_plan_id`) REFERENCES `production_monthly_plans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_monthly_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_monthly_plans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `plan_month` date NOT NULL,
  `status` varchar(24) NOT NULL DEFAULT 'draft',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `production_monthly_plans_plan_month_unique` (`plan_month`),
  KEY `production_monthly_plans_created_by_foreign` (`created_by`),
  KEY `production_monthly_plans_approved_by_foreign` (`approved_by`),
  CONSTRAINT `production_monthly_plans_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_monthly_plans_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_order_batch_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_order_batch_allocations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_order_id` bigint(20) unsigned NOT NULL,
  `production_finished_batch_id` bigint(20) unsigned NOT NULL,
  `quantity` decimal(15,4) NOT NULL,
  `received_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `is_receipt_linked` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `po_batch_allocation_unique` (`production_order_id`,`production_finished_batch_id`),
  KEY `po_batch_allocation_lookup_idx` (`production_finished_batch_id`,`production_order_id`),
  CONSTRAINT `po_batch_alloc_batch_fk` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `po_batch_alloc_order_fk` FOREIGN KEY (`production_order_id`) REFERENCES `production_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_order_materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_order_materials` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_order_id` bigint(20) unsigned NOT NULL,
  `product_bom_item_id` bigint(20) unsigned DEFAULT NULL,
  `product_id` bigint(20) unsigned DEFAULT NULL,
  `material_type` varchar(30) DEFAULT NULL,
  `material_id` bigint(20) unsigned DEFAULT NULL,
  `required_quantity` decimal(15,4) NOT NULL,
  `issued_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `unit` varchar(32) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `consumed_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  PRIMARY KEY (`id`),
  KEY `production_order_materials_product_bom_item_id_foreign` (`product_bom_item_id`),
  KEY `production_order_materials_product_id_foreign` (`product_id`),
  KEY `prod_order_materials_order_product_idx` (`production_order_id`,`product_id`),
  KEY `prod_order_materials_catalog_idx` (`production_order_id`,`material_type`,`material_id`),
  CONSTRAINT `production_order_materials_product_bom_item_id_foreign` FOREIGN KEY (`product_bom_item_id`) REFERENCES `product_bom_items` (`id`),
  CONSTRAINT `production_order_materials_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `production_order_materials_production_order_id_foreign` FOREIGN KEY (`production_order_id`) REFERENCES `production_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `production_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `production_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `production_code` varchar(255) NOT NULL,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `order_item_id` bigint(20) unsigned DEFAULT NULL,
  `production_monthly_plan_line_id` bigint(20) unsigned DEFAULT NULL,
  `production_makeup_plan_line_id` bigint(20) unsigned DEFAULT NULL,
  `product_bom_id` bigint(20) unsigned DEFAULT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `planned_quantity` decimal(15,4) NOT NULL,
  `provisional_batch_number` varchar(255) DEFAULT NULL,
  `actual_quantity` decimal(15,4) DEFAULT NULL,
  `pending_finished_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `unit` varchar(32) NOT NULL,
  `yield_rate` decimal(8,5) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'planned',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `materials_issued_at` timestamp NULL DEFAULT NULL,
  `production_started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `production_reported_at` timestamp NULL DEFAULT NULL,
  `production_reported_by` bigint(20) unsigned DEFAULT NULL,
  `warehouse_confirmed_at` timestamp NULL DEFAULT NULL,
  `warehouse_confirmed_by` bigint(20) unsigned DEFAULT NULL,
  `packaging_loss_quantity` decimal(12,4) NOT NULL DEFAULT 0.0000,
  `packaging_loss_reason` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `production_orders_production_code_unique` (`production_code`),
  KEY `production_orders_product_bom_id_foreign` (`product_bom_id`),
  KEY `production_orders_product_id_foreign` (`product_id`),
  KEY `production_orders_created_by_foreign` (`created_by`),
  KEY `production_orders_order_id_status_index` (`order_id`,`status`),
  KEY `production_orders_order_item_id_foreign` (`order_item_id`),
  KEY `production_orders_production_monthly_plan_line_id_foreign` (`production_monthly_plan_line_id`),
  KEY `production_orders_production_reported_by_foreign` (`production_reported_by`),
  KEY `production_orders_warehouse_confirmed_by_foreign` (`warehouse_confirmed_by`),
  KEY `production_orders_production_makeup_plan_line_id_foreign` (`production_makeup_plan_line_id`),
  CONSTRAINT `production_orders_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_orders_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `production_orders_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`),
  CONSTRAINT `production_orders_product_bom_id_foreign` FOREIGN KEY (`product_bom_id`) REFERENCES `product_boms` (`id`),
  CONSTRAINT `production_orders_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `production_orders_production_makeup_plan_line_id_foreign` FOREIGN KEY (`production_makeup_plan_line_id`) REFERENCES `production_makeup_plan_lines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_orders_production_monthly_plan_line_id_foreign` FOREIGN KEY (`production_monthly_plan_line_id`) REFERENCES `production_monthly_plan_lines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_orders_production_reported_by_foreign` FOREIGN KEY (`production_reported_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `production_orders_warehouse_confirmed_by_foreign` FOREIGN KEY (`warehouse_confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `raw_material_id` bigint(20) unsigned DEFAULT NULL,
  `classification` varchar(255) DEFAULT NULL,
  `sku` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `ppcb_id` bigint(20) unsigned DEFAULT NULL,
  `unit` varchar(255) DEFAULT NULL,
  `scientific_name_reference` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `gtin` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `products_sku_unique` (`sku`),
  UNIQUE KEY `products_slug_unique` (`slug`),
  UNIQUE KEY `products_gtin_unique` (`gtin`),
  KEY `products_ppcb_id_foreign` (`ppcb_id`),
  CONSTRAINT `products_ppcb_id_foreign` FOREIGN KEY (`ppcb_id`) REFERENCES `ppcb` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `purchase_order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_order_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `purchase_order_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned DEFAULT NULL,
  `material_type` varchar(30) DEFAULT NULL,
  `material_id` bigint(20) unsigned DEFAULT NULL,
  `quantity` decimal(12,2) NOT NULL,
  `received_quantity` decimal(12,2) NOT NULL DEFAULT 0.00,
  `unit` varchar(255) NOT NULL,
  `unit_price` decimal(15,2) NOT NULL,
  `total_price` decimal(15,2) NOT NULL,
  `batch_number` varchar(255) DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `coa_reference` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `purchase_order_items_product_id_foreign` (`product_id`),
  KEY `purchase_order_items_purchase_order_id_product_id_index` (`purchase_order_id`,`product_id`),
  KEY `purchase_order_items_material_type_material_id_index` (`material_type`,`material_id`),
  CONSTRAINT `purchase_order_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `purchase_order_items_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `purchase_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `purchase_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `po_number` varchar(255) NOT NULL,
  `supplier_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `order_date` date NOT NULL,
  `expected_delivery_date` date DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'draft',
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejected_by` bigint(20) unsigned DEFAULT NULL,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `grand_total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `warehouse_confirmed_at` timestamp NULL DEFAULT NULL,
  `tax_rate` decimal(5,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchase_orders_po_number_unique` (`po_number`),
  KEY `purchase_orders_user_id_foreign` (`user_id`),
  KEY `purchase_orders_supplier_id_status_index` (`supplier_id`,`status`),
  KEY `purchase_orders_status_order_date_index` (`status`,`order_date`),
  KEY `purchase_orders_approved_by_foreign` (`approved_by`),
  KEY `purchase_orders_rejected_by_foreign` (`rejected_by`),
  CONSTRAINT `purchase_orders_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `purchase_orders_rejected_by_foreign` FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `purchase_orders_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `purchase_orders_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `raw_materials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `raw_materials` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `classification` varchar(255) DEFAULT NULL,
  `sku` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `scientific_name` varchar(255) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `part_used` varchar(255) DEFAULT NULL,
  `unit` varchar(255) DEFAULT NULL,
  `scientific_name_reference` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `raw_materials_sku_unique` (`sku`),
  UNIQUE KEY `raw_materials_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sales_order_label_prints`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sales_order_label_prints` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_item_id` bigint(20) unsigned NOT NULL,
  `sales_order_lot_allocation_id` bigint(20) unsigned NOT NULL,
  `copies_count` int(10) unsigned NOT NULL,
  `print_kind` varchar(16) NOT NULL DEFAULT 'required',
  `reason` varchar(255) DEFAULT NULL,
  `printed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sales_label_print_alloc_fk` (`sales_order_lot_allocation_id`),
  KEY `sales_label_print_user_fk` (`printed_by`),
  KEY `sales_label_print_item_idx` (`order_item_id`),
  CONSTRAINT `sales_label_print_alloc_fk` FOREIGN KEY (`sales_order_lot_allocation_id`) REFERENCES `sales_order_lot_allocations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sales_label_print_item_fk` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sales_label_print_user_fk` FOREIGN KEY (`printed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sales_order_lot_allocations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sales_order_lot_allocations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_item_id` bigint(20) unsigned NOT NULL,
  `supplier_batch_id` bigint(20) unsigned DEFAULT NULL,
  `production_finished_batch_id` bigint(20) unsigned DEFAULT NULL,
  `reserved_quantity` decimal(15,4) NOT NULL,
  `shipped_quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `status` varchar(24) NOT NULL DEFAULT 'reserved',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label_printed_at` timestamp NULL DEFAULT NULL,
  `label_printed_by` bigint(20) unsigned DEFAULT NULL,
  `fefo_override_reason` varchar(1000) DEFAULT NULL,
  `order_priority_override_reason` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sales_order_lot_allocations_supplier_batch_id_foreign` (`supplier_batch_id`),
  KEY `sales_order_lot_allocations_production_finished_batch_id_foreign` (`production_finished_batch_id`),
  KEY `sales_order_lot_allocations_order_item_id_status_index` (`order_item_id`,`status`),
  KEY `sales_order_lot_allocations_label_printed_by_foreign` (`label_printed_by`),
  CONSTRAINT `sales_order_lot_allocations_label_printed_by_foreign` FOREIGN KEY (`label_printed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `sales_order_lot_allocations_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sales_order_lot_allocations_production_finished_batch_id_foreign` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`),
  CONSTRAINT `sales_order_lot_allocations_supplier_batch_id_foreign` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sales_order_return_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sales_order_return_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sales_order_return_id` bigint(20) unsigned NOT NULL,
  `order_item_id` bigint(20) unsigned NOT NULL,
  `sales_order_lot_allocation_id` bigint(20) unsigned NOT NULL,
  `production_finished_batch_id` bigint(20) unsigned DEFAULT NULL,
  `supplier_batch_id` bigint(20) unsigned DEFAULT NULL,
  `quantity` decimal(15,4) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending_inspection',
  `inspection_note` text DEFAULT NULL,
  `inspected_by` bigint(20) unsigned DEFAULT NULL,
  `inspected_at` timestamp NULL DEFAULT NULL,
  `rework_production_order_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sales_order_return_items_sales_order_return_id_foreign` (`sales_order_return_id`),
  KEY `sales_order_return_items_sales_order_lot_allocation_id_foreign` (`sales_order_lot_allocation_id`),
  KEY `sales_order_return_items_production_finished_batch_id_foreign` (`production_finished_batch_id`),
  KEY `sales_order_return_items_supplier_batch_id_foreign` (`supplier_batch_id`),
  KEY `sales_order_return_items_inspected_by_foreign` (`inspected_by`),
  KEY `sales_order_return_items_rework_production_order_id_foreign` (`rework_production_order_id`),
  KEY `sales_order_return_items_order_item_id_status_index` (`order_item_id`,`status`),
  CONSTRAINT `sales_order_return_items_inspected_by_foreign` FOREIGN KEY (`inspected_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `sales_order_return_items_order_item_id_foreign` FOREIGN KEY (`order_item_id`) REFERENCES `order_items` (`id`),
  CONSTRAINT `sales_order_return_items_production_finished_batch_id_foreign` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`),
  CONSTRAINT `sales_order_return_items_rework_production_order_id_foreign` FOREIGN KEY (`rework_production_order_id`) REFERENCES `production_orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `sales_order_return_items_sales_order_lot_allocation_id_foreign` FOREIGN KEY (`sales_order_lot_allocation_id`) REFERENCES `sales_order_lot_allocations` (`id`),
  CONSTRAINT `sales_order_return_items_sales_order_return_id_foreign` FOREIGN KEY (`sales_order_return_id`) REFERENCES `sales_order_returns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sales_order_return_items_supplier_batch_id_foreign` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sales_order_returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sales_order_returns` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `received_by` bigint(20) unsigned DEFAULT NULL,
  `received_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `status` varchar(32) NOT NULL DEFAULT 'pending_inspection',
  `note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sales_order_returns_received_by_foreign` (`received_by`),
  KEY `sales_order_returns_order_id_status_index` (`order_id`,`status`),
  CONSTRAINT `sales_order_returns_order_id_foreign` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `sales_order_returns_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier_batch_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supplier_batch_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `supplier_batch_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `event_type` varchar(255) NOT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `supplier_batch_events_user_id_foreign` (`user_id`),
  KEY `supplier_batch_events_supplier_batch_id_created_at_index` (`supplier_batch_id`,`created_at`),
  CONSTRAINT `supplier_batch_events_supplier_batch_id_foreign` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `supplier_batch_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supplier_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `goods_receipt_item_id` bigint(20) unsigned NOT NULL,
  `product_id` bigint(20) unsigned NOT NULL,
  `batch_number` varchar(255) NOT NULL,
  `initial_quantity` decimal(15,4) NOT NULL,
  `current_quantity` decimal(15,4) NOT NULL,
  `mfg_date` date DEFAULT NULL,
  `exp_date` date DEFAULT NULL,
  `coa_file` varchar(255) DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `warehouse_recorded_at` timestamp NULL DEFAULT NULL,
  `warehouse_recorded_by` bigint(20) unsigned DEFAULT NULL,
  `coa_review_status` varchar(255) NOT NULL DEFAULT 'pending',
  `coa_review_notes` text DEFAULT NULL,
  `coa_reviewed_at` timestamp NULL DEFAULT NULL,
  `coa_reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `qc_result` varchar(255) DEFAULT NULL,
  `qc_report_number` varchar(255) DEFAULT NULL,
  `qc_date` date DEFAULT NULL,
  `qc_report_file` varchar(255) DEFAULT NULL,
  `qc_note` text DEFAULT NULL,
  `qc_recorded_at` timestamp NULL DEFAULT NULL,
  `qc_recorded_by` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `supplier_batches_product_id_status_exp_date_index` (`product_id`,`status`,`exp_date`),
  KEY `supplier_batches_goods_receipt_item_id_batch_number_index` (`goods_receipt_item_id`,`batch_number`),
  KEY `supplier_batches_warehouse_recorded_by_foreign` (`warehouse_recorded_by`),
  KEY `supplier_batches_coa_reviewed_by_foreign` (`coa_reviewed_by`),
  KEY `supplier_batches_qc_recorded_by_foreign` (`qc_recorded_by`),
  CONSTRAINT `supplier_batches_coa_reviewed_by_foreign` FOREIGN KEY (`coa_reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_batches_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `supplier_batches_qc_recorded_by_foreign` FOREIGN KEY (`qc_recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_batches_warehouse_recorded_by_foreign` FOREIGN KEY (`warehouse_recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier_return_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `supplier_return_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `return_code` varchar(255) DEFAULT NULL,
  `supplier_id` bigint(20) unsigned NOT NULL,
  `purchase_order_id` bigint(20) unsigned NOT NULL,
  `supplier_batch_id` bigint(20) unsigned DEFAULT NULL,
  `material_type` varchar(30) DEFAULT NULL,
  `material_id` bigint(20) unsigned DEFAULT NULL,
  `purchase_order_item_id` bigint(20) unsigned DEFAULT NULL,
  `material_lot_id` bigint(20) unsigned DEFAULT NULL,
  `quantity` decimal(15,4) NOT NULL,
  `unit` varchar(32) NOT NULL,
  `reason` text NOT NULL,
  `qc_test_report` varchar(255) DEFAULT NULL,
  `qc_date` date DEFAULT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending_dispatch',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `resolution` varchar(16) DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `supplier_return_orders_return_code_unique` (`return_code`),
  KEY `supplier_return_orders_purchase_order_id_foreign` (`purchase_order_id`),
  KEY `supplier_return_orders_supplier_batch_id_foreign` (`supplier_batch_id`),
  KEY `supplier_return_orders_created_by_foreign` (`created_by`),
  KEY `supplier_return_orders_supplier_id_status_index` (`supplier_id`,`status`),
  KEY `supplier_return_orders_purchase_order_item_id_foreign` (`purchase_order_item_id`),
  KEY `supplier_return_orders_material_lot_id_foreign` (`material_lot_id`),
  KEY `supplier_return_orders_resolved_by_foreign` (`resolved_by`),
  CONSTRAINT `supplier_return_orders_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_return_orders_material_lot_id_foreign` FOREIGN KEY (`material_lot_id`) REFERENCES `material_lots` (`id`),
  CONSTRAINT `supplier_return_orders_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`),
  CONSTRAINT `supplier_return_orders_purchase_order_item_id_foreign` FOREIGN KEY (`purchase_order_item_id`) REFERENCES `purchase_order_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_return_orders_resolved_by_foreign` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_return_orders_supplier_batch_id_foreign` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`),
  CONSTRAINT `supplier_return_orders_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `suppliers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `code` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `contact_person` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `suppliers_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `traceability_lot_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `traceability_lot_codes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `supplier_batch_id` bigint(20) unsigned DEFAULT NULL,
  `production_finished_batch_id` bigint(20) unsigned DEFAULT NULL,
  `trace_code` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `traceability_lot_codes_supplier_batch_id_unique` (`supplier_batch_id`),
  UNIQUE KEY `traceability_lot_codes_production_finished_batch_id_unique` (`production_finished_batch_id`),
  UNIQUE KEY `traceability_lot_codes_trace_code_unique` (`trace_code`),
  CONSTRAINT `traceability_lot_codes_production_finished_batch_id_foreign` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `traceability_lot_codes_supplier_batch_id_foreign` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `traceability_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `traceability_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `base_url` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `locale` varchar(255) NOT NULL DEFAULT 'vi',
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `position` varchar(255) DEFAULT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'staff',
  `can_print_labels` tinyint(1) NOT NULL DEFAULT 0,
  `employee_code` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'working',
  `avatar_path` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_employee_code_unique` (`employee_code`),
  KEY `users_department_id_foreign` (`department_id`),
  CONSTRAINT `users_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `warehouse_stock_adjustment_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `warehouse_stock_adjustment_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `warehouse_stock_adjustment_id` bigint(20) unsigned NOT NULL,
  `stock_type` varchar(30) NOT NULL,
  `product_id` bigint(20) unsigned DEFAULT NULL,
  `supplier_batch_id` bigint(20) unsigned DEFAULT NULL,
  `production_finished_batch_id` bigint(20) unsigned DEFAULT NULL,
  `material_type` varchar(30) DEFAULT NULL,
  `material_id` bigint(20) unsigned DEFAULT NULL,
  `material_lot_id` bigint(20) unsigned DEFAULT NULL,
  `batch_number` varchar(255) DEFAULT NULL,
  `item_name` varchar(255) NOT NULL,
  `item_sku` varchar(255) DEFAULT NULL,
  `location_label` varchar(100) NOT NULL,
  `lot_label` varchar(255) DEFAULT NULL,
  `quantity` decimal(15,4) NOT NULL,
  `balance_before` decimal(15,4) NOT NULL,
  `unit` varchar(32) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `wsa_items_adjustment_fk` (`warehouse_stock_adjustment_id`),
  KEY `wsa_items_product_fk` (`product_id`),
  KEY `wsa_items_supplier_batch_fk` (`supplier_batch_id`),
  KEY `wsa_items_finished_batch_fk` (`production_finished_batch_id`),
  KEY `wsa_items_material_lot_fk` (`material_lot_id`),
  KEY `wsa_items_material_lookup_idx` (`stock_type`,`material_type`,`material_id`),
  CONSTRAINT `wsa_items_adjustment_fk` FOREIGN KEY (`warehouse_stock_adjustment_id`) REFERENCES `warehouse_stock_adjustments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `wsa_items_finished_batch_fk` FOREIGN KEY (`production_finished_batch_id`) REFERENCES `production_finished_batches` (`id`),
  CONSTRAINT `wsa_items_material_lot_fk` FOREIGN KEY (`material_lot_id`) REFERENCES `material_lots` (`id`) ON DELETE SET NULL,
  CONSTRAINT `wsa_items_product_fk` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `wsa_items_supplier_batch_fk` FOREIGN KEY (`supplier_batch_id`) REFERENCES `supplier_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `warehouse_stock_adjustments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `warehouse_stock_adjustments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `adjustment_number` varchar(255) DEFAULT NULL,
  `reason` varchar(500) NOT NULL,
  `note` text DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `cancelled_by` bigint(20) unsigned DEFAULT NULL,
  `cancellation_reason` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `warehouse_stock_adjustments_adjustment_number_unique` (`adjustment_number`),
  KEY `warehouse_stock_adjustments_user_id_foreign` (`user_id`),
  KEY `wsa_cancelled_by_fk` (`cancelled_by`),
  CONSTRAINT `warehouse_stock_adjustments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `wsa_cancelled_by_fk` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
