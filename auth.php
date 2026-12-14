<?php
declare(strict_types=1);
// auth.php - JSON endpoint for the account panel.
// POST JSON: {"action": "signup|signin|forgot|verify|resend|newpass|signout|me", ...}
// Uses the `users` and `auth_codes` tables and the $conn from storefront_db_connect.php.

require_once __DIR__ . '/storefront_db_connect.php';

const CODE_TTL_MIN     = 10;   // verification code lifetime
const CODE_MAX_TRIES   = 5;    // wrong guesses before a code is burned
const RESEND_COOLDOWN  = 30;   // seconds between codes
const MAX_SIGNIN_FAILS = 8;    // per session, per 15 minutes
const FROM_EMAIL       = 'hello@krooked.com';   // must be an address on your domain

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => !empty($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data);
    exit;
}
function fail(string $message, int $status = 400): never {
    respond(['ok' => false, 'error' => $message], $status);
}

// ---------- Request checks ----------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('POST only.', 405);

// Same-origin check (basic CSRF protection for a JSON endpoint).
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
    $thisHost   = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    if (!$originHost || strcasecmp($originHost, $thisHost) !== 0) fail('Bad origin.', 403);
}
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) fail('Bad request.', 415);

$in = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($in)) fail('Bad request.');
$action = (string)($in['action'] ?? '');

// ---------- Helpers ----------
function clean_email($v): string { return strtolower(trim((string)$v)); }
function valid_email(string $e): bool { return strlen($e) <= 255 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false; }
function valid_password(string $p): bool { return strlen($p) >= 8 && strlen($p) <= 200; }

function get_user(mysqli $conn, string $email): ?array {
    $st = $conn->prepare('SELECT id, email, password_hash, email_verified_at, locked_at FROM users WHERE email = ? LIMIT 1');
    $st->bind_param('s', $email);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

function log_in(mysqli $conn, int $userId): void {
    session_regenerate_id(true);
    unset($_SESSION['pending_email'], $_SESSION['pending_purpose'], $_SESSION['reset_user_id'], $_SESSION['reset_until'], $_SESSION['fails']);
    $_SESSION['uid'] = $userId;
    $st = $conn->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $st->bind_param('i', $userId);
    $st->execute();
    $st->close();
}

// Throws away older codes, creates a new one, returns the plain code.
function issue_code(mysqli $conn, int $userId, string $purpose): string {
    $st = $conn->prepare('UPDATE auth_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL');
    $st->bind_param('is', $userId, $purpose);
    $st->execute();
    $st->close();

    $code = (string)random_int(100000, 999999);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $st = $conn->prepare('INSERT INTO auth_codes (user_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . CODE_TTL_MIN . ' MINUTE))');
    $st->bind_param('iss', $userId, $purpose, $hash);
    $st->execute();
    $st->close();
    return $code;
}

function seconds_since_last_code(mysqli $conn, int $userId, string $purpose): ?int {
    $st = $conn->prepare('SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS s FROM auth_codes WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1');
    $st->bind_param('is', $userId, $purpose);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? (int)$row['s'] : null;
}

// Plain mail() works on most shared hosts but often lands in spam.
// For production, swap the body of this function for PHPMailer/SMTP or an email API.
function is_local_dev(): bool {
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.test');
}

function send_code_email(string $to, string $code, string $purpose): void {
    // Local testing: no mail server, so write the code to dev_codes.log next to this file.
    // This only runs on localhost; on a real domain the e-mail below is used instead.
    if (is_local_dev()) {
        $line = date('Y-m-d H:i:s') . "  $purpose  $to  code: $code\n";
        @file_put_contents(__DIR__ . '/dev_codes.log', $line, FILE_APPEND | LOCK_EX);
        return;
    }
    $subject = $purpose === 'reset' ? 'Your KROOKED password reset code' : 'Your KROOKED verification code';
    $body = "Your code is: $code\n\nIt expires in " . CODE_TTL_MIN . " minutes. If you didn't ask for this, you can ignore this email.";
    $headers = 'From: KROOKED <' . FROM_EMAIL . ">\r\nContent-Type: text/plain; charset=utf-8";
    if (!@mail($to, $subject, $body, $headers)) error_log('Krooked auth: mail() failed for a ' . $purpose . ' code.');
}

function start_code_step(mysqli $conn, array $user, string $purpose): void {
    $_SESSION['pending_email']   = $user['email'];
    $_SESSION['pending_purpose'] = $purpose;
    send_code_email($user['email'], issue_code($conn, (int)$user['id'], $purpose), $purpose);
}

// ---------- Actions ----------
try {
    switch ($action) {

        case 'me':
            respond(['ok' => true, 'signedIn' => !empty($_SESSION['uid'])]);

        case 'signout':
            $_SESSION = [];
            session_destroy();
            respond(['ok' => true]);

        case 'signup': {
            $email = clean_email($in['email'] ?? '');
            $pw    = (string)($in['password'] ?? '');
            if (!valid_email($email)) fail('Enter a valid e-mail address.');
            if (!valid_password($pw)) fail('Password must be at least 8 characters.');

            $user = get_user($conn, $email);
            if ($user && $user['email_verified_at'] !== null) fail('An account with this e-mail already exists. Try signing in.');

            $hash = password_hash($pw, PASSWORD_DEFAULT);
            if ($user) {                       // unverified leftover: update password, resend code
                $st = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $id = (int)$user['id'];
                $st->bind_param('si', $hash, $id);
                $st->execute();
                $st->close();
                $since = seconds_since_last_code($conn, $id, 'signup');
                if ($since !== null && $since < RESEND_COOLDOWN) fail('Please wait a moment before requesting another code.', 429);
            } else {
                $st = $conn->prepare("INSERT INTO users (email, password_hash, role) VALUES (?, ?, 'customer')");
                $st->bind_param('ss', $email, $hash);
                $st->execute();
                $id = (int)$conn->insert_id;
                $st->close();
            }
            start_code_step($conn, ['id' => $id, 'email' => $email], 'signup');
            respond(['ok' => true, 'next' => 'code', 'message' => 'We sent a 6-digit code to ' . $email . '.']);
        }

        case 'signin': {
            $email = clean_email($in['email'] ?? '');
            $pw    = (string)($in['password'] ?? '');
            if (!valid_email($email) || $pw === '') fail('Enter your e-mail and password.');

            // Simple per-session brute-force throttle (add an IP/email-based one for production).
            $f = $_SESSION['fails'] ?? ['n' => 0, 't' => time()];
            if (time() - $f['t'] > 900) $f = ['n' => 0, 't' => time()];
            if ($f['n'] >= MAX_SIGNIN_FAILS) fail('Too many attempts. Try again in a few minutes.', 429);

            $user = get_user($conn, $email);
            // Always run password_verify so timing doesn't reveal whether the e-mail exists.
            $dummy = $user ? '' : password_hash('not-a-real-password', PASSWORD_DEFAULT);
            $ok = $user !== null && password_verify($pw, $user['password_hash']);
            if (!$user) password_verify($pw, $dummy);
            if (!$ok) {
                $f['n']++;
                $_SESSION['fails'] = $f;
                fail('Incorrect e-mail or password.', 401);
            }

            if ($user['locked_at'] !== null) fail('This account has been locked. Please contact the store.', 403);

            if ($user['email_verified_at'] === null) {     // never confirmed their code
                $since = seconds_since_last_code($conn, (int)$user['id'], 'signup');
                if ($since === null || $since >= RESEND_COOLDOWN) {
                    start_code_step($conn, $user, 'signup');
                } else {
                    $_SESSION['pending_email'] = $user['email'];
                    $_SESSION['pending_purpose'] = 'signup';
                }
                respond(['ok' => true, 'next' => 'code', 'message' => 'Please verify your e-mail. We sent you a code.']);
            }

            log_in($conn, (int)$user['id']);
            respond(['ok' => true, 'next' => 'done', 'message' => 'Signed in.']);
        }

        case 'forgot': {
            $email = clean_email($in['email'] ?? '');
            if (!valid_email($email)) fail('Enter a valid e-mail address.');

            $user = get_user($conn, $email);
            $_SESSION['pending_email']   = $email;
            $_SESSION['pending_purpose'] = 'reset';
            if ($user && $user['email_verified_at'] !== null && $user['locked_at'] === null) {
                $since = seconds_since_last_code($conn, (int)$user['id'], 'reset');
                if ($since === null || $since >= RESEND_COOLDOWN) start_code_step($conn, $user, 'reset');
            }
            // Same reply whether or not the account exists, so e-mails can't be probed.
            respond(['ok' => true, 'next' => 'code', 'message' => 'If that e-mail has an account, we sent a 6-digit code.']);
        }

        case 'resend': {
            $email   = $_SESSION['pending_email'] ?? '';
            $purpose = $_SESSION['pending_purpose'] ?? '';
            if ($email === '' || !in_array($purpose, ['signup', 'reset'], true)) fail('Start again from sign in.');
            $user = get_user($conn, $email);
            if ($user) {
                $since = seconds_since_last_code($conn, (int)$user['id'], $purpose);
                if ($since !== null && $since < RESEND_COOLDOWN) fail('Please wait ' . (RESEND_COOLDOWN - $since) . ' seconds before resending.', 429);
                start_code_step($conn, $user, $purpose);
            }
            respond(['ok' => true, 'message' => 'A new code was sent.']);
        }

        case 'verify': {
            $email   = $_SESSION['pending_email'] ?? '';
            $purpose = $_SESSION['pending_purpose'] ?? '';
            $code    = preg_replace('/\D/', '', (string)($in['code'] ?? ''));
            if ($email === '' || !in_array($purpose, ['signup', 'reset'], true)) fail('Start again from sign in.');
            if (strlen($code) !== 6) fail('Enter all 6 digits.');

            $user = get_user($conn, $email);
            if (!$user) fail('That code is invalid or expired.');
            if ($user['locked_at'] !== null) fail('This account has been locked. Please contact the store.', 403);
            $uid = (int)$user['id'];

            $st = $conn->prepare('SELECT id, code_hash, attempts FROM auth_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
            $st->bind_param('is', $uid, $purpose);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$row) fail('That code is invalid or expired. Request a new one.');

            if (!password_verify($code, $row['code_hash'])) {
                $cid = (int)$row['id'];
                $burn = ((int)$row['attempts'] + 1) >= CODE_MAX_TRIES;
                $sql = $burn ? 'UPDATE auth_codes SET attempts = attempts + 1, used_at = NOW() WHERE id = ?'
                             : 'UPDATE auth_codes SET attempts = attempts + 1 WHERE id = ?';
                $st = $conn->prepare($sql);
                $st->bind_param('i', $cid);
                $st->execute();
                $st->close();
                fail($burn ? 'Too many wrong tries. Request a new code.' : 'Incorrect code.', 401);
            }

            $cid = (int)$row['id'];
            $st = $conn->prepare('UPDATE auth_codes SET used_at = NOW() WHERE id = ?');
            $st->bind_param('i', $cid);
            $st->execute();
            $st->close();

            if ($purpose === 'signup') {
                $st = $conn->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ? AND email_verified_at IS NULL');
                $st->bind_param('i', $uid);
                $st->execute();
                $st->close();
                log_in($conn, $uid);
                respond(['ok' => true, 'next' => 'done', 'message' => 'Account verified. Welcome!']);
            }

            // reset: allow exactly one new-password step for the next 10 minutes
            $_SESSION['reset_user_id'] = $uid;
            $_SESSION['reset_until']   = time() + 600;
            respond(['ok' => true, 'next' => 'newpass', 'message' => 'Code confirmed. Choose a new password.']);
        }

        case 'newpass': {
            $uid = (int)($_SESSION['reset_user_id'] ?? 0);
            if (!$uid || time() > (int)($_SESSION['reset_until'] ?? 0)) fail('Your reset session expired. Start again.', 403);
            $pw  = (string)($in['password'] ?? '');
            $pw2 = (string)($in['password2'] ?? '');
            if (!valid_password($pw)) fail('Password must be at least 8 characters.');
            if ($pw !== $pw2) fail("Passwords don't match.");

            $hash = password_hash($pw, PASSWORD_DEFAULT);
            $st = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $st->bind_param('si', $hash, $uid);
            $st->execute();
            $st->close();

            $st = $conn->prepare('UPDATE auth_codes SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
            $st->bind_param('i', $uid);
            $st->execute();
            $st->close();

            log_in($conn, $uid);
            respond(['ok' => true, 'next' => 'done', 'message' => 'Password updated. You are signed in.']);
        }

        default:
            fail('Unknown action.');
    }
} catch (Throwable $ex) {
    error_log('Krooked auth error: ' . $ex->getMessage());
    fail('Something went wrong. Please try again.', 500);
}