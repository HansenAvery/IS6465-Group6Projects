<?php
require __DIR__ . '/includes/functions.php';
require_login();

// Entering via Reserve link starts a draft for that location
if (isset($_GET['loc']) && location_find($_GET['loc'])) {
    $_SESSION['draft'] = ['loc' => (string)$_GET['loc'], 'date' => '', 'time' => '', 'duration' => '', 'vehicle' => ''];
    redirect('book.php');
}
$d = ($_SESSION['draft'] ?? []) + ['loc' => '', 'date' => '', 'time' => '', 'duration' => '', 'vehicle' => ''];
$errors = [];
$myId = (int)current_user()['id'];
$myVehicles = vehicles_for_user($myId);
$myVehicleIds = array_map('strval', array_column($myVehicles, 'id'));

// Defaults: today, right now, 30 minutes. The browser replaces date/time with the visitor's local
// clock (the server may be in another time zone); these values are the fallback.
$autoNow = ($d['date'] === '' && $d['time'] === '' && $_SERVER['REQUEST_METHOD'] !== 'POST');
if ($d['date'] === '')     { $d['date'] = date('Y-m-d'); }
if ($d['time'] === '')     { $d['time'] = date('H:i'); }
if ($d['duration'] === '') { $d['duration'] = '0.5'; }
// Pre-select the vehicle used last time, or the only one the user has.
if (!in_array((string)$d['vehicle'], $myVehicleIds, true)) {
    $d['vehicle'] = '';
    $st = db()->prepare('SELECT vehicle_id FROM reservations WHERE user_id = ? AND vehicle_id IS NOT NULL ORDER BY id DESC LIMIT 1');
    $st->execute([$myId]);
    $last = (string)($st->fetchColumn() ?: '');
    if (in_array($last, $myVehicleIds, true)) { $d['vehicle'] = $last; }
    elseif (count($myVehicles) === 1) { $d['vehicle'] = $myVehicleIds[0]; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $d = [
        'loc'      => (string)($_POST['loc'] ?? ''),
        'date'     => (string)($_POST['date'] ?? ''),
        'time'     => (string)($_POST['time'] ?? ''),
        'duration' => (string)($_POST['duration'] ?? ''),
        'vehicle'  => (string)($_POST['vehicle'] ?? ''),
    ];
    if (!empty($_POST['add_vehicle'])) {            // "Add a new vehicle": keep what was typed and come back afterwards
        $_SESSION['draft'] = $d;
        redirect('vehicle_form.php?next=book');
    }
    // "Now" comes from the visitor's own clock when the browser supplies it (within 14 hours of the server's).
    $now = date('Y-m-d H:i');
    $cn  = (string)($_POST['now'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $cn) && abs(strtotime($cn) - time()) <= 14 * 3600) { $now = $cn; }
    $today = substr($now, 0, 10);
    $grace = date('H:i', strtotime($now) - 15 * 60);   // allow a 15-minute grace so "now" still works after filling in the form

    if (!location_find($d['loc'])) { $errors['loc'] = 'Please choose a parking location.'; }

    $dt = DateTime::createFromFormat('Y-m-d', $d['date']);
    if (!$dt || $dt->format('Y-m-d') !== $d['date']) { $errors['date'] = 'Please choose a valid booking date.'; }
    elseif ($d['date'] < $today) { $errors['date'] = 'Date cannot be in the past.'; }

    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d['time'])) { $errors['time'] = 'Please choose a start time.'; }
    elseif (!isset($errors['date']) && $d['date'] === $today && $d['time'] < $grace) {
        $errors['time'] = 'Start time has already passed. Pick the current time or later.';
    }
    if (!isset(DURATIONS[$d['duration']])) { $errors['duration'] = 'Please select a duration.'; }
    if (!in_array($d['vehicle'], $myVehicleIds, true)) { $errors['vehicle'] = $myVehicles ? 'Please choose the vehicle you will park.' : 'Add a vehicle to continue.'; }

    if (!$errors) {
        $_SESSION['draft'] = $d;
        redirect('payment.php');
    }
}

page_header('Reserve Your Parking Spot', 'find');
$err = fn(string $k) => isset($errors[$k]) ? '<div class="error invalid-feedback d-block" role="alert">' . e($errors[$k]) . '</div>' : '<div class="error"></div>';
$cls = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
?>
<h1>Reserve Your Parking Spot</h1>
<p class="sub">Select the time, date, and duration for your reservation</p>

<form id="bookForm" method="post" action="book.php" novalidate<?= $autoNow ? ' data-autonow="1"' : '' ?>>
  <?= csrf_field() ?>
  <input type="hidden" name="now" id="bNow" value="">
  <input type="hidden" name="add_vehicle" id="bAddVeh" value="">
  <div class="card border-0 shadow-sm p-3 p-md-4">
    <h2 class="card-title mb-3">Booking Details</h2>
    <div class="form-row">
      <label class="form-label" for="bLoc">Select Parking Location</label>
      <select id="bLoc" class="form-select<?= $cls('loc') ?>" name="loc">
        <option value="">Select a parking location</option>
        <?php foreach (location_options_by_state() as $state => $opts): ?>
          <optgroup label="<?= e($state) ?>">
          <?php foreach ($opts as $o): ?>
            <option value="<?= $o['id'] ?>"<?= (string)$d['loc'] === (string)$o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?> — <?= money($o['rate']) ?>/hr</option>
          <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
      <?= $err('loc') ?>
    </div>
    <div class="form-row">
      <label class="form-label" for="bVeh">Your Vehicle</label>
      <select id="bVeh" class="form-select<?= $cls('vehicle') ?>" name="vehicle">
        <option value=""><?= $myVehicles ? 'Select a vehicle' : 'You have no vehicles yet' ?></option>
        <?php foreach ($myVehicles as $mv): ?>
          <option value="<?= (int)$mv['id'] ?>"<?= (string)$d['vehicle'] === (string)$mv['id'] ? ' selected' : '' ?>><?= e(vehicle_title($mv)) ?> — <?= e($mv['plate']) ?></option>
        <?php endforeach; ?>
      </select>
      <?= $err('vehicle') ?>
      <div class="form-text"><a href="vehicle_form.php?next=book" id="addVeh">Add a new vehicle</a><?= $myVehicles ? ' · <a href="vehicles.php">Manage my vehicles</a>' : '' ?></div>
    </div>
    <div class="row g-3">
      <div class="form-row col-md-6">
        <label class="form-label" for="bDate">Booking Date</label>
        <input id="bDate" class="form-control<?= $cls('date') ?>" type="date" name="date" min="<?= date('Y-m-d', strtotime('-1 day')) ?>" value="<?= e($d['date']) ?>">
        <?= $err('date') ?>
      </div>
      <div class="form-row col-md-6">
        <label class="form-label" for="bTime">Start Time</label>
        <input id="bTime" class="form-control<?= $cls('time') ?>" type="time" name="time" value="<?= e($d['time']) ?>">
        <?= $err('time') ?>
      </div>
    </div>
    <div class="form-row">
      <label class="form-label" for="bDur">Parking Duration</label>
      <select id="bDur" class="form-select<?= $cls('duration') ?>" name="duration">
        <?php foreach (DURATIONS as $v => $t): ?>
          <option value="<?= e($v) ?>"<?= (string)$d['duration'] === (string)$v ? ' selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
      <?= $err('duration') ?>
    </div>
  </div>
  <div class="actions">
    <a class="btn btn-outline-secondary" href="index.php">Cancel</a>
    <button class="btn btn-primary" type="submit">Proceed to Payment</button>
  </div>
</form>
<script>
// Fill in the visitor's local date/time and keep a hidden copy of "now" for the server-side checks.
(function () {
  var f = document.getElementById('bookForm'), p = function (n) { return (n < 10 ? '0' : '') + n; };
  function stamp() {
    var n = new Date();
    return { d: n.getFullYear() + '-' + p(n.getMonth() + 1) + '-' + p(n.getDate()), t: p(n.getHours()) + ':' + p(n.getMinutes()) };
  }
  var s = stamp(), date = document.getElementById('bDate'), time = document.getElementById('bTime');
  date.min = s.d;
  if (f.dataset.autonow) { date.value = s.d; time.value = s.t; }
  // "Add a new vehicle" saves what has been entered so far, then opens the vehicle form.
  document.getElementById('addVeh').addEventListener('click', function (ev) {
    ev.preventDefault(); document.getElementById('bAddVeh').value = '1'; f.submit();
  });
  f.addEventListener('submit', function () { var n = stamp(); document.getElementById('bNow').value = n.d + ' ' + n.t; });
})();
</script>
<?php page_footer();
