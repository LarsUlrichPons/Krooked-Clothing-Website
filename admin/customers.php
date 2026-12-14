<?php
require __DIR__ . '/_layout.php';
$admin = admin_require();

// ---------- Lock / unlock (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    a_check_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if (!in_array($action, ['lock', 'unlock'], true)) a_back('customers.php');

    // Only customer accounts can be locked, so an admin can never lock themselves (or another admin) out.
    $sql = $action === 'lock'
        ? "UPDATE users SET locked_at = NOW() WHERE id = ? AND role = 'customer'"
        : "UPDATE users SET locked_at = NULL WHERE id = ? AND role = 'customer'";
    $st = $conn->prepare($sql);
    $st->bind_param('i', $id);
    $st->execute();
    $changed = $st->affected_rows > 0;
    $st->close();

    if ($changed) a_flash('ok', $action === 'lock' ? 'Account locked. The customer can no longer sign in.' : 'Account unlocked.');
    else a_flash('error', 'Nothing changed. Only customer accounts can be locked or unlocked.');
    a_back('customers.php' . (!empty($_POST['back']) ? '?' . ltrim((string)$_POST['back'], '?') : ''));
}

// ---------- List ----------
$filter = (string)($_GET['show'] ?? 'all');
if (!in_array($filter, ['all', 'locked', 'admins'], true)) $filter = 'all';
$q    = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));

$where = []; $types = ''; $params = [];
if ($filter === 'locked') $where[] = 'u.locked_at IS NOT NULL';
if ($filter === 'admins') $where[] = "u.role = 'admin'";
if ($q !== '') {
    $where[] = '(u.email LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'sss'; array_push($params, $like, $like, $like);
}
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $conn->prepare("SELECT COUNT(*) FROM users u $w");
if ($params) $st->bind_param($types, ...$params);
$st->execute();
$total = (int)$st->get_result()->fetch_row()[0];
$st->close();

$offset = ($page - 1) * ADMIN_PER_PAGE;
$limit  = ADMIN_PER_PAGE;
$st = $conn->prepare("SELECT u.id, u.email, u.full_name, u.phone, u.role, u.email_verified_at, u.locked_at, u.last_login_at, u.created_at,
        (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id AND o.status <> 'cancelled') AS orders_n,
        (SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE o.user_id = u.id AND o.payment_status = 'paid' AND o.status <> 'cancelled') AS spent
        FROM users u $w ORDER BY u.id DESC LIMIT ? OFFSET ?");
$listParams = array_merge($params, [$limit, $offset]);
$st->bind_param($types . 'ii', ...$listParams);
$st->execute();
$users = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

$tabs = ['all' => 'All', 'locked' => 'Locked', 'admins' => 'Admins'];
$backQuery = http_build_query(array_filter(['show' => $filter === 'all' ? '' : $filter, 'q' => $q, 'page' => $page > 1 ? $page : '']));

admin_start('Customers', 'customers', $admin);
?>
        <div class="a-head">
          <h1 class="a-title">Customers</h1>
          <p class="a-sub">Lock an account to stop someone from signing in or ordering.</p>
        </div>

        <section class="a-card">
          <nav class="a-tabs" aria-label="Filter accounts">
            <?php foreach ($tabs as $key => $label): ?>
              <a href="?show=<?= e($key) ?><?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>"<?= $key === $filter ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
          </nav>

          <form class="a-search" method="get" action="customers.php">
            <input type="hidden" name="show" value="<?= e($filter) ?>">
            <input class="a-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, e-mail or phone" aria-label="Search customers">
            <button class="a-btn a-btn--sm" type="submit">Search</button>
            <?php if ($q !== ''): ?><a class="a-btn a-btn--ghost a-btn--sm" href="?show=<?= e($filter) ?>">Clear</a><?php endif; ?>
          </form>

          <?php if (!$users): ?>
            <p class="a-empty">No accounts found.</p>
          <?php else: ?>
            <div class="a-table-wrap">
              <table class="a-table a-table--rows">
                <thead><tr><th>Account</th><th>Phone</th><th>Orders</th><th>Spent</th><th>Joined</th><th>Status</th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($users as $u):
                    $locked = $u['locked_at'] !== null;
                    $isAdmin = $u['role'] === 'admin';
                  ?>
                    <tr>
                      <td><strong><?= e($u['full_name'] ?: 'No name yet') ?></strong><br><small><?= e($u['email']) ?></small></td>
                      <td><?= e($u['phone'] ?: '—') ?></td>
                      <td><?= (int)$u['orders_n'] ?></td>
                      <td><?= peso($u['spent']) ?></td>
                      <td><?= e(date('M j, Y', strtotime($u['created_at']))) ?><br><small><?= $u['last_login_at'] ? 'Last in ' . e(date('M j', strtotime($u['last_login_at']))) : 'Never signed in' ?></small></td>
                      <td>
                        <?php if ($isAdmin): ?><span class="badge">Admin</span>
                        <?php elseif ($locked): ?><span class="badge badge--bad">Locked</span>
                        <?php elseif ($u['email_verified_at'] === null): ?><span class="badge badge--warn">Unverified</span>
                        <?php else: ?><span class="badge badge--ok">Active</span><?php endif; ?>
                      </td>
                      <td>
                        <?php if (!$isAdmin): ?>
                          <form method="post" action="customers.php"<?= $locked ? '' : ' data-confirm="Lock this account? The customer will not be able to sign in or place orders."' ?>>
                            <?= a_csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <input type="hidden" name="back" value="<?= e($backQuery) ?>">
                            <input type="hidden" name="action" value="<?= $locked ? 'unlock' : 'lock' ?>">
                            <button class="a-btn <?= $locked ? '' : 'a-btn--danger' ?> a-btn--sm" type="submit"><?= $locked ? 'Unlock' : 'Lock' ?></button>
                          </form>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?= a_pager($total, $page, ADMIN_PER_PAGE, ['show' => $filter === 'all' ? '' : $filter, 'q' => $q]) ?>
          <?php endif; ?>
        </section>
<?php admin_end(); ?>