<?php
// Run every 5-15 minutes (Windows Task Scheduler or cron).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/jobs.php';
echo date('Y-m-d H:i'), ' ', json_encode(run_jobs(now())), "\n";
