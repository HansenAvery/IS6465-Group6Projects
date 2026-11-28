<?php
require __DIR__ . '/includes/functions.php';
require_login();

// DELETE (button on this view page) - administrators only
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    csrf_check();
    $st = db()->prepare('DELETE FROM locations WHERE id = ?');
    $st->execute([(int)($_POST['delete'] ?? 0)]);
    unset($_SESSION['draft']);                      // a draft may point at a deleted location
    $_SESSION['flash'] = $st->rowCount() ? 'Parking location deleted' : 'Parking location not found';
    redirect('locations.php?' . http_build_query(['q' => (string)($_POST['q'] ?? ''), 'p' => (int)($_POST['p'] ?? 1)]));
}

// READ (everyone who is signed in) - searchable and paged because there are over a thousand locations
$admin = is_admin();
$q = trim((string)($_GET['q'] ?? ''));
$perPage = 25;
$count = location_count($q);
$page = min(max(1, (int)($_GET['p'] ?? 1)), max(1, (int)ceil($count / $perPage)));
$locs = location_search($q, $perPage, ($page - 1) * $perPage);
page_header('Parking Locations', 'locations');
?>
<div class="page-top"><div><h1>Parking Locations</h1><p class="sub"><?= $admin ? 'View, add, update and delete the locations drivers can reserve' : 'Locations you can reserve. Only an administrator can change them.' ?></p></div>
  <?php if ($admin): ?><a class="btn btn-primary" href="location_form.php">Add Location</a><?php endif; ?></div>
<form class="row g-2 mb-3" method="get" action="locations.php" role="search">
  <div class="col"><label class="visually-hidden" for="q">Search locations</label>
    <input id="q" class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name, address, city, state or zip"></div>
  <div class="col-auto"><button class="btn btn-primary" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-outline-secondary" href="locations.php">Clear</a><?php endif; ?></div>
</form>
<p class="text-muted small"><?= number_format($count) ?> location<?= $count === 1 ? '' : 's' ?><?= $q !== '' ? ' match “' . e($q) . '”' : ' in total' ?></p>
<div class="table-responsive bg-white rounded shadow-sm">
<table class="table table-striped table-hover align-middle data-table mb-0">
  <thead><tr><th>Name</th><th>Address</th><th>Rate</th><th>Map position</th><?php if ($admin): ?><th><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
  <tbody>
  <?php if (!$locs): ?><tr><td colspan="<?= $admin ? 5 : 4 ?>" class="empty">No parking locations yet.<?= $admin ? ' Add one so drivers can reserve it.' : '' ?></td></tr><?php endif; ?>
  <?php foreach ($locs as $id => $l): ?>
    <tr>
      <td><?= $admin ? '<a href="location_vehicles.php?id=' . $id . '" title="See the vehicles parked here">' . e($l['name']) . '</a>' : e($l['name']) ?></td>
      <td><?= e($l['address']) ?></td>
      <td><?= money($l['rate']) ?> / HR</td>
      <td><?= $l['x'] ?>%, <?= $l['y'] ?>%</td>
      <?php if ($admin): ?>
      <td class="row-actions">
        <a class="btn btn-outline-secondary btn-sm" href="location_vehicles.php?id=<?= $id ?>" aria-label="Open <?= e($l['name']) ?> and see its vehicles">Open</a>
        <a class="btn btn-outline-primary btn-sm" href="location_form.php?id=<?= $id ?>" aria-label="Edit <?= e($l['name']) ?>">Edit</a>
        <form method="post" action="locations.php" onsubmit="return confirm('Delete <?= e(addslashes($l['name'])) ?>? This cannot be undone.');">
          <?= csrf_field() ?><input type="hidden" name="delete" value="<?= $id ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="p" value="<?= $page ?>">
          <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Delete <?= e($l['name']) ?>">Delete</button>
        </form>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<div class="mt-3"><?= pager($count, $page, $perPage, 'locations.php', ['q' => $q]) ?></div>
<?php page_footer();
