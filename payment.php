<?php
require __DIR__ . '/includes/functions.php';
require_login();

$d = $_SESSION['draft'] ?? null;
$loc = $d ? location_find($d['loc'] ?? 0) : null;
if (!$d || empty($d['date']) || !$loc || !isset(DURATIONS[$d['duration']])) { redirect('index.php'); }
$veh = !empty($d['vehicle']) ? vehicle_find((int)$d['vehicle']) : null;
if (!$veh || (int)$veh['user_id'] !== (int)current_user()['id']) {
    $_SESSION['flash'] = 'Please choose the vehicle you will park.';
    redirect('book.php');
}
$total = $loc['rate'] * (float)$d['duration'];

$method = ($_POST['method'] ?? $_GET['method'] ?? 'card') === 'wallet' ? 'wallet' : 'card';
$errors = [];
// Test-friendly defaults: a well-known fake card number that passes the Luhn check. Testers may type their own.
$in = ['name' => 'Test Cardholder', 'number' => '4242 4242 4242 4242', 'exp' => '12 / ' . substr((string)((int)date('Y') + 3), 2), 'cvv' => '123', 'wallet' => 'Apple Pay'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $paymentLabel = 'Mobile Wallet';
    if ($method === 'card') {
        $in['cvv']    = substr(preg_replace('/\D/', '', (string)($_POST['cvv'] ?? '')), 0, 4);
        $in['name']   = trim((string)($_POST['name'] ?? ''));
        $in['number'] = (string)($_POST['number'] ?? '');
        $in['exp']    = (string)($_POST['exp'] ?? '');
        $cvv          = (string)($_POST['cvv'] ?? '');
        $digits       = preg_replace('/\D/', '', $in['number']);
        $expDigits    = preg_replace('/\D/', '', $in['exp']);

        if ($in['name'] === '' || mb_strlen($in['name']) > 80) { $errors['name'] = 'Enter the name on the card.'; }
        if ($digits === '') { $errors['number'] = 'Enter your card number.'; }
        elseif (strlen($digits) < 13 || strlen($digits) > 19 || !luhn_ok($digits)) { $errors['number'] = 'Card number is not valid.'; }

        if (strlen($expDigits) !== 4) { $errors['exp'] = 'Use MM / YY.'; }
        else {
            $mm = (int)substr($expDigits, 0, 2); $yy = 2000 + (int)substr($expDigits, 2);
            if ($mm < 1 || $mm > 12) { $errors['exp'] = 'Month must be 01–12.'; }
            elseif ($yy < (int)date('Y') || ($yy === (int)date('Y') && $mm < (int)date('n'))) { $errors['exp'] = 'Card has expired.'; }
        }
        if (!preg_match('/^\d{3,4}$/', $cvv)) { $errors['cvv'] = 'Enter 3 or 4 digits.'; }
        if (!$errors) { $paymentLabel = 'Card ending ' . substr($digits, -4); }   // full number is never stored
    } else {
        $w = (string)($_POST['wallet'] ?? '');
        $in['wallet'] = in_array($w, ['Apple Pay', 'Google Pay'], true) ? $w : 'Apple Pay';
        $paymentLabel = $in['wallet'];
    }

    if (!$errors) {
        // Saved in the database; the location and vehicle details are copied so the record survives later edits and deletions.
        $code = '';
        for ($try = 0; $try < 5; $try++) {
            $code = 'SP' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            try {
                db()->prepare('INSERT INTO reservations (code, user_id, location_id, vehicle_id, loc_name, loc_address,
                        veh_make, veh_model, veh_color, veh_plate, res_date, res_time, duration, total, method, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "Pending")')
                  ->execute([$code, (int)current_user()['id'], $loc['id'], $veh['id'], $loc['name'], $loc['address'],
                      $veh['make'], $veh['model'], $veh['color'], $veh['plate'], $d['date'], $d['time'], $d['duration'], $total, $paymentLabel]);
                break;
            } catch (PDOException $ex) {
                if ($try === 4) { throw $ex; }       // a duplicate code is retried; anything else is a real error
            }
        }
        $_SESSION['pending'] = $code;
        add_notification("Reservation {$code} received for {$loc['name']} on " . fmt_date($d['date']) . '.');
        unset($_SESSION['draft']);
        redirect('confirmation.php');
    }
}

page_header('Payment', 'find');
$arrow = '<svg class="arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3l16 9-16 9z"/></svg>';
$err = fn(string $k) => isset($errors[$k]) ? '<div class="error invalid-feedback d-block" role="alert">' . e($errors[$k]) . '</div>' : '<div class="error"></div>';
$cls = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
?>
<div class="pay-head">
  <div><h1>Reserve Your Parking Spot</h1><p class="sub">Please select your payment method</p></div>
  <div class="rate"><?= number_format($loc['rate'], 2) ?> / HR</div>
</div>
<p class="summary"><?= e($loc['name']) ?> · <?= e(vehicle_title($veh)) ?> (<?= e($veh['plate']) ?>) · <?= fmt_date($d['date']) ?> at <?= fmt_time($d['time']) ?> · <?= e(DURATIONS[$d['duration']]) ?> · <strong>Total <?= money($total) ?></strong></p>

<div class="alert alert-warning" role="note">
  <strong>This is a simulated payment.</strong> SmartPark Solutions is a class project used for testing, so
  <strong>nothing will be charged</strong> to any payment method and no payment information is sent to a bank or
  card processor. The card details below are fake test values that will pass validation. You may enter your own
  card details to test if you wish; only the last four digits are kept, and they are never charged.
</div>

<form method="post" action="payment.php?method=<?= e($method) ?>" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="method" value="<?= e($method) ?>">

  <a class="accordion-head btn btn-light border" href="payment.php?method=wallet" aria-expanded="<?= $method === 'wallet' ? 'true' : 'false' ?>"><?= $arrow ?><span class="title">Mobile Wallet</span></a>
  <?php if ($method === 'wallet'): ?>
    <div class="accordion-body">
      <div class="wallets" role="radiogroup" aria-label="Mobile wallet">
        <label class="wallet"><input class="form-check-input" type="radio" name="wallet" value="Apple Pay" <?= $in['wallet'] === 'Apple Pay' ? 'checked' : '' ?>> Apple Pay</label>
        <label class="wallet"><input class="form-check-input" type="radio" name="wallet" value="Google Pay" <?= $in['wallet'] === 'Google Pay' ? 'checked' : '' ?>> Google Pay</label>
      </div>
    </div>
  <?php endif; ?>

  <a class="accordion-head btn btn-light border" href="payment.php?method=card" aria-expanded="<?= $method === 'card' ? 'true' : 'false' ?>"><?= $arrow ?><span class="title">Credit/Debit</span></a>
  <?php if ($method === 'card'): ?>
    <div class="accordion-body">
      <h2 style="text-align:center;margin:8px 0 12px">Payment Details</h2>
      <div class="form-row">
        <label class="form-label" for="cName">Name On Card</label>
        <input id="cName" class="form-control<?= $cls('name') ?>" type="text" name="name" placeholder="Enter Name" autocomplete="cc-name" maxlength="80" value="<?= e($in['name']) ?>">
        <?= $err('name') ?>
      </div>
      <div class="form-row">
        <label class="form-label" for="cNum">Card Number</label>
        <input id="cNum" class="form-control<?= $cls('number') ?>" type="text" name="number" inputmode="numeric" placeholder="Enter card number" autocomplete="cc-number" maxlength="23" value="<?= e($in['number']) ?>">
        <?= $err('number') ?>
      </div>
      <div class="row g-3">
        <div class="form-row col-md-6">
          <label class="form-label" for="cExp">Expiration Date</label>
          <input id="cExp" class="form-control<?= $cls('exp') ?>" type="text" name="exp" inputmode="numeric" placeholder="MM / YY" autocomplete="cc-exp" maxlength="7" value="<?= e($in['exp']) ?>">
          <?= $err('exp') ?>
        </div>
        <div class="form-row col-md-6">
          <label class="form-label" for="cCvv">Security Code</label>
          <input id="cCvv" class="form-control<?= $cls('cvv') ?>" type="text" name="cvv" inputmode="numeric" placeholder="CVV" autocomplete="cc-csc" maxlength="4" value="<?= e($in['cvv']) ?>">
          <?= $err('cvv') ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <div class="actions">
    <a class="btn btn-outline-secondary" href="book.php">Cancel</a>
    <button class="btn btn-primary" type="submit">Confirm</button>
  </div>
</form>
<?php page_footer();
