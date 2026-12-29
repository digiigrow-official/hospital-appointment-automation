<?php
// Defaults suit a stock XAMPP install. To change anything, copy
// config.local.example.php to config.local.php (which git ignores).
$config = [
    'db_host'  => '127.0.0.1',
    'db_name'  => 'hospital_automation',
    'db_user'  => 'root',
    'db_pass'  => '',
    // Public address of the site, no trailing slash. Used in patient message links.
    'base_url' => 'http://localhost/hospital-automation',
    'timezone' => 'Asia/Kolkata',
    'debug'    => false,
];
if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_merge($config, require __DIR__ . '/config.local.php');
}
if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && getenv('HA_DB_NAME')) {
    $config['db_name'] = getenv('HA_DB_NAME'); // used by the test suite
}
return $config;
