<?php
/**
 * Database Connection Configuration
 * HomeServices Booking Marketplace
 * 
 * Uses PDO (PHP Data Objects) for secure, prepared-statement-driven
 * database interactions with error handling and persistent connection support.
 */

// Database credentials - configured for standard Laragon local environment
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'home_services_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

class Database
{
    private static ?PDO $instance = null;

    /**
     * Get singleton PDO connection instance
     * 
     * @return PDO
     * @throws PDOException
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                "mysql:host=%s;port=%s;dbname=%s;charset=%s",
                DB_HOST,
                DB_PORT,
                DB_NAME,
                DB_CHARSET
            );

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_PERSISTENT         => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET . " COLLATE " . DB_CHARSET . "_unicode_ci"
            ];

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // If the specific database doesn't exist yet, allow connecting without dbname
                // so install.php can automatically create it.
                if ($e->getCode() == 1049) {
                    error_log("Database '" . DB_NAME . "' does not exist. Please run database/install.php.");
                } else {
                    error_log("Database connection failure: " . $e->getMessage());
                }
                throw $e;
            }
        }

        return self::$instance;
    }

    /**
     * Connect to MySQL server without selecting a specific database.
     * Useful for initial installation and database creation.
     * 
     * @return PDO
     */
    public static function getServerConnection(): PDO
    {
        $dsn = sprintf(
            "mysql:host=%s;port=%s;charset=%s",
            DB_HOST,
            DB_PORT,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false
        ];

        return new PDO($dsn, DB_USER, DB_PASS, $options);
    }

    /**
     * Prevent instantiation and cloning
     */
    private function __construct() {}
    private function __clone() {}
}

/**
 * Global helper function to retrieve database connection
 * 
 * @return PDO
 */
function getDB(): PDO
{
    return Database::getConnection();
}
