<?php
declare(strict_types=1);

function page_head(string $title, string $css = ''): void
{
    $v = filemtime(__DIR__ . '/../assets/css/style.css');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">',
        '<title>', e($title), ' · ', e(setting('clinic_name', 'Clinic')), '</title>',
        '<link rel="stylesheet" href="', path('assets/vendor/bootstrap.min.css'), '">',
        '<link rel="stylesheet" href="', path('assets/css/style.css'), '?v=', $v, '">',
        $css ? '<link rel="stylesheet" href="' . path("assets/css/$css") . '?v=' . filemtime(__DIR__ . "/../assets/css/$css") . '">' : '', '</head>';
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

/** Address text with any web link shown as "Directions". */
function address_html(string $address): string
{
    return preg_replace_callback('#\s*https?://\S+#', fn($u) => ' <a class="text-nowrap" href="' . trim($u[0]) . '" rel="noopener">Directions</a>', e($address));
}

/** $hero is an optional [heading, sentence] band under the header; it also makes the page wide. */
function public_header(string $title, array $hero = []): void
{
    page_head($title, 'public.css');
    $phone = setting('reception_phone');
    $size = $hero ? 'wide' : 'narrow';
    echo '<body class="public', $hero ? ' has-hero' : '', '"><header class="site-head"><div class="container ', $size, ' d-flex justify-content-between align-items-center gap-3">',
        '<a class="brand" href="', path(), '"><svg width="34" height="34" viewBox="0 0 34 34" aria-hidden="true"><rect width="34" height="34" rx="10" fill="#fff"/><path d="M14 8h6v6h6v6h-6v6h-6v-6H8v-6h6z" fill="#2f7d4f"/></svg><span>', e(setting('clinic_name', 'Clinic')), '</span></a>',
        $phone ? '<a class="head-call" href="tel:' . e($phone) . '" aria-label="Call reception">Call us</a>' : '',
        '</div></header>';
    if ($hero) echo '<div class="hero"><div class="container wide"><h1>', e($hero[0]), '</h1><p>', e($hero[1]), '</p></div></div>';
    echo '<main class="container ', $size, ' py-4">';
    show_flash();
}

function public_footer(array $scripts = [], array $data = []): void
{
    $phone = setting('reception_phone');
    $address = setting('address_map');
    echo '</main><footer class="site-foot"><div class="container wide"><p><strong>', e(setting('clinic_name', 'Clinic')), '</strong>',
        $address ? '<br>' . address_html($address) : '', $phone ? '<br>Reception: <a href="tel:' . e($phone) . '">' . e($phone) . '</a>' : '',
        '</p><p><strong>In an emergency</strong><br>Do not wait for an appointment. Go to the nearest hospital or call <a href="tel:108">108</a>.</p></div></footer>';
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
