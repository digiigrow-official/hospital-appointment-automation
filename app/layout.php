<?php
declare(strict_types=1);

function page_head(string $title): void
{
    $v = filemtime(__DIR__ . '/../assets/css/style.css');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">',
        '<title>', e($title), ' · ', e(setting('clinic_name', 'Clinic')), '</title>',
        '<link rel="stylesheet" href="', path('assets/vendor/bootstrap.min.css'), '">',
        '<link rel="stylesheet" href="', path('assets/css/style.css'), '?v=', $v, '"></head>';
}

function show_flash(): void
{
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        echo '<div class="alert alert-', e($type), '" role="status">', e($msg), '</div>';
    }
    unset($_SESSION['flash']);
}

function page_scripts(array $scripts, array $data = []): void
{
    $data += ['base' => path(), 'csrf' => csrf()];
    echo '<script>window.HA = ', json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), ';</script>',
        '<script src="', path('assets/vendor/bootstrap.bundle.min.js'), '"></script>';
    foreach ($scripts as $s) {
        echo '<script src="', path("assets/js/$s"), '?v=', filemtime(__DIR__ . "/../assets/js/$s"), '"></script>';
    }
}

function public_header(string $title): void
{
    page_head($title);
    $phone = setting('reception_phone');
    echo '<body class="public"><header class="site-head"><div class="container narrow d-flex justify-content-between align-items-center">',
        '<a class="brand" href="', path(), '">', e(setting('clinic_name', 'Clinic')), '</a>',
        $phone ? '<a class="head-call" href="tel:' . e($phone) . '">Call ' . e($phone) . '</a>' : '',
        '</div></header><main class="container narrow py-4">';
    show_flash();
}

function public_footer(array $scripts = [], array $data = []): void
{
    echo '</main><footer class="container narrow pb-5 text-secondary small">In an emergency, do not wait for an appointment. Go to the nearest hospital or call <a href="tel:108">108</a>.</footer>';
    page_scripts($scripts, $data);
    echo '</body></html>';
}

function admin_header(string $title, string $action = ''): void
{
    $u = user();
    page_head($title);
    $nav = ['index' => 'Queue', 'book' => 'New booking', 'appointments' => 'Appointments', 'followups' => 'Follow-ups', 'patients' => 'Patients', 'messages' => 'Messages'];
    if ($u['role'] === 'admin') $nav += ['doctors' => 'Doctors', 'leaves' => 'Leave', 'reports' => 'Reports', 'users' => 'Staff', 'settings' => 'Settings'];
    $here = basename($_SERVER['SCRIPT_NAME'], '.php');
    if ($here === 'doctor') $here = 'doctors';
    $pending = (int) val("SELECT COUNT(*) FROM messages WHERE status = 'pending'");
    echo '<body><nav class="navbar navbar-expand-xl admin-nav" data-bs-theme="dark"><div class="container-fluid px-lg-4">',
        '<a class="navbar-brand fw-semibold" href="index.php">', e(setting('clinic_name', 'Clinic')), '</a>',
        '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="Menu"><span class="navbar-toggler-icon"></span></button>',
        '<div class="collapse navbar-collapse" id="nav"><ul class="navbar-nav me-auto">';
    foreach ($nav as $file => $label) {
        $on = $file === $here;
        echo '<li class="nav-item"><a class="nav-link', $on ? ' active" aria-current="page' : '', '" href="', $file, '.php">', $label,
            $file === 'messages' && $pending ? " <span class=\"badge text-bg-light\">$pending</span>" : '', '</a></li>';
    }
    echo '</ul><form method="post" action="logout.php" class="d-flex align-items-center gap-3">', csrf_field(),
        '<span class="small text-white-50">', e($u['name']), '</span><button class="btn btn-sm btn-outline-light">Log out</button></form></div></div></nav>',
        '<main class="container-fluid px-lg-4 py-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">', e($title), '</h1>', $action, '</div>';
    show_flash();
}

function admin_footer(array $scripts = [], array $data = []): void
{
    echo '</main>';
    page_scripts($scripts, $data);
    echo '</body></html>';
}

function badge(string $status): string
{
    return '<span class="status s-' . strtolower(str_replace(' ', '-', $status)) . '">' . e($status) . '</span>';
}

function options(array $items, mixed $selected, string $blank = ''): string
{
    $h = $blank !== '' ? '<option value="">' . e($blank) . '</option>' : '';
    foreach ($items as $k => $label) {
        $h .= '<option value="' . e($k) . '"' . ((string) $k === (string) $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $h;
}

function doctor_options(mixed $selected, string $blank = ''): string
{
    $d = rows('SELECT d.id, d.name, p.name dep FROM doctors d JOIN departments p ON p.id = d.department_id WHERE d.active = 1 ORDER BY d.name');
    return options(array_combine(array_column($d, 'id'), array_map(fn($x) => "{$x['name']} ({$x['dep']})", $d)), $selected, $blank);
}
