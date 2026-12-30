<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login();
$id = (int) input('id');

if ($id) {
    handle_post("admin/patients.php?id=$id", function () use ($id) {
        $on = input('consent') === '1';
        q('UPDATE patients SET consent = ?, consent_at = ? WHERE id = ?', [(int) $on, $on ? sql_time(now()) : null, $id]);
        if (!$on) q("UPDATE messages SET status = 'expired' WHERE patient_id = ? AND status = 'pending'", [$id]);
        return $on ? 'This patient will get messages.' : 'This patient will not get messages.';
    });
    $p = row('SELECT * FROM patients WHERE id = ?', [$id]);
    if (!$p) redirect('admin/patients.php');
    $visits = rows(APPT_SQL . 'WHERE a.patient_id = ? ORDER BY a.appt_date DESC, a.appt_time DESC', [$id]);
    $family = rows('SELECT id, name FROM patients WHERE phone = ? AND id <> ? ORDER BY name', [$p['phone'], $id]);
    admin_header($p['name'], '<a class="btn btn-primary" href="book.php?patient=' . $id . '">New booking</a>');
    ?>
    <div class="panel mb-3">
      <p class="mb-1"><a href="tel:<?= e($p['phone']) ?>"><?= e($p['phone']) ?></a><?= $p['age'] !== null ? ', ' . (int) $p['age'] . ' yrs' : '' ?><?= $p['gender'] ? ', ' . e($p['gender']) : '' ?></p>
      <?php if ($family): ?><p class="mb-1">Same number: <?= implode(', ', array_map(fn($f) => '<a href="patients.php?id=' . $f['id'] . '">' . e($f['name']) . '</a>', $family)) ?></p><?php endif ?>
      <form method="post"><?= csrf_field() ?><?= $p['consent'] ? 'Agreed to WhatsApp messages on ' . e(date('j M Y', strtotime($p['consent_at']))) . '.' : 'Has not agreed to WhatsApp messages.' ?>
        <button class="btn btn-sm btn-link" name="consent" value="<?= $p['consent'] ? 0 : 1 ?>"><?= $p['consent'] ? 'Stop messages' : 'Patient has agreed' ?></button></form>
    </div>
    <div class="table-panel"><?php if (!$visits): ?><div class="empty">No visits yet.</div><?php else: ?><table class="table"><thead><tr><th>Date</th><th>Token</th><th>Doctor</th><th>Reason</th><th>Status</th><th>Follow-up</th></tr></thead><tbody>
    <?php foreach ($visits as $a): ?><tr><td class="text-nowrap"><?= e(date('j M Y', strtotime($a['appt_date']))) ?>, <?= e(fmt_time($a['appt_time'])) ?></td><td><?= e($a['token']) ?></td><td><?= e($a['doctor']) ?></td><td><?= e($a['reason']) ?></td><td><?= badge($a['status']) ?></td><td><?= $a['followup_date'] ? e(fmt_date($a['followup_date'])) : '' ?></td></tr><?php endforeach ?>
    </tbody></table><?php endif ?></div>
    <?php
    admin_footer();
    exit;
}

$s = input('q');
$like = '%' . addcslashes($s, '%_\\') . '%';
$phone = $like;
if (preg_match('/^[\d\s+()-]*\d[\d\s+()-]*$/', $s)) { // a number, however it was typed: 98765 43210, +91 98765 43210, 098765 43210
    $phone = '%' . preg_replace('/^(?:91|0)(?=\d{10}$)/', '', preg_replace('/\D/', '', $s)) . '%';
}
$list = rows("SELECT p.*, (SELECT COUNT(*) FROM appointments a WHERE a.patient_id = p.id AND a.status = 'Done') visits,
    (SELECT MAX(appt_date) FROM appointments a WHERE a.patient_id = p.id AND a.status = 'Done') last_visit
    FROM patients p WHERE p.name LIKE ? OR p.phone LIKE ? ORDER BY p.id DESC LIMIT 100", [$like, $phone]);
admin_header('Patients');
?>
<?php if ($s !== ''): ?><p>Results for “<?= e($s) ?>”. <a href="patients.php">Show all patients</a></p><?php endif ?>
<div class="table-panel"><?php if (!$list): ?><div class="empty"><?= $s !== '' ? 'No patient matches that search.' : 'Patients appear here after their first booking.' ?></div><?php else: ?>
<table class="table"><thead><tr><th>Name</th><th>Phone</th><th>Age</th><th>Visits</th><th>Last visit</th></tr></thead><tbody>
<?php foreach ($list as $p): ?><tr><td class="main"><a href="patients.php?id=<?= $p['id'] ?>"><?= e($p['name']) ?></a></td><td><?= e($p['phone']) ?></td><td><?= e($p['age']) ?></td><td><?= $p['visits'] ?></td><td><?= $p['last_visit'] ? e(date('j M Y', strtotime($p['last_visit']))) : '' ?></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<?php admin_footer();
