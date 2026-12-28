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
<div class="panel">
  <div class="d-flex justify-content-between align-items-start mb-3">
    <div><h1 class="h4 mb-1"><?= e($a['patient']) ?></h1><?= badge($a['status']) ?></div>
    <div class="text-end"><div class="small text-secondary mb-1">Token</div><div class="token"><?= e($a['token']) ?></div></div>
  </div>
  <p class="mb-1"><strong><?= e(fmt_date($a['appt_date'])) ?>, <?= e(fmt_time($a['appt_time'])) ?></strong></p>
  <p class="mb-1"><?= e($a['doctor']) ?>, <?= e($a['department']) ?></p>
  <?php if ($m = setting('address_map')): ?>
    <p class="mb-0"><?= preg_replace_callback('#https?://\S+#', fn($u) => '<br><a href="' . $u[0] . '" rel="noopener">Directions to the clinic</a>', e($m)) ?></p>
  <?php endif ?>
  <?php if ($ahead !== null): ?><p class="mt-3 mb-0"><strong><?= $ahead === 0 ? 'You are next.' : "$ahead ahead of you." ?></strong> Refresh this page for the latest position.</p><?php endif ?>

  <?php if ($open): ?>
  <div class="d-flex flex-wrap gap-2 mt-4">
    <?php if ($a['status'] === 'Booked' && !$away): ?><form method="post"><?= csrf_field() ?><button class="btn btn-primary" name="do" value="confirm">Yes, I am coming</button></form><?php endif ?>
    <?php if ($a['appt_date'] === $today && !$a['is_late'] && !$away): ?><form method="post"><?= csrf_field() ?><button class="btn btn-outline-primary" name="do" value="late">I will be late</button></form><?php endif ?>
    <button class="btn btn-outline-primary" id="show-reschedule">Change time</button>
    <form method="post" data-confirm="Cancel this appointment?"><?= csrf_field() ?><button class="btn btn-outline-danger" name="do" value="cancel">Cancel appointment</button></form>
  </div>
  <p class="small text-secondary mt-3 mb-0">Save this page's link. You need it to change or cancel your appointment.</p>
  <?php else: ?><a class="btn btn-primary mt-4" href="<?= path('index.php') ?>">Book another appointment</a><?php endif ?>
</div>

<?php if ($open): ?>
<section class="panel" id="reschedule" hidden>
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
