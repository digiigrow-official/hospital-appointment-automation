<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf();
        $in = array_map(fn($v) => is_string($v) ? $v : '', $_POST);
        $a = input('mode') === 'phone' ? book($in, 'Phone') : walk_in($in);
        flash("Token {$a['token']}: {$a['patient']} with {$a['doctor']}, " . fmt_date($a['appt_date']) . ', ' . fmt_time($a['appt_time']) . '.');
        redirect('admin/book.php?mode=' . (input('mode') === 'phone' ? 'phone' : 'walkin'));
    } catch (UserError $e) {
        flash($e->getMessage(), 'danger'); // fall through and keep what was typed
    }
}
$p = input('patient') ? row('SELECT * FROM patients WHERE id = ?', [(int) input('patient')]) : null;
$phoneMode = input('mode') === 'phone';
$v = fn(string $k) => e(input($k) !== '' ? input($k) : ($p[$k] ?? ''));
admin_header('New booking');
?>
<div class="panel" style="max-width:760px">
  <div class="btn-group mb-4" role="group" aria-label="Booking type">
    <input type="radio" class="btn-check" name="mode" form="f" id="m1" value="walkin" <?= $phoneMode ? '' : 'checked' ?>><label class="btn btn-outline-primary" for="m1">Walk-in, here now</label>
    <input type="radio" class="btn-check" name="mode" form="f" id="m2" value="phone" <?= $phoneMode ? 'checked' : '' ?>><label class="btn btn-outline-primary" for="m2">Phone, pick a slot</label>
  </div>
  <form method="post" id="f" class="row g-3"><?= csrf_field() ?>
    <div class="col-md-6"><label class="form-label" for="doctor">Doctor</label><select class="form-select" id="doctor" name="doctor_id" required><?= doctor_options(input('doctor_id'), 'Choose a doctor') ?></select></div>
    <div class="col-12" id="slot-area"><div id="dates" class="mb-2"></div><div id="slots"></div>
      <input type="hidden" name="date" id="date"><input type="hidden" name="time" id="time"></div>
    <div class="col-md-6"><label class="form-label" for="phone">Mobile number</label><input class="form-control" id="phone" name="phone" type="tel" required value="<?= $v('phone') ?>"></div>
    <div class="col-md-6"><label class="form-label" for="name">Patient name</label><input class="form-control" id="name" name="name" required maxlength="100" value="<?= $v('name') ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="age">Age</label><input class="form-control" id="age" name="age" type="number" min="0" max="120" value="<?= $v('age') ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="gender">Gender</label><select class="form-select" id="gender" name="gender"><?= options(['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other'], input('gender') ?: ($p['gender'] ?? ''), 'Select') ?></select></div>
    <div class="col-md-6"><label class="form-label" for="reason">Reason (optional)</label><input class="form-control" id="reason" name="reason" maxlength="150" value="<?= $v('reason') ?>"></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" <?= input('consent') || !empty($p['consent']) ? 'checked' : '' ?>><label class="form-check-label" for="consent">Patient agrees to WhatsApp messages about appointments</label></div></div>
    <div class="col-12"><button class="btn btn-primary" id="save">Give token</button></div>
  </form>
</div>
<?php admin_footer(['common.js', 'picker.js', 'desk.js']);
