<?php
// Helpers for the customer profile and saved addresses.
// Included by account.php and checkout.php (after shared.php, which provides $conn).

const MAX_ADDRESSES = 5;

function digits_only(string $s, int $max): string {
    return substr(preg_replace('/\D+/', '', $s), 0, $max);
}
function clean_text($v, int $max): string {
    $v = trim(preg_replace('/\s+/', ' ', (string)$v));
    return mb_substr($v, 0, $max);
}

/** All of a customer's addresses, default first. */
function get_addresses(mysqli $conn, int $uid): array {
    $st = $conn->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC');
    $st->bind_param('i', $uid);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function default_address(array $addresses): ?array {
    foreach ($addresses as $a) if ((int)$a['is_default'] === 1) return $a;
    return $addresses[0] ?? null;
}

function address_line(array $a): string {
    return implode(', ', array_filter([$a['street'] ?? '', $a['barangay'] ?? '', $a['city'] ?? '', $a['postal'] ?? ''], 'strlen'));
}

/** Returns [cleanValues, errors]. Same rules as the checkout form. */
function validate_address(array $in): array {
    $c = [
        'label'     => clean_text($in['label'] ?? '', 40),
        'full_name' => clean_text($in['full_name'] ?? '', 120),
        'phone'     => digits_only((string)($in['phone'] ?? ''), 11),
        'street'    => clean_text($in['street'] ?? '', 200),
        'barangay'  => clean_text($in['barangay'] ?? '', 120),
        'city'      => clean_text($in['city'] ?? '', 120),
        'postal'    => digits_only((string)($in['postal'] ?? ''), 4),
    ];
    $e = [];
    if ($c['full_name'] === '') $e[] = 'Enter the recipient\'s full name.';
    if (!preg_match('/^09\d{9}$/', $c['phone'])) $e[] = 'Enter an 11-digit mobile number starting with 09.';
    if ($c['street'] === '')   $e[] = 'Enter the street address.';
    if ($c['barangay'] === '') $e[] = 'Enter the barangay.';
    if ($c['city'] === '')     $e[] = 'Enter the city.';
    if (!preg_match('/^\d{4}$/', $c['postal'])) $e[] = 'Enter a 4-digit zip code.';
    return [$c, $e];
}

/** Name + mobile number for the profile. Returns [cleanValues, errors]. */
function validate_profile(array $in): array {
    $c = [
        'full_name' => clean_text($in['full_name'] ?? '', 120),
        'phone'     => digits_only((string)($in['phone'] ?? ''), 11),
    ];
    $e = [];
    if ($c['full_name'] === '') $e[] = 'Enter your full name.';
    if (!preg_match('/^09\d{9}$/', $c['phone'])) $e[] = 'Enter an 11-digit mobile number starting with 09.';
    return [$c, $e];
}

function set_default_address(mysqli $conn, int $uid, int $id): void {
    $st = $conn->prepare('UPDATE addresses SET is_default = (id = ?) WHERE user_id = ?');
    $st->bind_param('ii', $id, $uid);
    $st->execute();
    $st->close();
}

/** Insert (id = 0) or update an address that belongs to $uid. Returns false if it couldn't be saved. */
function save_address(mysqli $conn, int $uid, int $id, array $c, bool $makeDefault): bool {
    try {
        $conn->begin_transaction();
        $existing = get_addresses($conn, $uid);

        if ($id === 0) {
            if (count($existing) >= MAX_ADDRESSES) { $conn->rollback(); return false; }
            if (!$existing) $makeDefault = true;            // the first address is always the default
            $st = $conn->prepare('INSERT INTO addresses (user_id, label, full_name, phone, street, barangay, city, postal) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $st->bind_param('isssssss', $uid, $c['label'], $c['full_name'], $c['phone'], $c['street'], $c['barangay'], $c['city'], $c['postal']);
            $st->execute();
            $id = (int)$conn->insert_id;
            $st->close();
        } else {
            $owned = false;
            foreach ($existing as $a) if ((int)$a['id'] === $id) $owned = true;
            if (!$owned) { $conn->rollback(); return false; }
            $st = $conn->prepare('UPDATE addresses SET label = ?, full_name = ?, phone = ?, street = ?, barangay = ?, city = ?, postal = ? WHERE id = ? AND user_id = ?');
            $st->bind_param('sssssssii', $c['label'], $c['full_name'], $c['phone'], $c['street'], $c['barangay'], $c['city'], $c['postal'], $id, $uid);
            $st->execute();
            $st->close();
        }

        if ($makeDefault) set_default_address($conn, $uid, $id);
        $conn->commit();
        return true;
    } catch (Throwable $ex) {
        $conn->rollback();
        error_log('Krooked save_address failed: ' . $ex->getMessage());
        return false;
    }
}

function delete_address(mysqli $conn, int $uid, int $id): void {
    $st = $conn->prepare('DELETE FROM addresses WHERE id = ? AND user_id = ?');
    $st->bind_param('ii', $id, $uid);
    $st->execute();
    $st->close();
    // If the default was deleted, the newest remaining address becomes the default.
    $left = get_addresses($conn, $uid);
    if ($left && (int)$left[0]['is_default'] !== 1) set_default_address($conn, $uid, (int)$left[0]['id']);
}

// ---------- Orders ----------
const ORDER_STATUS = [
    'pending' => 'Pending', 'processing' => 'Preparing', 'shipped' => 'Delivering',
    'completed' => 'Completed', 'cancelled' => 'Cancelled',
];
const PAYMENT_STATUS = [
    'unpaid' => 'Pay on delivery', 'pending_review' => 'Payment under review',
    'paid' => 'Paid', 'rejected' => 'Payment rejected',
];

/** A customer's orders (newest first), each with an 'items' list. */
function get_orders(mysqli $conn, int $uid, int $limit = 50): array {
    $st = $conn->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT ?');
    $st->bind_param('ii', $uid, $limit);
    $st->execute();
    $orders = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    if (!$orders) return [];

    $byId = [];
    foreach ($orders as $i => $o) { $orders[$i]['items'] = []; $byId[(int)$o['id']] = $i; }
    $ids = implode(',', array_map('intval', array_keys($byId)));   // integers only
    $res = $conn->query("SELECT * FROM order_items WHERE order_id IN ($ids) ORDER BY id");
    while ($it = $res->fetch_assoc()) $orders[$byId[(int)$it['order_id']]]['items'][] = $it;
    $res->free();
    return $orders;
}

/**
 * Cancel an unpaid (Cash on Delivery) order that hasn't shipped, and put its stock back.
 * Returns false when the order can't be cancelled.
 */
function cancel_order(mysqli $conn, int $uid, int $orderId): bool {
    try {
        $conn->begin_transaction();
        $st = $conn->prepare('SELECT status, payment_status FROM orders WHERE id = ? AND user_id = ? FOR UPDATE');
        $st->bind_param('ii', $orderId, $uid);
        $st->execute();
        $o = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$o || $o['status'] !== 'pending' || $o['payment_status'] !== 'unpaid') { $conn->rollback(); return false; }

        $st = $conn->prepare('SELECT product_id, size, qty FROM order_items WHERE order_id = ?');
        $st->bind_param('i', $orderId);
        $st->execute();
        $items = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();

        $stocks = [];
        foreach ($items as $it) {
            $pid = (int)$it['product_id'];
            if (!isset($stocks[$pid])) {
                $st = $conn->prepare('SELECT stock FROM products WHERE id = ? FOR UPDATE');
                $st->bind_param('i', $pid);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                $stocks[$pid] = $row ? (json_decode((string)$row['stock'], true) ?: []) : null;
            }
            if ($stocks[$pid] !== null && array_key_exists($it['size'], $stocks[$pid])) {
                $stocks[$pid][$it['size']] = (int)$stocks[$pid][$it['size']] + (int)$it['qty'];
            }
        }
        foreach ($stocks as $pid => $stock) {
            if ($stock === null) continue;
            $json = json_encode($stock);
            $st = $conn->prepare('UPDATE products SET stock = ? WHERE id = ?');
            $st->bind_param('si', $json, $pid);
            $st->execute();
            $st->close();
        }

        $st = $conn->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
        $st->bind_param('i', $orderId);
        $st->execute();
        $st->close();

        $conn->commit();
        return true;
    } catch (Throwable $ex) {
        $conn->rollback();
        error_log('Krooked cancel_order failed: ' . $ex->getMessage());
        return false;
    }
}