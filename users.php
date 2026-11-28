<?php
require __DIR__ . '/includes/functions.php';
require_login();

$admin = is_admin();
$me = current_user();

// DELETE (button on this view page) - administrators only
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    csrf_check();
    $id = (int)($_POST['delete'] ?? 0);
    if ($id === (int)$me['id']) {
        $_SESSION['flash'] = 'You cannot delete the account you are signed in with.';
    } else {
        $st = db()->prepare('DELETE FROM users WHERE id = ?');
        $st->execute([$id]);
        $_SESSION['flash'] = $st->rowCount() ? 'User deleted' : 'User not found';
    }
    redirect('users.php');
}

// READ: administrators see everyone; regular users see only their own account (read-only)
if ($admin) {
    $users = db()->query('SELECT id, name, username, email, phone, role, created_at FROM users ORDER BY name COLLATE NOCASE')->fetchAll();
} else {
    $st = db()->prepare('SELECT id, name, username, email, phone, role, created_at FROM users WHERE id = ?');
    $st->execute([(int)$me['id']]);
    $users = $st->fetchAll();
}
page_header($admin ? 'Users' : 'My Account', 'users');
?>
<div class="page-top"><div>
  <h1><?= $admin ? 'Users' : 'My Account' ?></h1>
  <p class="sub"><?= $admin ? 'View, add, update and delete user accounts' : 'Your account details. Only an administrator can change user accounts. <a href="vehicles.php">My vehicles</a>' ?></p></div>
  <?php if ($admin): ?><a class="btn btn-primary" href="user_form.php">Add User</a><?php endif; ?></div>
<div class="table-responsive bg-white rounded shadow-sm">
<table class="table table-striped table-hover align-middle data-table mb-0">
  <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Phone</th><th>Role</th><th>Created</th><?php if ($admin): ?><th><span class="sr-only">Actions</span></th><?php endif; ?></tr></thead>
  <tbody>
  <?php if (!$users): ?><tr><td colspan="<?= $admin ? 7 : 6 ?>" class="empty">No users yet.</td></tr><?php endif; ?>
  <?php foreach ($users as $u): $self = (int)$u['id'] === (int)$me['id']; ?>
    <tr>
      <td><?= e($u['name']) ?><?= $self ? ' <span class="badge text-bg-light border">You</span>' : '' ?></td>
      <td><code><?= e($u['username']) ?></code></td>
      <td><?= e($u['email']) ?></td>
      <td><?= e($u['phone'] ?: '—') ?></td>
      <td><span class="badge <?= $u['role'] === 'admin' ? 'text-bg-dark' : 'text-bg-secondary' ?>"><?= e(role_label($u['role'])) ?></span></td>
      <td><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
      <?php if ($admin): ?>
      <td class="row-actions">
        <a class="btn btn-outline-secondary btn-sm" href="vehicles.php?user=<?= (int)$u['id'] ?>" aria-label="Vehicles for <?= e($u['name']) ?>">Vehicles</a>
        <a class="btn btn-outline-primary btn-sm" href="user_form.php?id=<?= (int)$u['id'] ?>" aria-label="Edit <?= e($u['name']) ?>">Edit</a>
        <?php if (!$self): ?>
        <form method="post" action="users.php" onsubmit="return confirm('Delete <?= e(addslashes($u['name'])) ?>? This cannot be undone.');">
          <?= csrf_field() ?><input type="hidden" name="delete" value="<?= (int)$u['id'] ?>">
          <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Delete <?= e($u['name']) ?>">Delete</button>
        </form>
        <?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php page_footer();
