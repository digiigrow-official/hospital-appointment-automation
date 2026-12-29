<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login('admin');
$id = (int) input('id');
$days = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf();
        $n = function (string $k, int $min, int $max, string $label): int {
            $v = filter_var(input($k), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
            return $v === false ? throw new UserError("$label must be between $min and $max.") : $v;
        };
        $name = input('name');
        if ($name === '' || mb_strlen($name) > 100) throw new UserError('Please enter the doctor\'s name.');
        $prefix = strtoupper(input('token_prefix'));
        if (!preg_match('/^[A-Z]{1,3}$/', $prefix)) throw new UserError('The token letter must be 1 to 3 letters.');
        if (!val('SELECT 1 FROM departments WHERE id = ?', [(int) input('department_id')])) throw new UserError('Please choose a department.');
        $data = [(int) input('department_id'), $name, input('phone') === '' ? '' : clean_phone(input('phone')), $n('slot_min', 5, 120, 'Slot length'),
            $n('per_slot', 1, 20, 'Patients per slot'), $n('fee', 0, 1000000, 'Fee'), $n('followup_days', 1, 365, 'Follow-up days'), $prefix, input('active') === '1' ? 1 : 0];

        $blocks = [];
        foreach ($days as $w => $dayName) {
            $last = '';
            for ($i = 0; $i < 2; $i++) {
                [$s, $t] = [(string) ($_POST['start'][$w][$i] ?? ''), (string) ($_POST['end'][$w][$i] ?? '')];
                if ($s === '' && $t === '') continue;
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) || $t <= $s) throw new UserError("$dayName: the end time must be after the start time.");
                if ($s < $last) throw new UserError("$dayName: the second session must start after the first one ends.");
                $last = $t;
                $blocks[] = [$w, $s, $t];
            }
        }
        $id = transaction(function () use ($id, $data, $blocks) {
            if ($id) {
                q('UPDATE doctors SET department_id=?, name=?, phone=?, slot_min=?, per_slot=?, fee=?, followup_days=?, token_prefix=?, active=? WHERE id=?', [...$data, $id]);
                q('DELETE FROM schedules WHERE doctor_id = ?', [$id]);
            } else {
                q('INSERT INTO doctors (department_id, name, phone, slot_min, per_slot, fee, followup_days, token_prefix, active) VALUES (?,?,?,?,?,?,?,?,?)', $data);
                $id = (int) db()->lastInsertId();
            }
            foreach ($blocks as $b) q('INSERT INTO schedules (doctor_id, weekday, start_time, end_time) VALUES (?,?,?,?)', [$id, ...$b]);
            return $id;
        });
        flash('Doctor saved.');
        redirect('admin/doctors.php');
    } catch (UserError $e) {
        flash($e->getMessage(), 'danger');
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') throw $e;
        flash('Another doctor already uses that token letter.', 'danger');
    }
}

$d = ($id ? row('SELECT * FROM doctors WHERE id = ?', [$id]) : null) ?? ['name' => '', 'department_id' => '', 'phone' => '', 'slot_min' => 10, 'per_slot' => 1, 'fee' => 0, 'followup_days' => 7, 'token_prefix' => '', 'active' => 1];
$sched = [];
foreach ($id ? rows('SELECT * FROM schedules WHERE doctor_id = ? ORDER BY start_time', [$id]) : [] as $s) $sched[$s['weekday']][] = [substr($s['start_time'], 0, 5), substr($s['end_time'], 0, 5)];
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // keep what was typed after an error
    foreach ($d as $k => $_) if ($k !== 'id') $d[$k] = input($k);
    foreach ($days as $w => $_) for ($i = 0; $i < 2; $i++) $sched[$w][$i] = [(string) ($_POST['start'][$w][$i] ?? ''), (string) ($_POST['end'][$w][$i] ?? '')];
}
$deps = rows('SELECT id, name FROM departments ORDER BY name');
$field = function (string $k, string $label, string $attrs = '') use ($d) {
    echo '<div class="col-6 col-md-4"><label class="form-label" for="', $k, '">', $label, '</label><input class="form-control" id="', $k, '" name="', $k, '" value="', e($d[$k]), '" ', $attrs, '></div>';
};
admin_header($id ? 'Edit doctor' : 'Add doctor');
?>
<form method="post" style="max-width:860px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
<div class="panel"><div class="row g-3">
<?php $field('name', 'Name', 'required maxlength="100" placeholder="Dr. Sharma"') ?>
<div class="col-6 col-md-4"><label class="form-label" for="dep">Department</label><select class="form-select" id="dep" name="department_id" required><?= options(array_column($deps, 'name', 'id'), $d['department_id'], 'Choose') ?></select></div>
<?php
$field('phone', 'WhatsApp number', 'type="tel"');
$field('slot_min', 'Minutes per slot', 'type="number" min="5" max="120" required');
$field('per_slot', 'Patients per slot', 'type="number" min="1" max="20" required');
$field('fee', 'Fee (₹)', 'type="number" min="0" required');
$field('followup_days', 'Usual follow-up (days)', 'type="number" min="1" max="365" required');
$field('token_prefix', 'Token letter', 'required maxlength="3" placeholder="A"');
?>
<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="active" name="active" value="1" <?= $d['active'] ? 'checked' : '' ?>><label class="form-check-label" for="active">Open for booking</label></div></div>
</div></div>
<div class="panel"><h2>OPD hours</h2><p class="text-secondary small">Leave a day blank if the doctor does not sit. Existing bookings are not moved when you change hours.</p>
<div class="table-stack"><table class="table align-middle"><thead><tr><th>Day</th><th>First session</th><th>Second session</th></tr></thead><tbody>
<?php foreach ($days as $w => $dn): ?><tr><td class="main"><?= $dn ?></td><?php for ($i = 0; $i < 2; $i++): [$s, $t] = $sched[$w][$i] ?? ['', '']; ?><td class="full"><div class="d-flex gap-1 align-items-center">
<input type="time" class="form-control" name="start[<?= $w ?>][<?= $i ?>]" value="<?= e($s) ?>" aria-label="<?= "$dn session " . ($i + 1) ?> start"> to
<input type="time" class="form-control" name="end[<?= $w ?>][<?= $i ?>]" value="<?= e($t) ?>" aria-label="<?= "$dn session " . ($i + 1) ?> end"></div></td><?php endfor ?></tr><?php endforeach ?>
</tbody></table></div></div>
<button class="btn btn-primary mt-3">Save doctor</button> <a class="btn btn-link mt-3" href="doctors.php">Back</a></form>
<?php admin_footer();
