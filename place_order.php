<?php
declare(strict_types=1);
// place_order.php - called by the checkout page when the customer presses Confirm.
// Never trusts the browser: prices, stock and shipping fees are all taken from the database / this file.

require __DIR__ . '/shared.php';
require_once __DIR__ . '/account_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

class OrderError extends Exception {}

function out(array $data, int $status = 200): never { http_response_code($status); echo json_encode($data); exit; }
function bad(string $msg, int $status = 400): never { out(['ok' => false, 'error' => $msg], $status); }

// Shipping fees live here (the server decides, not the browser). Keep in sync with checkout.php.
const SHIPPING_FEES = ['J&T Express' => 45.0, 'Ninja Van' => 45.0, 'Flash Express' => 38.0];
const PAYMENT_METHODS = ['Cash on Delivery', 'GCash'];

// ---------- Request checks ----------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') bad('POST only.', 405);

if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
    $thisHost   = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    if (!$originHost || strcasecmp($originHost, $thisHost) !== 0) bad('Bad origin.', 403);
}
if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) bad('Your session expired. Please refresh the page and try again.', 403);

$user = current_user();
if (!$user) bad('Please sign in to place your order.', 401);
$uid = (int)$user['id'];

// ---------- Cart ----------
$cart = json_decode((string)($_POST['cart'] ?? ''), true);
if (!is_array($cart) || !$cart || count($cart) > 30) bad('Your cart is empty.');
$lines = [];
foreach ($cart as $c) {
    if (!is_array($c)) bad('Invalid cart.');
    $pid = (int)($c['id'] ?? 0);
    $size = (string)($c['size'] ?? '');
    $color = (string)($c['color'] ?? '');
    $qty = (int)($c['qty'] ?? 0);
    if ($pid < 1 || $size === '' || $qty < 1 || $qty > 10) bad('Invalid cart item.');
    $key = $pid . '|' . $size . '|' . $color;
    if (isset($lines[$key])) $lines[$key]['qty'] += $qty;
    else $lines[$key] = ['pid' => $pid, 'size' => $size, 'color' => $color, 'qty' => $qty];
}

// ---------- Shipping address, courier, payment ----------
[$addr, $errs] = validate_address([
    'full_name' => $_POST['fullName'] ?? '', 'phone' => $_POST['phone'] ?? '', 'street' => $_POST['street'] ?? '',
    'barangay' => $_POST['barangay'] ?? '', 'city' => $_POST['city'] ?? '', 'postal' => $_POST['postal'] ?? '',
]);
if ($errs) bad(implode(' ', $errs));

$shippingMethod = (string)($_POST['shippingMethod'] ?? '');
if (!isset(SHIPPING_FEES[$shippingMethod])) bad('Choose a courier.');
$shippingFee = SHIPPING_FEES[$shippingMethod];

$payment = (string)($_POST['payment'] ?? '');
if (!in_array($payment, PAYMENT_METHODS, true)) bad('Choose a payment method.');

$gcashName = null; $gcashRef = null; $receiptExt = null; $receiptTmp = null;
if ($payment === 'GCash') {
    $gcashName = clean_text($_POST['gcashName'] ?? '', 120);
    $gcashRef  = digits_only((string)($_POST['gcashNumber'] ?? ''), 16);
    if ($gcashName === '') bad('Enter the GCash reference name.');
    if (strlen($gcashRef) < 6) bad('Enter the GCash reference number (6-16 digits).');

    $f = $_FILES['gcashReceipt'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) bad('Please upload your GCash payment screenshot (JPG, PNG or WEBP, max 5MB).');
    if ($f['size'] > 5 * 1024 * 1024) bad('The receipt must be 5MB or smaller.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $receiptExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$receiptExt || !@getimagesize($f['tmp_name'])) bad('The receipt must be a JPG, PNG or WEBP image.');
    $receiptTmp = $f['tmp_name'];
}

// ---------- Place the order (all or nothing) ----------
$savedReceipt = null;
try {
    $conn->begin_transaction();

    $rows = [];          // product id => ['name','price','sizes','stock','colors']
    $items = [];
    $subtotal = 0.0;

    foreach ($lines as $l) {
        $pid = $l['pid'];
        if (!isset($rows[$pid])) {
            $st = $conn->prepare('SELECT id, name, description, price, sizes, stock, colors FROM products WHERE id = ? FOR UPDATE');
            $st->bind_param('i', $pid);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$r) throw new OrderError('An item in your cart is no longer available.');
            $rows[$pid] = [
                'name'   => (string)$r['name'] . (trim((string)$r['description']) !== '' ? ' - ' . trim((string)$r['description']) : ''),
                'price'  => (float)$r['price'],
                'sizes'  => json_decode((string)$r['sizes'], true) ?: [],
                'stock'  => json_decode((string)$r['stock'], true) ?: [],
                'colors' => json_decode((string)$r['colors'], true) ?: [],
            ];
        }
        $R = $rows[$pid];
        if (!in_array($l['size'], $R['sizes'], true)) throw new OrderError('An item in your cart is no longer available.');
        $colorNames = array_map(fn($c) => (string)($c[0] ?? ''), $R['colors']);
        if ($l['color'] !== '' && !in_array($l['color'], $colorNames, true)) throw new OrderError('An item in your cart is no longer available.');

        $have = (int)($R['stock'][$l['size']] ?? 0);
        if ($l['qty'] > $have) {
            throw new OrderError($have > 0
                ? "Only $have left in size {$l['size']} of {$R['name']}. Please update your cart."
                : "{$R['name']} (size {$l['size']}) is out of stock. Please update your cart.");
        }
        $rows[$pid]['stock'][$l['size']] = $have - $l['qty'];

        $product = find_product($pid);
        $items[] = [
            'pid' => $pid, 'name' => $R['name'], 'size' => $l['size'], 'color' => $l['color'],
            'price' => $R['price'], 'qty' => $l['qty'],
            'image' => $product ? (product_photos($product)[0] ?? '') : '',
        ];
        $subtotal += $R['price'] * $l['qty'];
    }

    foreach ($rows as $pid => $R) {
        $json = json_encode($R['stock']);
        $st = $conn->prepare('UPDATE products SET stock = ? WHERE id = ?');
        $st->bind_param('si', $json, $pid);
        $st->execute();
        $st->close();
    }

    $total = $subtotal + $shippingFee;
    $paymentStatus = $payment === 'GCash' ? 'pending_review' : 'unpaid';
    $tmpNo = 'tmp-' . bin2hex(random_bytes(6));

    $st = $conn->prepare('INSERT INTO orders (user_id, order_no, payment_method, payment_status, shipping_method, shipping_fee, subtotal, total, ship_name, ship_phone, ship_street, ship_barangay, ship_city, ship_postal, gcash_name, gcash_ref) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $st->bind_param('issssdddssssssss', $uid, $tmpNo, $payment, $paymentStatus, $shippingMethod, $shippingFee, $subtotal, $total,
        $addr['full_name'], $addr['phone'], $addr['street'], $addr['barangay'], $addr['city'], $addr['postal'], $gcashName, $gcashRef);
    $st->execute();
    $orderId = (int)$conn->insert_id;
    $st->close();

    $orderNo = 'KR-' . date('ymd') . '-' . str_pad((string)$orderId, 4, '0', STR_PAD_LEFT);

    // Store the GCash receipt where the web server will NOT serve it directly (receipt.php checks who is asking).
    $receiptPath = null;
    if ($receiptTmp !== null) {
        $dir = __DIR__ . '/uploads/receipts';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new OrderError('Could not save your receipt. Please try again.');
        if (!file_exists($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        $fileName = $orderNo . '-' . bin2hex(random_bytes(6)) . '.' . $receiptExt;
        if (!move_uploaded_file($receiptTmp, $dir . '/' . $fileName)) throw new OrderError('Could not save your receipt. Please try again.');
        $savedReceipt = $dir . '/' . $fileName;
        $receiptPath = 'uploads/receipts/' . $fileName;
    }

    $st = $conn->prepare('UPDATE orders SET order_no = ?, receipt_path = ? WHERE id = ?');
    $st->bind_param('ssi', $orderNo, $receiptPath, $orderId);
    $st->execute();
    $st->close();

    $st = $conn->prepare('INSERT INTO order_items (order_id, product_id, name, size, color, price, qty, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($items as $it) {
        $st->bind_param('iisssdis', $orderId, $it['pid'], $it['name'], $it['size'], $it['color'], $it['price'], $it['qty'], $it['image']);
        $st->execute();
    }
    $st->close();

    $conn->commit();
} catch (OrderError $ex) {
    $conn->rollback();
    if ($savedReceipt) @unlink($savedReceipt);
    bad($ex->getMessage(), 409);
} catch (Throwable $ex) {
    $conn->rollback();
    if ($savedReceipt) @unlink($savedReceipt);
    error_log('Krooked place_order failed: ' . $ex->getMessage());
    bad('Something went wrong placing your order. Please try again.', 500);
}

out([
    'ok' => true,
    'orderNo' => $orderNo,
    'total' => $total,
    'payment' => $payment,
    'paymentStatus' => $paymentStatus,
]);