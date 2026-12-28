<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';

$departments = rows('SELECT DISTINCT p.id, p.name FROM departments p JOIN doctors d ON d.department_id = p.id AND d.active = 1 WHERE p.active = 1 ORDER BY p.name');
$doctors = rows('SELECT d.*, p.name AS department, GROUP_CONCAT(DISTINCT s.weekday ORDER BY s.weekday) days
                 FROM doctors d JOIN departments p ON p.id = d.department_id AND p.active = 1
                 LEFT JOIN schedules s ON s.doctor_id = d.id WHERE d.active = 1 GROUP BY d.id ORDER BY d.name');

/** "Mon to Sat" for a run of days, otherwise "Mon, Wed, Fri". */
function days_label(?string $csv): string
{
    if (!$csv) return 'OPD days not set';
    $names = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $d = array_map('intval', explode(',', $csv));
    $run = count($d) > 2 && end($d) - $d[0] === count($d) - 1;
    return $run ? $names[$d[0]] . ' to ' . $names[end($d)] : implode(', ', array_map(fn($x) => $names[$x], $d));
}

function next_free(array $doctor, DateTimeImmutable $now): string
{
    foreach (open_dates($doctor, $now) as $d) {
        if (!$d['free']) continue;
        $day = match ($d['date']) {
            $now->format('Y-m-d') => 'today',
            $now->modify('+1 day')->format('Y-m-d') => 'tomorrow',
            default => $d['label'],
        };
        return "Free $day, " . fmt_time(free_slots($doctor, $d['date'], $now)[0]);
    }
    return '';
}

/** Initials without the title: "Dr. Neha Mehta" gives "NM". */
function initials(string $name): string
{
    $w = preg_split('/\s+/u', trim(preg_replace('/^dr\.?\s+/i', '', $name)));
    return mb_strtoupper(mb_substr($w[0], 0, 1) . (count($w) > 1 ? mb_substr(end($w), 0, 1) : ''));
}

// A follow-up link carries the old visit's key, so its details can be filled in.
$from = input('f') ? appointment_by_key(input('f')) : null;
$date = valid_date(input('date')) ? input('date') : '';

public_header('Book an appointment', ['Book your doctor in a minute', 'Choose a doctor and a time that suits you. You get your token number straight away.']);
?>
<div id="booking" class="book-grid">
  <div>
    <section class="panel">
      <h2>Choose a doctor</h2>
      <?php if (!$doctors): ?><p class="mb-0">Online booking is not open yet. Please call the hospital.</p><?php endif ?>
      <?php if (count($departments) > 1): ?>
      <div class="chips" id="departments" role="group" aria-label="Department">
        <button type="button" aria-pressed="true" data-id="">All</button>
        <?php foreach ($departments as $d): ?><button type="button" aria-pressed="false" data-id="<?= $d['id'] ?>"><?= e($d['name']) ?></button><?php endforeach ?>
      </div>
      <?php endif ?>
      <div class="doctors" id="doctors">
        <?php foreach ($doctors as $d): $next = next_free($d, now()); $fee = $d['fee'] ? '₹' . number_format((int) $d['fee']) : ''; ?>
        <button type="button" aria-pressed="false" data-id="<?= $d['id'] ?>" data-dept="<?= $d['department_id'] ?>" data-name="<?= e($d['name']) ?>" data-fee="<?= e($fee) ?>">
          <span class="avatar" aria-hidden="true"><?= e(initials($d['name'])) ?></span>
          <span><strong><?= e($d['name']) ?></strong>
            <span class="sub d-block"><?= e($d['department']) ?>, <span class="text-nowrap"><?= e(days_label($d['days'])) ?></span></span>
            <span class="<?= $next ? 'next' : 'sub' ?> d-block"><?= e($next ?: 'No free slots in the next few days') ?></span></span>
          <span class="fee"><?= e($fee) ?></span>
        </button>
        <?php endforeach ?>
      </div>
    </section>

    <section class="panel" id="step-date" hidden><h2>Choose a day</h2><div id="dates"></div></section>
    <section class="panel" id="step-slot" hidden><h2>Choose a time</h2><div id="slots"></div></section>

    <section class="panel" id="step-details" hidden>
      <h2 id="details-title">Who is the appointment for?</h2>
      <p class="chosen" id="chosen"></p>
      <p id="waitlist-note" hidden>This day is full. Leave your number and we will message you if someone cancels.</p>
      <form id="book-form">
        <div class="row g-3">
          <div class="col-sm-6"><label class="form-label" for="name">Patient name</label>
            <input class="form-control" id="name" name="name" required minlength="2" maxlength="100" autocomplete="name" value="<?= e($from['patient'] ?? '') ?>"></div>
          <div class="col-sm-6"><label class="form-label" for="phone">WhatsApp number</label>
            <input class="form-control" id="phone" name="phone" required type="tel" inputmode="tel" autocomplete="tel" value="<?= e($from['phone'] ?? '') ?>"></div>
          <div id="booking-only" class="col-12"><div class="row g-3">
            <div class="col-5 col-sm-3"><label class="form-label" for="age">Age</label>
              <input class="form-control" id="age" name="age" type="number" inputmode="numeric" min="0" max="120" value="<?= e($from['age'] ?? '') ?>"></div>
            <div class="col-7 col-sm-3"><label class="form-label" for="gender">Gender</label>
              <select class="form-select" id="gender" name="gender"><?= options(['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other'], $from['gender'] ?? '', 'Select') ?></select></div>
            <div class="col-sm-6"><label class="form-label" for="reason">Reason for visit (optional)</label>
              <input class="form-control" id="reason" name="reason" maxlength="150" placeholder="Fever, follow-up"></div>
          </div></div>
          <div class="col-12"><div class="form-check">
            <input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" required>
            <label class="form-check-label" for="consent">Send appointment details and reminders to this number on WhatsApp.</label></div></div>
          <div class="col-12" id="form-error"></div>
          <div class="col-12 d-grid d-sm-block"><button class="btn btn-primary btn-lg" type="submit">Confirm appointment</button></div>
        </div>
      </form>
    </section>
  </div>

  <aside aria-label="Your choices">
    <div class="ticket" aria-live="polite">
      <div class="ticket-top"><h2>Your appointment</h2></div>
      <div class="ticket-tear"></div>
      <dl>
        <div><dt>Doctor</dt><dd id="sum-doctor" class="blank">Not chosen yet</dd></div>
        <div><dt>Day and time</dt><dd id="sum-time" class="blank">Not chosen yet</dd></div>
        <div><dt>Consultation fee</dt><dd id="sum-fee" class="blank">Shown for each doctor</dd></div>
      </dl>
    </div>
  </aside>
</div>

<section class="panel" id="emergency" tabindex="-1" hidden>
  <h1 class="h2 text-danger">Please do not wait for an appointment</h1>
  <p>This may be an emergency. Go to the nearest hospital now, or call an ambulance. No appointment has been booked, and our reception has been alerted.</p>
  <div class="d-grid d-sm-flex gap-2"><a class="btn btn-danger btn-lg" href="tel:108">Call 108</a>
  <?php if ($p = setting('reception_phone')): ?><a class="btn btn-outline-danger btn-lg" href="tel:<?= e($p) ?>">Call our reception</a><?php endif ?></div>
</section>
<section class="panel" id="waitlisted" tabindex="-1" hidden>
  <h1 class="h2">You are on the waiting list</h1>
  <p class="mb-0">We will message you if a slot opens. The first person to book gets it.</p>
</section>
<?php
public_footer(['common.js', 'picker.js', 'book.js'], ['doctor' => (int) ($from['doctor_id'] ?? input('doctor')), 'date' => $date]);
