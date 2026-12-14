<?php
// Admin sign-in. Uses the same accounts as the store, but only users with role = 'admin' get in.
require __DIR__ . '/../shared.php';
require_once __DIR__ . '/../account_lib.php';
require_once __DIR__ . '/_lib.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    a_check_csrf();
    $action = (string)($_POST['action'] ?? 'login');

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php');
        exit;
    }

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pw    = (string)($_POST['password'] ?? '');

    // Basic brute-force throttle (per browser session)
    $f = $_SESSION['a_fails'] ?? ['n' => 0, 't' => time()];
    if (time() - $f['t'] > 900) $f = ['n' => 0, 't' => time()];

    if ($f['n'] >= 8) {
        $error = 'Too many attempts. Please wait a few minutes.';
    } else {
        $st = $conn->prepare('SELECT id, password_hash, role, locked_at FROM users WHERE email = ? LIMIT 1');
        $st->bind_param('s', $email);
        $st->execute();
        $u = $st->get_result()->fetch_assoc();
        $st->close();

        $dummy = $u ? '' : password_hash('not-a-real-password', PASSWORD_DEFAULT);   // keeps timing similar when the e-mail is unknown
        $ok = $u !== null && password_verify($pw, $u['password_hash']);
        if (!$u) password_verify($pw, $dummy);

        if (!$ok || $u['role'] !== 'admin' || $u['locked_at'] !== null) {
            $f['n']++;
            $_SESSION['a_fails'] = $f;
            $error = 'Incorrect e-mail or password, or this account has no admin access.';
        } else {
            session_regenerate_id(true);
            unset($_SESSION['a_fails']);
            $_SESSION['uid'] = (int)$u['id'];
            $st = $conn->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
            $st->bind_param('i', $_SESSION['uid']);
            $st->execute();
            $st->close();
            header('Location: index.php');
            exit;
        }
    }
} else {
    $me = current_user();
    if ($me && ($me['role'] ?? '') === 'admin') { header('Location: index.php'); exit; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Admin sign in — <?= e($brand) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;600;800&family=DM+Sans:wght@300;400;500;700&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css">
</head>
<body class="a-body a-body--login">
  <main class="a-login">
    <div class="a-login__card">
      <?php if (file_exists(__DIR__ . '/../images/logo.png')): ?>
        <img class="a-login__logo" src="../images/logo.png" alt="Krooked logo">
      <?php endif; ?>
      <h1>Admin sign in</h1>
      <p class="a-login__sub"><?= e($brand) ?> store management</p>

      <?php if ($error): ?><p class="a-login__error" role="alert"><?= e($error) ?></p><?php endif; ?>

      <form method="post" action="login.php" class="a-form">
        <?= a_csrf_field() ?>
        <input type="hidden" name="action" value="login">
        <label class="a-field"><span>E-mail address</span>
          <input type="email" name="email" autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>" required autofocus></label>
        <label class="a-field"><span>Password</span>
          <input type="password" name="password" autocomplete="current-password" required></label>
        <button class="a-btn a-btn--block" type="submit">Sign in</button>
      </form>
      <a class="a-login__back" href="../index.php">&larr; Back to the store</a>
    </div>
  </main>
  <script src="js/admin.js"></script>
</body>
</html>