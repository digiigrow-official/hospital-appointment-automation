<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
$me = require_login('admin');
handle_post('admin/users.php', function () use ($me) {
    $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $id = (int) input('id');
    if ((!$id || $pw !== '') && strlen($pw) < 8) throw new UserError('The password must have at least 8 characters.');
    if ($id) {
        $active = input('active') === '1' ? 1 : 0;
        if ($id === (int) $me['id'] && !$active) throw new UserError('You cannot switch off your own login.');
        q('UPDATE users SET active = ? WHERE id = ?', [$active, $id]);
        if ($pw !== '') q('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
        return 'Login updated.';
    }
    if (input('name') === '' || !preg_match('/^[\w.-]{3,40}$/', input('username'))) throw new UserError('Enter a name and a username of at least 3 letters or numbers.');
    try {
        q('INSERT INTO users (name, username, password_hash, role) VALUES (?,?,?,?)', [mb_substr(input('name'), 0, 80), input('username'), password_hash($pw, PASSWORD_DEFAULT), input('role') === 'admin' ? 'admin' : 'reception']);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') throw new UserError('That username is taken.');
        throw $e;
    }
    return 'Login added.';
});
$list = rows('SELECT * FROM users ORDER BY name');
admin_header('Staff');
?>
<div class="table-panel mb-3"><table class="table"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Login</th></tr></thead><tbody>
<?php foreach ($list as $u): ?><tr><td class="main"><?= e($u['name']) ?></td><td><?= e($u['username']) ?></td><td><?= $u['role'] === 'admin' ? 'Admin' : 'Reception' ?></td>
<td class="full"><form method="post" class="d-flex flex-wrap gap-2 align-items-center"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>"><div class="form-check"><input class="form-check-input" type="checkbox" id="a<?= $u['id'] ?>" name="active" value="1" <?= $u['active'] ? 'checked' : '' ?>><label class="form-check-label" for="a<?= $u['id'] ?>">Active</label></div>
<input class="form-control form-control-sm" style="max-width:14rem;min-width:9rem" type="password" name="password" placeholder="New password" aria-label="New password" autocomplete="new-password"><button class="btn btn-sm btn-outline-primary">Save</button></form></td></tr><?php endforeach ?></tbody></table></div>
<form method="post" class="panel row g-3 align-items-end mx-0"><?= csrf_field() ?><h2 class="mb-0">Add a login</h2>
<div class="col-md-6 col-xxl-3"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" required></div>
<div class="col-md-6 col-xxl-3"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" required autocomplete="off"></div>
<div class="col-md-6 col-xxl-3"><label class="form-label" for="pw">Password</label><input class="form-control" id="pw" name="password" type="password" minlength="8" required autocomplete="new-password"></div>
<div class="col-md-6 col-xxl-2"><label class="form-label" for="role">Role</label><select class="form-select" id="role" name="role"><option value="reception">Reception</option><option value="admin">Admin</option></select></div>
<div class="col-12 col-xxl-1"><button class="btn btn-primary">Add</button></div></form>
<?php admin_footer();
