<?php
// Usage: php database/install.php
// Creates the database, tables, sample doctors and the first admin login.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;

$c = require __DIR__ . '/../app/config.php';
if (!preg_match('/^\w+$/', $c['db_name'])) exit("Invalid database name.\n");
$pdo = new PDO("mysql:host={$c['db_host']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['db_name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$c['db_name']}`");
if ($pdo->query('SHOW TABLES')->fetch()) {
    fwrite(STDERR, "Database {$c['db_name']} already has tables. Nothing was changed.\n");
    exit(1);
}
foreach (['schema.sql', 'seed.sql'] as $file) {
    $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/' . $file));
    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec($statement);
    }
}
$password = bin2hex(random_bytes(5));
$pdo->prepare("INSERT INTO users (name, username, password_hash, role) VALUES ('Administrator', 'admin', ?, 'admin')")
    ->execute([password_hash($password, PASSWORD_DEFAULT)]);
echo "Installed database {$c['db_name']}.\nAdmin login: admin / $password\nChange the password from Admin > Staff.\n";
