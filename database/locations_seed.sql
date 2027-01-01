-- ====================================================================
-- HomeServices - Smart Location Search Database Migration & Seed
-- Indian Cities, Localities, Areas, Sectors & PIN Codes
-- ====================================================================

-- 1. Create Locations Table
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

-- 2. Add service_areas column to provider_profiles if not exists
SET @col_exists = 0;
SELECT COUNT(*) INTO @col_exists 
FROM information_schema.COLUMNS 
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'provider_profiles' AND COLUMN_NAME = 'service_areas';

SET @sql_add_col = IF(@col_exists = 0, 'ALTER TABLE provider_profiles ADD COLUMN `service_areas` TEXT DEFAULT NULL AFTER `postal_code`', 'SELECT 1');
PREPARE stmt FROM @sql_add_col;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Seed Comprehensive Indian Metros, Localities and PIN Codes
INSERT INTO `locations` (`area`, `city`, `state`, `pincode`, `latitude`, `longitude`, `is_popular`) VALUES
-- Delhi NCR (Delhi, Noida, Gurgaon, Ghaziabad, Faridabad)
('Connaught Place', 'Delhi', 'Delhi NCR', '110001', 28.6315, 77.2167, 1),
('Defence Colony', 'Delhi', 'Delhi NCR', '110024', 28.5729, 77.2319, 1),
('Green Park / Hauz Khas', 'Delhi', 'Delhi NCR', '110016', 28.5588, 77.2028, 1),
('Saket', 'Delhi', 'Delhi NCR', '110017', 28.5244, 77.2173, 1),
('Vasant Kunj', 'Delhi', 'Delhi NCR', '110070', 28.5293, 77.1534, 1),
('Lajpat Nagar', 'Delhi', 'Delhi NCR', '110024', 28.5677, 77.2433, 1),
('Karol Bagh', 'Delhi', 'Delhi NCR', '110005', 28.6514, 77.1907, 1),
('Rajouri Garden', 'Delhi', 'Delhi NCR', '110027', 28.6474, 77.1206, 1),
('Rohini Sector 7', 'Delhi', 'Delhi NCR', '110085', 28.7159, 77.1186, 1),
('Dwarka Sector 10', 'Delhi', 'Delhi NCR', '110075', 28.5823, 77.0500, 1),
('Okhla Phase 2', 'Delhi', 'Delhi NCR', '110020', 28.5355, 77.2713, 1),
('Janakpuri', 'Delhi', 'Delhi NCR', '110058', 28.6219, 77.0878, 0),
('Pitampura', 'Delhi', 'Delhi NCR', '110034', 28.6990, 77.1384, 0),
('Mayur Vihar Phase 1', 'Delhi', 'Delhi NCR', '110091', 28.6083, 77.2942, 0),
('Chanakyapuri', 'Delhi', 'Delhi NCR', '110021', 28.5983, 77.1888, 0),
('Greater Kailash 1', 'Delhi', 'Delhi NCR', '110048', 28.5482, 77.2340, 1),
('Sector 18', 'Noida', 'Uttar Pradesh', '201301', 28.5708, 77.3261, 1),
('Sector 62', 'Noida', 'Uttar Pradesh', '201309', 28.6280, 77.3649, 1),
('Sector 137', 'Noida', 'Uttar Pradesh', '201305', 28.5097, 77.4037, 0),
('Sector 50', 'Noida', 'Uttar Pradesh', '201301', 28.5744, 77.3683, 0),
('Greater Noida West (Noida Ext)', 'Greater Noida', 'Uttar Pradesh', '201306', 28.6067, 77.4417, 1),
('DLF Cyber City / Phase 3', 'Gurgaon', 'Haryana', '122002', 28.4950, 77.0895, 1),
('Sector 14', 'Gurgaon', 'Haryana', '122001', 28.4729, 77.0500, 0),
('Golf Course Road / Sector 54', 'Gurgaon', 'Haryana', '122011', 28.4389, 77.1065, 1),
('Sohna Road / Sector 48', 'Gurgaon', 'Haryana', '122018', 28.4190, 77.0425, 0),
('Indirapuram', 'Ghaziabad', 'Uttar Pradesh', '201014', 28.6415, 77.3714, 1),
('Vaishali', 'Ghaziabad', 'Uttar Pradesh', '201010', 28.6480, 77.3370, 0),
('Sector 15', 'Faridabad', 'Haryana', '121007', 28.4116, 77.3190, 0),

-- Mumbai & MMR (Mumbai, Navi Mumbai, Thane)
('Bandra West', 'Mumbai', 'Maharashtra', '400050', 19.0596, 72.8295, 1),
('Andheri West', 'Mumbai', 'Maharashtra', '400058', 19.1363, 72.8277, 1),
('Andheri East', 'Mumbai', 'Maharashtra', '400069', 19.1136, 72.8697, 1),
('Juhu', 'Mumbai', 'Maharashtra', '400049', 19.1075, 72.8263, 1),
('Powai', 'Mumbai', 'Maharashtra', '400076', 19.1176, 72.9060, 1),
('Dadar West', 'Mumbai', 'Maharashtra', '400028', 19.0178, 72.8478, 1),
('Colaba', 'Mumbai', 'Maharashtra', '400005', 18.9067, 72.8147, 1),
('Borivali West', 'Mumbai', 'Maharashtra', '400092', 19.2307, 72.8567, 0),
('Goregaon East', 'Mumbai', 'Maharashtra', '400063', 19.1663, 72.8526, 0),
('Malad West', 'Mumbai', 'Maharashtra', '400064', 19.1860, 72.8485, 0),
('Kurla West', 'Mumbai', 'Maharashtra', '400070', 19.0726, 72.8845, 0),
('Ghatkopar East', 'Mumbai', 'Maharashtra', '400077', 19.0860, 72.9080, 0),
('Thane West', 'Thane', 'Maharashtra', '400601', 19.2183, 72.9781, 1),
('Vashi Sector 17', 'Navi Mumbai', 'Maharashtra', '400703', 19.0771, 72.9986, 1),
('Kharghar', 'Navi Mumbai', 'Maharashtra', '410210', 19.0473, 73.0699, 0),

-- Bengaluru (Bangalore)
('Koramangala', 'Bengaluru', 'Karnataka', '560034', 12.9352, 77.6245, 1),
('Indiranagar', 'Bengaluru', 'Karnataka', '560038', 12.9784, 77.6408, 1),
('Whitefield', 'Bengaluru', 'Karnataka', '560066', 12.9698, 77.7500, 1),
('HSR Layout', 'Bengaluru', 'Karnataka', '560102', 12.9121, 77.6446, 1),
('Jayanagar 4th Block', 'Bengaluru', 'Karnataka', '560041', 12.9250, 77.5938, 1),
('Electronic City Phase 1', 'Bengaluru', 'Karnataka', '560100', 12.8399, 77.6770, 1),
('Marathahalli', 'Bengaluru', 'Karnataka', '560037', 12.9591, 77.6974, 1),
('Malleshwaram', 'Bengaluru', 'Karnataka', '560003', 13.0031, 77.5643, 0),
('BTM Layout', 'Bengaluru', 'Karnataka', '560076', 12.9166, 77.6101, 0),
('Hebbal', 'Bengaluru', 'Karnataka', '560024', 13.0358, 77.5970, 0),
('Bellandur', 'Bengaluru', 'Karnataka', '560103', 12.9304, 77.6784, 0),
('JP Nagar', 'Bengaluru', 'Karnataka', '560078', 12.9063, 77.5857, 0),

-- Pune
('Hinjewadi Phase 1', 'Pune', 'Maharashtra', '411057', 18.5913, 73.7389, 1),
('Kothrud', 'Pune', 'Maharashtra', '411038', 18.5074, 73.8077, 1),
('Viman Nagar', 'Pune', 'Maharashtra', '411014', 18.5679, 73.9143, 1),
('Baner', 'Pune', 'Maharashtra', '411045', 18.5590, 73.7868, 1),
('Wakad', 'Pune', 'Maharashtra', '411057', 18.5987, 73.7686, 0),
('Koregaon Park', 'Pune', 'Maharashtra', '411001', 18.5362, 73.8940, 1),
('Hadapsar / Magarpatta', 'Pune', 'Maharashtra', '411028', 18.5132, 73.9317, 0),
('Aundh', 'Pune', 'Maharashtra', '411007', 18.5580, 73.8075, 0),

-- Hyderabad
('Gachibowli', 'Hyderabad', 'Telangana', '500032', 17.4401, 78.3489, 1),
('Hitec City', 'Hyderabad', 'Telangana', '500081', 17.4474, 78.3762, 1),
('Madhapur', 'Hyderabad', 'Telangana', '500081', 17.4483, 78.3915, 1),
('Banjara Hills', 'Hyderabad', 'Telangana', '500034', 17.4156, 78.4357, 1),
('Jubilee Hills', 'Hyderabad', 'Telangana', '500033', 17.4319, 78.4073, 1),
('Kukatpally', 'Hyderabad', 'Telangana', '500072', 17.4947, 78.3996, 0),
('Kondapur', 'Hyderabad', 'Telangana', '500084', 17.4699, 78.3578, 0),
('Secunderabad', 'Hyderabad', 'Telangana', '500003', 17.4399, 78.4983, 0),

-- Chennai
('T. Nagar', 'Chennai', 'Tamil Nadu', '600017', 13.0418, 80.2341, 1),
('Adyar', 'Chennai', 'Tamil Nadu', '600020', 13.0012, 80.2565, 1),
('Velachery', 'Chennai', 'Tamil Nadu', '600042', 12.9759, 80.2212, 1),
('Anna Nagar', 'Chennai', 'Tamil Nadu', '600040', 13.0850, 80.2101, 1),
('OMR Thoraipakkam', 'Chennai', 'Tamil Nadu', '600097', 12.9348, 80.2312, 0),
('Mylapore', 'Chennai', 'Tamil Nadu', '600004', 13.0368, 80.2676, 0),

-- Kolkata
('Salt Lake Sector 5', 'Kolkata', 'West Bengal', '700091', 22.5804, 88.4332, 1),
('New Town Action Area 1', 'Kolkata', 'West Bengal', '700156', 22.5855, 88.4734, 1),
('Park Street', 'Kolkata', 'West Bengal', '700016', 22.5505, 88.3527, 1),
('Ballygunge', 'Kolkata', 'West Bengal', '700019', 22.5280, 88.3655, 0),
('Alipore', 'Kolkata', 'West Bengal', '700027', 22.5323, 88.3300, 0),

-- Ahmedabad
('Satellite / Prahlad Nagar', 'Ahmedabad', 'Gujarat', '380015', 23.0120, 72.5108, 1),
('Bodakdev', 'Ahmedabad', 'Gujarat', '380054', 23.0400, 72.5186, 1),
('Navrangpura', 'Ahmedabad', 'Gujarat', '380009', 23.0365, 72.5611, 0),
('Vastrapur', 'Ahmedabad', 'Gujarat', '380052', 23.0350, 72.5293, 0),

-- Jaipur
('Malviya Nagar', 'Jaipur', 'Rajasthan', '302017', 26.8530, 75.8050, 1),
('Vaishali Nagar', 'Jaipur', 'Rajasthan', '302021', 26.9100, 75.7400, 1),
('C-Scheme', 'Jaipur', 'Rajasthan', '302001', 26.9110, 75.8010, 0),
('Mansarovar', 'Jaipur', 'Rajasthan', '302020', 26.8520, 75.7680, 0),

-- Lucknow
('Gomti Nagar', 'Lucknow', 'Uttar Pradesh', '226010', 26.8500, 80.9900, 1),
('Hazratganj', 'Lucknow', 'Uttar Pradesh', '226001', 26.8467, 80.9462, 1),
('Aliganj', 'Lucknow', 'Uttar Pradesh', '226024', 26.8900, 80.9400, 0),
('Indira Nagar', 'Lucknow', 'Uttar Pradesh', '226016', 26.8800, 80.9800, 0),

-- Chandigarh & Tri-City
('Sector 17', 'Chandigarh', 'Chandigarh', '160017', 30.7400, 76.7800, 1),
('Sector 35', 'Chandigarh', 'Chandigarh', '160035', 30.7200, 76.7600, 0),
('Mohali Phase 7', 'Mohali', 'Punjab', '160062', 30.7046, 76.7179, 0),
('Panchkula Sector 20', 'Panchkula', 'Haryana', '134116', 30.6800, 76.8500, 0),

-- Bihar (Patna, Gopalganj, Sasamusa, Muzaffarpur, Gaya)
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
('Gaya', 'Gaya', 'Bihar', '823001', 24.7914, 85.0002, 1);

-- 4. Update Existing Demo Providers with Service Areas and GPS Coordinates
UPDATE `provider_profiles` 
SET `latitude` = 28.6315, `longitude` = 77.2167, `service_areas` = 'Delhi, Central Delhi, Connaught Place, South Delhi, Defence Colony, Green Park, Saket, Okhla, 110001, 110024, 110016, 110020, 110017, Noida, Sector 18, 201301' 
WHERE `id` = 1;

UPDATE `provider_profiles` 
SET `latitude` = 28.6474, `longitude` = 77.1206, `service_areas` = 'Delhi, West Delhi, Rajouri Garden, South Delhi, Defence Colony, 110001, 110018, 110024, 110027, Gurgaon, DLF Cyber City / Phase 3, 122002' 
WHERE `id` = 2;

UPDATE `provider_profiles` 
SET `latitude` = 28.5355, `longitude` = 77.2713, `service_areas` = 'Delhi, South Delhi, Defence Colony, Saket, Okhla, 110001, 110020, 110024, Noida, Sector 18, Sector 62, 201301, 201309' 
WHERE `id` = 3;

UPDATE `provider_profiles` 
SET `latitude` = 28.5588, `longitude` = 77.2028, `service_areas` = 'Delhi, South Delhi, Green Park, Hauz Khas, Defence Colony, 110016, 110024, 110001, Mumbai, Bandra West, 400050' 
WHERE `id` = 4;

UPDATE `provider_profiles` 
SET `latitude` = 28.7159, `longitude` = 77.1186, `service_areas` = 'Delhi, North West Delhi, Timber Market, Rohini Sector 7, Pitampura, 110006, 110085, 110034, 110001' 
WHERE `id` = 5;

-- 5. Customer Locations Table (For Live GPS Logs)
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
