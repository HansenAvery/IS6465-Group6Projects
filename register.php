<?php
require __DIR__ . '/includes/functions.php';

// Self-registration is for visitors who are not signed in.
if (is_logged_in()) { redirect('index.php'); }

$errors = [];
$row = ['name' => '', 'username' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $row['name']     = trim((string)($_POST['name'] ?? ''));
    $row['username'] = strtolower(trim((string)($_POST['username'] ?? '')));
    $row['email']    = strtolower(trim((string)($_POST['email'] ?? '')));
    $row['phone']    = trim((string)($_POST['phone'] ?? ''));
    $pw  = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password2'] ?? '');

    // Hidden "honeypot" field: real visitors never see it, simple bots fill it in.
    if (trim((string)($_POST['website'] ?? '')) !== '') { redirect('login.php'); }

    if (mb_strlen($row['name']) < 2 || mb_strlen($row['name']) > 80) { $errors['name'] = 'Enter your name (2–80 characters).'; }

    if (!preg_match('/^[a-z0-9._-]{3,30}$/', $row['username'])) { $errors['username'] = 'Use 3–30 letters, numbers, dots, dashes or underscores.'; }
    else {
        $st = db()->prepare('SELECT 1 FROM users WHERE lower(username) = ?');
        $st->execute([$row['username']]);
        if ($st->fetch()) { $errors['username'] = 'That username is already taken.'; }
    }

    if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL) || strlen($row['email']) > 120) { $errors['email'] = 'Enter a valid email address.'; }
    else {
        $st = db()->prepare('SELECT 1 FROM users WHERE lower(email) = ?');
        $st->execute([$row['email']]);
        if ($st->fetch()) { $errors['email'] = 'An account with that email already exists.'; }
    }

    if ($row['phone'] !== '' && !preg_match('/^[0-9 ()+\-.]{7,20}$/', $row['phone'])) { $errors['phone'] = 'Enter a valid phone number or leave blank.'; }

    if (strlen($pw) < 6) { $errors['password'] = 'Password must be at least 6 characters.'; }
    elseif ($pw !== $pw2) { $errors['password2'] = 'Passwords do not match.'; }

    if (!$errors) {
        // The role is always 'user'. It is never read from the form, so nobody can register as an administrator.
        db()->prepare("INSERT INTO users (name, username, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, 'user')")
            ->execute([$row['name'], $row['username'], $row['email'], $row['phone'], password_hash($pw, PASSWORD_DEFAULT)]);
        $newId = (int)db()->lastInsertId();

        session_regenerate_id(true);                 // prevent session fixation
        $_SESSION['user'] = ['id' => $newId];        // signed in right away
        $_SESSION['flash'] = 'Welcome to SmartPark, ' . $row['name'] . '! Your account has been created.';
        redirect('index.php');
    }
}

$err = fn(string $k) => isset($errors[$k]) ? '<div class="error invalid-feedback d-block" role="alert">' . e($errors[$k]) . '</div>' : '';
$cls = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';
page_header('Register', '', false);
?>
<div class="login-wrap">
  <h1>Create your account</h1>
  <p class="sub">Register to find and reserve parking</p>
  <form method="post" action="register.php" class="card border-0 shadow-sm p-4" novalidate>
    <?= csrf_field() ?>
    <h2 class="card-title text-center mb-3">Register</h2>

    <div class="form-row mb-3">
      <label class="form-label" for="name">Full name</label>
      <input id="name" class="form-control<?= $cls('name') ?>" name="name" type="text" maxlength="80" autocomplete="name" value="<?= e($row['name']) ?>" autofocus>
      <?= $err('name') ?>
    </div>
    <div class="form-row mb-3">
      <label class="form-label" for="username">Username</label>
      <input id="username" class="form-control<?= $cls('username') ?>" name="username" type="text" maxlength="30" autocomplete="username" autocapitalize="none" value="<?= e($row['username']) ?>" aria-describedby="usernameHelp">
      <div id="usernameHelp" class="form-text">3–30 letters, numbers, dots, dashes or underscores. You will use this to log in.</div>
      <?= $err('username') ?>
    </div>
    <div class="form-row mb-3">
      <label class="form-label" for="email">Email</label>
      <input id="email" class="form-control<?= $cls('email') ?>" name="email" type="text" inputmode="email" maxlength="120" autocomplete="email" autocapitalize="none" value="<?= e($row['email']) ?>">
      <?= $err('email') ?>
    </div>
    <div class="form-row mb-3">
      <label class="form-label" for="phone">Phone (optional)</label>
      <input id="phone" class="form-control<?= $cls('phone') ?>" name="phone" type="tel" maxlength="20" autocomplete="tel" value="<?= e($row['phone']) ?>">
      <?= $err('phone') ?>
    </div>
    <div class="form-row mb-3">
      <label class="form-label" for="password">Password</label>
      <input id="password" class="form-control<?= $cls('password') ?>" name="password" type="password" autocomplete="new-password" aria-describedby="passwordHelp">
      <div id="passwordHelp" class="form-text">At least 6 characters.</div>
      <?= $err('password') ?>
    </div>
    <div class="form-row mb-3">
      <label class="form-label" for="password2">Confirm password</label>
      <input id="password2" class="form-control<?= $cls('password2') ?>" name="password2" type="password" autocomplete="new-password">
      <?= $err('password2') ?>
    </div>

    <!-- honeypot: leave empty -->
    <div style="position:absolute;left:-10000px" aria-hidden="true">
      <label for="website">Leave this field empty</label>
      <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
    </div>

    <div class="actions mt-2"><button class="btn btn-primary" type="submit">Create Account</button></div>
  </form>
  <p class="demo-note">Already have an account? <a href="login.php">Log in</a></p>
</div>
<?php page_footer();
