-- ====================================================================
-- HomeServices - Database Schema & Seed Data
-- Database: home_services_db
-- Character Set: utf8mb4 / utf8mb4_unicode_ci
-- Optimized for Laragon (MySQL 8.0+ / MariaDB)
-- ====================================================================

CREATE DATABASE IF NOT EXISTS `home_services_db` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `home_services_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `complaints`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `services`;
DROP TABLE IF EXISTS `addresses`;
DROP TABLE IF EXISTS `provider_profiles`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ====================================================================
-- 1. USERS TABLE
-- ====================================================================
CREATE TABLE `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(25) DEFAULT NULL,
    `role` ENUM('admin', 'provider', 'customer') NOT NULL DEFAULT 'customer',
    `status` ENUM('active', 'pending', 'suspended') NOT NULL DEFAULT 'active',
    `avatar` VARCHAR(255) DEFAULT NULL,
    `email_verified_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_users_role` (`role`),
    INDEX `idx_users_status` (`status`),
    INDEX `idx_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 2. CATEGORIES TABLE
-- ====================================================================
CREATE TABLE `categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `icon` VARCHAR(100) NOT NULL DEFAULT 'bi-tools',
    `color_class` VARCHAR(50) NOT NULL DEFAULT 'cat-electrician',
    `image` VARCHAR(255) DEFAULT NULL,
    `description` TEXT DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_categories_slug` (`slug`),
    INDEX `idx_categories_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 3. PROVIDER PROFILES TABLE
-- ====================================================================
CREATE TABLE `provider_profiles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL UNIQUE,
    `category_id` INT UNSIGNED DEFAULT NULL,
    `business_name` VARCHAR(150) NOT NULL,
    `bio` TEXT DEFAULT NULL,
    `experience_years` INT UNSIGNED NOT NULL DEFAULT 1,
    `address` VARCHAR(255) DEFAULT NULL,
    `city` VARCHAR(100) DEFAULT NULL,
    `state` VARCHAR(100) DEFAULT NULL,
    `postal_code` VARCHAR(20) DEFAULT NULL,
    `latitude` DECIMAL(10,8) DEFAULT NULL,
    `longitude` DECIMAL(11,8) DEFAULT NULL,
    `service_areas` TEXT DEFAULT NULL,
    `id_proof` VARCHAR(255) DEFAULT NULL,
    `is_approved` TINYINT(1) NOT NULL DEFAULT 0,
    `is_available` TINYINT(1) NOT NULL DEFAULT 1,
    `work_days` VARCHAR(40) NOT NULL DEFAULT '1,2,3,4,5,6,0',
    `work_start` TIME NOT NULL DEFAULT '09:00:00',
    `work_end` TIME NOT NULL DEFAULT '20:30:00',
    `max_bookings_per_slot` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `approved_at` DATETIME DEFAULT NULL,
    `rating_avg` DECIMAL(3,2) NOT NULL DEFAULT 4.80,
    `rating_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_provider_user` FOREIGN KEY (`user_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_provider_category` FOREIGN KEY (`category_id`) 
        REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_provider_approval` (`is_approved`),
    INDEX `idx_provider_rating` (`rating_avg`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 4. ADDRESSES TABLE
-- ====================================================================
CREATE TABLE `addresses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(50) NOT NULL DEFAULT 'Home',
    `recipient_name` VARCHAR(100) DEFAULT NULL,
    `recipient_phone` VARCHAR(25) DEFAULT NULL,
    `address_line1` VARCHAR(255) NOT NULL,
    `address_line2` VARCHAR(255) DEFAULT NULL,
    `landmark` VARCHAR(150) DEFAULT NULL,
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) NOT NULL,
    `postal_code` VARCHAR(20) NOT NULL,
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `is_default` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_address_user` FOREIGN KEY (`user_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 5. SERVICES TABLE
-- ====================================================================
CREATE TABLE `services` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `provider_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `slug` VARCHAR(220) NOT NULL UNIQUE,
    `description` LONGTEXT NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `duration_mins` INT UNSIGNED NOT NULL DEFAULT 60,
    `image` VARCHAR(255) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `is_popular` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_service_provider` FOREIGN KEY (`provider_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_service_category` FOREIGN KEY (`category_id`) 
        REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_services_active` (`is_active`),
    INDEX `idx_services_popular` (`is_popular`),
    INDEX `idx_services_price` (`price`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 6. BOOKINGS TABLE
-- ====================================================================
CREATE TABLE `bookings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_number` VARCHAR(32) NOT NULL UNIQUE,
    `customer_id` INT UNSIGNED NOT NULL,
    `provider_id` INT UNSIGNED NOT NULL,
    `service_id` INT UNSIGNED NOT NULL,
    `address_id` INT UNSIGNED DEFAULT NULL,
    `booking_date` DATE NOT NULL,
    `booking_time` TIME NOT NULL,
    `status` ENUM('pending', 'accepted', 'on_the_way', 'in_progress', 'completed', 'cancelled', 'rejected') NOT NULL DEFAULT 'pending',
    `total_amount` DECIMAL(10,2) NOT NULL,
    `payment_method` ENUM('cash', 'online') NOT NULL DEFAULT 'cash',
    `payment_status` ENUM('pending', 'paid', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    `notes` TEXT DEFAULT NULL,
    `cancellation_reason` TEXT DEFAULT NULL,
    `completed_at` DATETIME DEFAULT NULL,
    `accepted_at` DATETIME DEFAULT NULL,
    `on_the_way_at` DATETIME DEFAULT NULL,
    `started_at` DATETIME DEFAULT NULL,
    `provider_live_lat` DECIMAL(10,7) DEFAULT NULL,
    `provider_live_lng` DECIMAL(10,7) DEFAULT NULL,
    `provider_loc_updated_at` DATETIME DEFAULT NULL,
    `tracking_active` TINYINT(1) NOT NULL DEFAULT 0,
    `customer_lat` DECIMAL(10,7) DEFAULT NULL,
    `customer_lng` DECIMAL(10,7) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_booking_customer` FOREIGN KEY (`customer_id`) 
        REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_booking_provider` FOREIGN KEY (`provider_id`) 
        REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_booking_service` FOREIGN KEY (`service_id`) 
        REFERENCES `services` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_booking_address` FOREIGN KEY (`address_id`) 
        REFERENCES `addresses` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_bookings_status` (`status`),
    INDEX `idx_bookings_number` (`booking_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 7. PAYMENTS TABLE
-- ====================================================================
CREATE TABLE `payments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `customer_id` INT UNSIGNED NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `payment_method` ENUM('cash', 'online') NOT NULL DEFAULT 'cash',
    `transaction_id` VARCHAR(100) DEFAULT NULL,
    `status` ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    `gateway_response` TEXT DEFAULT NULL,
    `paid_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_payment_booking` FOREIGN KEY (`booking_id`) 
        REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_payment_customer` FOREIGN KEY (`customer_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 8. REVIEWS TABLE
-- ====================================================================
CREATE TABLE `reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL UNIQUE,
    `customer_id` INT UNSIGNED NOT NULL,
    `provider_id` INT UNSIGNED NOT NULL,
    `service_id` INT UNSIGNED NOT NULL,
    `rating` DECIMAL(2,1) NOT NULL DEFAULT 5.0,
    `comment` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_review_booking` FOREIGN KEY (`booking_id`) 
        REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_review_customer` FOREIGN KEY (`customer_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_review_provider` FOREIGN KEY (`provider_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_review_service` FOREIGN KEY (`service_id`) 
        REFERENCES `services` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 9. COMPLAINTS & NOTIFICATIONS
-- ====================================================================
CREATE TABLE `complaints` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `customer_id` INT UNSIGNED NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `status` ENUM('open', 'in_review', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    `admin_notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_complaint_booking` FOREIGN KEY (`booking_id`) 
        REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_complaint_customer` FOREIGN KEY (`customer_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `message` TEXT NOT NULL,
    `link` VARCHAR(255) DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) 
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 10. LOCATIONS TABLE (Smart Location Search)
-- ====================================================================
CREATE TABLE IF NOT EXISTS `locations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `area` VARCHAR(120) NOT NULL,
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) NOT NULL,
    `pincode` VARCHAR(10) NOT NULL,
    `latitude` DECIMAL(10, 7) DEFAULT NULL,
    `longitude` DECIMAL(10, 7) DEFAULT NULL,
    `is_popular` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_loc_pincode` (`pincode`),
    INDEX `idx_loc_city` (`city`),
    INDEX `idx_loc_area` (`area`),
    INDEX `idx_loc_popular` (`is_popular`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- 11. CUSTOMER LOCATIONS TABLE (Live GPS Coordinates & Geocode History)
-- ====================================================================
CREATE TABLE IF NOT EXISTS `customer_locations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `session_id` VARCHAR(128) DEFAULT NULL,
    `city` VARCHAR(100) NOT NULL,
    `locality` VARCHAR(150) DEFAULT NULL,
    `state` VARCHAR(100) DEFAULT NULL,
    `pincode` VARCHAR(20) DEFAULT NULL,
    `formatted_address` VARCHAR(255) DEFAULT NULL,
    `latitude` DECIMAL(10, 8) DEFAULT NULL,
    `longitude` DECIMAL(11, 8) DEFAULT NULL,
    `is_gps` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cust_loc_user` (`user_id`),
    INDEX `idx_cust_loc_session` (`session_id`),
    INDEX `idx_cust_loc_city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- SEED DATA
-- Passwords:
-- Admin:    admin@homeservices.test    | Admin@123
-- Provider: rajesh.electric@example.com | Provider@123
-- Customer: rahul.customer@example.com  | Customer@123
-- ====================================================================

-- 1. Users
INSERT INTO `users` (`id`, `name`, `email`, `password`, `phone`, `role`, `status`, `avatar`, `email_verified_at`) VALUES
(1, 'Super Admin', 'admin@homeservices.test', '$2y$10$64Pl9rm0/oHcktzvzxvDDeBQDevokeSDJgtdjjKY4tB.Vr7rdDWB6', '+91 98000 00001', 'admin', 'active', NULL, NOW()),
(2, 'Rajesh Sharma', 'rajesh.electric@example.com', '$2y$10$mxe3kBaB5ehVTmGFDxOkPuHllpLzB3E1BTyDRqrrVBHifInp8ABVK', '+91 98111 22334', 'provider', 'active', NULL, NOW()),
(3, 'Amit Verma', 'amit.plumbing@example.com', '$2y$10$mxe3kBaB5ehVTmGFDxOkPuHllpLzB3E1BTyDRqrrVBHifInp8ABVK', '+91 98222 33445', 'provider', 'active', NULL, NOW()),
(4, 'Suresh Kumar', 'suresh.ac@example.com', '$2y$10$mxe3kBaB5ehVTmGFDxOkPuHllpLzB3E1BTyDRqrrVBHifInp8ABVK', '+91 98333 44556', 'provider', 'active', NULL, NOW()),
(5, 'Priya Patel', 'priya.cleaning@example.com', '$2y$10$mxe3kBaB5ehVTmGFDxOkPuHllpLzB3E1BTyDRqrrVBHifInp8ABVK', '+91 98444 55667', 'provider', 'active', NULL, NOW()),
(6, 'Vikram Singh', 'vikram.carpenter@example.com', '$2y$10$mxe3kBaB5ehVTmGFDxOkPuHllpLzB3E1BTyDRqrrVBHifInp8ABVK', '+91 98555 66778', 'provider', 'active', NULL, NOW()),
(7, 'Rahul Mehta', 'rahul.customer@example.com', '$2y$10$PK02dN89LpooIvYFS3mM4OhwhH5uCnUfUC4sycbjjTAHa8h/ewjZS', '+91 98765 43210', 'customer', 'active', NULL, NOW()),
(8, 'Ananya Sharma', 'ananya.customer@example.com', '$2y$10$PK02dN89LpooIvYFS3mM4OhwhH5uCnUfUC4sycbjjTAHa8h/ewjZS', '+91 98765 43211', 'customer', 'active', NULL, NOW());

-- 2. Categories (Exact 8 + 1 from Reference Design)
INSERT INTO `categories` (`id`, `name`, `slug`, `icon`, `color_class`, `image`, `description`, `is_active`, `sort_order`) VALUES
(1, 'Electrician', 'electrician', 'bi-lightning-charge-fill', 'cat-electrician', 'https://images.unsplash.com/photo-1558494949-ef010cbdcc31?auto=format&fit=crop&w=500&q=80', 'Certified electricians for fan repair, switchboard, fuse & wiring inspection.', 1, 1),
(2, 'Plumber', 'plumber', 'bi-water', 'cat-plumber', 'https://images.unsplash.com/photo-1585704032915-c3400ca199e7?auto=format&fit=crop&w=500&q=80', 'Expert plumbers for tap leaks, bathroom fittings, pipe repair & drain unclogging.', 1, 2),
(3, 'AC Repair', 'ac-repair', 'bi-snow', 'cat-ac', 'https://images.unsplash.com/photo-1621905252507-b35492cc74b4?auto=format&fit=crop&w=500&q=80', 'Split and window AC deep jet cleaning, gas charging & compressor diagnosis.', 1, 3),
(4, 'Cleaner', 'cleaner', 'bi-stars', 'cat-cleaner', 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=500&q=80', 'Mechanized home deep cleaning, kitchen sanitizing & bathroom scrub.', 1, 4),
(5, 'Carpenter', 'carpenter', 'bi-wrench', 'cat-carpenter', 'https://images.unsplash.com/photo-1538688525198-9b88f6f53126?auto=format&fit=crop&w=500&q=80', 'Custom furniture repair, door lock installation, hinges & wood polish.', 1, 5),
(6, 'Painter', 'painter', 'bi-paint-bucket', 'cat-painter', 'https://images.unsplash.com/photo-1589939705384-5185137a7f0f?auto=format&fit=crop&w=500&q=80', 'Interior & exterior wall painting, waterproof coating & texture finishes.', 1, 6),
(7, 'Appliance Repair', 'appliance-repair', 'bi-tv', 'cat-appliance', 'https://images.unsplash.com/photo-1571175443880-49e1d25b2bc5?auto=format&fit=crop&w=500&q=80', 'Washing machine, refrigerator, microwave & smart TV servicing.', 1, 7),
(8, 'Tutor', 'tutor', 'bi-mortarboard-fill', 'cat-tutor', 'https://images.unsplash.com/photo-1503676260728-1c00da094a0b?auto=format&fit=crop&w=500&q=80', 'Verified home tutors for school academics, languages, music & instruments.', 1, 8);

-- 3. Provider Profiles
INSERT INTO `provider_profiles` (`id`, `user_id`, `category_id`, `business_name`, `bio`, `experience_years`, `address`, `city`, `state`, `postal_code`, `latitude`, `longitude`, `service_areas`, `is_approved`, `approved_at`, `rating_avg`, `rating_count`) VALUES
(1, 2, 1, 'SparkPro Electricians', 'Licensed electrical contractors with 8+ years experience handling residential wiring & appliances.', 8, 'Metro Plaza, Linking Road', 'Delhi', 'Delhi NCR', '110001', 28.6315, 77.2167, 'Central Delhi, Connaught Place, Karol Bagh, Paharganj, New Delhi, 110001', 1, NOW(), 4.80, 12400),
(2, 3, 2, 'AquaFlow Plumbing Experts', 'Rapid response plumbing specialists for drain clearing, leak detection and sanitary installation.', 6, 'Sector 18 Market', 'Delhi', 'Delhi NCR', '110018', 28.6474, 77.1206, 'West Delhi, Rajouri Garden, Punjabi Bagh, Janakpuri, Patel Nagar, 110027', 1, NOW(), 4.80, 10200),
(3, 4, 3, 'CoolBreeze Air Conditioning', 'Certified HVAC technicians for split/window powerjet AC cleaning and gas refill.', 10, 'Industrial Area Phase 2', 'Delhi', 'Delhi NCR', '110020', 28.5355, 77.2713, 'South Delhi, Okhla, Nehru Place, Kalkaji, Greater Kailash, 110019', 1, NOW(), 4.80, 8500),
(4, 5, 4, 'Pristine Home Deep Cleaners', 'Mechanized single-disc floor scrubbers and eco-friendly sanitization specialists.', 5, 'Green Park Residency', 'Delhi', 'Delhi NCR', '110016', 28.5588, 77.2028, 'South Delhi, Green Park, Hauz Khas, Saket, Malviya Nagar, 110016', 1, NOW(), 4.70, 7100),
(5, 6, 5, 'Urban Woodcraft & Carpentry', 'Custom carpenters for door locks, modular furniture and kitchen cabinet repairs.', 7, 'Timber Market', 'Delhi', 'Delhi NCR', '110006', 28.7159, 77.1186, 'North West Delhi, Rohini, Pitampura, Shalimar Bagh, Model Town, 110085', 1, NOW(), 4.80, 6300);

-- 4. Addresses
INSERT INTO `addresses` (`id`, `user_id`, `title`, `recipient_name`, `recipient_phone`, `address_line1`, `address_line2`, `landmark`, `city`, `state`, `postal_code`, `is_default`) VALUES
(1, 7, 'Home', 'Rahul Mehta', '+91 98765 43210', 'Flat 402, Sunshine Heights', 'Defence Colony', 'Near Flyover', 'Delhi', 'Delhi NCR', '110024', 1);

-- 5. Services (Matching Exact Prices: Electrician ₹299, Plumber ₹299, AC Repair ₹399, Cleaner ₹199, Carpenter ₹349)
INSERT INTO `services` (`id`, `provider_id`, `category_id`, `title`, `slug`, `description`, `price`, `duration_mins`, `image`, `is_active`, `is_popular`) VALUES
(1, 2, 1, 'Electrician', 'electrician-service', 'Complete diagnosis & repair for fans, switchboards, MCB, fuse & wiring inspection. Performed by licensed technician with safety gear.', 299.00, 45, 'https://images.unsplash.com/photo-1558494949-ef010cbdcc31?auto=format&fit=crop&w=500&q=80', 1, 1),
(2, 3, 2, 'Plumber', 'plumber-service', 'Rapid troubleshooting of pipe leaks, tap washers, diverters, bathroom faucets & kitchen drain blockages with heavy duty snake auger.', 299.00, 45, 'https://images.unsplash.com/photo-1585704032915-c3400ca199e7?auto=format&fit=crop&w=500&q=80', 1, 1),
(3, 4, 3, 'AC Repair', 'ac-repair-service', '2X deep cooling split AC foam jet wash. Cleans indoor blower, evaporator cooling coils, outdoor condenser unit & refrigerant gas pressure check.', 399.00, 60, 'https://images.unsplash.com/photo-1621905252507-b35492cc74b4?auto=format&fit=crop&w=500&q=80', 1, 1),
(4, 5, 4, 'Cleaner', 'cleaner-service', 'Mechanized tile scrubbing, kitchen grease removal, bathroom anti-scale wash, sofa vacuuming and dust disinfection.', 199.00, 60, 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=500&q=80', 1, 1),
(5, 6, 5, 'Carpenter', 'carpenter-service', 'Precision door lock replacement, handle fitting, bed assembly, wardrobe hinges adjustment and modular drawer channel repair.', 349.00, 60, 'https://images.unsplash.com/photo-1538688525198-9b88f6f53126?auto=format&fit=crop&w=500&q=80', 1, 1);

-- 6. Initial Seed Bookings & Reviews
INSERT INTO `bookings` (`id`, `booking_number`, `customer_id`, `provider_id`, `service_id`, `address_id`, `booking_date`, `booking_time`, `status`, `total_amount`, `payment_method`, `payment_status`, `notes`, `completed_at`, `created_at`) VALUES
(1, 'HS-2026-1001', 7, 2, 1, 1, '2026-11-01', '10:00:00', 'completed', 299.00, 'cash', 'paid', 'Please bring tester and ladder.', '2026-11-01 11:00:00', '2026-10-31 10:00:00');

INSERT INTO `reviews` (`id`, `booking_id`, `customer_id`, `provider_id`, `service_id`, `rating`, `comment`, `created_at`) VALUES
(1, 1, 7, 2, 1, 4.8, 'Very punctual and fixed my switchboard perfectly. Professional work!', '2026-11-01 11:30:00');

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `link`, `is_read`, `created_at`) VALUES
(1, 7, 'Welcome to HomeServices', 'Browse services and book your first home service with ₹100 discount!', 'services.php', 0, NOW());
