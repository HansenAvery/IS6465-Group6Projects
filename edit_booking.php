<?php
require __DIR__ . '/includes/functions.php';
require_login();

$myId = (int)current_user()['id'];
$code = (string)($_GET['code'] ?? $_POST['code'] ?? '');
$b = reservation_find($code, $myId);                       // only your own bookings can be found
if (!$b) { $_SESSION['flash'] = 'Booking not found.'; redirect('bookings.php'); }
if (!reservation_editable($b)) {
    $_SESSION['flash'] = 'That booking can no longer be edited. You can cancel it and book again.';
    redirect('bookings.php');
}
$loc = location_find((int)$b['location_id']);
$myVehicles = vehicles_for_user($myId);
$myVehicleIds = array_map('strval', array_column($myVehicles, 'id'));

$d = ['date' => $b['res_date'], 'time' => $b['res_time'], 'duration' => (string)$b['duration'], 'vehicle' => (string)($b['vehicle_id'] ?? '')];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $d = [
        'date'     => (string)($_POST['date'] ?? ''),
        'time'     => (string)($_POST['time'] ?? ''),
        'duration' => (string)($_POST['duration'] ?? ''),
        'vehicle'  => (string)($_POST['vehicle'] ?? ''),
    ];
    // "Now" comes from the visitor's own clock when the browser supplies it (within 14 hours of the server's).
    $now = date('Y-m-d H:i');
    $cn  = (string)($_POST['now'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $cn) && abs(strtotime($cn) - time()) <= 14 * 3600) { $now = $cn; }
    $today = substr($now, 0, 10);
    $grace = date('H:i', strtotime($now) - 15 * 60);
    $unchangedStart = ($d['date'] === $b['res_date'] && $d['time'] === $b['res_time']);   // e.g. only extending a booking in progress

    $dt = DateTime::createFromFormat('Y-m-d', $d['date']);
    if (!$dt || $dt->format('Y-m-d') !== $d['date']) { $errors['date'] = 'Please choose a valid booking date.'; }
    elseif (!$unchangedStart && $d['date'] < $today) { $errors['date'] = 'Date cannot be in the past.'; }

    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d['time'])) { $errors['time'] = 'Please choose a start time.'; }
    elseif (!$unchangedStart && !isset($errors['date']) && $d['date'] === $today && $d['time'] < $grace) {
        $errors['time'] = 'Start time has already passed. Pick the current time or later.';
    }
    if (!isset(DURATIONS[$d['duration']])) { $errors['duration'] = 'Please select a duration.'; }
    if (!in_array($d['vehicle'], $myVehicleIds, true)) { $errors['vehicle'] = 'Please choose one of your vehicles.'; }

    if (!$errors) {
        $v = vehicle_find((int)$d['vehicle']);
        $total = round($loc['rate'] * (float)$d['duration'], 2);
        db()->prepare('UPDATE reservations SET vehicle_id = ?, veh_make = ?, veh_model = ?, veh_color = ?, veh_plate = ?,
                res_date = ?, res_time = ?, duration = ?, total = ? WHERE id = ? AND user_id = ?')
            ->execute([$v['id'], $v['make'], $v['model'], $v['color'], $v['plate'], $d['date'], $d['time'], $d['duration'], $total, (int)$b['id'], $myId]);
        add_notification("Reservation {$b['code']} was updated: " . fmt_date($d['date']) . ' at ' . fmt_time($d['time']) . ', ' . DURATIONS[$d['duration']] . '.');
        $_SESSION['flash'] = 'Booking updated';
        redirect('bookings.php');
    }
}

page_header('Edit Booking', 'bookings');
$err = fn(string $k) => isset($errors[$k]) ? '<div class="error invalid-feedback d-block" role="alert">' . e($errors[$k]) . '</div>' : '<div class="error"></div>';
$cls = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
?>
<h1>Edit Booking</h1>
<p class="sub">Booking #<?= e($b['code']) ?> · <?= e($b['locName']) ?> · <?= money($loc['rate']) ?> / HR. To use a different parking location, cancel this booking and book again.</p>

<form id="editForm" method="post" action="edit_booking.php" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="code" value="<?= e($b['code']) ?>">
  <input type="hidden" name="now" id="eNow" value="">
  <div class="card border-0 shadow-sm p-3 p-md-4">
    <h2 class="card-title mb-3">Booking Details</h2>
    <div class="form-row">
      <label class="form-label" for="eVeh">Your Vehicle</label>
      <select id="eVeh" class="form-select<?= $cls('vehicle') ?>" name="vehicle">
        <option value="">Select a vehicle</option>
        <?php foreach ($myVehicles as $mv): ?>
          <option value="<?= (int)$mv['id'] ?>"<?= (string)$d['vehicle'] === (string)$mv['id'] ? ' selected' : '' ?>><?= e(vehicle_title($mv)) ?> — <?= e($mv['plate']) ?></option>
        <?php endforeach; ?>
      </select>
      <?= $err('vehicle') ?>
      <div class="form-text"><a href="vehicles.php">Manage my vehicles</a></div>
    </div>
    <div class="row g-3">
      <div class="form-row col-md-6">
        <label class="form-label" for="eDate">Booking Date</label>
        <input id="eDate" class="form-control<?= $cls('date') ?>" type="date" name="date" value="<?= e($d['date']) ?>">
        <?= $err('date') ?>
      </div>
      <div class="form-row col-md-6">
        <label class="form-label" for="eTime">Start Time</label>
        <input id="eTime" class="form-control<?= $cls('time') ?>" type="time" name="time" value="<?= e($d['time']) ?>">
        <?= $err('time') ?>
      </div>
    </div>
    <div class="form-row">
      <label class="form-label" for="eDur">Parking Duration</label>
      <select id="eDur" class="form-select<?= $cls('duration') ?>" name="duration" data-rate="<?= e((string)$loc['rate']) ?>">
        <?php foreach (DURATIONS as $v => $t): ?>
          <option value="<?= e($v) ?>"<?= (string)$d['duration'] === (string)$v ? ' selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
      <?= $err('duration') ?>
      <div class="form-text">New total: <strong id="eTotal"><?= money($loc['rate'] * (float)($d['duration'] ?: 0)) ?></strong>
        (was <?= money((float)$b['total']) ?>). Payments are simulated, so nothing is charged or refunded.</div>
    </div>
  </div>
  <div class="actions">
    <a class="btn btn-outline-secondary" href="bookings.php">Cancel</a>
    <button class="btn btn-primary" type="submit">Save Changes</button>
  </div>
</form>
<script>
(function () {
  var f = document.getElementById('editForm'), p = function (n) { return (n < 10 ? '0' : '') + n; };
  var dur = document.getElementById('eDur'), out = document.getElementById('eTotal');
  function total() { out.textContent = '$' + (parseFloat(dur.dataset.rate) * parseFloat(dur.value || 0)).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
  dur.addEventListener('change', total);
  f.addEventListener('submit', function () {      // send this computer's clock so "in the past" is judged in your time zone
    var n = new Date();
    document.getElementById('eNow').value = n.getFullYear() + '-' + p(n.getMonth() + 1) + '-' + p(n.getDate()) + ' ' + p(n.getHours()) + ':' + p(n.getMinutes());
  });
})();
</script>
<?php page_footer();
