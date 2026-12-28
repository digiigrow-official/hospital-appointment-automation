<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/layout.php';
if (user()) redirect('admin/index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf();
        $u = row('SELECT * FROM users WHERE username = ? AND active = 1', [input('username')]);
        if ($u && $u['locked_until'] && $u['locked_until'] > sql_time(now())) {
            throw new UserError('Too many wrong passwords. Try again in 10 minutes.');
        }
        $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        // Always verify something, so timing does not reveal which usernames exist.
        $good = password_verify($pw, $u['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if (!$u || !$good) {
            if ($u) {
                $n = $u['failed_logins'] + 1;
                q('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?',
                    [$n >= 5 ? 0 : $n, $n >= 5 ? sql_time(now()->modify('+10 minute')) : null, $u['id']]);
            }
            throw new UserError('Wrong username or password.');
        }
        q('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$u['id']]);
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['id'];
        unset($_SESSION['csrf']);
        redirect('admin/index.php');
    } catch (UserError $e) {
        flash($e->getMessage(), 'danger');
        redirect('admin/login.php');
    }
}
public_header('Staff login');
?>
<div class="panel mx-auto" style="max-width:400px">
  <h1 class="h4 mb-3">Staff login</h1>
  <form method="post"><?= csrf_field() ?>
    <label class="form-label" for="u">Username</label>
    <input class="form-control mb-3" id="u" name="username" required autofocus autocomplete="username">
    <label class="form-label" for="p">Password</label>
    <input class="form-control mb-3" id="p" name="password" type="password" required autocomplete="current-password">
    <button class="btn btn-primary w-100">Log in</button>
  </form>
</div>
<?php public_footer();
