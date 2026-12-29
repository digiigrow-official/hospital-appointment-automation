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

/** The clinic's cross, used on every page. */
function logo(): string
{
    return '<svg width="34" height="34" viewBox="0 0 34 34" aria-hidden="true"><defs><linearGradient id="logo" x2="1" y2="1"><stop stop-color="#1fa866"/><stop offset="1" stop-color="#00708c"/></linearGradient></defs><rect width="34" height="34" rx="10" fill="url(#logo)"/><path d="M14 8h6v6h6v6h-6v6h-6v-6H8v-6h6z" fill="#fff"/></svg>';
}

function public_header(string $title, bool $wide = false): void
{
    page_head($title, 'public.css');
    $phone = setting('reception_phone');
    $size = $wide ? 'wide' : 'narrow';
    echo '<body class="public"><header class="site-head"><div class="container ', $size, ' d-flex justify-content-between align-items-center gap-3">',
        '<a class="brand" href="', path(), '">', logo(), '<span>', e(setting('clinic_name', 'Clinic')), '</span></a>',
        $phone ? '<a class="head-call" href="tel:' . e($phone) . '" aria-label="Call reception">' . icon('phone') . 'Call us</a>' : '',
        '</div></header>';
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

/** Line icons for the staff pages, drawn on a 24 by 24 grid. */
function icon(string $name): string
{
    static $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'queue' => '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'plus' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2.5"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'repeat' => '<path d="M17 3l4 4-4 4"/><path d="M21 7H7a4 4 0 0 0-4 4M7 21l-4-4 4-4"/><path d="M3 17h14a4 4 0 0 0 4-4"/>',
        'patients' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="10" r="3"/><path d="M6.5 18.5a6 6 0 0 1 11 0"/>',
        'message' => '<path d="M21 12a8 8 0 0 1-8 8H4l2-3.2A8 8 0 1 1 21 12z"/>',
        'doctors' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>',
        'leave' => '<rect x="3" y="5" width="18" height="16" rx="2.5"/><path d="M3 10h18M8 3v4M16 3v4M10 13.5l4 4M14 13.5l-4 4"/>',
        'report' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 17v-3M12 17v-5M15 17v-2"/>',
        'staff' => '<rect x="3" y="4" width="18" height="16" rx="2.5"/><circle cx="9" cy="11" r="2"/><path d="M6 16a3 3 0 0 1 6 0M15 10h3M15 14h3"/>',
        'settings' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'bell' => '<path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7 2.5 7h-17S6 15 6 9M10 20a2.2 2.2 0 0 0 4 0"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'rupee' => '<path d="M7 4h10M7 9h10M8 14h2a5 5 0 0 0 0-10M8 14l6 6"/>',
        'pulse' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'phone' => '<path d="M5 4h4l1.5 4.5L8 10.5a12 12 0 0 0 5.5 5.5l2-2.5L20 15v4a2 2 0 0 1-2.2 2A16 16 0 0 1 3 6.2 2 2 0 0 1 5 4z"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'trend-up' => '<path d="M3 17l6-6 4 4 8-8M15 7h6v6"/>',
        'trend-down' => '<path d="M3 7l6 6 4-4 8 8M15 17h6v-6"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function admin_header(string $title, string $action = ''): void
{
    $u = user();
    $admin = $u['role'] === 'admin';
    page_head($title, 'admin.css');
    $nav = ['index' => ['Queue', 'queue'], 'book' => ['New booking', 'plus'], 'appointments' => ['Appointments', 'calendar'], 'followups' => ['Follow-ups', 'repeat'],
        'patients' => ['Patients', 'patients'], 'messages' => ['Messages', 'message']];
    if ($admin) $nav = ['dashboard' => ['Dashboard', 'dashboard']] + $nav + ['doctors' => ['Doctors', 'doctors'], 'leaves' => ['Leave', 'leave'], 'reports' => ['Reports', 'report'],
        'users' => ['Staff', 'staff'], 'settings' => ['Settings', 'settings']];
    $here = basename($_SERVER['SCRIPT_NAME'], '.php');
    if ($here === 'doctor') $here = 'doctors';
    $pending = (int) val("SELECT COUNT(*) FROM messages WHERE status = 'pending'");
    $words = preg_split('/\s+/u', trim($u['name']));
    $initials = mb_strtoupper(count($words) > 1 ? mb_substr($words[0], 0, 1) . mb_substr(end($words), 0, 1) : mb_substr($words[0], 0, 2));
    $avatar = '<span class="avatar" aria-hidden="true">' . e($initials) . '</span>';

    echo '<body class="admin"><aside class="side offcanvas-lg offcanvas-start" id="side" tabindex="-1" aria-label="Menu">',
        '<div class="side-brand">', logo(), '<span>',
        e(setting('clinic_name', 'Clinic')), '</span><button type="button" class="btn-close ms-auto d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#side" aria-label="Close menu"></button></div><nav class="side-nav" aria-label="Staff pages">';
    foreach ($nav as $file => [$label, $icon]) {
        $on = $file === $here;
        echo '<a class="nav-link', $on ? ' active" aria-current="page' : '', '" href="', $file, '.php">', icon($icon), $label,
            $file === 'messages' && $pending ? "<span class=\"count\">$pending</span>" : '', '</a>';
    }
    echo '</nav><div class="side-user">', $avatar, '<div class="text-truncate">', e($u['name']), '<small>', $admin ? 'Admin' : 'Reception', '</small></div></div></aside>',
        '<div class="shell"><header class="topbar">',
        '<button class="icon-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#side" aria-controls="side" aria-label="Menu">', icon('menu'), '</button>',
        '<form class="search" action="patients.php" role="search">', icon('search'), '<input class="form-control" type="search" name="q" value="', $here === 'patients' ? e(input('q')) : '', '" placeholder="Search patients" aria-label="Search patients by name or mobile"></form>',
        '<span class="today d-none d-md-block">', date('l, j F Y'), '</span>',
        '<a class="icon-btn nav-link" href="messages.php" aria-label="Messages to send: ', $pending, '" title="Messages to send: ', $pending, '">', icon('bell'), $pending ? '<span class="pip"></span>' : '', '</a>',
        '<div class="dropdown"><button class="user-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Your account">', $avatar, '</button>',
        '<div class="dropdown-menu dropdown-menu-end"><div class="px-3 py-1">', e($u['name']), '</div><hr class="dropdown-divider"><form method="post" action="logout.php">', csrf_field(), '<button class="dropdown-item">Log out</button></form></div></div></header>',
        '<main><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="mb-0">', e($title), '</h1>', $action, '</div>';
    show_flash();
}

function admin_footer(array $scripts = [], array $data = []): void
{
    echo '</main></div>';
    page_scripts(['admin.js', ...$scripts], $data);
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
