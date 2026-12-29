<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login('admin');
handle_post('admin/leaves.php', function () {
    if (input('do') === 'delete') {
        q('DELETE FROM leaves WHERE id = ?', [(int) input('id')]);
        return 'Leave removed. Those days are open for booking again.';
    }
    $n = add_leave((int) input('doctor_id'), input('from'), input('to') ?: input('from'), input('note'));
    return $n ? "Leave saved. $n booked " . ($n === 1 ? 'patient needs' : 'patients need') . ' a new slot. Their messages are ready on the Messages page; call anyone who has not agreed to messages.' : 'Leave saved. No one was booked on those days.';
});
$list = rows("SELECT l.*, d.name doctor, (SELECT COUNT(*) FROM appointments a WHERE a.doctor_id = l.doctor_id AND a.appt_date BETWEEN l.date_from AND l.date_to AND a.status IN ('Booked','Confirmed')) booked
    FROM leaves l JOIN doctors d ON d.id = l.doctor_id WHERE l.date_to >= ? ORDER BY l.date_from", [date('Y-m-d')]);
admin_header('Doctor leave');
?>
<form method="post" class="panel row g-3 align-items-end mx-0 mb-3"><?= csrf_field() ?>
<div class="col-md-6 col-xxl-3"><label class="form-label" for="doctor_id">Doctor</label><select class="form-select" id="doctor_id" name="doctor_id" required><?= doctor_options('', 'Choose') ?></select></div>
<div class="col-6 col-md-3 col-xxl-2"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" required min="<?= date('Y-m-d') ?>"></div>
<div class="col-6 col-md-3 col-xxl-2"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" min="<?= date('Y-m-d') ?>"></div>
<div class="col-md-9 col-xxl-3"><label class="form-label" for="note">Note for staff</label><input class="form-control" id="note" name="note" maxlength="200"></div>
<div class="col-md-3 col-xxl-2"><button class="btn btn-primary">Add leave</button></div></form>
<div class="table-panel"><?php if (!$list): ?><div class="empty">No upcoming leave.</div><?php else: ?><table class="table"><thead><tr><th>Doctor</th><th>From</th><th>To</th><th>Note</th><th>Still booked</th><th></th></tr></thead><tbody>
<?php foreach ($list as $l): ?><tr><td class="main"><?= e($l['doctor']) ?></td><td><?= e(fmt_date($l['date_from'])) ?></td><td><?= e(fmt_date($l['date_to'])) ?></td><td><?= e($l['note']) ?></td>
<td><?= $l['booked'] ? '<a href="appointments.php?from=' . $l['date_from'] . '&amp;to=' . $l['date_to'] . '&amp;doctor=' . $l['doctor_id'] . '">' . $l['booked'] . '</a>' : '0' ?></td>
<td class="text-end"><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $l['id'] ?>"><button class="btn btn-sm btn-outline-danger" name="do" value="delete">Remove</button></form></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<?php admin_footer();
