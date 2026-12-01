<?php
require __DIR__ . '/includes/functions.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cancel = (string)($_POST['cancel'] ?? '');
    $st = db()->prepare('DELETE FROM reservations WHERE code = ? AND user_id = ?');   // only your own bookings
    $st->execute([$cancel, (int)current_user()['id']]);
    $_SESSION['flash'] = $st->rowCount() ? 'Booking cancelled' : 'Booking not found';
    redirect('bookings.php');
}
$st = db()->prepare(RESERVATION_SELECT . ' WHERE r.user_id = ? ORDER BY r.id DESC');
$st->execute([(int)current_user()['id']]);
$bookings = $st->fetchAll();
page_header('My Bookings', 'bookings');
?>
<h1>My Bookings</h1>
<p class="sub">Your upcoming and past reservations</p>
<div class="rows">
<?php if (!$bookings): ?>
  <div class="alert alert-light border">You have no bookings yet. <a href="index.php">Find parking</a> to make one.</div>
<?php endif; ?>
<?php foreach ($bookings as $b): ?>
  <div class="card row-card shadow-sm">
    <div class="flex-grow-1">
      <strong><?= e($b['locName']) ?></strong> <span class="meta">· #<?= e($b['code']) ?></span>
      <div class="meta"><?= fmt_date($b['res_date']) ?> at <?= fmt_time($b['res_time']) ?> · <?= e(DURATIONS[$b['duration']] ?? $b['duration'] . ' h') ?> · <?= money((float)$b['total']) ?> · <?= e($b['method']) ?></div>
      <div class="meta">Vehicle: <?= e(vehicle_title($b)) ?> · <span class="plate"><?= e($b['plate']) ?></span></div>
    </div>
    <form method="post" action="bookings.php">
      <?= csrf_field() ?><input type="hidden" name="cancel" value="<?= e($b['code']) ?>">
      <span class="badge <?= strtolower($b['status']) === 'confirmed' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($b['status']) ?></span>
      <?php if (reservation_editable($b)): ?><a class="btn btn-outline-primary btn-sm" href="edit_booking.php?code=<?= e($b['code']) ?>" aria-label="Edit booking <?= e($b['code']) ?>">Edit booking</a><?php endif; ?>
      <button class="btn btn-link btn-sm text-danger" type="submit">Cancel booking</button>
    </form>
  </div>
<?php endforeach; ?>
</div>
<?php page_footer();
