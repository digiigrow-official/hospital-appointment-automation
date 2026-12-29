<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login();
$from = valid_date(input('from')) ? input('from') : date('Y-m-d');
$to = valid_date(input('to')) ? input('to') : date('Y-m-d', strtotime('+7 day'));
$query = http_build_query(['from' => $from, 'to' => $to, 'doctor' => input('doctor'), 'status' => input('status')]);

handle_post("admin/appointments.php?$query", function () {
    $s = input('set');
    if (!in_array($s, ['Cancelled', 'No-show', 'Done'], true)) throw new UserError('Unknown request.');
    $a = set_status((int) input('id'), $s);
    return "{$a['token']}, {$a['patient']}: " . strtolower($s) . '.';
});

$where = 'WHERE a.appt_date BETWEEN ? AND ?';
$args = [$from, $to];
if (input('doctor')) { $where .= ' AND a.doctor_id = ?'; $args[] = (int) input('doctor'); }
if (isset(TRANSITIONS[input('status')])) { $where .= ' AND a.status = ?'; $args[] = input('status'); }
$list = rows(APPT_SQL . "$where ORDER BY a.appt_date, a.appt_time, a.token_no LIMIT 501", $args);
$more = count($list) > 500;
$list = array_slice($list, 0, 500);
admin_header('Appointments');
?>
<form class="row g-2 mb-3 align-items-end">
  <div class="col-6 col-md-auto"><label class="form-label small" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="col-6 col-md-auto"><label class="form-label small" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="col-6 col-md-auto"><label class="form-label small" for="doctor">Doctor</label><select class="form-select" id="doctor" name="doctor"><?= doctor_options(input('doctor'), 'All doctors') ?></select></div>
  <div class="col-6 col-md-auto"><label class="form-label small" for="status">Status</label><select class="form-select" id="status" name="status"><?= options(array_combine(array_keys(TRANSITIONS), array_keys(TRANSITIONS)), input('status'), 'All') ?></select></div>
  <div class="col-12 col-md-auto"><button class="btn btn-primary">Show</button></div>
</form>
<?php if ($more): ?><p>Showing the first 500. Choose a shorter period to see the rest.</p><?php endif ?>
<div class="table-panel wide">
<?php if (!$list): ?><div class="empty">No appointments in this period.</div><?php else: ?>
<table class="table"><thead><tr><th>Date</th><th>Time</th><th>Token</th><th>Patient</th><th>Doctor</th><th>Source</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($list as $a): $next = TRANSITIONS[$a['status']]; $start = strtotime("{$a['appt_date']} {$a['appt_time']}"); ?>
<tr><td class="text-nowrap"><?= e(fmt_date($a['appt_date'])) ?></td><td class="text-nowrap"><?= e(fmt_time($a['appt_time'])) ?></td><td><?= e($a['token']) ?></td>
<td class="main"><a href="patients.php?id=<?= $a['patient_id'] ?>"><?= e($a['patient']) ?></a></td><td><?= e($a['doctor']) ?></td><td><?= e($a['source']) ?></td><td><?= badge($a['status']) ?></td>
<td class="text-end text-nowrap"><form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>">
<?php if (in_array($a['status'], ['Booked', 'Confirmed'], true) && $a['appt_date'] >= date('Y-m-d')): ?><a class="btn btn-sm btn-outline-secondary" href="<?= path('manage.php?k=' . $a['manage_key']) ?>">Reschedule</a><?php endif ?>
<?php if (in_array('No-show', $next, true) && time() >= $start + 1800): ?><button class="btn btn-sm btn-outline-secondary" name="set" value="No-show">No-show</button><?php endif ?>
<?php if ($a['status'] === 'In consult' && $a['appt_date'] < date('Y-m-d')): ?><button class="btn btn-sm btn-outline-secondary" name="set" value="Done">Mark done</button><?php endif ?>
<?php if (in_array('Cancelled', $next, true)): ?><button class="btn btn-sm btn-outline-danger" name="set" value="Cancelled" onclick="return confirm('Cancel this appointment?')">Cancel</button><?php endif ?>
</form></td></tr>
<?php endforeach ?></tbody></table><?php endif ?></div>
<?php admin_footer();
