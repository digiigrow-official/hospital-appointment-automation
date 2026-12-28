<?php
require __DIR__ . '/../app/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try { check_csrf(); } catch (UserError) { redirect('admin/index.php'); }
    $_SESSION = [];
    session_regenerate_id(true);
}
redirect('admin/login.php');
