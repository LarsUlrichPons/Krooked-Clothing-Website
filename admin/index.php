<?php
require __DIR__ . '/_layout.php';
$admin = admin_require();

$s   = admin_stats($conn);
$low = low_stock_rows($products);

$maxDay = 0.0;
foreach ($s['days'] as $d) $maxDay = max($maxDay, $d['total']);
$weekTotal = array_sum(array_column($s['days'], 'total'));

admin_start('Dashboard', 'dashboard', $admin);
?>
        <div class="a-head">
          <h1 class="a-title">Dashboard</h1>
          <p class="a-sub">Today is <?= e(date('l, F j, Y', strtotime($s['today_str']))) ?></p>
        </div>

        <!-- Key numbers -->
        <section class="a-stats" aria-label="Key numbers">
          <div class="a-stat">
            <span class="a-stat__label">Revenue (paid)</span>
            <strong class="a-stat__value"><?= peso($s['revenue']) ?></strong>
            <span class="a-stat__sub">Cancelled orders excluded</span>
          </div>
          <div class="a-stat">
            <span class="a-stat__label">Orders</span>
            <strong class="a-stat__value"><?= (int)$s['orders'] ?></strong>
            <span class="a-stat__sub"><?= (int)$s['today'] ?> today</span>
          </div>
          <a class="a-stat a-stat--link<?= $s['review'] > 0 ? ' is-alert' : '' ?>" href="orders.php?status=review">
            <span class="a-stat__label">Payments to review</span>
            <strong class="a-stat__value"><?= (int)$s['review'] ?></strong>
            <span class="a-stat__sub">GCash receipts waiting</span>
          </a>
          <a class="a-stat a-stat--link" href="orders.php?status=pending">
            <span class="a-stat__label">Pending orders</span>
            <strong class="a-stat__value"><?= (int)($s['by_status']['pending'] ?? 0) ?></strong>
            <span class="a-stat__sub">Not yet prepared</span>
          </a>
          <a class="a-stat a-stat--link" href="customers.php">
            <span class="a-stat__label">Customers</span>
            <strong class="a-stat__value"><?= (int)$s['customers'] ?></strong>
            <span class="a-stat__sub"><?= (int)$s['locked'] ?> locked</span>
          </a>
          <a class="a-stat a-stat--link<?= $low ? ' is-alert' : '' ?>" href="products.php?low=1">
            <span class="a-stat__label">Low stock</span>
            <strong class="a-stat__value"><?= count($low) ?></strong>
            <span class="a-stat__sub">Sizes at <?= LOW_STOCK_AT ?> or fewer</span>
          </a>
        </section>

        <div class="a-grid">
          <!-- Sales chart -->
          <section class="a-card">
            <h2 class="a-card__title">Sales, last 7 days <span class="a-card__aside"><?= peso($weekTotal) ?></span></h2>
            <div class="a-chart" role="img" aria-label="Bar chart of sales for the last 7 days">
              <?php foreach ($s['days'] as $d): $pct = $maxDay > 0 ? max(2, round($d['total'] / $maxDay * 100)) : 2; ?>
                <div class="a-bar" title="<?= e($d['date']) ?>: <?= (int)$d['count'] ?> order(s)">
                  <b><?= $d['total'] > 0 ? '&#8369;' . number_format($d['total']) : '' ?></b>
                  <span style="--h:<?= number_format($pct / 100, 2, '.', '') ?>"></span>
                  <small><?= e($d['label']) ?></small>
                </div>
              <?php endforeach; ?>
            </div>
          </section>

          <!-- Orders by status -->
          <section class="a-card">
            <h2 class="a-card__title">Orders by status</h2>
            <ul class="a-list">
              <?php foreach (ORDER_STATUS as $key => $label): ?>
                <li>
                  <a href="orders.php?status=<?= e($key) ?>"><span class="badge <?= badge_class_order($key) ?>"><?= e($label) ?></span></a>
                  <strong><?= (int)($s['by_status'][$key] ?? 0) ?></strong>
                </li>
              <?php endforeach; ?>
            </ul>
          </section>
        </div>

        <!-- Low stock alert -->
        <section class="a-card<?= $low ? ' a-card--alert' : '' ?>">
          <h2 class="a-card__title">Low stock alert <span class="a-card__aside"><?= $low ? count($low) . ' to restock' : 'All good' ?></span></h2>
          <?php if (!$low): ?>
            <p class="a-empty">Every size has more than <?= LOW_STOCK_AT ?> in stock.</p>
          <?php else: ?>
            <div class="a-table-wrap">
              <table class="a-table">
                <thead><tr><th>Product</th><th>Size</th><th>In stock</th><th>Add stock</th></tr></thead>
                <tbody>
                  <?php foreach (array_slice($low, 0, 10) as $r): ?>
                    <tr>
                      <td><a href="products.php?edit=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a><br><small><?= e($r['desc']) ?></small></td>
                      <td><?= e($r['size']) ?></td>
                      <td><span class="stock-chip <?= $r['qty'] <= 0 ? 'is-out' : 'is-low' ?>"><?= $r['qty'] <= 0 ? 'Out of stock' : (int)$r['qty'] . ' left' ?></span></td>
                      <td>
                        <form class="a-inline" method="post" action="products.php">
                          <?= a_csrf_field() ?>
                          <input type="hidden" name="action" value="add_stock">
                          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                          <input type="hidden" name="size" value="<?= e($r['size']) ?>">
                          <input type="hidden" name="back" value="index.php">
                          <input class="a-input a-input--xs" type="number" name="amount" min="1" max="9999" value="10" aria-label="Units to add">
                          <button class="a-btn a-btn--sm" type="submit">Add</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php if (count($low) > 10): ?><p class="a-note"><a href="products.php?low=1">See all <?= count($low) ?> low-stock sizes</a></p><?php endif; ?>
          <?php endif; ?>
        </section>

        <div class="a-grid">
          <!-- Recent orders -->
          <section class="a-card">
            <h2 class="a-card__title">Recent orders <a class="a-card__aside" href="orders.php">View all</a></h2>
            <?php if (!$s['recent']): ?>
              <p class="a-empty">No orders yet.</p>
            <?php else: ?>
              <div class="a-table-wrap">
                <table class="a-table">
                  <thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Payment</th><th>Status</th></tr></thead>
                  <tbody>
                    <?php foreach ($s['recent'] as $o): ?>
                      <tr>
                        <td><a href="orders.php?id=<?= (int)$o['id'] ?>"><?= e($o['order_no']) ?></a><br><small><?= e(date('M j, g:i A', strtotime($o['created_at']))) ?></small></td>
                        <td><?= e($o['ship_name']) ?><br><small><?= e($o['email']) ?></small></td>
                        <td><?= peso($o['total']) ?></td>
                        <td><span class="badge <?= badge_class_payment($o['payment_status']) ?>"><?= e(PAYMENT_STATUS[$o['payment_status']] ?? $o['payment_status']) ?></span></td>
                        <td><span class="badge <?= badge_class_order($o['status']) ?>"><?= e(ORDER_STATUS[$o['status']] ?? $o['status']) ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </section>

          <!-- Best sellers -->
          <section class="a-card">
            <h2 class="a-card__title">Best sellers</h2>
            <?php if (!$s['top']): ?>
              <p class="a-empty">Nothing sold yet.</p>
            <?php else: ?>
              <ol class="a-list a-list--ranked">
                <?php foreach ($s['top'] as $t): ?>
                  <li><span><?= e($t['name']) ?></span><strong><?= (int)$t['q'] ?> sold</strong></li>
                <?php endforeach; ?>
              </ol>
            <?php endif; ?>
          </section>
        </div>
<?php admin_end(); ?>