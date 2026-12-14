<?php
declare(strict_types=1);
// receipt.php?id=ORDER_ID - shows a GCash receipt image, but only to the customer who placed the order or an admin.
require __DIR__ . '/shared.php';

$user = current_user();
if (!$user) { http_response_code(403); exit('Please sign in.'); }

$id = (int)($_GET['id'] ?? 0);
$st = $conn->prepare('SELECT user_id, receipt_path FROM orders WHERE id = ?');
$st->bind_param('i', $id);
$st->execute();
$o = $st->get_result()->fetch_assoc();
$st->close();

$allowed = $o && ((int)$o['user_id'] === (int)$user['id'] || ($user['role'] ?? '') === 'admin');
$path = $allowed ? (string)$o['receipt_path'] : '';
if (!$allowed || !preg_match('#^uploads/receipts/[A-Za-z0-9._-]+$#', $path) || !is_file(__DIR__ . '/' . $path)) {
    http_response_code(404);
    exit('Not found.');
}

$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile(__DIR__ . '/' . $path);