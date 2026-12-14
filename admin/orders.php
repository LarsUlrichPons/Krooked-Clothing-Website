<?php
require __DIR__ . '/_layout.php';
$admin = admin_require();

// ---------- Update an order (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    a_check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $do = (string)($_POST['do'] ?? 'save');

    $st = $conn->prepare('SELECT status, payment_status FROM orders WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) { a_flash('error', 'Order not found.'); a_back('orders.php'); }

    $status = $cur['status'];
    $pay    = $cur['payment_status'];
    $msg    = 'Order updated.';

    switch ($do) {
        case 'approve':  $pay = 'paid'; if ($status === 'pending') $status = 'processing'; $msg = 'Payment approved. The order is being prepared.'; break;
        case 'reject':   $pay = 'rejected'; $msg = 'Payment rejected.'; break;
        case 'prepare':  $status = 'processing'; $msg = 'Order marked as preparing.'; break;
        case 'ship':     $status = 'shipped'; $msg = 'Order marked as delivering.'; break;
        case 'complete': $status = 'completed'; $msg = 'Order marked as completed.'; break;
        case 'cancel':   $status = 'cancelled'; $msg = 'Order cancelled and its stock was put back.'; break;
        default:
            $status = (string)($_POST['status'] ?? $status);
            $pay    = (string)($_POST['payment_status'] ?? $pay);
    }

    $err = admin_update_order($conn, $id, $status, $pay);
    if ($err !== '') a_flash('error', $err); else a_flash('ok', $msg);
    a_back('orders.php?id=' . $id);
}

// ---------- Which view? ----------
$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    // ===== Order detail =====
    $st = $conn->prepare('SELECT o.*, u.email, u.full_name AS account_name FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $o = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$o) { a_flash('error', 'Order not found.'); a_back('orders.php'); }

    $st = $conn->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
    $st->bind_param('i', $id);
    $st->execute();
    $items = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();

    $closed = in_array($o['status'], ['cancelled'], true);

    admin_start('Order ' . $o['order_no'], 'orders', $admin);
?>
        <div class="a-head">
          <a class="a-back" href="orders.php">&larr; All orders</a>
          <h1 class="a-title"><?= e($o['order_no']) ?>
            <span class="badge <?= badge_class_order($o['status']) ?>"><?= e(ORDER_STATUS[$o['status']] ?? $o['status']) ?></span>
            <span class="badge <?= badge_class_payment($o['payment_status']) ?>"><?= e(PAYMENT_STATUS[$o['payment_status']] ?? $o['payment_status']) ?></span>
          </h1>
          <p class="a-sub">Placed <?= e(date('F j, Y g:i A', strtotime($o['created_at']))) ?></p>
        </div>

        <div class="a-grid a-grid--detail">
          <div class="a-stack">
            <section class="a-card">
              <h2 class="a-card__title">Items</h2>
              <div class="a-table-wrap">
                <table class="a-table">
                  <thead><tr><th>Product</th><th>Size / color</th><th>Price</th><th>Qty</th><th>Total</th></tr></thead>
                  <tbody>
                    <?php foreach ($items as $it): ?>
                      <tr>
                        <td>
                          <span class="a-prod">
                            <?php if ($it['image'] !== '' && file_exists(__DIR__ . '/../' . $it['image'])): ?>
                              <img class="a-thumb" src="<?= e(img_url($it['image'])) ?>" alt="">
                            <?php endif; ?>
                            <span><?= e($it['name']) ?></span>
                          </span>
                        </td>
                        <td><?= e($it['size']) ?><?= $it['color'] !== '' ? ' · ' . e($it['color']) : '' ?></td>
                        <td><?= peso($it['price']) ?></td>
                        <td><?= (int)$it['qty'] ?></td>
                        <td><?= peso((float)$it['price'] * (int)$it['qty']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <dl class="a-totals">
                <div><dt>Subtotal</dt><dd><?= peso($o['subtotal']) ?></dd></div>
                <div><dt>Shipping (<?= e($o['shipping_method']) ?>)</dt><dd><?= peso($o['shipping_fee']) ?></dd></div>
                <div class="is-total"><dt>Total</dt><dd><?= peso($o['total']) ?></dd></div>
              </dl>
            </section>

            <section class="a-card">
              <h2 class="a-card__title">Delivery</h2>
              <p class="a-text">
                <strong><?= e($o['ship_name']) ?></strong> &middot; <?= e($o['ship_phone']) ?><br>
                <?= e(implode(', ', array_filter([$o['ship_street'], $o['ship_barangay'], $o['ship_city'], $o['ship_postal']]))) ?><br>
                <span class="a-muted">Courier: <?= e($o['shipping_method']) ?></span>
              </p>
              <p class="a-muted">Account: <?= e($o['email']) ?></p>
            </section>
          </div>

          <div class="a-stack">
            <section class="a-card">
              <h2 class="a-card__title">Payment</h2>
              <p class="a-text"><strong><?= e($o['payment_method']) ?></strong></p>
              <?php if ($o['payment_method'] === 'GCash'): ?>
                <p class="a-muted">Reference name: <?= e($o['gcash_name'] ?? '—') ?><br>Reference no.: <?= e($o['gcash_ref'] ?? '—') ?></p>
                <?php if (!empty($o['receipt_path'])): ?>
                  <img class="a-receipt js-zoom" src="../receipt.php?id=<?= (int)$o['id'] ?>" alt="GCash payment receipt (click to enlarge)" loading="lazy">
                <?php else: ?>
                  <p class="a-muted">No receipt attached.</p>
                <?php endif; ?>
              <?php else: ?>
                <p class="a-muted">Collected when the order is delivered.</p>
              <?php endif; ?>
            </section>

            <section class="a-card">
              <h2 class="a-card__title">Update order</h2>
              <?php if ($closed): ?>
                <p class="a-muted">This order was cancelled, so it can no longer be changed.</p>
              <?php else: ?>
                <div class="a-quick">
                  <?php
                    $quick = [];
                    if ($o['status'] === 'pending') {
                        if ($o['payment_method'] === 'GCash' && $o['payment_status'] !== 'paid') {
                            $quick[] = ['approve', 'Approve payment &amp; start preparing', ''];
                            if ($o['payment_status'] !== 'rejected') $quick[] = ['reject', 'Reject payment', 'a-btn--ghost'];
                        } else {
                            $quick[] = ['prepare', 'Start preparing', ''];
                        }
                    }
                    if ($o['status'] === 'processing') $quick[] = ['ship', 'Mark as delivering', ''];
                    if ($o['status'] === 'shipped')    $quick[] = ['complete', 'Mark as completed', ''];
                    foreach ($quick as [$do, $label, $cls]):
                  ?>
                    <form method="post" action="orders.php">
                      <?= a_csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                      <input type="hidden" name="do" value="<?= e($do) ?>">
                      <button class="a-btn a-btn--block <?= $cls ?>" type="submit"><?= $label ?></button>
                    </form>
                  <?php endforeach; ?>
                </div>

                <form class="a-form a-form--divided" method="post" action="orders.php">
                  <?= a_csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                  <input type="hidden" name="do" value="save">
                  <label class="a-field"><span>Order status</span>
                    <select name="status">
                      <?php foreach (ORDER_STATUS as $k => $label): ?>
                        <option value="<?= e($k) ?>"<?= $k === $o['status'] ? ' selected' : '' ?>><?= e($label) ?></option>
                      <?php endforeach; ?>
                    </select></label>
                  <label class="a-field"><span>Payment status</span>
                    <select name="payment_status">
                      <?php foreach (PAYMENT_STATUS as $k => $label): ?>
                        <option value="<?= e($k) ?>"<?= $k === $o['payment_status'] ? ' selected' : '' ?>><?= e($label) ?></option>
                      <?php endforeach; ?>
                    </select></label>
                  <button class="a-btn a-btn--ghost a-btn--block" type="submit">Save changes</button>
                </form>

                <form class="a-form-single" method="post" action="orders.php" data-confirm="Cancel this order? Its items will be put back into stock.">
                  <?= a_csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                  <input type="hidden" name="do" value="cancel">
                  <button class="a-btn a-btn--danger a-btn--block" type="submit">Cancel order &amp; restock</button>
                </form>
              <?php endif; ?>
            </section>
          </div>
        </div>
<?php
    admin_end();
    exit;
}

// ===== Order list =====
$tabs = ['all' => 'All', 'review' => 'To review', 'pending' => 'Pending', 'processing' => 'Preparing',
         'shipped' => 'Delivering', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
$filter = (string)($_GET['status'] ?? 'all');
if (!isset($tabs[$filter])) $filter = 'all';
$q    = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));

$counts = ['all' => 0, 'review' => 0];
$res = $conn->query('SELECT status, COUNT(*) AS n FROM orders GROUP BY status');
while ($r = $res->fetch_assoc()) { $counts[$r['status']] = (int)$r['n']; $counts['all'] += (int)$r['n']; }
$res->free();
$counts['review'] = (int)$conn->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'pending_review' AND status <> 'cancelled'")->fetch_row()[0];

$where = []; $types = ''; $params = [];
if ($filter === 'review') $where[] = "o.payment_status = 'pending_review' AND o.status <> 'cancelled'";
elseif ($filter !== 'all') { $where[] = 'o.status = ?'; $types .= 's'; $params[] = $filter; }
if ($q !== '') {
    $where[] = '(o.order_no LIKE ? OR o.ship_name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'sss'; array_push($params, $like, $like, $like);
}
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $conn->prepare("SELECT COUNT(*) FROM orders o JOIN users u ON u.id = o.user_id $w");
if ($params) $st->bind_param($types, ...$params);
$st->execute();
$total = (int)$st->get_result()->fetch_row()[0];
$st->close();

$offset = ($page - 1) * ADMIN_PER_PAGE;
$limit  = ADMIN_PER_PAGE;
$st = $conn->prepare("SELECT o.*, u.email, (SELECT COALESCE(SUM(qty), 0) FROM order_items WHERE order_id = o.id) AS item_count
                      FROM orders o JOIN users u ON u.id = o.user_id $w ORDER BY o.id DESC LIMIT ? OFFSET ?");
$listParams = array_merge($params, [$limit, $offset]);
$st->bind_param($types . 'ii', ...$listParams);
$st->execute();
$orders = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

admin_start('Orders', 'orders', $admin);
?>
        <div class="a-head">
          <h1 class="a-title">Orders</h1>
          <p class="a-sub">Review payments and move orders along.</p>
        </div>

        <section class="a-card">
          <nav class="a-tabs" aria-label="Filter orders by status">
            <?php foreach ($tabs as $key => $label): ?>
              <a href="?status=<?= e($key) ?><?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>"<?= $key === $filter ? ' aria-current="page"' : '' ?>>
                <?= e($label) ?><span class="a-tabs__n"><?= (int)($counts[$key] ?? 0) ?></span>
              </a>
            <?php endforeach; ?>
          </nav>

          <form class="a-search" method="get" action="orders.php">
            <input type="hidden" name="status" value="<?= e($filter) ?>">
            <input class="a-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search order no., name or e-mail" aria-label="Search orders">
            <button class="a-btn a-btn--sm" type="submit">Search</button>
            <?php if ($q !== ''): ?><a class="a-btn a-btn--ghost a-btn--sm" href="?status=<?= e($filter) ?>">Clear</a><?php endif; ?>
          </form>

          <?php if (!$orders): ?>
            <p class="a-empty">No orders found.</p>
          <?php else: ?>
            <div class="a-table-wrap">
              <table class="a-table a-table--rows">
                <thead><tr><th>Order</th><th>Customer</th><th>Items</th><th>Total</th><th>Payment</th><th>Status</th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($orders as $o): ?>
                    <tr>
                      <td><a href="?id=<?= (int)$o['id'] ?>"><?= e($o['order_no']) ?></a><br><small><?= e(date('M j, Y g:i A', strtotime($o['created_at']))) ?></small></td>
                      <td><?= e($o['ship_name']) ?><br><small><?= e($o['email']) ?></small></td>
                      <td><?= (int)$o['item_count'] ?></td>
                      <td><?= peso($o['total']) ?></td>
                      <td><?= e($o['payment_method']) ?><br><span class="badge <?= badge_class_payment($o['payment_status']) ?>"><?= e(PAYMENT_STATUS[$o['payment_status']] ?? $o['payment_status']) ?></span></td>
                      <td><span class="badge <?= badge_class_order($o['status']) ?>"><?= e(ORDER_STATUS[$o['status']] ?? $o['status']) ?></span></td>
                      <td><a class="a-btn a-btn--ghost a-btn--sm" href="?id=<?= (int)$o['id'] ?>">Open</a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?= a_pager($total, $page, ADMIN_PER_PAGE, ['status' => $filter, 'q' => $q]) ?>
          <?php endif; ?>
        </section>
<?php admin_end(); ?>