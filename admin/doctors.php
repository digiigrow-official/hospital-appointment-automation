<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
require_login('admin');
handle_post('admin/doctors.php', function () {
    $name = input('name');
    if ($name === '' || mb_strlen($name) > 80) throw new UserError('Please enter a department name.');
    try {
        if ($id = (int) input('id')) q('UPDATE departments SET name = ?, active = ? WHERE id = ?', [$name, input('active') === '1' ? 1 : 0, $id]);
        else q('INSERT INTO departments (name) VALUES (?)', [$name]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') throw new UserError('That department already exists.');
        throw $e;
    }
});
$doctors = rows('SELECT d.*, p.name department, (SELECT COUNT(DISTINCT weekday) FROM schedules s WHERE s.doctor_id = d.id) days FROM doctors d JOIN departments p ON p.id = d.department_id ORDER BY d.active DESC, p.name, d.name');
$deps = rows('SELECT * FROM departments ORDER BY name');
admin_header('Doctors', '<a class="btn btn-primary" href="doctor.php">Add doctor</a>');
?>
<div class="table-panel mb-4"><?php if (!$doctors): ?><div class="empty">Add your first doctor to open booking.</div><?php else: ?><table class="table"><thead><tr><th>Doctor</th><th>Department</th><th>OPD days</th><th>Slot</th><th>Fee</th><th>Token</th><th></th></tr></thead><tbody>
<?php foreach ($doctors as $d): ?><tr><td class="main"><?= e($d['name']) ?> <?= $d['active'] ? '' : '<span class="status">Inactive</span>' ?></td><td><?= e($d['department']) ?></td><td><?= $d['days'] ?: '<span class="text-danger">None set</span>' ?></td><td><?= $d['slot_min'] ?> min</td><td>₹<?= number_format((int) $d['fee']) ?></td><td><?= e($d['token_prefix']) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="doctor.php?id=<?= $d['id'] ?>">Edit</a></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></div>
<div class="panel" style="max-width:620px"><h2>Departments</h2>
<?php foreach ($deps as $d): ?><form method="post" class="d-flex gap-2 align-items-center mb-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?>">
<input class="form-control" name="name" value="<?= e($d['name']) ?>" required aria-label="Department name"><div class="form-check text-nowrap"><input class="form-check-input" type="checkbox" name="active" value="1" id="a<?= $d['id'] ?>" <?= $d['active'] ? 'checked' : '' ?>><label class="form-check-label" for="a<?= $d['id'] ?>">Active</label></div><button class="btn btn-outline-primary">Save</button></form><?php endforeach ?>
<form method="post" class="d-flex gap-2 mt-3"><?= csrf_field() ?><input class="form-control" name="name" placeholder="New department" required aria-label="New department"><button class="btn btn-primary">Add</button></form></div>
<?php admin_footer();
