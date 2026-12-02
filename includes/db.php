<?php
/**
 * Hanuman Call Taxi - Database Connection (MySQLi)
 */

require_once __DIR__ . '/config.php';

function getDbConnection()
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        if ($conn->ping()) {
            return $conn;
        }
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn = new mysqli(HCT_DB_HOST, HCT_DB_USER, HCT_DB_PASS, HCT_DB_NAME, HCT_DB_PORT);
        $conn->set_charset(HCT_DB_CHARSET);
    } catch (mysqli_sql_exception $e) {
        error_log('Database connection error: ' . $e->getMessage());
        throw new RuntimeException('Database connection failed. Please ensure the database is running.');
    }

    return $conn;
}
