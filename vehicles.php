<?php
require __DIR__ . '/includes/functions.php';
require_login();

$admin = is_admin();
$me = current_user();
// Administrators can look at everyone's vehicles or one user's (?user=ID); everyone else sees only their own.
$uid = $admin ? (int)($_GET['user'] ?? $_POST['user'] ?? 0) : (int)$me['id'];
$q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
$back = fn(int $p) => 'vehicles.php' . (($qs = http_build_query(array_filter([
    'user' => $admin && $uid ? $uid : null, 'q' => $q !== '' ? $q : null, 'p' => $p > 1 ? $p : null]))) ? '?' . $qs : '');

// DELETE (button on this view page): owner or administrator
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $v = vehicle_find((int)($_POST['delete'] ?? 0));
    if (!$v || !can_manage_vehicle($v)) {
        $_SESSION['flash'] = 'Vehicle not found.';
    } elseif (!$admin && vehicle_upcoming_count((int)$v['id']) > 0) {
        $_SESSION['flash'] = 'That vehicle is on a current or upcoming reservation. Cancel the reservation first (My Bookings), then delete the vehicle.';
    } else {
        db()->prepare('DELETE FROM vehicles WHERE id = ?')->execute([(int)$v['id']]);
        unset($_SESSION['draft']['vehicle']);
        $_SESSION['flash'] = 'Vehicle deleted: ' . vehicle_title($v) . ' (' . $v['plate'] . ')';
    }
    redirect($back((int)($_POST['p'] ?? 1)));
}

// READ
$owner = null;
if ($admin && $uid) {
    $st = db()->prepare('SELECT id, name, username FROM users WHERE id = ?');
    $st->execute([$uid]);
    $owner = $st->fetch() ?: null;
    if (!$owner) { $_SESSION['flash'] = 'User not found.'; redirect('vehicles.php'); }
}
$where = '(:uid = 0 OR v.user_id = :uid) AND (:q = "" OR v.make LIKE :like ESCAPE "\\" OR v.model LIKE :like ESCAPE "\\" OR v.color LIKE :like ESCAPE "\\"
          OR v.plate LIKE :like ESCAPE "\\" OR u.name LIKE :like ESCAPE "\\" OR u.username LIKE :like ESCAPE "\\")';
$args = [':uid' => $uid, ':q' => $q, ':like' => location_like($q)];
$st = db()->prepare("SELECT COUNT(*) FROM vehicles v JOIN users u ON u.id = v.user_id WHERE $where");
foreach ($args as $k => $val) { $st->bindValue($k, $val, $k === ':uid' ? PDO::PARAM_INT : PDO::PARAM_STR); }   // :uid must stay an integer
$st->execute();
$count = (int)$st->fetchColumn();
$perPage = 25;
$page = min(max(1, (int)($_GET['p'] ?? 1)), max(1, (int)ceil($count / $perPage)));
$st = db()->prepare("SELECT v.*, u.name AS owner_name, u.username AS owner_username,
        (SELECT COUNT(*) FROM reservations r WHERE r.vehicle_id = v.id) AS res_count
    FROM vehicles v JOIN users u ON u.id = v.user_id WHERE $where
    ORDER BY u.name COLLATE NOCASE, v.make COLLATE NOCASE, v.model COLLATE NOCASE LIMIT :lim OFFSET :off");
foreach ($args as $k => $val) { $st->bindValue($k, $val, $k === ':uid' ? PDO::PARAM_INT : PDO::PARAM_STR); }
$st->bindValue(':lim', $perPage, PDO::PARAM_INT);
$st->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$st->execute();
$rows = $st->fetchAll();

$title = !$admin ? 'My Vehicles' : ($owner ? 'Vehicles for ' . $owner['name'] : 'Vehicles');
$addUrl = 'vehicle_form.php' . ($admin && $owner ? '?user=' . (int)$owner['id'] : '');
page_header($title, 'vehicles');
?>
<div class="page-top"><div>
  <h1><?= e($title) ?></h1>
  <p class="sub"><?= $admin
      ? ($owner ? 'View, add, update and delete this user’s vehicles. <a href="vehicles.php">All vehicles</a> · <a href="users.php">Users</a>'
                : 'View, add, update and delete vehicles for every user')
      : 'The vehicles you can attach to a reservation' ?></p></div>
  <a class="btn btn-primary" href="<?= e($addUrl) ?>">Add Vehicle</a></div>

<?php if ($admin || $count > 5 || $q !== ''): ?>
<form class="row g-2 mb-3" method="get" action="vehicles.php" role="search">
  <?php if ($admin && $uid): ?><input type="hidden" name="user" value="<?= $uid ?>"><?php endif; ?>
  <div class="col"><label class="visually-hidden" for="q">Search vehicles</label>
    <input id="q" class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search by plate, make, model, color<?= $admin ? ', or owner' : '' ?>"></div>
  <div class="col-auto"><button class="btn btn-primary" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-outline-secondary" href="<?= e('vehicles.php' . ($admin && $uid ? '?user=' . $uid : '')) ?>">Clear</a><?php endif; ?></div>
</form>
<?php endif; ?>
<p class="text-muted small"><?= number_format($count) ?> vehicle<?= $count === 1 ? '' : 's' ?><?= $q !== '' ? ' match “' . e($q) . '”' : '' ?></p>

<div class="table-responsive bg-white rounded shadow-sm">
<table class="table table-striped table-hover align-middle data-table mb-0">
  <thead><tr><?php if ($admin): ?><th>Owner</th><?php endif; ?><th>Make</th><th>Model</th><th>Color</th><th>License plate</th><th>Reservations</th><th><span class="sr-only">Actions</span></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="<?= $admin ? 7 : 6 ?>" class="empty"><?= $q !== '' ? 'No vehicles match your search.' : 'No vehicles yet. Add one to use it on a reservation.' ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $v): $label = vehicle_title($v) . ' ' . $v['plate']; ?>
    <tr>
      <?php if ($admin): ?><td><a href="vehicles.php?user=<?= (int)$v['user_id'] ?>"><?= e($v['owner_name']) ?></a> <span class="text-muted small"><?= e($v['owner_username']) ?></span></td><?php endif; ?>
      <td><?= e($v['make']) ?></td>
      <td><?= e($v['model']) ?></td>
      <td><?= e($v['color']) ?></td>
      <td><span class="plate"><?= e($v['plate']) ?></span></td>
      <td><?= (int)$v['res_count'] ?></td>
      <td class="row-actions">
        <a class="btn btn-outline-primary btn-sm" href="vehicle_form.php?id=<?= (int)$v['id'] ?>" aria-label="Edit <?= e($label) ?>">Edit</a>
        <form method="post" action="vehicles.php" onsubmit="return confirm('Delete <?= e(addslashes(vehicle_title($v))) ?> (<?= e($v['plate']) ?>)? This cannot be undone.');">
          <?= csrf_field() ?><input type="hidden" name="delete" value="<?= (int)$v['id'] ?>">
          <input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="p" value="<?= $page ?>">
          <?php if ($admin && $uid): ?><input type="hidden" name="user" value="<?= $uid ?>"><?php endif; ?>
          <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Delete <?= e($label) ?>">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<div class="mt-3"><?= pager($count, $page, $perPage, 'vehicles.php', array_filter(['user' => $admin && $uid ? $uid : null, 'q' => $q !== '' ? $q : null])) ?></div>
<?php page_footer();
