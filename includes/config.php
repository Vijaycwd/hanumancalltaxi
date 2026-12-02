<?php
/**
 * Hanuman Call Taxi - Database & App Configuration
 * This file is protected from direct web access via includes/.htaccess.
 */

if (!defined('HCT_CONFIG_LOADED')) {
    define('HCT_CONFIG_LOADED', true);

    define('HCT_DB_HOST', getenv('HCT_DB_HOST') !== false ? getenv('HCT_DB_HOST') : 'localhost');
    define('HCT_DB_USER', getenv('HCT_DB_USER') !== false ? getenv('HCT_DB_USER') : 'root');
    define('HCT_DB_PASS', getenv('HCT_DB_PASS') !== false ? getenv('HCT_DB_PASS') : '');
    define('HCT_DB_NAME', getenv('HCT_DB_NAME') !== false ? getenv('HCT_DB_NAME') : 'pingerp_hanumandb');
    define('HCT_DB_PORT', getenv('HCT_DB_PORT') !== false ? (int)getenv('HCT_DB_PORT') : 3306);
    define('HCT_DB_CHARSET', 'utf8mb4');
}

// if (!defined('HCT_CONFIG_LOADED')) {
//     define('HCT_CONFIG_LOADED', true);

//     define('HCT_DB_HOST', getenv('HCT_DB_HOST') !== false ? getenv('HCT_DB_HOST') : 'localhost');
//     define('HCT_DB_USER', getenv('HCT_DB_USER') !== false ? getenv('HCT_DB_USER') : 'pingerp_hanumandb');
//     define('HCT_DB_PASS', getenv('HCT_DB_PASS') !== false ? getenv('HCT_DB_PASS') : 'Superman345!#');
//     define('HCT_DB_NAME', getenv('HCT_DB_NAME') !== false ? getenv('HCT_DB_NAME') : 'pingerp_hanumandb');
//     define('HCT_DB_PORT', getenv('HCT_DB_PORT') !== false ? (int)getenv('HCT_DB_PORT') : 3306);
//     define('HCT_DB_CHARSET', 'utf8mb4');
// }
