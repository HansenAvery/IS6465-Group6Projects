<?php
declare(strict_types=1);

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/vehicles.php';

const DURATIONS = [
    '0.5' => '30 minutes', '1' => '1 hour', '2' => '2 hours', '3' => '3 hours',
    '4' => '4 hours', '8' => '8 hours', '24' => 'All day (24 hours)',
];

function e(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money(float $n): string { return '$' . number_format($n, 2); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function fmt_date(string $iso): string { return date('m/d/Y', strtotime($iso)); }
function fmt_time(string $hhmm): string { return date('g:i A', strtotime($hhmm)); }

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $ok = isset($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
    if (!$ok) { http_response_code(400); exit('Invalid or expired form. Please go back and try again.'); }
}

function add_notification(string $text): void {
    $_SESSION['notifs'] ??= [];
    array_unshift($_SESSION['notifs'], ['text' => $text, 'at' => date('c'), 'read' => false]);
}
function unread_count(): int {
    return count(array_filter($_SESSION['notifs'] ?? [], fn($n) => !$n['read']));
}

/** Bootstrap pager. $params are the query-string values to keep (e.g. the search text). */
function pager(int $total, int $page, int $perPage, string $base, array $params = []): string {
    $pages = max(1, (int)ceil($total / $perPage));
    if ($pages <= 1) { return ''; }
    $link = fn(int $p, string $label, bool $active = false, bool $disabled = false) =>
        '<li class="page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '') . '"><a class="page-link" href="'
        . ($disabled ? '#' : e($base . '?' . http_build_query($params + ['p' => $p]))) . '"'
        . ($active ? ' aria-current="page"' : '') . ($disabled ? ' tabindex="-1" aria-disabled="true"' : '') . '>' . $label . '</a></li>';
    $show = array_unique(array_filter(array_merge([1, $pages], range(max(1, $page - 2), min($pages, $page + 2))), fn($n) => $n >= 1 && $n <= $pages));
    sort($show);
    $html = '<nav aria-label="Pages"><ul class="pagination pagination-sm flex-wrap justify-content-center mb-0">'
          . $link($page - 1, 'Previous', false, $page <= 1);
    $prev = 0;
    foreach ($show as $n) {
        if ($n - $prev > 1) { $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>'; }
        $html .= $link($n, (string)$n, $n === $page);
        $prev = $n;
    }
    return $html . $link($page + 1, 'Next', false, $page >= $pages) . '</ul></nav>';
}

function luhn_ok(string $num): bool {
    $sum = 0; $alt = false;
    for ($i = strlen($num) - 1; $i >= 0; $i--) {
        $n = (int)$num[$i];
        if ($alt) { $n *= 2; if ($n > 9) { $n -= 9; } }
        $sum += $n; $alt = !$alt;
    }
    return $sum % 10 === 0;
}

const ROLES = ['admin' => 'Administrator', 'user' => 'User'];

/** The signed-in account, read fresh from the database (so role changes and deletions apply immediately). */
function current_user(): ?array {
    static $user = false;
    if ($user !== false) { return $user; }
    if (empty($_SESSION['user']['id'])) { return $user = null; }
    $st = db()->prepare('SELECT id, name, email, role FROM users WHERE id = ?');
    $st->execute([(int)$_SESSION['user']['id']]);
    return $user = ($st->fetch() ?: null);
}
function is_logged_in(): bool { return current_user() !== null; }
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }
function role_label(string $role): string { return ROLES[$role] ?? 'User'; }

function require_login(): void {
    if (!is_logged_in()) { unset($_SESSION['user']); redirect('login.php'); }
}
/** Pages and actions that only an administrator may use. */
function require_admin(): void {
    require_login();
    if (!is_admin()) {
        $_SESSION['flash'] = 'Only an administrator can do that.';
        redirect('index.php');
    }
}

function page_header(string $title, string $active = '', bool $showNav = true): void {
    $unread = unread_count();
    $nav = fn(string $key, string $href, string $label) =>
        '<li class="nav-item"><a class="nav-link' . ($active === $key ? ' active' : '') . '" href="' . $href . '"' . ($active === $key ? ' aria-current="page"' : '') . '>' . $label . '</a></li>';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e($title) . ' | SmartPark Solutions</title>'
       . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
       . '<link rel="stylesheet" href="css/styles.css"></head><body class="bg-light">'
       . '<header><nav class="navbar navbar-expand-lg navbar-light bg-success-subtle shadow-sm"><div class="container">'
       . '<a class="navbar-brand fw-semibold" href="' . ($showNav ? 'index.php' : 'login.php') . '">SmartPark Solutions</a>'
       . ($showNav ? '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>'
       . '<div class="collapse navbar-collapse" id="mainNavigation"><ul class="navbar-nav me-auto mb-2 mb-lg-0">'
       . $nav('bookings', 'bookings.php', 'My Bookings')
       . $nav('find', 'index.php', 'Find Parking')
       . $nav('vehicles', 'vehicles.php', is_admin() ? 'Vehicles' : 'My Vehicles')
       . $nav('locations', 'locations.php', 'Locations')
       . $nav('notifications', 'notifications.php', 'Notifications' . ($unread ? ' <span class="badge text-bg-danger">' . $unread . '</span>' : ''))
       . '<li class="nav-item"><a class="nav-link profile-link' . ($active === 'users' ? ' active' : '') . '" href="users.php" aria-label="Users" title="Users"' . ($active === 'users' ? ' aria-current="page"' : '') . '><svg viewBox="0 0 24 24" role="img" aria-label="Profile"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7z"/></svg></a></li>'
       . '</ul><span class="badge ' . (is_admin() ? 'text-bg-dark' : 'text-bg-secondary') . ' me-3" title="Signed in as ' . e(current_user()['email'] ?? '') . '">' . e(role_label(current_user()['role'] ?? 'user')) . '</span>'
       . '<form method="post" action="logout.php" class="d-flex">' . csrf_field()
       . '<button type="submit" class="btn btn-outline-success btn-sm">Log out</button></form></div>' : '')
       . '</div></nav></header><main id="app" class="container py-4">';
    if (!empty($_SESSION['flash'])) {
        echo '<div class="alert alert-info" role="status">' . e($_SESSION['flash']) . '</div>';
        unset($_SESSION['flash']);
    }
}
function page_footer(): void {
    echo '</main><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>';
}
