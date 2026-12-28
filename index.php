<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

$departments = rows('SELECT DISTINCT p.id, p.name FROM departments p JOIN doctors d ON d.department_id = p.id AND d.active = 1 WHERE p.active = 1 ORDER BY p.name');
$doctors = rows('SELECT d.id, d.name, d.fee, d.department_id, GROUP_CONCAT(DISTINCT s.weekday ORDER BY s.weekday) days
                 FROM doctors d LEFT JOIN schedules s ON s.doctor_id = d.id WHERE d.active = 1 GROUP BY d.id ORDER BY d.name');
$dayNames = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

// A follow-up link carries the old visit's key, so its details can be filled in.
$from = input('f') ? appointment_by_key(input('f')) : null;
$date = valid_date(input('date')) ? input('date') : '';

public_header('Book an appointment');
?>
<div id="booking">
  <h1 class="h3">Book an appointment</h1>
  <p class="text-secondary">Choose a doctor and a free time. You get a token number straight away.</p>

  <?php if (!$departments): ?><div class="panel">Online booking is not open yet. Please call the clinic.</div><?php endif ?>

  <section class="panel" <?= $departments ? '' : 'hidden' ?>>
    <h2>Department</h2>
    <div class="pick" id="departments">
      <?php foreach ($departments as $d): ?>
        <button type="button" aria-pressed="false" data-id="<?= $d['id'] ?>"><?= e($d['name']) ?></button>
      <?php endforeach ?>
    </div>
  </section>

  <section class="panel" id="step-doctor" hidden>
    <h2>Doctor</h2>
    <div class="pick" id="doctors">
      <?php foreach ($doctors as $d): ?>
        <button type="button" aria-pressed="false" data-id="<?= $d['id'] ?>" data-dept="<?= $d['department_id'] ?>">
          <?= e($d['name']) ?>
          <small><?= $d['days'] ? e(implode(', ', array_map(fn($x) => $dayNames[(int) $x], explode(',', $d['days'])))) : 'No OPD days set' ?></small>
          <?php if ($d['fee']): ?><small>Fee ₹<?= number_format((int) $d['fee']) ?></small><?php endif ?>
        </button>
      <?php endforeach ?>
    </div>
  </section>

  <section class="panel" id="step-date" hidden><h2>Day</h2><div id="dates"></div></section>
  <section class="panel" id="step-slot" hidden><h2>Time</h2><div id="slots"></div></section>

  <section class="panel" id="step-details" hidden>
    <h2 id="details-title">Patient details</h2>
    <p id="waitlist-note" hidden>This day is full. Leave your number and we will message you if someone cancels.</p>
    <form id="book-form">
      <div class="row g-3">
        <div class="col-sm-6"><label class="form-label" for="name">Patient name</label>
          <input class="form-control" id="name" name="name" required minlength="2" maxlength="100" autocomplete="name" value="<?= e($from['patient'] ?? '') ?>"></div>
        <div class="col-sm-6"><label class="form-label" for="phone">WhatsApp number</label>
          <input class="form-control" id="phone" name="phone" required type="tel" inputmode="tel" autocomplete="tel" value="<?= e($from['phone'] ?? '') ?>"></div>
        <div id="booking-only" class="col-12"><div class="row g-3">
          <div class="col-6 col-sm-3"><label class="form-label" for="age">Age</label>
            <input class="form-control" id="age" name="age" type="number" min="0" max="120" value="<?= e($from['age'] ?? '') ?>"></div>
          <div class="col-6 col-sm-3"><label class="form-label" for="gender">Gender</label>
            <select class="form-select" id="gender" name="gender"><?= options(['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other'], $from['gender'] ?? '', 'Select') ?></select></div>
          <div class="col-sm-6"><label class="form-label" for="reason">Reason for visit (optional)</label>
            <input class="form-control" id="reason" name="reason" maxlength="150" placeholder="For example: fever, follow-up"></div>
        </div></div>
        <div class="col-12"><div class="form-check">
          <input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" required>
          <label class="form-check-label" for="consent">Send appointment details and reminders to this number on WhatsApp.</label></div></div>
        <div class="col-12" id="form-error"></div>
        <div class="col-12"><button class="btn btn-primary btn-lg" type="submit">Confirm appointment</button></div>
      </div>
    </form>
  </section>
</div>

<section class="panel border-danger" id="emergency" tabindex="-1" hidden>
  <h1 class="h3 text-danger">Please do not wait for an appointment</h1>
  <p>This may be an emergency. Go to the nearest hospital now, or call an ambulance. No appointment has been booked, and our reception has been alerted.</p>
  <a class="btn btn-danger btn-lg" href="tel:108">Call 108</a>
  <?php if ($p = setting('reception_phone')): ?><a class="btn btn-outline-danger btn-lg" href="tel:<?= e($p) ?>">Call the clinic</a><?php endif ?>
</section>
<section class="panel" id="waitlisted" tabindex="-1" hidden>
  <h1 class="h3">You are on the waiting list</h1>
  <p class="mb-0">We will message you if a slot opens. The first person to book gets it.</p>
</section>
<?php
public_footer(['common.js', 'picker.js', 'book.js'], ['doctor' => (int) ($from['doctor_id'] ?? input('doctor')), 'date' => $date]);
