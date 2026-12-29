<?php
// Usage: php tests/run.php   Uses its own database (hospital_automation_test), rebuilt each run.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
putenv('HA_DB_NAME=hospital_automation_test');
$c = require __DIR__ . '/../app/config.php';
(new PDO("mysql:host={$c['db_host']}", $c['db_user'], $c['db_pass']))->exec('DROP DATABASE IF EXISTS hospital_automation_test');
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../database/install.php'), $o, $code);
if ($code) exit("Install failed\n");
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/jobs.php';
require __DIR__ . '/../app/dashboard.php';
if (val('SELECT DATABASE()') !== 'hospital_automation_test') exit("Refusing to run on a real database\n");

$fails = 0;
function ok(bool $c, string $name): void { global $fails; echo $c ? '  ok    ' : '  FAIL  ', $name, "\n"; if (!$c) $fails++; }
function throws(callable $f, string $part, string $name): void
{
    try { $f(); ok(false, "$name (nothing thrown)"); } catch (UserError $e) { ok(str_contains($e->getMessage(), $part), $name . (str_contains($e->getMessage(), $part) ? '' : ": {$e->getMessage()}")); }
}
$at = fn(string $s) => new DateTimeImmutable($s);
$msgs = fn(string $t) => (int) val('SELECT COUNT(*) FROM messages WHERE template = ?', [$t]);
$person = fn(string $n, string $p, array $x = []) => $x + ['name' => $n, 'phone' => $p, 'consent' => '1', 'doctor_id' => 1, 'date' => '2030-01-08', 'time' => '10:00'];
// 2030-01-07 is a Monday. Doctor 1: Mon-Sat 10-14 every 10 min; Mon/Wed/Fri also 17-19.
$mon = $at('2030-01-07 08:00');
q("UPDATE settings SET value = '9999999999' WHERE name IN ('owner_phone','reception_phone')");

echo "Slots\n";
$d = doctor(1);
ok(count(free_slots($d, '2030-01-07', $mon)) === 36, 'Monday has both sessions');
ok(free_slots($d, '2030-01-07', $at('2030-01-07 10:05'))[0] === '10:40', '30 minute lead time');
ok(free_slots($d, '2030-01-13', $mon) === [], 'no slots on Sunday');

echo "Booking\n";
$a = book($person('Rahul Verma', '+91 98765 43210'), 'Online', $mon);
ok($a['token'] === 'A-01' && $a['phone'] === '9876543210' && $a['status'] === 'Booked', 'books with a token');
ok($msgs('appt_confirmed') === 1, 'confirmation queued');
throws(fn() => book($person('Priya', '9876543211'), 'Online', $mon), 'just been taken', 'same slot refused');
throws(fn() => book($person('Rahul Verma', '9876543210', ['time' => '10:10']), 'Online', $mon), 'already has', 'same patient twice refused');
throws(fn() => book($person('X Y', '12345', ['time' => '10:10']), 'Online', $mon), 'valid 10-digit', 'bad phone refused');
throws(fn() => book($person('X Y', '9876543212', ['time' => '10:05']), 'Online', $mon), 'just been taken', 'off-grid time refused');
throws(fn() => book($person('X Y', '9876543212', ['date' => '2030-02-05']), 'Online', $mon), 'date from the list', 'too far ahead refused');
throws(fn() => book(['consent' => ''] + $person('X Y', '9876543212', ['time' => '10:10']), 'Online', $mon), 'agree', 'consent needed online');
$m = book($person('Maa Verma', '9876543210', ['time' => '10:10']), 'Online', $mon);
ok($m['token'] === 'A-02' && $m['patient_id'] !== $a['patient_id'], 'family member on the same phone');

echo "Reschedule, cancel, waiting list\n";
$m2 = reschedule((int) $m['id'], 1, '2030-01-08', '11:00', $mon);
ok($m2['token'] === 'A-03' && in_array('10:10', free_slots($d, '2030-01-08', $mon), true), 'new token, old slot free');
$z = book($person('Zoya Khan', '9876543213', ['time' => '10:10']), 'Online', $mon);
ok($z['token'] === 'A-04', 'token never reused');
join_waitlist($person('Aman', '9876543214'), $mon);
set_status((int) $z['id'], 'Cancelled', [], $mon);
ok($msgs('slot_freed') === 1 && in_array('10:10', free_slots($d, '2030-01-08', $mon), true), 'cancel frees slot and tells waiting list');
throws(fn() => set_status((int) $z['id'], 'Confirmed', [], $mon), 'already Cancelled', 'cancelled stays cancelled');

echo "Reminders\n";
$r = run_jobs($at('2030-01-07 10:05'));
ok($r['reminder_24h'] === 1, 'booked 26h ahead: 24h reminder sent');
book($person('Late Booker', '9876543218', ['time' => '10:20']), 'Online', $at('2030-01-07 12:00'));
ok(run_jobs($at('2030-01-07 12:05'))['reminder_24h'] === 1, 'booked under 24h ahead: only the other patient is reminded');
$b = book($person('Sana', '9876543215', ['date' => '2030-01-09', 'time' => '12:00']), 'Online', $mon);
ok(run_jobs($at('2030-01-08 11:50'))['reminder_24h'] === 1, '24h reminder sent');
ok(run_jobs($at('2030-01-08 12:05'))['reminder_24h'] === 0, 'not sent twice');
ok(run_jobs($at('2030-01-09 11:20'))['reminder_30m'] === 0, '30 min reminder not early');
ok(run_jobs($at('2030-01-09 11:27'))['reminder_30m'] === 1, '30 min reminder sent');
ok(run_jobs($at('2030-01-09 11:32'))['reminder_30m'] === 0, 'not sent twice');

echo "Your appointments\n";
$x = book($person('Farah', '9876543230', ['date' => '2030-01-08', 'time' => '13:00']), 'Online', $mon);
$_COOKIE[MINE_COOKIE] = "$b[manage_key].bad.$x[manage_key].$x[manage_key]";
ok(array_column(my_appointments($mon), 'id') === [$x['id'], $b['id']], 'soonest first, unknown keys ignored');
ok(array_column(my_appointments($at('2030-01-09 09:00')), 'id') === [$b['id']], 'past days drop off');
q('DELETE FROM messages WHERE appointment_id = ?', [$x['id']]);
q('DELETE FROM appointments WHERE id = ?', [$x['id']]);
$_COOKIE[MINE_COOKIE] = ['x'];
ok(my_appointments($mon) === [], 'a tampered cookie is ignored');

echo "Reception\n";
$day = $at('2030-01-09 11:50');
throws(fn() => set_status((int) $b['id'], 'No-show', [], $day), '30 minutes', 'no-show too early refused');
set_status((int) $b['id'], 'Arrived', [], $day);
$w = walk_in(['name' => 'Vikram', 'phone' => '9876543216', 'doctor_id' => 1], $day);
ok($w['status'] === 'Arrived' && substr($w['appt_time'], 0, 5) === '11:50' && $w['source'] === 'Walk-in', 'walk-in takes next free slot');
ok(!in_array('11:50', free_slots($d, '2030-01-09', $day, 0), true), 'walk-in blocks that slot online');
set_status((int) $b['id'], 'In consult', [], $at('2030-01-09 12:04'));
throws(fn() => set_status((int) $w['id'], 'In consult', [], $day), 'still with token', 'one patient per doctor');
throws(fn() => set_status((int) $b['id'], 'Done', ['followup_date' => '2030-01-09'], $day), 'after today', 'follow-up must be later');
ok($msgs('feedback') === 0, 'no feedback request before Done');
set_status((int) $b['id'], 'Done', ['followup_date' => '2030-01-16'], $at('2030-01-09 12:15'));

echo "After the visit\n";
ok($msgs('feedback') === 1, 'feedback request ready as soon as the visit is Done');
run_jobs_if_due($at('2030-01-09 15:00'));
$last = setting('jobs_last_run');
run_jobs_if_due($at('2030-01-09 15:00:30'));
ok($last === '2030-01-09 15:00:00' && setting('jobs_last_run') === $last, 'queue page runs jobs at most once a minute');
ok(run_jobs($at('2030-01-13 10:05'))['followup'] === 0, 'follow-up not early');
ok(run_jobs($at('2030-01-14 10:05'))['followup'] === 1, 'follow-up reminder 2 days before');
ok(run_jobs($at('2030-01-18 10:05'))['followup'] === 1, 'last nudge 2 days after');
ok(count(followups_due('2030-01-18')) === 1, 'on the due list');
book($person('Sana', '9876543215', ['date' => '2030-01-19', 'time' => '12:00']), 'Phone', $at('2030-01-18 10:10'));
ok(followups_due('2030-01-18') === [], 'off the list once booked');
ok($msgs('weekly_report') === 2, 'one report for each of the two Mondays');
$s = report_stats('2030-01-07', '2030-01-13');
ok($s['total'] === 5 && $s['cancelled'] === 1 && $s['avg_wait'] === 14 && $s['reschedules'] === 1, 'report numbers');

echo "Dashboard\n";
$dash = dashboard_stats(7, $at('2030-01-13 12:00'));
ok($dash['trend']['labels'] === ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] && $dash['trend']['completed'] === [0, 0, 1, 0, 0, 0, 0], 'a point for every day');
ok(array_sum($dash['trend']['scheduled']) === 5 && $dash['fees_period'] === 500 && $dash['completed'] === 1, 'dashboard agrees with the report');
$dash = dashboard_stats(84, $at('2030-01-13 12:00'));
ok(count($dash['trend']['labels']) === 12 && $dash['trend']['scheduled'][11] === 5, 'long periods are grouped by week');
ok(day_capacity('2030-01-07') === 52 && day_capacity('2030-01-13') === 0, 'slots a day can take');

echo "Leave\n";
$n = add_leave(1, '2030-01-19', '2030-01-20', '', $at('2030-01-18 11:00'));
ok($n === 1 && $msgs('doctor_leave') === 1 && free_slots($d, '2030-01-19', $at('2030-01-18 11:00')) === [], 'booked patients told, slots closed');

echo "Message safety\n";
$before = $msgs('appt_confirmed');
book(['consent' => ''] + $person('No Consent', '9876543217', ['date' => '2030-01-21']), 'Phone', $at('2030-01-18 11:00'));
ok($msgs('appt_confirmed') === $before, 'no consent, no message');
ok(guard_text('Bahut CHEST PAIN hai') === 'emergency' && guard_text('सीने में दर्द') === 'emergency', 'emergency words');
ok(guard_text('kaunsi dawai loon?') === 'medical' && guard_text('bukhar') === null, 'medical question words');

echo "Double booking race\n";
$procs = [];
for ($i = 0; $i < 8; $i++) {
    $code = 'putenv("HA_DB_NAME=hospital_automation_test"); require ' . var_export(str_replace('\\', '/', dirname(__DIR__)) . '/app/bootstrap.php', true) . ';'
        . "try { book(['name'=>'Racer $i','phone'=>'980000000$i','consent'=>'1','doctor_id'=>1,'date'=>'2030-01-22','time'=>'11:00'],'Online',new DateTimeImmutable('2030-01-18 11:00')); echo 'won'; } catch (UserError) { echo 'lost'; }";
    $procs[] = [proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes), $pipes[1]];
}
$out = array_map(fn($p) => stream_get_contents($p[1]), $procs);
ok(count(array_keys($out, 'won')) === 1 && count(array_keys($out, 'lost')) === 7, '8 at once, exactly one wins: ' . implode(' ', $out));

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit($fails ? 1 : 0);
