<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/dashboard.php';
require_login('admin');
$periods = [7 => '7 days', 30 => '30 days', 84 => '12 weeks'];
$days = isset($periods[(int) input('days')]) ? (int) input('days') : 7;
$s = dashboard_stats($days, now());
$r = $s['report'];
$last = "Last {$periods[$days]}";

$change = function (?float $n, string $unit, string $vs): string {
    if ($n === null) return '';
    $dir = $n > 0 ? 'up' : ($n < 0 ? 'down' : 'flat');
    return '<span class="chip-change ' . $dir . '">' . ($dir === 'flat' ? '' : icon("trend-$dir")) . ($n > 0 ? '+' : '') . e($n) . $unit . ' <span>' . e($vs) . '</span></span>';
};
$kpi = fn(string $icon, string $tone, string $label, string $value, string $note, string $chip, string $href, string $id = '') =>
    '<a class="kpi" href="' . $href . '"><span class="kpi-top"><span class="kpi-icon ' . $tone . '">' . icon($icon) . '</span>' . $chip . '</span>'
    . '<span class="kpi-label">' . $label . '</span><b' . ($id ? " id=\"$id\"" : '') . '>' . $value . '</b><small' . ($id ? " id=\"$id-note\"" : '') . '>' . $note . '</small></a>';

$before = "the {$periods[$days]} before";
$diff = $r['total'] - $s['total_before'];
$feeDiff = $s['fees_period_change'];
$count = fn(int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);
$male = array_sum($s['people']['Male']);
$female = array_sum($s['people']['Female']);
$ages = array_filter(array_combine($s['people']['labels'], array_map(fn($m, $f) => $m + $f, $s['people']['Male'], $s['people']['Female'])));
$online = $r['by_source']['Online'] ?? 0;
$none = 'No data yet';

// Each line: what was measured, the number, and what it means in plain words.
$report = [
    'Appointments' => [
        'Appointments' => [$r['total'], ($diff ? abs($diff) . ($diff > 0 ? ' more than in ' : ' fewer than in ') : 'Same as in ') . "$before. Cancelled ones are not counted."],
        'Visits completed' => [$s['completed'], 'Patients who came and were seen by the doctor.'],
        'Did not come' => [$r['noshow'], 'Missed the appointment without cancelling.' . ($s['turned_up'] === null ? '' : " {$s['turned_up']}% of patients did turn up.")],
        'Cancelled' => [$r['cancelled'], 'Appointments called off before the visit.'],
        'Booked online' => [$online, 'Booked by patients on the website' . ($r['total'] ? ': ' . round(100 * $online / $r['total']) . '% of all appointments.' : '.')],
        'Busiest time' => [$r['busiest'] ?? $none, 'The day and hour with the most appointments.'],
        'Slots filled today' => [$s['slots_filled'] === null ? $none : "{$s['slots_filled']}%", $s['slots_filled'] === null ? 'No doctor sits today.' : 'How much of today’s appointment time is booked.'],
    ],
    'Money' => [
        'Consultation fees' => [inr($s['fees_period']), 'Completed visits × each doctor’s current fee.' . ($feeDiff === null ? '' : ($feeDiff ? ' ' . abs($feeDiff) . '% ' . ($feeDiff > 0 ? 'more than in ' : 'less than in ') : ' Same as in ') . "$before.")],
    ],
    'Patients' => [
        'Average wait' => [$r['avg_wait'] === null ? $none : "{$r['avg_wait']} min", 'Time from arriving at the clinic to seeing the doctor.'],
        'Patient rating' => [$r['rating'] ? "{$r['rating']} out of 5" : $none, $r['rating'] ? 'Average of ' . $count($r['ratings'], 'rating', 'ratings') . ' left after visits.' : 'Patients can leave a rating after their visit.'],
        'Follow-ups kept' => [$s['followups_kept'] === null ? $none : "{$r['followups_kept']} of {$r['followups_due']}", 'Patients who came back after the doctor asked them to.'],
        'Men and women' => [$ages ? "$male male, $female female" : $none, 'Each patient is counted once.' . ($s['people']['left_out'] ? ' Not included: ' . $count($s['people']['left_out'], 'patient', 'patients') . ' with age or gender missing, or gender “Other”.' : '')],
        'Most common age' => [$ages ? array_search(max($ages), $ages, true) : $none, $ages ? 'Patients by age: ' . implode(', ', array_map(fn($a, $n) => "$a ($n)", array_keys($ages), $ages)) . '.' : 'The age group with the most patients.'],
    ],
];

$switch = '<div class="segmented" role="group" aria-label="Period for the report">';
foreach ($periods as $n => $l) $switch .= '<a class="nav-link' . ($n === $days ? ' active" aria-current="true' : '') . '" href="?days=' . $n . '">' . $l . '</a>';
admin_header('Dashboard', $switch . '</div>');
?>
<div id="alerts"></div>
<div id="error" class="mb-3" hidden></div>
<div class="kpis">
<?= $kpi('patients', 'tone-blue', 'Total patients', number_format($s['patients']), $s['patients_new'] . ' new this month', '', 'patients.php') ?>
<?= $kpi('doctors', 'tone-green', 'Active doctors', (string) $s['doctors'], $s['doctors_today'] . ($s['doctors_today'] === 1 ? ' sits' : ' sit') . ' today', '', 'doctors.php') ?>
<?= $kpi('calendar', 'tone-sun', "Today's appointments", (string) $s['today'], '&nbsp;', $change((float) ($s['today'] - $s['last_week']), '', 'vs last ' . date('D')), 'index.php', 'today') ?>
<?= $kpi('rupee', 'tone-green', 'Consultation fees this month', inr($s['fees_month']), 'Finished visits × current fee', $change($s['fees_month_change'], '%', "vs {$s['fees_month_vs']}"), 'reports.php') ?>
</div>

<section class="panel report">
  <div class="panel-head"><div><h2>Clinic report</h2><p><?= $last ?>, <?= e(fmt_date($s['from'])) ?> to <?= e(fmt_date($s['to'])) ?></p></div><a class="btn btn-sm btn-outline-primary" href="reports.php">View full report</a></div>
  <?php foreach ($report as $group => $lines): ?>
  <h3><?= $group ?></h3>
  <dl><?php foreach ($lines as $label => [$value, $meaning]): ?><div><dt><?= $label ?></dt><dd class="value"><?= e($value) ?></dd><dd><?= e($meaning) ?></dd></div><?php endforeach ?></dl>
  <?php endforeach ?>
</section>

<div class="dash-row">
  <section class="panel"><div class="panel-head"><div><h2>Next patients today</h2><p id="updated">&nbsp;</p></div><a class="btn btn-sm btn-outline-primary" href="index.php">Open queue</a></div><div id="next">Loading…</div></section>
  <section class="panel"><div class="panel-head"><div><h2>Doctors today</h2><p>Sitting or with bookings</p></div></div><div id="doctors">Loading…</div></section>
</div>
<?php admin_footer(['common.js', 'dashboard.js']);
