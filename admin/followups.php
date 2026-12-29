<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login();
handle_post('admin/followups.php', function () {
    q('UPDATE appointments SET followup_closed = 1 WHERE id = ?', [(int) input('id')]);
    return 'Follow-up closed.';
});
$list = followups_due(date('Y-m-d', strtotime('+2 day')));
admin_header('Follow-ups due');
?>
<p class="text-secondary">Patients whose doctor asked them back by <?= e(fmt_date(date('Y-m-d', strtotime('+2 day')))) ?> and who have not booked yet.</p>
<div class="table-panel wide">
<?php if (!$list): ?><div class="empty">No follow-ups are due.</div><?php else: ?>
<table class="table"><thead><tr><th>Due</th><th>Patient</th><th>Phone</th><th>Doctor</th><th>Last visit</th><th></th></tr></thead><tbody>
<?php foreach ($list as $a): ?>
<tr><td class="text-nowrap"><?= e(fmt_date($a['followup_date'])) ?> <?= $a['followup_date'] < date('Y-m-d') ? '<span class="status s-late">Overdue</span>' : '' ?></td>
<td class="main"><a href="patients.php?id=<?= $a['patient_id'] ?>"><?= e($a['patient']) ?></a></td><td><a href="tel:<?= e($a['phone']) ?>"><?= e($a['phone']) ?></a></td><td><?= e($a['doctor']) ?></td><td class="text-nowrap"><?= e(fmt_date($a['appt_date'])) ?></td>
<td class="text-end text-nowrap"><form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>">
<a class="btn btn-sm btn-primary" href="book.php?mode=phone&amp;patient=<?= $a['patient_id'] ?>&amp;doctor_id=<?= $a['doctor_id'] ?>">Book</a>
<button class="btn btn-sm btn-outline-secondary">Close</button></form></td></tr>
<?php endforeach ?></tbody></table><?php endif ?></div>
<?php admin_footer();
