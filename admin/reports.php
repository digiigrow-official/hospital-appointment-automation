<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login('admin');
$days = in_array((int) input('days'), [7, 30, 90], true) ? (int) input('days') : 30;
$from = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));
$s = report_stats($from, date('Y-m-d'));
$pct = fn($a, $b) => $b ? round(100 * $a / $b) . '%' : '–';
$bars = function (string $title, array $data, int $total) {
    echo '<div class="panel h-100"><h2>', e($title), '</h2>';
    if (!$data) echo '<p class="mb-0 text-secondary">No appointments in this period.</p>';
    $max = $data ? max($data) : 1;
    foreach ($data as $label => $n) {
        $share = round(100 * $n / $total);
        echo '<div class="bar-row" title="', e("$label: $n of $total ($share%)"), '"><span>', e($label), '</span><div class="track"><div class="fill" style="width:', round(100 * $n / $max, 1), '%"></div></div><span class="num">', $n, ' <span class="text-secondary">(', $share, '%)</span></span></div>';
    }
    echo '</div>';
};
$comments = rows("SELECT f.*, d.name doctor, a.appt_date FROM feedback f JOIN appointments a ON a.id = f.appointment_id JOIN doctors d ON d.id = a.doctor_id WHERE a.appt_date >= ? AND f.comment <> '' ORDER BY f.created_at DESC LIMIT 20", [$from]);
admin_header('Reports');
?>
<ul class="nav nav-pills mb-3"><?php foreach ([7, 30, 90] as $n): ?><li class="nav-item"><a class="nav-link <?= $n === $days ? 'active' : '' ?>" <?= $n === $days ? 'aria-current="page" style="background:var(--brand)"' : '' ?> href="?days=<?= $n ?>">Last <?= $n ?> days</a></li><?php endforeach ?></ul>
<div class="tiles mb-3"><?php foreach ([
    'Appointments' => $s['total'], 'Booked online' => $pct($s['by_source']['Online'] ?? 0, $s['total']), 'No-shows' => $s['noshow_rate'] . '%',
    'Average wait' => $s['avg_wait'] === null ? '–' : $s['avg_wait'] . ' min', 'Follow-ups kept' => $pct($s['followups_kept'], $s['followups_due']),
    'Rating' => $s['rating'] ? "{$s['rating']} ★" : '–', 'Rescheduled' => $s['reschedules'], 'Cancelled' => $s['cancelled'], 'Busiest hour' => $s['busiest'] ?? '–'] as $k => $v): ?>
<div class="tile"><span><?= $k ?></span><b><?= e($v) ?></b></div><?php endforeach ?></div>
<div class="row g-3 mb-3"><div class="col-lg-6"><?php $bars('Appointments by source', $s['by_source'], $s['total']) ?></div><div class="col-lg-6"><?php $bars('Appointments by doctor', $s['by_doctor'], $s['total']) ?></div></div>
<div class="panel"><h2>Are reminders working?</h2>
<table class="table mb-0"><thead><tr><th>Patients who</th><th>Visits</th><th>No-show rate</th></tr></thead><tbody>
<?php foreach (['confirmed' => 'Confirmed they were coming', 'unconfirmed' => 'Did not reply'] as $k => $l): ?><tr><td><?= $l ?></td><td><?= $s[$k]['n'] ?></td><td><?= $s[$k]['rate'] === null ? '–' : $s[$k]['rate'] . '%' ?></td></tr><?php endforeach ?></tbody></table></div>
<?php if ($comments): ?><div class="panel"><h2>Comments</h2><?php foreach ($comments as $c): ?><p class="mb-2"><strong><?= $c['rating'] ?> ★</strong> <?= e($c['comment']) ?> <span class="text-secondary small"><?= e($c['doctor']) ?>, <?= e(fmt_date($c['appt_date'])) ?></span></p><?php endforeach ?></div><?php endif ?>
<?php admin_footer();
