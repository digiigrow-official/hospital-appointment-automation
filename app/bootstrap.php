<?php
declare(strict_types=1);

$GLOBALS['config'] = require __DIR__ . '/config.php';
date_default_timezone_set($GLOBALS['config']['timezone']);
error_reporting(E_ALL);
ini_set('display_errors', ($GLOBALS['config']['debug'] || PHP_SAPI === 'cli') ? '1' : '0');
ini_set('log_errors', '1');

require __DIR__ . '/helpers.php';
require __DIR__ . '/messages.php';
require __DIR__ . '/slots.php';
require __DIR__ . '/appointments.php';
require __DIR__ . '/reports.php';

if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin'); // manage links carry a secret key
    session_name('hauto');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'path'     => base_path() . '/',
    ]);
    session_start();
}
