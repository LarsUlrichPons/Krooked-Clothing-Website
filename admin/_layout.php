<?php
// Admin page frame. Every admin page starts with:
//   require __DIR__ . '/_layout.php';
//   $admin = admin_require();
// and later calls admin_start(...) / admin_end().

require __DIR__ . '/../shared.php';            // database, session, current_user(), e(), product helpers
require_once __DIR__ . '/../account_lib.php';  // ORDER_STATUS, PAYMENT_STATUS
require_once __DIR__ . '/_lib.php';

function admin_logo(): string {
    if (file_exists(__DIR__ . '/../images/logo.png')) return '<img class="a-logo" src="../images/logo.png" alt="Krooked logo">';
    return '<svg class="a-logo" viewBox="0 0 48 48" role="img" aria-label="Krooked logo">
      <circle cx="24" cy="24" r="22" fill="none" stroke="currentColor" stroke-width="2"/>
      <path d="M16 13v22M16 25l10-12M18 24l11 11M33 13v22" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square"/>
    </svg>';
}

function admin_start(string $title, string $active, array $admin): void {
    global $conn, $products, $brand;

    $review = (int)$conn->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'pending_review' AND status <> 'cancelled'")->fetch_row()[0];
    $low    = count(low_stock_rows($products));
    $nav = [
        'dashboard' => ['index.php',     'Dashboard', 0],
        'orders'    => ['orders.php',    'Orders',    $review],
        'products'  => ['products.php',  'Products',  $low],
        'customers' => ['customers.php', 'Customers', 0],
    ];

    $flash = $_SESSION['a_flash'] ?? null;
    unset($_SESSION['a_flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> — <?= e($brand) ?> Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;600;800&family=DM+Sans:wght@300;400;500;700&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/admin.css">
</head>
<body class="a-body">

  <header class="a-header">
    <button class="a-menu" type="button" id="aMenuBtn" aria-label="Open menu" aria-expanded="false" aria-controls="aSide">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18" stroke="currentColor" stroke-width="1.8" fill="none"/></svg>
    </button>
    <a class="a-brand" href="index.php" aria-label="Admin dashboard"><?= admin_logo() ?><span class="a-tag">Admin</span></a>
  </header>

  <div class="a-scrim" id="aScrim"></div>

  <div class="a-shell">
    <div class="a-layout">

      <!-- Side panel: profile, menu, store link and log out -->
      <aside class="a-side" id="aSide" aria-label="Admin menu">
        <div class="a-profile">
          <?php
            $av = (string)($admin['avatar'] ?? '');
            $hasAv = $av !== '' && preg_match('#^uploads/avatars/[A-Za-z0-9._-]+$#', $av) && file_exists(__DIR__ . '/../' . $av);
          ?>
          <span class="a-avatar"<?= $hasAv ? ' style="background-image:url(\'' . e('../' . $av) . '\')"' : '' ?> role="img" aria-label="Profile photo">
            <?php if (!$hasAv): ?>
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4.5" stroke="currentColor" stroke-width="1.8" fill="none"/><path d="M3.5 21.5c.8-5 4-7 8.5-7s7.7 2 8.5 7" stroke="currentColor" stroke-width="1.8" fill="none"/></svg>
            <?php endif; ?>
          </span>
          <strong class="a-profile__name"><?= e($admin['full_name'] ?: 'Administrator') ?></strong>
          <span class="a-profile__mail"><?= e($admin['email']) ?></span>
          <span class="a-profile__role">Admin</span>
        </div>

        <nav class="a-nav">
          <?php foreach ($nav as $key => [$href, $label, $count]): ?>
            <a href="<?= e($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>>
              <span><?= e($label) ?></span>
              <?php if ($count > 0): ?><span class="a-nav__n" title="Needs attention"><?= (int)$count ?></span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </nav>

        <a class="a-side__store" href="../index.php" target="_blank" rel="noopener">View store &nearr;</a>

        <form class="a-logout" method="post" action="login.php">
          <?= a_csrf_field() ?>
          <input type="hidden" name="action" value="logout">
          <button type="submit">Log out</button>
        </form>
      </aside>

      <main class="a-main">
        <?php if ($flash): ?>
          <div class="a-flash is-<?= e($flash[0]) ?>" role="status">
            <span><?= e($flash[1]) ?></span>
            <button type="button" class="a-flash__x" data-flash-close aria-label="Dismiss">&times;</button>
          </div>
        <?php endif; ?>
<?php
}

function admin_end(): void {
?>
      </main>
    </div>
  </div>

  <script src="js/admin.js"></script>
</body>
</html>
<?php
}