<?php
/**
 * Database Connection Configuration (PDO MySQL)
 * Update DB_HOST, DB_NAME, DB_USER, DB_PASS for your XAMPP or production environment.
 */

declare(strict_types=1);

define('DB_HOST', getenv('BC_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('BC_DB_PORT') ?: '3306');
define('DB_NAME', getenv('BC_DB_NAME') ?: 'bloodconnect_bouira');
define('DB_USER', getenv('BC_DB_USER') ?: 'root');
define('DB_PASS', getenv('BC_DB_PASS') !== false ? getenv('BC_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Returns a singleton PDO instance with secure defaults.
 *
 * @throws PDOException
 */
function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}
