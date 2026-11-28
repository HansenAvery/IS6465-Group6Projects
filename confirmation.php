<?php
require __DIR__ . '/includes/functions.php';
require_login();

$booking = reservation_find((string)($_SESSION['pending'] ?? ''), (int)current_user()['id']);
if (!$booking) { redirect('index.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    db()->prepare('UPDATE reservations SET status = "Confirmed" WHERE id = ?')->execute([(int)$booking['id']]);
    add_notification("Reservation {$booking['code']} is confirmed. See you at {$booking['locName']}!");
    unset($_SESSION['pending']);
    $_SESSION['flash'] = 'Reservation confirmed';
    redirect('bookings.php');
}

page_header('Reservation Received', 'find');
?>
<div class="confirm">
  <h1>We have received your reservation!</h1>
  <div class="card receipt shadow-sm"><dl>
    <dt>Booking #</dt><dd><?= e($booking['code']) ?></dd>
    <dt>Location</dt><dd><?= e($booking['locName']) ?></dd>
    <dt>Vehicle</dt><dd><?= e(vehicle_title($booking)) ?> · <?= e($booking['plate']) ?></dd>
    <dt>Date</dt><dd><?= fmt_date($booking['res_date']) ?></dd>
    <dt>Start</dt><dd><?= fmt_time($booking['res_time']) ?></dd>
    <dt>Duration</dt><dd><?= e(DURATIONS[$booking['duration']]) ?></dd>
    <dt>Total</dt><dd><?= money($booking['total']) ?></dd>
    <dt>Payment</dt><dd><?= e($booking['method']) ?></dd>
  </dl></div>
  <form method="post" action="confirmation.php" class="actions" style="margin-top:0">
    <?= csrf_field() ?>
    <a class="btn btn-outline-secondary" href="index.php">Return to Home</a>
    <button class="btn btn-primary" type="submit">Confirm</button>
  </form>
</div>
<?php page_footer();
