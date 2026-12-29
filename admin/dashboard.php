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

$sentence = $r['rating'] ? "Patients rated their visits {$r['rating']} out of 5 ({$r['ratings']} " . ($r['ratings'] === 1 ? 'rating' : 'ratings') . ').' : 'No patient ratings in this period yet.';
if ($r['avg_wait'] !== null) $sentence .= " They waited {$r['avg_wait']} min on average.";
if ($r['busiest']) $sentence .= " Busiest time: {$r['busiest']}.";

$switch = '<div class="segmented" role="group" aria-label="Period for the charts">';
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

<div class="dash-row wide-left">
  <section class="panel">
    <div class="panel-head"><div><h2>Appointment trends</h2><p><?= $last ?><?= $days > 31 ? ', by week' : '' ?></p></div>
      <div class="legend"><span><i class="c1"></i>Scheduled</span><span><i class="c2"></i>Completed</span></div></div>
    <div class="minis"><div class="on"><span>Scheduled</span><b><?= $r['total'] ?></b></div><div><span>Completed</span><b><?= $s['completed'] ?></b></div><div><span>Cancelled</span><b><?= $r['cancelled'] ?></b></div></div>
    <div class="chart" id="trend"></div>
  </section>
  <section class="panel update">
    <div class="update-top"><span class="update-icon"><?= icon('pulse') ?></span><span class="update-tag"><?= $last ?></span></div>
    <h2>Clinic update</h2>
    <p><?= e($sentence) ?></p>
    <?php foreach (['Slots filled today' => $s['slots_filled'], 'Patients who turned up' => $s['turned_up'], 'Follow-ups kept' => $s['followups_kept']] as $l => $v): ?>
    <div class="meter"><div><span><?= $l ?></span><b><?= $v === null ? 'No data yet' : "$v%" ?></b></div><div class="meter-track"><i style="width:<?= (int) $v ?>%"></i></div></div>
    <?php endforeach ?>
    <a class="update-link nav-link" href="reports.php">View full report <?= icon('arrow') ?></a>
  </section>
</div>

<div class="dash-row">
  <section class="panel">
    <div class="panel-head"><div><h2>Consultation fees</h2><p><?= $last ?><?= $days > 31 ? ', by week' : '' ?></p></div></div>
    <div class="figure"><b><?= inr($s['fees_period']) ?></b> <?= $change($s['fees_period_change'], '%', "vs previous {$periods[$days]}") ?></div>
    <div class="chart" id="fees"></div>
  </section>
  <section class="panel">
    <div class="panel-head"><div><h2>Patient demographics</h2><p>Age by gender, <?= strtolower($last) ?></p></div>
      <div class="legend"><span><i class="c1"></i>Male: <?= array_sum($s['people']['Male']) ?></span><span><i class="c2"></i>Female: <?= array_sum($s['people']['Female']) ?></span></div></div>
    <div class="chart" id="people"></div>
    <?php if ($n = $s['people']['left_out']): ?><p class="chart-note"><?= $n ?> <?= $n === 1 ? 'patient is' : 'patients are' ?> not shown: age or gender missing, or gender “Other”.</p><?php endif ?>
  </section>
</div>

<div class="dash-row">
  <section class="panel"><div class="panel-head"><div><h2>Next patients today</h2><p id="updated">&nbsp;</p></div><a class="btn btn-sm btn-outline-primary" href="index.php">Open queue</a></div><div id="next">Loading…</div></section>
  <section class="panel"><div class="panel-head"><div><h2>Doctors today</h2><p>Sitting or with bookings</p></div></div><div id="doctors">Loading…</div></section>
</div>
<?php admin_footer(['common.js', 'charts.js', 'dashboard.js'], ['trend' => $s['trend'], 'people' => $s['people']]);
