<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

$key = input('k');
$a = appointment_by_key($key);
if (!$a) {
    http_response_code(404);
    public_header('Appointment not found');
    echo '<div class="panel"><h1 class="h3">Appointment not found</h1><p>Check the link in your message, or <a href="', path(), '">book a new appointment</a>.</p></div>';
    public_footer();
    exit;
}

handle_post('manage.php?k=' . $key, function () use ($a) {
    switch (input('do')) {
        case 'confirm': set_status((int) $a['id'], 'Confirmed'); return 'Thank you. The clinic knows you are coming.';
        case 'cancel': set_status((int) $a['id'], 'Cancelled'); return 'Your appointment has been cancelled.';
        case 'late':
            q("UPDATE appointments SET is_late = 1 WHERE id = ? AND appt_date = ? AND status IN ('Booked','Confirmed')", [$a['id'], date('Y-m-d')]);
            return 'Reception knows you are running late.';
    }
    throw new UserError('Unknown request.');
});

$today = date('Y-m-d');
$open = in_array($a['status'], ['Booked', 'Confirmed'], true) && $a['appt_date'] >= $today;
$away = $open && on_leave((int) $a['doctor_id'], $a['appt_date']);
$ahead = $a['status'] === 'Arrived' && $a['appt_date'] === $today
    ? (int) val("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appt_date = ? AND (status = 'In consult' OR (status = 'Arrived' AND (appt_time, token_no) < (?, ?)))",
        [$a['doctor_id'], $today, $a['appt_time'], $a['token_no']]) : null;
$peers = rows('SELECT id, name FROM doctors WHERE department_id = ? AND active = 1 ORDER BY name', [$a['department_id']]);

public_header('Your appointment');
?>
<?php if ($away): ?><div class="alert alert-warning"><?= e($a['doctor']) ?> is not available on this day. Please choose a new time below.</div><?php endif ?>
<div class="ticket pass <?= in_array($a['status'], ['Cancelled', 'No-show'], true) ? 'off' : '' ?>">
  <div class="ticket-top d-flex justify-content-between align-items-start">
    <div><div class="text-secondary">Your token</div><div class="big"><?= e($a['token']) ?></div></div>
    <?= badge($a['status']) ?>
  </div>
  <div class="ticket-tear"></div>
  <dl>
    <?php if ($ahead !== null): ?><div class="full"><dd><?= $ahead === 0 ? 'You are next.' : "$ahead ahead of you." ?></dd><dt>Refresh this page for the latest position.</dt></div><?php endif ?>
    <div><dt>Day</dt><dd><?= e(fmt_date($a['appt_date'])) ?></dd></div>
    <div><dt>Time</dt><dd><?= e(fmt_time($a['appt_time'])) ?></dd></div>
    <div class="full"><dt>Doctor</dt><dd><?= e($a['doctor']) ?>, <?= e($a['department']) ?></dd></div>
    <div class="full"><dt>Patient</dt><dd><?= e($a['patient']) ?></dd></div>
  </dl>
  <div class="actions">
  <?php if ($open): ?>
    <?php if ($a['status'] === 'Booked' && !$away): ?><form method="post" class="full"><?= csrf_field() ?><button class="btn btn-primary btn-lg" name="do" value="confirm">Yes, I am coming</button></form><?php endif ?>
    <?php if ($a['appt_date'] === $today && !$a['is_late'] && !$away): ?><form method="post" class="full"><?= csrf_field() ?><button class="btn btn-outline-primary" name="do" value="late">I will be late</button></form><?php endif ?>
    <button class="btn btn-outline-primary" id="show-reschedule">Change time</button>
    <form method="post" data-confirm="Cancel this appointment?"><?= csrf_field() ?><button class="btn btn-outline-danger" name="do" value="cancel">Cancel</button></form>
    <p class="full small text-secondary mb-0">Save this page's link. You need it to change or cancel your appointment.</p>
  <?php else: ?><a class="btn btn-primary btn-lg full" href="<?= path('index.php') ?>">Book another appointment</a><?php endif ?>
  </div>
</div>

<?php if ($open): ?>
<section class="panel mt-3" id="reschedule" hidden>
  <h2>Choose a new time</h2>
  <?php if (count($peers) > 1): ?>
    <label class="form-label" for="other-doctor">Doctor</label>
    <select class="form-select mb-3" id="other-doctor"><?= options(array_column($peers, 'name', 'id'), $a['doctor_id']) ?></select>
  <?php endif ?>
  <div id="dates" class="mb-3"></div><div id="slots" class="mb-3"></div>
  <div id="resched-error" class="mb-3"></div>
  <button class="btn btn-primary" id="save-time" disabled>Move appointment</button>
</section>
<?php endif ?>
<?php
public_footer(['common.js', 'picker.js', 'manage.js'], ['key' => $key, 'doctor' => (int) $a['doctor_id']]);
