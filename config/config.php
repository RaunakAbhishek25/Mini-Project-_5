<?php
/**
 * Application Configuration & Global Constants
 * HomeServices Booking Marketplace
 */

// Environment debug mode: enabled only on localhost unless APP_DEBUG env is set
$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
$isLocalEnv = in_array($remoteAddr, ['127.0.0.1', '::1', ''], true) || PHP_SAPI === 'cli';
$appDebugEnv = getenv('APP_DEBUG');
define('APP_DEBUG', $appDebugEnv !== false ? filter_var($appDebugEnv, FILTER_VALIDATE_BOOLEAN) : $isLocalEnv);

ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('display_startup_errors', APP_DEBUG ? '1' : '0');
error_reporting(APP_DEBUG ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_STRICT));

// Secure Session Configuration
if (session_status() === PHP_SESSION_NONE) {
    // 30 days lifetime for remember session if desired, default 2 hours active
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Lax');
    
    // Check if HTTPS is on
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    if ($isSecure) {
        ini_set('session.cookie_secure', '1');
    }

    session_start();
}

// Application Metadata
define('APP_NAME', 'HomeServices');
define('APP_TAGLINE', 'Expert Home Services On Demand');
define('APP_VERSION', '1.0.0');
define('APP_CONTACT_EMAIL', 'support@homeservices.test');
define('APP_CONTACT_PHONE', '+91 1800 200 8899');
define('CURRENCY_SYMBOL', '₹');
define('CURRENCY_CODE', 'INR');

// Geocoding & GPS Location Configuration
// Provider options: 'auto' (free BigDataCloud + Nominatim), 'google', 'bigdatacloud', 'nominatim'
define('GEOCODING_PROVIDER', 'auto');
define('GOOGLE_MAPS_API_KEY', ''); // Enter Google Maps Geocoding API key here if using Google
define('SERVICE_RADIUS_KM', 35);   // Service search radius around customer GPS coordinates in km

// Role Definitions
define('ROLE_ADMIN', 'admin');
define('ROLE_PROVIDER', 'provider');
define('ROLE_CUSTOMER', 'customer');

// Booking Statuses
define('STATUS_PENDING', 'pending');
define('STATUS_ACCEPTED', 'accepted');
define('STATUS_IN_PROGRESS', 'in_progress');
define('STATUS_COMPLETED', 'completed');
define('STATUS_CANCELLED', 'cancelled');
define('STATUS_REJECTED', 'rejected');

// Payment Statuses
define('PAYMENT_STATUS_PENDING', 'pending');
define('PAYMENT_STATUS_PAID', 'paid');
define('PAYMENT_STATUS_FAILED', 'failed');
define('PAYMENT_STATUS_REFUNDED', 'refunded');

// Payment Methods
define('PAYMENT_METHOD_CASH', 'cash');
define('PAYMENT_METHOD_ONLINE', 'online');

// Path Constants
define('ROOT_PATH', realpath(__DIR__ . '/..'));
define('CONFIG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'config');
define('INCLUDES_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'includes');
define('UPLOADS_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('ASSETS_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'assets');

// Dynamic Base URL Detection (supports virtual host http://homeservices.test and http://localhost/HomeServices)
if (!defined('APP_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    
    // Check if running from a subfolder like /HomeServices
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseSubdir = '';

    // If accessed through Laragon virtual host (e.g. homeservices.test)
    if (stripos($host, 'homeservices.test') !== false) {
        $baseSubdir = '';
    } else {
        // If accessed through localhost/HomeServices or IP
        if (preg_match('#/(HomeServices)#i', $scriptDir, $matches)) {
            $baseSubdir = '/' . $matches[1];
        }
    }

    define('APP_URL', rtrim($protocol . $host . $baseSubdir, '/'));
}

define('ASSETS_URL', APP_URL . '/assets');
define('UPLOADS_URL', APP_URL . '/uploads');

// Load Database Connection & Helper Functions
require_once CONFIG_PATH . '/database.php';
require_once INCLUDES_PATH . '/functions.php';
require_once INCLUDES_PATH . '/auth.php';
