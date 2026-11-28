<?php
require __DIR__ . '/includes/functions.php';
require_login();

$admin = is_admin();
$me = current_user();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$next = (($_GET['next'] ?? $_POST['next'] ?? '') === 'book') ? 'book' : '';   // came from the booking page

$v = null;
if ($id) {
    $v = vehicle_find($id);
    if (!$v || !can_manage_vehicle($v)) { $_SESSION['flash'] = 'Vehicle not found.'; redirect('vehicles.php'); }
}
$users = $admin ? db()->query('SELECT id, name, username FROM users ORDER BY name COLLATE NOCASE')->fetchAll() : [];

$ownerId = $v ? (int)$v['user_id'] : ($admin ? (int)($_GET['user'] ?? $me['id']) : (int)$me['id']);
$row = $v ?? ['make' => '', 'model' => '', 'color' => '', 'plate' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ownerId = $admin ? (int)($_POST['owner'] ?? 0) : (int)$me['id'];     // a regular user can never pick another owner
    $st = db()->prepare('SELECT 1 FROM users WHERE id = ?');
    $st->execute([$ownerId]);
    if (!$st->fetch()) { $errors['owner'] = 'Choose the vehicle’s owner.'; }
    [$row, $vErr] = vehicle_validate($_POST, $ownerId, $id);
    $errors += $vErr;

    if (!$errors) {
        if ($id) {
            db()->prepare('UPDATE vehicles SET user_id = ?, make = ?, model = ?, color = ?, plate = ? WHERE id = ?')
                ->execute([$ownerId, $row['make'], $row['model'], $row['color'], $row['plate'], $id]);
            $_SESSION['flash'] = 'Vehicle updated';
        } else {
            db()->prepare('INSERT INTO vehicles (user_id, make, model, color, plate) VALUES (?, ?, ?, ?, ?)')
                ->execute([$ownerId, $row['make'], $row['model'], $row['color'], $row['plate']]);
            $id = (int)db()->lastInsertId();
            $_SESSION['flash'] = 'Vehicle added';
        }
        if ($next === 'book' && $ownerId === (int)$me['id']) {          // go back to the reservation with this vehicle selected
            $_SESSION['draft'] = ($_SESSION['draft'] ?? ['loc' => '', 'date' => '', 'time' => '', 'duration' => '']) + ['vehicle' => ''];
            $_SESSION['draft']['vehicle'] = (string)$id;
            redirect('book.php');
        }
        redirect($admin ? 'vehicles.php?user=' . $ownerId : 'vehicles.php');
    }
}

$err = fn(string $k) => isset($errors[$k]) ? '<div class="error invalid-feedback d-block" role="alert">' . e($errors[$k]) . '</div>' : '';
$cls = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
$cancel = $next === 'book' ? 'book.php' : ($admin ? 'vehicles.php?user=' . $ownerId : 'vehicles.php');
$title = $id ? 'Update Vehicle' : 'Add Vehicle';
page_header($title, 'vehicles');
?>
<h1><?= e($title) ?></h1>
<p class="sub"><?= $next === 'book' ? 'Add your vehicle, then you will return to your reservation.' : 'Make, model, color and license plate' ?></p>
<form method="post" action="vehicle_form.php" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="next" value="<?= e($next) ?>">
  <div class="card border-0 shadow-sm p-3 p-md-4">
    <?php if ($admin): ?>
    <div class="form-row">
      <label class="form-label" for="vOwner">Owner</label>
      <select id="vOwner" class="form-select<?= $cls('owner') ?>" name="owner">
        <option value="">Select a user</option>
        <?php foreach ($users as $u): ?>
          <option value="<?= (int)$u['id'] ?>"<?= $ownerId === (int)$u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?> (<?= e($u['username']) ?>)</option>
        <?php endforeach; ?>
      </select>
      <?= $err('owner') ?>
    </div>
    <?php endif; ?>
    <div class="row g-3">
      <div class="form-row col-md-6">
        <label class="form-label" for="vMake">Make</label>
        <input id="vMake" class="form-control<?= $cls('make') ?>" name="make" type="text" maxlength="40" placeholder="Toyota" value="<?= e($row['make']) ?>" autofocus>
        <?= $err('make') ?>
      </div>
      <div class="form-row col-md-6">
        <label class="form-label" for="vModel">Model</label>
        <input id="vModel" class="form-control<?= $cls('model') ?>" name="model" type="text" maxlength="40" placeholder="Camry" value="<?= e($row['model']) ?>">
        <?= $err('model') ?>
      </div>
    </div>
    <div class="row g-3">
      <div class="form-row col-md-6">
        <label class="form-label" for="vColor">Color</label>
        <select id="vColor" class="form-select<?= $cls('color') ?>" name="color">
          <option value="">Select a color</option>
          <?php foreach (VEHICLE_COLORS as $c): ?><option<?= $row['color'] === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        </select>
        <?= $err('color') ?>
      </div>
      <div class="form-row col-md-6">
        <label class="form-label" for="vPlate">License plate number</label>
        <input id="vPlate" class="form-control<?= $cls('plate') ?>" name="plate" type="text" maxlength="10" autocapitalize="characters" placeholder="ABC 1234" value="<?= e($row['plate']) ?>">
        <?= $err('plate') ?>
      </div>
    </div>
  </div>
  <div class="actions">
    <a class="btn btn-outline-secondary" href="<?= e($cancel) ?>">Cancel</a>
    <button class="btn btn-primary" type="submit"><?= $id ? 'Save Changes' : 'Add Vehicle' ?></button>
  </div>
</form>
<?php page_footer();
