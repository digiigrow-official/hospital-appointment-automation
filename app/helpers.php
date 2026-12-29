<?php
declare(strict_types=1);

/** An error whose message is safe to show to the user. */
class UserError extends RuntimeException {}

// ---------- database ----------
function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $c = $GLOBALS['config'];
        $pdo = new PDO(
            "mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4",
            $c['db_user'],
            $c['db_pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        // Read committed: after waiting for a row lock, reads must see what the other booking just saved.
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION', SESSION tx_isolation = 'READ-COMMITTED'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function rows(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function row(string $sql, array $params = []): ?array { return q($sql, $params)->fetch() ?: null; }
function val(string $sql, array $params = []): mixed { return q($sql, $params)->fetchColumn(); }

function transaction(callable $fn): mixed
{
    db()->beginTransaction();
    try {
        $result = $fn();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

// ---------- settings ----------
function setting(string $key, string $default = ''): string
{
    $v = val('SELECT value FROM settings WHERE name = ?', [$key]);
    return ($v === false || $v === '') ? $default : (string) $v;
}

// ---------- formatting ----------
function e(mixed $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function base_path(): string { return rtrim((string) parse_url($GLOBALS['config']['base_url'], PHP_URL_PATH), '/'); }
function path(string $p = ''): string { return base_path() . '/' . $p; }           // links inside the site
function full_url(string $p = ''): string { return rtrim($GLOBALS['config']['base_url'], '/') . '/' . $p; } // links in messages
function now(): DateTimeImmutable { return new DateTimeImmutable('now'); }
function fmt_date(string $d): string { return date('D j M', strtotime($d)); }
function fmt_time(string $t): string { return date('g:i A', strtotime($t)); }
/** Rupees with Indian grouping, such as ₹2,26,800. */
function inr(int $n): string { return '₹' . preg_replace('/(?<=\d)(?=(\d\d)+\d$)/', ',', (string) $n); }
function sql_time(DateTimeInterface $d): string { return $d->format('Y-m-d H:i:s'); }

function valid_date(mixed $d): bool
{
    if (!is_string($d)) return false;
    $x = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

/** Normalise to a 10-digit Indian mobile number, or throw. */
function clean_phone(mixed $raw): string
{
    $p = preg_replace('/\D/', '', is_string($raw) ? $raw : '');
    if (strlen($p) === 12 && str_starts_with($p, '91')) $p = substr($p, 2);
    if (strlen($p) === 11 && $p[0] === '0') $p = substr($p, 1);
    if (!preg_match('/^[6-9]\d{9}$/', $p)) throw new UserError('Please enter a valid 10-digit mobile number.');
    return $p;
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

// ---------- web ----------
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }

function check_csrf(): void
{
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($t) || !hash_equals(csrf(), $t)) {
        throw new UserError('Your session expired. Please reload the page and try again.');
    }
}

function redirect(string $p): never { header('Location: ' . path($p)); exit; }
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'][] = [$type, $msg]; }

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

/** Run a JSON endpoint, turning failures into clean responses. */
function json_endpoint(callable $fn): never
{
    try {
        $out = $fn();
    } catch (UserError $e) {
        json_out(['error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log((string) $e);
        json_out(['error' => 'Something went wrong. Please try again.'], 500);
    }
    json_out($out);
}

/** Handle a POSTed form, then redirect back so a refresh never resubmits. */
function handle_post(string $returnTo, callable $fn): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    try {
        check_csrf();
        $msg = $fn();
        flash($msg ?: 'Saved.');
    } catch (UserError $e) {
        flash($e->getMessage(), 'danger');
    }
    redirect($returnTo);
}

// ---------- login ----------
function user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = isset($_SESSION['uid'])
            ? row('SELECT id, name, username, role FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']])
            : null;
    }
    return $u;
}

/** Admins start on the dashboard, reception on the queue. */
function home_page(array $u): string { return $u['role'] === 'admin' ? 'admin/dashboard.php' : 'admin/index.php'; }

function require_login(string $role = ''): array
{
    $u = user();
    if (!$u) redirect('admin/login.php');
    if ($role && $u['role'] !== $role) {
        flash('Only an admin can open that page.', 'danger');
        redirect('admin/index.php');
    }
    return $u;
}
