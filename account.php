<?php
require __DIR__ . '/shared.php';
require_once __DIR__ . '/account_lib.php';

// Only signed-in customers can see this page.
$user = current_user();
if (!$user) { header('Location: index.php'); exit; }
$uid = (int)$user['id'];

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];

function flash(string $type, string $msg): void { $_SESSION['flash'] = [$type, $msg]; }
function go(string $to = 'account'): never { header('Location: account.php?tab=' . $to); exit; }
function remember(array $post): void { unset($post['csrf']); $_SESSION['old'] = $post; }   // keeps typed values after an error
function fv(array $vals, string $k): string { return e($vals[$k] ?? ''); }

$setupDone = !empty($user['setup_completed_at']);
function finish_setup(mysqli $conn, int $uid): void {
    $st = $conn->prepare('UPDATE users SET setup_completed_at = NOW() WHERE id = ? AND setup_completed_at IS NULL');
    $st->bind_param('i', $uid);
    $st->execute();
    $st->close();
}

$tabs = ['account' => 'My Account', 'addresses' => 'Addresses', 'purchase' => 'My Purchase', 'password' => 'Password'];
$tab  = $_GET['tab'] ?? 'account';
if ($tab !== 'setup' && !isset($tabs[$tab])) $tab = 'account';
if ($tab === 'setup' && $setupDone) go('account');

// ---------- Form actions (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Bad request.'); }
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            header('Location: index.php?notice=signedout');
            exit;
        }

        if ($action === 'photo') {
            $f = $_FILES['photo'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) { flash('error', 'Upload failed. Choose a JPG, PNG or WEBP image under 2MB.'); go(); }
            if ($f['size'] > 2 * 1024 * 1024)          { flash('error', 'Photo must be 2MB or smaller.'); go(); }

            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
            if (!$ext || !@getimagesize($f['tmp_name'])) { flash('error', 'Only JPG, PNG or WEBP images are allowed.'); go(); }

            $dir = __DIR__ . '/uploads/avatars';
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) { flash('error', 'Could not save the photo.'); go(); }
            $name = $uid . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { flash('error', 'Could not save the photo.'); go(); }

            $path = 'uploads/avatars/' . $name;
            $st = $conn->prepare('UPDATE users SET avatar = ? WHERE id = ?');
            $st->bind_param('si', $path, $uid);
            $st->execute();
            $st->close();

            $old = (string)($user['avatar'] ?? '');   // remove the previous photo
            if ($old !== '' && preg_match('#^uploads/avatars/[A-Za-z0-9._-]+$#', $old)) @unlink(__DIR__ . '/' . $old);

            flash('ok', 'Profile photo updated.');
            go();
        }

        if ($action === 'password') {
            $cur  = (string)($_POST['current'] ?? '');
            $new  = (string)($_POST['password'] ?? '');
            $new2 = (string)($_POST['password2'] ?? '');

            $st = $conn->prepare('SELECT password_hash FROM users WHERE id = ?');
            $st->bind_param('i', $uid);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();

            if (!$row || !password_verify($cur, $row['password_hash'])) { flash('error', 'Your current password is incorrect.'); go('password'); }
            if (strlen($new) < 8 || strlen($new) > 200)                 { flash('error', 'New password must be at least 8 characters.'); go('password'); }
            if ($new !== $new2)                                         { flash('error', "New passwords don't match."); go('password'); }

            $hash = password_hash($new, PASSWORD_DEFAULT);
            $st = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $st->bind_param('si', $hash, $uid);
            $st->execute();
            $st->close();

            session_regenerate_id(true);
            flash('ok', 'Password updated.');
            go('password');
        }

        // Name + mobile number (My Account tab, and step 1 of setup)
        if ($action === 'profile' || $action === 'setup_profile') {
            $isSetup = $action === 'setup_profile';
            [$c, $errs] = validate_profile($_POST);
            if ($errs) { remember($_POST); flash('error', implode(' ', $errs)); go($isSetup ? 'setup&step=1' : 'account'); }

            $st = $conn->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?');
            $st->bind_param('ssi', $c['full_name'], $c['phone'], $uid);
            $st->execute();
            $st->close();

            if ($isSetup) go('setup&step=2');
            flash('ok', 'Your details were saved.');
            go('account');
        }

        // Add / edit an address (Addresses tab, and step 2 of setup)
        if ($action === 'address_save' || $action === 'setup_address') {
            $isSetup = $action === 'setup_address';
            $id = $isSetup ? 0 : (int)($_POST['id'] ?? 0);
            [$c, $errs] = validate_address($_POST);
            $back = $isSetup ? 'setup&step=2' : 'addresses&edit=' . $id;
            if ($errs) { remember($_POST); flash('error', implode(' ', $errs)); go($back); }

            $makeDefault = $isSetup || !empty($_POST['is_default']);
            if (!save_address($conn, $uid, $id, $c, $makeDefault)) {
                remember($_POST);
                flash('error', 'Could not save the address. You can keep up to ' . MAX_ADDRESSES . ' addresses.');
                go($back);
            }
            if ($isSetup) {
                finish_setup($conn, $uid);
                flash('ok', "You're all set! Your default address will be used at checkout.");
                go('account');
            }
            flash('ok', 'Address saved.');
            go('addresses');
        }

        if ($action === 'address_default') {
            set_default_address($conn, $uid, (int)($_POST['id'] ?? 0));
            flash('ok', 'Default address updated.');
            go('addresses');
        }

        if ($action === 'address_delete') {
            delete_address($conn, $uid, (int)($_POST['id'] ?? 0));
            flash('ok', 'Address deleted.');
            go('addresses');
        }

        if ($action === 'order_cancel') {
            if (cancel_order($conn, $uid, (int)($_POST['id'] ?? 0))) flash('ok', 'Order cancelled.');
            else flash('error', 'This order can no longer be cancelled here. Please contact us.');
            go('purchase');
        }

        if ($action === 'setup_skip') {
            finish_setup($conn, $uid);
            go('account');
        }
    } catch (Throwable $ex) {
        error_log('Krooked account error: ' . $ex->getMessage());
        flash('error', 'Something went wrong. Please try again.');
        go();
    }

    go();
}

// ---------- View data ----------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$old = $_SESSION['old'] ?? [];
unset($_SESSION['old']);

$addresses = in_array($tab, ['account', 'addresses'], true) ? get_addresses($conn, $uid) : [];
$orders = $tab === 'purchase' ? get_orders($conn, $uid) : [];

// My Purchase tabs: All / Pending / Preparing / Delivering / Completed / Cancelled
$ordTabs = ['all' => 'All', 'pending' => 'Pending', 'processing' => 'Preparing', 'shipped' => 'Delivering', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
$ordFilter = (string)($_GET['status'] ?? 'all');
if (!isset($ordTabs[$ordFilter])) $ordFilter = 'all';
$ordCounts = array_count_values(array_column($orders, 'status'));
$ordCounts['all'] = count($orders);
$shownOrders = $ordFilter === 'all' ? $orders : array_values(array_filter($orders, fn($o) => $o['status'] === $ordFilter));

// Which address is being edited (?edit=ID, or ?edit=0 for a new one). Resolved here, before any output.
$editRaw = ($tab === 'addresses') ? ($_GET['edit'] ?? null) : null;
$editId = 0;
$editing = null;
if ($editRaw !== null) {
    $editId = (int)$editRaw;
    foreach ($addresses as $a) if ((int)$a['id'] === $editId) $editing = $a;
    if ($editId > 0 && !$editing) { flash('error', 'That address was not found.'); go('addresses'); }
}

$avatar = '';
$av = (string)($user['avatar'] ?? '');
if ($av !== '' && preg_match('#^uploads/avatars/[A-Za-z0-9._-]+$#', $av) && file_exists(__DIR__ . '/' . $av)) $avatar = $av;

$since = !empty($user['created_at']) ? date('F j, Y', strtotime($user['created_at'])) : '—';

// ---------- Reusable forms ----------
function profile_form(array $vals, string $action, string $csrf, string $submit, ?string $email = null): void { ?>
  <form class="acc-form acc-form--wide" method="post" action="account.php">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="action" value="<?= e($action) ?>">
    <div class="cstep__grid">
      <?php if ($email !== null): ?>
        <label class="cfield cfield--wide"><span>E-mail address</span>
          <input type="email" value="<?= e($email) ?>" disabled></label>
      <?php endif; ?>
      <label class="cfield"><span>Full Name*</span>
        <input type="text" name="full_name" autocomplete="name" value="<?= fv($vals, 'full_name') ?>" required></label>
      <label class="cfield"><span>Mobile Number*</span>
        <input type="tel" name="phone" autocomplete="tel" inputmode="numeric" pattern="[0-9]*" maxlength="11" placeholder="09XXXXXXXXX"
               value="<?= fv($vals, 'phone') ?>" oninput="this.value=this.value.replace(/\D/g,'')" required></label>
    </div>
    <div class="acc-actions"><button type="submit" class="cbtn cbtn--primary"><?= e($submit) ?></button></div>
  </form>
<?php }

function address_form(array $vals, string $action, string $csrf, array $o): void { ?>
  <form class="acc-form acc-form--wide" method="post" action="account.php">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="action" value="<?= e($action) ?>">
    <input type="hidden" name="id" value="<?= (int)($o['id'] ?? 0) ?>">
    <div class="cstep__grid">
      <label class="cfield cfield--wide"><span>Label (optional)</span>
        <input type="text" name="label" maxlength="40" placeholder="Home, Work…" value="<?= fv($vals, 'label') ?>"></label>
      <label class="cfield"><span>Full Name*</span>
        <input type="text" name="full_name" autocomplete="name" value="<?= fv($vals, 'full_name') ?>" required></label>
      <label class="cfield"><span>Mobile Number*</span>
        <input type="tel" name="phone" autocomplete="tel" inputmode="numeric" pattern="[0-9]*" maxlength="11" placeholder="09XXXXXXXXX"
               value="<?= fv($vals, 'phone') ?>" oninput="this.value=this.value.replace(/\D/g,'')" required></label>
      <label class="cfield"><span>Street Address*</span>
        <input type="text" name="street" autocomplete="street-address" value="<?= fv($vals, 'street') ?>" required></label>
      <label class="cfield"><span>Barangay*</span>
        <input type="text" name="barangay" value="<?= fv($vals, 'barangay') ?>" required></label>
      <label class="cfield"><span>City*</span>
        <input type="text" name="city" autocomplete="address-level2" value="<?= fv($vals, 'city') ?>" required></label>
      <label class="cfield"><span>Zip Code*</span>
        <input type="text" name="postal" autocomplete="postal-code" inputmode="numeric" pattern="[0-9]*" maxlength="4" placeholder="1000"
               value="<?= fv($vals, 'postal') ?>" oninput="this.value=this.value.replace(/\D/g,'')" required></label>
    </div>

    <?php if (!empty($o['askDefault'])): ?>
      <label class="acc-check"><input type="checkbox" name="is_default" value="1"<?= !empty($o['checked']) ? ' checked' : '' ?>> Set as my default address</label>
    <?php elseif (!empty($o['isDefault'])): ?>
      <input type="hidden" name="is_default" value="1">
      <p class="acc-note">This is your default address. It is filled in automatically at checkout.</p>
    <?php endif; ?>

    <div class="acc-actions">
      <button type="submit" class="cbtn cbtn--primary"><?= e($o['submit'] ?? 'Save') ?></button>
      <?php if (!empty($o['cancel'])): ?><a class="cbtn cbtn--ghost" href="<?= e($o['cancel']) ?>">Cancel</a><?php endif; ?>
    </div>
  </form>
<?php }

page_start($tab === 'setup' ? 'Set up your account' : 'My Account', 'is-shop is-account');
?>
    <section class="account">
      <div class="account__layout">

        <!-- Sidebar -->
        <aside class="acc-side" aria-label="Account menu">
          <span class="acc-avatar"<?= $avatar ? ' style="background-image:url(\'' . e($avatar) . '\')"' : '' ?> role="img" aria-label="Profile photo">
            <?php if (!$avatar): ?>
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4.5" stroke="currentColor" stroke-width="1.8" fill="none"/><path d="M3.5 21.500c.8-5 4-7 8.500-7s7.700 2 8.500 7" stroke="currentColor" stroke-width="1.8" fill="none"/></svg>
            <?php endif; ?>
          </span>

          <form class="acc-photo-form" method="post" action="account.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="photo">
            <label class="acc-photo">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l1.500-2h7L17 8h3v11H4z" fill="none" stroke="currentColor" stroke-width="1.6"/><circle cx="12" cy="13" r="3.200" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>
              <span>Change Photo</span>
              <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" onchange="this.form.submit()">
            </label>
          </form>

          <nav class="acc-nav" aria-label="Account sections">
            <?php foreach ($tabs as $key => $label): ?>
              <a href="account.php?tab=<?= e($key) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
          </nav>

          <form class="acc-logout" method="post" action="account.php">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="logout">
            <button type="submit">Log out</button>
          </form>
        </aside>

        <!-- Main panel -->
        <div class="acc-main">
          <h1><?= $tab === 'setup' ? 'Set up your account' : e($tabs[$tab]) ?></h1>

          <?php if ($flash): ?>
            <!-- main.js turns this into a pop-up (success or error) -->
            <div id="serverNotice" hidden data-type="<?= e($flash[0]) ?>" data-message="<?= e($flash[1]) ?>"></div>
          <?php endif; ?>

          <?php if (!$setupDone && $tab !== 'setup'): ?>
            <p class="acc-banner">Finish setting up your account so checkout is faster. <a href="account.php?tab=setup">Set up now</a></p>
          <?php endif; ?>

          <?php if ($tab === 'setup'): ?>
            <?php $step = (int)($_GET['step'] ?? 1); if ($step !== 2) $step = 1; ?>
            <ol class="setup__steps" aria-label="Setup progress">
              <li class="<?= $step === 1 ? 'is-active' : 'is-done' ?>"><span><?= $step === 1 ? '1' : '&#10003;' ?></span> Your details</li>
              <li class="<?= $step === 2 ? 'is-active' : '' ?>"><span>2</span> Delivery address</li>
            </ol>

            <?php if ($step === 1): ?>
              <p class="acc-sub">Welcome to <?= e($brand) ?>! Tell us who you are so we can fill in your orders for you.</p>
              <?php profile_form($old ?: $user, 'setup_profile', $csrf, 'Continue'); ?>
            <?php else: ?>
              <p class="acc-sub">Add your delivery address. It becomes your default and is filled in automatically at checkout.</p>
              <?php
                $vals = $old ?: ['label' => 'Home', 'full_name' => $user['full_name'] ?? '', 'phone' => $user['phone'] ?? ''];
                address_form($vals, 'setup_address', $csrf, ['submit' => 'Finish setup', 'cancel' => 'account.php?tab=setup&step=1']);
              ?>
            <?php endif; ?>

            <form class="setup__skip" method="post" action="account.php">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="setup_skip">
              <button type="submit" class="acc-link">Skip for now</button>
            </form>

          <?php elseif ($tab === 'account'): ?>
            <p class="acc-sub">Member since <?= e($since) ?> &middot; <?= !empty($user['email_verified_at']) ? 'E-mail verified' : 'E-mail not verified' ?></p>
            <?php profile_form($old ?: $user, 'profile', $csrf, 'Save changes', $user['email']); ?>

            <?php $def = default_address($addresses); ?>
            <div class="acc-default">
              <p class="acc-default__label">Default address</p>
              <?php if ($def): ?>
                <p class="acc-default__text"><?= e($def['full_name']) ?> &middot; <?= e($def['phone']) ?><br><?= e(address_line($def)) ?></p>
                <a class="addr__btn" href="account.php?tab=addresses">Manage addresses</a>
              <?php else: ?>
                <p class="acc-default__text">No address saved yet.</p>
                <a class="addr__btn" href="account.php?tab=addresses&amp;edit=0">Add an address</a>
              <?php endif; ?>
            </div>

          <?php elseif ($tab === 'addresses'): ?>
            <?php
              if ($editRaw !== null):
                $isFirst = count($addresses) === 0;
                $vals = $old ?: ($editing ?: ['full_name' => $user['full_name'] ?? '', 'phone' => $user['phone'] ?? '']);
            ?>
              <p class="acc-sub"><?= $editing ? 'Edit address' : 'Add a new address' ?></p>
              <?php address_form($vals, 'address_save', $csrf, [
                  'id' => $editId,
                  'submit' => 'Save address',
                  'cancel' => 'account.php?tab=addresses',
                  'askDefault' => !$isFirst && !($editing && (int)$editing['is_default'] === 1),
                  'isDefault'  => $isFirst || ($editing && (int)$editing['is_default'] === 1),
                  'checked' => !empty($old['is_default']),
              ]); ?>
            <?php elseif (!$addresses): ?>
              <div class="acc-empty">
                <p>You haven't saved an address yet.</p>
                <a class="cbtn cbtn--primary" href="account.php?tab=addresses&amp;edit=0">Add an address</a>
              </div>
            <?php else: ?>
              <ul class="addr-list">
                <?php foreach ($addresses as $a): $isDef = (int)$a['is_default'] === 1; ?>
                  <li class="addr<?= $isDef ? ' is-default' : '' ?>">
                    <div class="addr__body">
                      <p class="addr__top"><strong><?= e($a['label'] !== '' ? $a['label'] : $a['full_name']) ?></strong>
                        <?php if ($isDef): ?><span class="addr__badge">Default</span><?php endif; ?></p>
                      <p><?= e($a['full_name']) ?> &middot; <?= e($a['phone']) ?></p>
                      <p class="addr__line"><?= e(address_line($a)) ?></p>
                    </div>
                    <div class="addr__actions">
                      <a class="addr__btn" href="account.php?tab=addresses&amp;edit=<?= (int)$a['id'] ?>">Edit</a>
                      <?php if (!$isDef): ?>
                        <form method="post" action="account.php">
                          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                          <input type="hidden" name="action" value="address_default">
                          <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                          <button type="submit" class="addr__btn">Set as default</button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="account.php" onsubmit="return confirm('Delete this address?')">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="address_delete">
                        <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                        <button type="submit" class="addr__btn addr__btn--danger">Delete</button>
                      </form>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
              <?php if (count($addresses) < MAX_ADDRESSES): ?>
                <a class="cbtn cbtn--ghost" href="account.php?tab=addresses&amp;edit=0">+ Add new address</a>
              <?php else: ?>
                <p class="acc-note">You've reached the limit of <?= MAX_ADDRESSES ?> saved addresses. Delete one to add another.</p>
              <?php endif; ?>
            <?php endif; ?>

          <?php elseif ($tab === 'purchase'): ?>
            <?php if (!$orders): ?>
              <div class="acc-empty">
                <p>You haven't bought anything yet.</p>
                <a class="cbtn cbtn--primary" href="<?= e($shopUrl) ?>">Start shopping</a>
              </div>
            <?php else: ?>
              <nav class="ord-tabs" aria-label="Filter orders by status">
                <?php foreach ($ordTabs as $key => $label): ?>
                  <a href="account.php?tab=purchase&amp;status=<?= e($key) ?>"<?= $key === $ordFilter ? ' aria-current="page"' : '' ?>>
                    <?= e($label) ?><span class="ord-tabs__n"><?= (int)($ordCounts[$key] ?? 0) ?></span>
                  </a>
                <?php endforeach; ?>
              </nav>

              <?php if (!$shownOrders): ?>
                <p class="ord-empty">No <?= e(strtolower($ordTabs[$ordFilter])) ?> orders.</p>
              <?php else: ?>
              <div class="ord-list">
                <?php foreach ($shownOrders as $o):
                  $stCls = ['completed' => 'badge--ok', 'cancelled' => 'badge--bad', 'pending' => 'badge--warn'][$o['status']] ?? '';
                  $payCls = ['paid' => 'badge--ok', 'rejected' => 'badge--bad', 'pending_review' => 'badge--warn'][$o['payment_status']] ?? '';
                ?>
                  <article class="ord">
                    <header class="ord__head">
                      <div>
                        <span class="ord__no"><?= e($o['order_no']) ?></span>
                        <span class="ord__date"><?= e(date('M j, Y g:i A', strtotime($o['created_at']))) ?></span>
                      </div>
                      <div class="ord__badges">
                        <span class="badge <?= $stCls ?>"><?= e(ORDER_STATUS[$o['status']] ?? $o['status']) ?></span>
                        <span class="badge <?= $payCls ?>"><?= e(PAYMENT_STATUS[$o['payment_status']] ?? $o['payment_status']) ?></span>
                      </div>
                    </header>
                    <div class="ord__body">
                      <ul class="ord__items">
                        <?php foreach ($o['items'] as $it): ?>
                          <li>
                            <span><?= e($it['name']) ?><br><small><?= e(trim($it['size'] . ($it['color'] !== '' ? ' · ' . $it['color'] : '') . ' · Qty ' . $it['qty'])) ?></small></span>
                            <span>&#8369;<?= number_format((float)$it['price'] * (int)$it['qty'], 2) ?></span>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                      <p class="ord__ship">Ship to: <?= e($o['ship_name']) ?> &middot; <?= e($o['ship_phone']) ?><br>
                        <?= e(implode(', ', array_filter([$o['ship_street'], $o['ship_barangay'], $o['ship_city'], $o['ship_postal']]))) ?><br>
                        <?= e($o['shipping_method']) ?> &middot; <?= e($o['payment_method']) ?></p>
                    </div>
                    <footer class="ord__foot">
                      <span class="ord__total">Total &#8369;<?= number_format((float)$o['total'], 2) ?></span>
                      <span class="ord__links">
                        <?php if (!empty($o['receipt_path'])): ?>
                          <a class="addr__btn" href="receipt.php?id=<?= (int)$o['id'] ?>" target="_blank" rel="noopener">View receipt</a>
                        <?php endif; ?>
                        <?php if ($o['status'] === 'pending' && $o['payment_status'] === 'unpaid'): ?>
                          <form method="post" action="account.php" onsubmit="return confirm('Cancel this order?')">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="order_cancel">
                            <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                            <button type="submit" class="addr__btn addr__btn--danger">Cancel order</button>
                          </form>
                        <?php elseif ($o['status'] === 'pending'): ?>
                          <span class="acc-note">To cancel a GCash order, please contact us.</span>
                        <?php endif; ?>
                      </span>
                    </footer>
                  </article>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            <?php endif; ?>

          <?php else: ?>
            <form class="acc-form" method="post" action="account.php">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="password">
              <label class="cfield"><span>Current password*</span>
                <input type="password" name="current" autocomplete="current-password" required></label>
              <label class="cfield"><span>New password*</span>
                <input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
              <label class="cfield"><span>Re-enter new password*</span>
                <input type="password" name="password2" autocomplete="new-password" minlength="8" required></label>
              <button type="submit" class="cbtn cbtn--primary">Update password</button>
            </form>
          <?php endif; ?>
        </div>

      </div>
    </section>
<?php page_end(); ?>