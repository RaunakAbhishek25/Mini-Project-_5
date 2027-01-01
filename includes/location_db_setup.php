<?php
/**
 * Auto-Setup Helper for Locations, Customer Locations Table and Provider GPS Coordinates
 * HomeServices Booking Marketplace
 */

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../config/config.php';
}

function ensureLocationsTableExists(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    try {
        $pdo = getDB();

        // 1. Check if locations table exists
        $stmt = $pdo->query("SHOW TABLES LIKE 'locations'");
        $locationsExists = (bool)$stmt->fetchColumn();

        if (!$locationsExists) {
            $seedFile = ROOT_PATH . '/database/locations_seed.sql';
            if (file_exists($seedFile)) {
                $sql = file_get_contents($seedFile);
                $pdo->exec($sql);
            }
        }

        // 2. Check if customer_locations table exists
        $stmtCust = $pdo->query("SHOW TABLES LIKE 'customer_locations'");
        if (!$stmtCust->fetchColumn()) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `customer_locations` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT UNSIGNED DEFAULT NULL,
                    `session_id` VARCHAR(100) DEFAULT NULL,
                    `formatted_address` VARCHAR(255) NOT NULL,
                    `area` VARCHAR(120) DEFAULT NULL,
                    `city` VARCHAR(100) NOT NULL,
                    `state` VARCHAR(100) DEFAULT NULL,
                    `pincode` VARCHAR(20) DEFAULT NULL,
                    `latitude` DECIMAL(10, 7) NOT NULL,
                    `longitude` DECIMAL(10, 7) NOT NULL,
                    `source` ENUM('gps', 'manual') NOT NULL DEFAULT 'gps',
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_custloc_user` (`user_id`),
                    INDEX `idx_custloc_city` (`city`),
                    INDEX `idx_custloc_coords` (`latitude`, `longitude`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");
        }

        // 3. Check if service_areas, latitude, longitude columns exist in provider_profiles
        $stmtColAreas = $pdo->query("SHOW COLUMNS FROM `provider_profiles` LIKE 'service_areas'");
        if (!$stmtColAreas->fetchColumn()) {
            $pdo->exec("ALTER TABLE `provider_profiles` ADD COLUMN `service_areas` TEXT DEFAULT NULL AFTER `postal_code`");
        }

        $stmtColLat = $pdo->query("SHOW COLUMNS FROM `provider_profiles` LIKE 'latitude'");
        if (!$stmtColLat->fetchColumn()) {
            $pdo->exec("ALTER TABLE `provider_profiles` ADD COLUMN `latitude` DECIMAL(10, 7) DEFAULT NULL AFTER `service_areas`");
            $pdo->exec("ALTER TABLE `provider_profiles` ADD COLUMN `longitude` DECIMAL(10, 7) DEFAULT NULL AFTER `latitude`");
            $pdo->exec("ALTER TABLE `provider_profiles` ADD INDEX `idx_prov_coords` (`latitude`, `longitude`)");
        }

        // 4. Ensure demo providers have service areas and GPS coordinates
        $pdo->exec("
            UPDATE `provider_profiles` 
            SET `service_areas` = 'Delhi, Central Delhi, Connaught Place, South Delhi, Defence Colony, Green Park, Saket, Okhla, 110001, 110024, 110016, 110020, 110017, Noida, Sector 18, 201301',
                `latitude` = 28.6315,
                `longitude` = 77.2167
            WHERE `id` = 1 AND (`latitude` IS NULL OR `service_areas` IS NULL)
        ");

        $pdo->exec("
            UPDATE `provider_profiles` 
            SET `service_areas` = 'Delhi, West Delhi, Rajouri Garden, South Delhi, Defence Colony, 110001, 110018, 110024, 110027, Gurgaon, DLF Cyber City / Phase 3, 122002',
                `latitude` = 28.6474,
                `longitude` = 77.1206
            WHERE `id` = 2 AND (`latitude` IS NULL OR `service_areas` IS NULL)
        ");

        $pdo->exec("
            UPDATE `provider_profiles` 
            SET `service_areas` = 'Delhi, South Delhi, Defence Colony, Saket, Okhla, 110001, 110020, 110024, Noida, Sector 18, Sector 62, 201301, 201309',
                `latitude` = 28.5355,
                `longitude` = 77.2713
            WHERE `id` = 3 AND (`latitude` IS NULL OR `service_areas` IS NULL)
        ");

        $pdo->exec("
            UPDATE `provider_profiles` 
            SET `service_areas` = 'Delhi, South Delhi, Green Park, Hauz Khas, Defence Colony, 110016, 110024, 110001, Mumbai, Bandra West, 400050',
                `latitude` = 28.5588,
                `longitude` = 77.2028
            WHERE `id` = 4 AND (`latitude` IS NULL OR `service_areas` IS NULL)
        ");

        $pdo->exec("
            UPDATE `provider_profiles` 
            SET `service_areas` = 'Delhi, North West Delhi, Timber Market, Rohini Sector 7, Pitampura, 110006, 110085, 110034, 110001',
                `latitude` = 28.7159,
                `longitude` = 77.1186
            WHERE `id` = 5 AND (`latitude` IS NULL OR `service_areas` IS NULL)
        ");

        // 5. Ensure Bihar, Gopalganj (Sasamusa 841505) and Patna locations exist
        try {
            $stmtCheckSasamusa = $pdo->query("SELECT COUNT(*) FROM `locations` WHERE `pincode` = '841505' OR `area` LIKE '%Sasamusa%'");
            if (!$stmtCheckSasamusa || (int)$stmtCheckSasamusa->fetchColumn() === 0) {
                $pdo->exec("
                    INSERT INTO `locations` (`area`, `city`, `state`, `pincode`, `latitude`, `longitude`, `is_popular`) VALUES
                    ('Sasamusa', 'Gopalganj', 'Bihar', '841505', 26.5492, 84.3414, 1),
                    ('Sasamua', 'Gopalganj', 'Bihar', '841505', 26.5492, 84.3414, 1),
                    ('Boring Road', 'Patna', 'Bihar', '800001', 25.6154, 85.1189, 1),
                    ('Patna Central / Fraser Road', 'Patna', 'Bihar', '800001', 25.6080, 85.1376, 1),
                    ('Kankarbagh', 'Patna', 'Bihar', '800020', 25.5977, 85.1583, 1),
                    ('Bailey Road', 'Patna', 'Bihar', '800014', 25.6120, 85.0877, 0),
                    ('Danapur', 'Patna', 'Bihar', '801503', 25.6322, 85.0444, 0),
                    ('Gopalganj Town', 'Gopalganj', 'Bihar', '841428', 26.4674, 84.4449, 1),
                    ('Kuchaikote', 'Gopalganj', 'Bihar', '841501', 26.5412, 84.3015, 0),
                    ('Muzaffarpur', 'Muzaffarpur', 'Bihar', '842001', 26.1209, 85.3647, 1),
                    ('Gaya', 'Gaya', 'Bihar', '823001', 24.7914, 85.0002, 1)
                ");
            } else {
                // Ensure Sasamua alias exists
                $stmtCheckSasamua = $pdo->query("SELECT COUNT(*) FROM `locations` WHERE `area` = 'Sasamua'");
                if (!$stmtCheckSasamua || (int)$stmtCheckSasamua->fetchColumn() === 0) {
                    $pdo->exec("INSERT INTO `locations` (`area`, `city`, `state`, `pincode`, `latitude`, `longitude`, `is_popular`) VALUES ('Sasamua', 'Gopalganj', 'Bihar', '841505', 26.5492, 84.3414, 1)");
                }
            }
        } catch (Throwable $eIgnore) {}

        // 6. Ensure live provider tracking columns exist on addresses & bookings
        try {
            $stmtAddrLat = $pdo->query("SHOW COLUMNS FROM `addresses` LIKE 'latitude'");
            if (!$stmtAddrLat->fetchColumn()) {
                $pdo->exec("ALTER TABLE `addresses` ADD COLUMN `latitude` DECIMAL(10, 7) DEFAULT NULL AFTER `postal_code`");
                $pdo->exec("ALTER TABLE `addresses` ADD COLUMN `longitude` DECIMAL(10, 7) DEFAULT NULL AFTER `latitude`");
            }

            // Expand bookings.status ENUM to include 'on_the_way'
            $stmtStatusCol = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'status'");
            $statusMeta = $stmtStatusCol ? $stmtStatusCol->fetch(PDO::FETCH_ASSOC) : null;
            if ($statusMeta && stripos($statusMeta['Type'] ?? '', 'on_the_way') === false) {
                $pdo->exec("
                    ALTER TABLE `bookings` 
                    MODIFY COLUMN `status` ENUM('pending', 'accepted', 'on_the_way', 'in_progress', 'completed', 'cancelled', 'rejected') NOT NULL DEFAULT 'pending'
                ");
            }

            // Add progress timestamps and live tracking coordinates on bookings
            $stmtBkTrack = $pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'provider_live_lat'");
            if (!$stmtBkTrack->fetchColumn()) {
                $pdo->exec("
                    ALTER TABLE `bookings`
                    ADD COLUMN `accepted_at` DATETIME DEFAULT NULL AFTER `completed_at`,
                    ADD COLUMN `on_the_way_at` DATETIME DEFAULT NULL AFTER `accepted_at`,
                    ADD COLUMN `started_at` DATETIME DEFAULT NULL AFTER `on_the_way_at`,
                    ADD COLUMN `provider_live_lat` DECIMAL(10, 7) DEFAULT NULL AFTER `started_at`,
                    ADD COLUMN `provider_live_lng` DECIMAL(10, 7) DEFAULT NULL AFTER `provider_live_lat`,
                    ADD COLUMN `provider_loc_updated_at` DATETIME DEFAULT NULL AFTER `provider_live_lng`,
                    ADD COLUMN `tracking_active` TINYINT(1) NOT NULL DEFAULT 0 AFTER `provider_loc_updated_at`,
                    ADD COLUMN `customer_lat` DECIMAL(10, 7) DEFAULT NULL AFTER `tracking_active`,
                    ADD COLUMN `customer_lng` DECIMAL(10, 7) DEFAULT NULL AFTER `customer_lat`
                ");
            }
        } catch (Throwable $eTrack) {}

        // 7. Ensure provider availability settings & blocked dates table exist
        try {
            $stmtAvailCol = $pdo->query("SHOW COLUMNS FROM `provider_profiles` LIKE 'is_available'");
            if (!$stmtAvailCol->fetchColumn()) {
                $pdo->exec("
                    ALTER TABLE `provider_profiles`
                    ADD COLUMN `is_available` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_approved`,
                    ADD COLUMN `work_days` VARCHAR(40) NOT NULL DEFAULT '1,2,3,4,5,6,0' AFTER `is_available`,
                    ADD COLUMN `work_start` TIME NOT NULL DEFAULT '09:00:00' AFTER `work_days`,
                    ADD COLUMN `work_end` TIME NOT NULL DEFAULT '20:30:00' AFTER `work_start`,
                    ADD COLUMN `max_bookings_per_slot` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `work_end`
                ");
            }

            $stmtBlkTbl = $pdo->query("SHOW TABLES LIKE 'provider_blocked_dates'");
            if (!$stmtBlkTbl->fetchColumn()) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS `provider_blocked_dates` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `provider_id` INT UNSIGNED NOT NULL,
                        `blocked_date` DATE NOT NULL,
                        `reason` VARCHAR(150) DEFAULT NULL,
                        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE KEY `uq_provider_blocked_date` (`provider_id`, `blocked_date`),
                        CONSTRAINT `fk_blocked_provider` FOREIGN KEY (`provider_id`)
                            REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
        } catch (Throwable $eAvail) {}

        $checked = true;
    } catch (Throwable $e) {
        // Silently catch or log; do not break app if db is not connected yet
    }
}
