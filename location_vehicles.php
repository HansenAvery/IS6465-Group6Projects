<?php
require __DIR__ . '/includes/functions.php';
require_admin();

$loc = location_find((int)($_GET['id'] ?? 0));
if (!$loc) { $_SESSION['flash'] = 'Parking location not found.'; redirect('locations.php'); }

// Vehicles are tied to a lot through reservations: every reservation names the vehicle that will park there.
// "Parked now" = a reservation whose start/end window contains the current time.
$when = in_array($_GET['when'] ?? '', ['upcoming', 'all'], true) ? $_GET['when'] : 'parked';
// "Now" comes from the administrator's own clock when the browser supplies it (the server may be in another time zone).
$now = date('Y-m-d H:i');
$cn = (string)($_GET['now'] ?? '');
$hasNow = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $cn) && abs(strtotime($cn) - time()) <= 14 * 3600;
if ($hasNow) { $now = $cn; }
$start = "datetime(r.res_date || ' ' || r.res_time)";
$end   = "datetime(r.res_date || ' ' || r.res_time, '+' || CAST(CAST(r.duration AS REAL) * 60 AS INTEGER) || ' minutes')";
$cond = match ($when) {
    'parked'   => "AND $start <= :now AND $end > :now",
    'upcoming' => "AND $start > :now",
    default    => '',
};
$args = [':loc' => (int)$loc['id']] + ($when === 'all' ? [] : [':now' => $now]);
$st = db()->prepare("SELECT COUNT(*) AS reservations,
        COUNT(DISTINCT COALESCE(CAST(r.vehicle_id AS TEXT), 'plate:' || r.veh_plate)) AS vehicles
    FROM reservations r WHERE r.location_id = :loc $cond");
$st->execute($args);
$sum = $st->fetch();

$perPage = 25;
$page = min(max(1, (int)($_GET['p'] ?? 1)), max(1, (int)ceil($sum['reservations'] / $perPage)));
$st = db()->prepare(RESERVATION_SELECT . " WHERE r.location_id = :loc $cond ORDER BY r.res_date " . ($when === 'upcoming' ? 'ASC, r.res_time ASC' : 'DESC, r.res_time DESC') . " LIMIT :lim OFFSET :off");
foreach ($args as $k => $val) { $st->bindValue($k, $val, $k === ':loc' ? PDO::PARAM_INT : PDO::PARAM_STR); }
$st->bindValue(':lim', $perPage, PDO::PARAM_INT);
$st->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$st->execute();
$rows = $st->fetchAll();

page_header('Vehicles at ' . $loc['name'], 'locations');
?>
<div class="page-top"><div>
  <h1>Vehicles at <?= e($loc['name']) ?></h1>
  <p class="sub"><?= e($loc['address']) ?> · <?= money($loc['rate']) ?> / HR · <a href="locations.php">All locations</a></p></div>
  <a class="btn btn-outline-secondary" href="location_form.php?id=<?= (int)$loc['id'] ?>">Edit Location</a></div>

<?php $tabUrl = fn(string $w) => 'location_vehicles.php?' . http_build_query(['id' => (int)$loc['id']] + ($w !== 'parked' ? ['when' => $w] : []) + ($hasNow ? ['now' => $now] : [])); ?>
<ul class="nav nav-pills mb-3" aria-label="Which vehicles to show">
  <?php foreach (['parked' => 'Parked now', 'upcoming' => 'Upcoming', 'all' => 'All reservations'] as $w => $label): ?>
  <li class="nav-item"><a class="nav-link<?= $when === $w ? ' active' : '' ?>" href="<?= e($tabUrl($w)) ?>"<?= $when === $w ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
  <?php endforeach; ?>
</ul>
<p class="text-muted small"><?= (int)$sum['vehicles'] ?> vehicle<?= (int)$sum['vehicles'] === 1 ? '' : 's' ?><?= $when === 'parked' ? ' parked here now' : '' ?> · <?= (int)$sum['reservations'] ?> reservation<?= (int)$sum['reservations'] === 1 ? '' : 's' ?><?= $when === 'parked' ? ' in progress as of ' . e(fmt_date(substr($now, 0, 10)) . ' ' . fmt_time(substr($now, 11))) : '' ?></p>

<div class="table-responsive bg-white rounded shadow-sm">
<table class="table table-striped table-hover align-middle data-table mb-0">
  <thead><tr><th>Vehicle</th><th>License plate</th><th>Owner</th><th>Date</th><th>Start</th><th>Duration</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="8" class="empty"><?= ['parked' => 'No vehicles are parked at this location right now.', 'upcoming' => 'No upcoming reservations at this location.', 'all' => 'No vehicles have been booked at this location.'][$when] ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e(vehicle_title($r)) ?></td>
      <td><span class="plate"><?= e($r['plate']) ?></span></td>
      <td><a href="vehicles.php?user=<?= (int)$r['user_id'] ?>"><?= e($r['owner_name']) ?></a></td>
      <td><?= fmt_date($r['res_date']) ?></td>
      <td><?= fmt_time($r['res_time']) ?></td>
      <td><?= e(DURATIONS[$r['duration']] ?? $r['duration'] . ' h') ?></td>
      <td><span class="badge <?= $r['status'] === 'Confirmed' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($r['status']) ?></span></td>
      <td class="row-actions">
        <?php if ($r['vehicle_id']): ?><a class="btn btn-outline-primary btn-sm" href="vehicle_form.php?id=<?= (int)$r['vehicle_id'] ?>" aria-label="Edit <?= e(vehicle_title($r)) ?> <?= e($r['plate']) ?>">Edit vehicle</a>
        <?php else: ?><span class="text-muted small">Vehicle deleted</span><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<div class="mt-3"><?= pager((int)$sum['reservations'], $page, $perPage, 'location_vehicles.php', ['id' => (int)$loc['id']] + ($when !== 'parked' ? ['when' => $when] : []) + ($hasNow ? ['now' => $now] : [])) ?></div>
<?php if (!$hasNow && $when !== 'all'): ?>
<script>
// Use this computer's clock for "now" (the server may be in a different time zone), then reload once.
(function () {
  var n = new Date(), p = function (x) { return (x < 10 ? '0' : '') + x; };
  var u = new URL(location.href);
  u.searchParams.set('now', n.getFullYear() + '-' + p(n.getMonth() + 1) + '-' + p(n.getDate()) + ' ' + p(n.getHours()) + ':' + p(n.getMinutes()));
  location.replace(u.toString());
})();
</script>
<?php endif; ?>
<?php page_footer();
