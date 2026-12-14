<?php
declare(strict_types=1);
// Helpers shared by every admin page. Loaded through _layout.php.

const LOW_STOCK_AT = 5;      // a size counts as "low" at this many or fewer
const ADMIN_PER_PAGE = 15;   // rows per page in the order and customer lists

// ---------- Access + safety ----------
function admin_require(): array {
    $u = current_user();
    if (!$u || ($u['role'] ?? '') !== 'admin') { header('Location: login.php'); exit; }
    return $u;
}
function a_csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function a_csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(a_csrf()) . '">'; }
function a_check_csrf(): void {
    if (!hash_equals(a_csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Bad request.'); }
}
function a_flash(string $type, string $msg): void { $_SESSION['a_flash'] = [$type, $msg]; }
function a_back(string $url): never { header('Location: ' . $url); exit; }

// ---------- Display ----------
function peso($n): string { return '&#8369;' . number_format((float)$n, 2); }
function img_url(string $path): string { return '../' . $path; }   // product photo paths are stored relative to the site root

function a_pager(int $total, int $page, int $per, array $query): string {
    $pages = max(1, (int)ceil($total / $per));
    if ($pages <= 1) return '';
    $h = '<nav class="a-pager" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) {
        $q = http_build_query(array_filter($query + ['page' => $i], fn($v) => $v !== '' && $v !== null));
        $h .= '<a href="?' . e($q) . '"' . ($i === $page ? ' aria-current="page"' : '') . '>' . $i . '</a>';
    }
    return $h . '</nav>';
}

function badge_class_order(string $status): string {
    return ['completed' => 'badge--ok', 'cancelled' => 'badge--bad', 'pending' => 'badge--warn'][$status] ?? '';
}
function badge_class_payment(string $status): string {
    return ['paid' => 'badge--ok', 'rejected' => 'badge--bad', 'pending_review' => 'badge--warn'][$status] ?? '';
}

// ---------- Dashboard numbers ----------
function admin_stats(mysqli $conn): array {
    $one = fn(string $sql) => $conn->query($sql)->fetch_row()[0] ?? 0;

    $s = [
        'revenue'   => (float)$one("SELECT COALESCE(SUM(total), 0) FROM orders WHERE payment_status = 'paid' AND status <> 'cancelled'"),
        'orders'    => (int)$one('SELECT COUNT(*) FROM orders'),
        'today'     => (int)$one('SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()'),
        'review'    => (int)$one("SELECT COUNT(*) FROM orders WHERE payment_status = 'pending_review' AND status <> 'cancelled'"),
        'customers' => (int)$one("SELECT COUNT(*) FROM users WHERE role = 'customer'"),
        'locked'    => (int)$one("SELECT COUNT(*) FROM users WHERE locked_at IS NOT NULL"),
        'today_str' => (string)$one('SELECT CURDATE()'),
    ];

    $s['by_status'] = [];
    $res = $conn->query('SELECT status, COUNT(*) AS n FROM orders GROUP BY status');
    while ($r = $res->fetch_assoc()) $s['by_status'][$r['status']] = (int)$r['n'];
    $res->free();

    // Sales for the last 7 days (cancelled orders are not counted)
    $byDay = [];
    $res = $conn->query("SELECT DATE(created_at) AS d, COALESCE(SUM(total), 0) AS t, COUNT(*) AS c
                         FROM orders WHERE status <> 'cancelled' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                         GROUP BY DATE(created_at)");
    while ($r = $res->fetch_assoc()) $byDay[$r['d']] = ['total' => (float)$r['t'], 'count' => (int)$r['c']];
    $res->free();
    $s['days'] = [];
    $base = new DateTime($s['today_str']);
    for ($i = 6; $i >= 0; $i--) {
        $d = (clone $base)->modify("-$i day");
        $key = $d->format('Y-m-d');
        $s['days'][] = ['label' => $d->format('D'), 'date' => $d->format('M j'),
                        'total' => $byDay[$key]['total'] ?? 0.0, 'count' => $byDay[$key]['count'] ?? 0];
    }

    $s['top'] = [];
    $res = $conn->query("SELECT oi.name, SUM(oi.qty) AS q FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE o.status <> 'cancelled' GROUP BY oi.product_id, oi.name ORDER BY q DESC LIMIT 5");
    while ($r = $res->fetch_assoc()) $s['top'][] = $r;
    $res->free();

    $s['recent'] = [];
    $res = $conn->query('SELECT o.*, u.email FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 6');
    while ($r = $res->fetch_assoc()) $s['recent'][] = $r;
    $res->free();

    return $s;
}

/** Every size that is at or below the low-stock level, lowest first. */
function low_stock_rows(array $products): array {
    $rows = [];
    foreach ($products as $p) {
        foreach ($p['sizes'] as $size) {
            $qty = (int)($p['stock'][$size] ?? 0);
            if ($qty <= LOW_STOCK_AT) {
                $rows[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'desc' => $p['desc'], 'size' => (string)$size, 'qty' => $qty];
            }
        }
    }
    usort($rows, fn($a, $b) => $a['qty'] <=> $b['qty']);
    return $rows;
}

// ---------- Stock ----------
/** Put an order's items back into stock. Call inside a transaction. */
function restore_order_stock(mysqli $conn, int $orderId): void {
    $st = $conn->prepare('SELECT product_id, size, qty FROM order_items WHERE order_id = ?');
    $st->bind_param('i', $orderId);
    $st->execute();
    $items = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();

    $stocks = [];
    foreach ($items as $it) {
        $pid = (int)$it['product_id'];
        if (!array_key_exists($pid, $stocks)) {
            $st = $conn->prepare('SELECT stock FROM products WHERE id = ? FOR UPDATE');
            $st->bind_param('i', $pid);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            $stocks[$pid] = $row ? (json_decode((string)$row['stock'], true) ?: []) : null;   // null = product was deleted
        }
        if ($stocks[$pid] !== null && array_key_exists($it['size'], $stocks[$pid])) {
            $stocks[$pid][$it['size']] = (int)$stocks[$pid][$it['size']] + (int)$it['qty'];
        }
    }
    foreach ($stocks as $pid => $stock) {
        if ($stock === null) continue;
        $json = json_encode($stock, JSON_FORCE_OBJECT);
        $st = $conn->prepare('UPDATE products SET stock = ? WHERE id = ?');
        $st->bind_param('si', $json, $pid);
        $st->execute();
        $st->close();
    }
}

/** Add units to one size of a product. Returns an error message, or '' when it worked. */
function add_stock(mysqli $conn, int $productId, string $size, int $amount): string {
    if ($amount < 1 || $amount > 9999) return 'Enter a quantity between 1 and 9999.';
    try {
        $conn->begin_transaction();
        $st = $conn->prepare('SELECT sizes, stock FROM products WHERE id = ? FOR UPDATE');
        $st->bind_param('i', $productId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $sizes = $row ? (json_decode((string)$row['sizes'], true) ?: []) : [];
        if (!$row || !in_array($size, array_map('strval', $sizes), true)) { $conn->rollback(); return 'Product or size not found.'; }

        $stock = json_decode((string)$row['stock'], true) ?: [];
        $stock[$size] = (int)($stock[$size] ?? 0) + $amount;
        $json = json_encode($stock, JSON_FORCE_OBJECT);
        $st = $conn->prepare('UPDATE products SET stock = ? WHERE id = ?');
        $st->bind_param('si', $json, $productId);
        $st->execute();
        $st->close();
        $conn->commit();
        return '';
    } catch (Throwable $ex) {
        $conn->rollback();
        error_log('Krooked add_stock failed: ' . $ex->getMessage());
        return 'Could not update the stock.';
    }
}

// ---------- Orders ----------
/** Change an order's status and payment status. Returns an error message, or '' when it worked. */
function admin_update_order(mysqli $conn, int $id, string $status, string $payStatus): string {
    if (!isset(ORDER_STATUS[$status]) || !isset(PAYMENT_STATUS[$payStatus])) return 'Invalid status.';
    try {
        $conn->begin_transaction();
        $st = $conn->prepare('SELECT status, payment_method FROM orders WHERE id = ? FOR UPDATE');
        $st->bind_param('i', $id);
        $st->execute();
        $o = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$o) { $conn->rollback(); return 'Order not found.'; }
        if ($o['status'] === 'cancelled') { $conn->rollback(); return 'A cancelled order can no longer be changed.'; }

        // GCash orders must be marked paid before they are prepared or sent out.
        if ($o['payment_method'] === 'GCash' && in_array($status, ['processing', 'shipped', 'completed'], true) && $payStatus !== 'paid') {
            $conn->rollback();
            return 'Mark the GCash payment as paid first.';
        }
        // Cash on Delivery is collected when the order is delivered.
        if ($status === 'completed' && $o['payment_method'] === 'Cash on Delivery' && $payStatus === 'unpaid') $payStatus = 'paid';

        if ($status === 'cancelled') restore_order_stock($conn, $id);

        $st = $conn->prepare('UPDATE orders SET status = ?, payment_status = ? WHERE id = ?');
        $st->bind_param('ssi', $status, $payStatus, $id);
        $st->execute();
        $st->close();
        $conn->commit();
        return '';
    } catch (Throwable $ex) {
        $conn->rollback();
        error_log('Krooked admin_update_order failed: ' . $ex->getMessage());
        return 'Could not update the order.';
    }
}