<?php
// Shared by index.php and shop.php: database data, helpers, and the common page frame.
// ---------- Content (edit here) ----------
$brand = 'KROOKED';

$shopUrl = 'shop.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/storefront_db_connect.php';

function load_categories(array $products): array {
    $styles = [
        'mens' => ['label' => 'Mens', 'tone' => '#20242c'],
        'womens' => ['label' => 'Womens', 'tone' => '#c99a55'],
        'windbreaker' => ['label' => 'Windbreaker', 'tone' => '#0c1424'],
    ];
    $categories = [];
    foreach ($products as $product) {
        foreach ($product['categories'] as $category) {
            $categories[$category] = $styles[$category] ?? [
                'label' => ucwords(str_replace(['-', '_'], ' ', $category)),
                'tone' => '#20242c',
            ];
        }
    }
    return $categories;
}

function load_products(): array {
    global $conn;
    // SELECT * so the page also works before the optional `images` column has been added.
    $sql = 'SELECT * FROM products ORDER BY name, id';
    $result = $conn->query($sql);
    if (!$result) {
        error_log('Storefront product query failed: ' . $conn->error);
        throw new RuntimeException('Could not load storefront products.');
    }

    $products = [];
    while ($row = $result->fetch_assoc()) {
        $categories = json_decode($row['categories'], true, 512, JSON_THROW_ON_ERROR);
        $sizes = json_decode($row['sizes'], true, 512, JSON_THROW_ON_ERROR);
        $colors = json_decode($row['colors'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($categories) || !is_array($sizes) || !is_array($colors)) {
            throw new UnexpectedValueException('Invalid categories, sizes, or colors for product ' . $row['id'] . '.');
        }

        $stock = [];
        if (array_key_exists('stock', $row) && $row['stock'] !== null) {
            $decodedStock = json_decode((string)$row['stock'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decodedStock)) {
                throw new UnexpectedValueException('Invalid stock for product ' . $row['id'] . '.');
            }
            foreach ($sizes as $size) {
                $quantity = $decodedStock[$size] ?? 0;
                $stock[$size] = is_numeric($quantity) ? max(0, (int)$quantity) : 0;
            }
        }

        // Optional photo list (JSON array of paths) saved in the `images` column.
        $images = [];
        if (!empty($row['images'])) {
            $decoded = json_decode($row['images'], true);
            if (is_array($decoded)) $images = array_values(array_filter($decoded, 'is_string'));
        }

        $products[] = [
            'id' => $row['id'],
            'images' => $images,
            'name' => $row['name'],
            'categories' => $categories,
            'price' => (float)$row['price'],
            'image' => $row['image'] ?? '',
            'desc' => $row['description'] ?? '',
            'sizes' => $sizes,
            'stock' => $stock,
            'colors' => $colors,
        ];
    }
    $result->free();
    return $products;
}

$products = load_products();
$categories = load_categories($products);

// The signed-in customer, or null. Used by the account icon and account.php.
function current_user(): ?array {
    global $conn;
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($uid) {
        $st = $conn->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $st->bind_param('i', $uid);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if ($row && empty($row['locked_at'])) { unset($row['password_hash']); $user = $row; }
        else unset($_SESSION['uid']);
    }
    return $user;
}

function find_product(int $id): ?array {
    global $products;
    foreach ($products as $p) if ((int)$p['id'] === $id) return $p;
    return null;
}
$contactEmail = 'hello@krooked.com';   // change to your real email
$socials = [   // change handles and links to your real accounts
    ['name' => 'Instagram',  'href' => 'https://www.instagram.com/thekrkdclothing/', 'icon' => 'instagram'],
    ['name' => 'TikTok',     'href' => 'https://www.tiktok.com/@thekrooked?is_from_webapp=1&sender_device=pc',    'icon' => 'tiktok'],
    ['name' => 'Facebook',   'href' => 'https://www.facebook.com/thekrkdclothing',  'icon' => 'facebook'],
];

// ---------- Helpers ----------
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function bg(string $path): string {
    if (!file_exists(__DIR__ . '/' . $path)) return '';
    $u = "url('" . e($path) . "')";
    return ' style="background-image:' . $u . ';--img:' . $u . '"';   // --img lets CSS reuse the photo
}
// Real <img> tags for hero/banner photos: one blurred backdrop + one sharp photo.
function photo(string $path, string $alt = ''): string {
    if (!file_exists(__DIR__ . '/' . $path)) return '';
    return '<img class="fill__bg" src="' . e($path) . '" alt="" aria-hidden="true">'
         . '<img class="fill__img" src="' . e($path) . '" alt="' . e($alt) . '">';
}

// Labeled form field (labels stay visible after typing). Password fields get a Show/Hide button.
function field(string $label, string $name, string $type, string $placeholder, string $auto, string $hint = '', string $id = ''): string {
    $idAttr = $id ? ' id="' . e($id) . '"' : '';
    $input = '<input type="' . e($type) . '" name="' . e($name) . '"' . $idAttr . ' placeholder="' . e($placeholder) . '" autocomplete="' . e($auto) . '">';
    if ($type === 'password') {
        $input = '<span class="field__wrap">' . $input . '<button class="pw-toggle" type="button" aria-pressed="false" aria-label="Show or hide password">Show</button></span>';
    }
    return '<label class="field"><span class="field__label">' . e($label) . '</span>' . $input
         . ($hint ? '<span class="field__hint">' . e($hint) . '</span>' : '') . '</label>';
}

// ---------- Product photos ----------
// 1) If the product has a photo list in the database (`images` column), that list is used, in order:
//    first = main photo, second = shown on hover, the rest = thumbnails on the product page.
// 2) Otherwise the photos are found by filename in images/products/ using $photoKeys below.
// 3) Otherwise: the single `image` column, then {id}.jpg, {id}-2.jpg ...
//
// For (2), a product's files all start with the same "key":
//   greater-the-leap-tee.jpg, greater-the-leap-tee.-backjpg.jpg  ->  key "greater-the-leap"
// Order used: main photo first, then the hover photo, then any others (they become the
// thumbnails on the product page). "-front" / the plain name / the "-men" shot come first,
// "-back" last (women-only products put the "-women" shot first).
// Keyed by the product's database id. Add a line here whenever you add a product.
$photoKeys = [
    1 => 'greater-the-leap',
    2 => 'good-times',
    3 => 'operation-on-zero',
    4 => 'run-it-back',
    5 => 'greatness',
    6 => 'ignite',
    7 => 'monogchrome',
    8 => 'windbreaker',
];

function product_photos(array $p): array {
    global $photoKeys;

    // 1) Photo list from the database. Only safe paths inside images/ that really exist are used.
    $fromDb = [];
    foreach (($p['images'] ?? []) as $path) {
        if (preg_match('#^images/[A-Za-z0-9_. /-]+$#', $path) && strpos($path, '..') === false
            && file_exists(__DIR__ . '/' . $path)) $fromDb[] = $path;
    }
    if ($fromDb) return array_values(array_unique($fromDb));

    static $files = null;
    if ($files === null) {
        $files = [];
        foreach (glob(__DIR__ . '/images/products/*') ?: [] as $f) {
            if (is_file($f) && preg_match('/\.(jpe?g|png|webp)$/i', $f)) $files[] = basename($f);
        }
        natcasesort($files);
        $files = array_values($files);
    }

    $key = strtolower($photoKeys[(int)$p['id']] ?? '');
    $womenOnly = ($p['categories'] ?? []) === ['womens'];
    $found = [];
    if ($key !== '') {
        foreach ($files as $f) {
            $name = strtolower(pathinfo($f, PATHINFO_FILENAME));
            if (strpos($name, $key) !== 0) continue;
            $rest = substr($name, strlen($key));          // what comes after the key, e.g. "-front"
            if (strpos($rest, 'front') !== false)      $rank = 0;
            elseif (strpos($rest, 'back') !== false)   $rank = 9;
            elseif (preg_match('/women$/', $rest))     $rank = $womenOnly ? 0 : 1;
            elseif (preg_match('/men$/', $rest))       $rank = $womenOnly ? 1 : 0;
            else                                       $rank = 0;
            $found[] = [$rank, 'images/products/' . $f];
        }
        usort($found, fn($x, $y) => $x[0] <=> $y[0]);     // PHP 8 sort is stable, so ties keep name order
        $found = array_map(fn($r) => $r[1], $found);
    }

    // Fallbacks when no key matches: the image saved in the database, then {id}.jpg, {id}-2.jpg ...
    if (!$found) {
        $db = (string)($p['image'] ?? '');
        if ($db !== '' && file_exists(__DIR__ . '/' . $db)) $found[] = $db;
        foreach (['', '-2', '-3', '-4'] as $suffix) {
            $path = 'images/products/' . $p['id'] . $suffix . '.jpg';
            if (file_exists(__DIR__ . '/' . $path)) $found[] = $path;
        }
    }
    return array_values(array_unique($found));
}

// One product card (used on the shop page and "You may also like"):
// photo links to the product page, back photo on hover, size chips, add-to-cart bar.
function product_card(array $p, bool $hidden = false): string {
    $photos = product_photos($p);          // [0] = main photo, [1] = shown on hover
    $a = $photos[0] ?? '';
    $b = $photos[1] ?? '';
    $hasA = $a !== '';
    $hasB = $b !== '';
    $stock = $p['stock'] ?? [];
    $firstSize = '';
    foreach ($p['sizes'] as $size) {
        if (($stock[$size] ?? 0) > 0) {
            $firstSize = $size;
            break;
        }
    }
    if ($firstSize === '') $firstSize = $p['sizes'][0] ?? '';
    $firstStock = (int)($stock[$firstSize] ?? 0);
    $firstColor = $p['colors'][0][0] ?? '';
    $categories = implode(',', $p['categories']);

    $h  = '<article class="pcard" id="p-' . e($p['id']) . '"' . ($hidden ? ' hidden' : '')
        . ' data-id="' . e($p['id']) . '" data-cats="' . e($categories) . '" data-name="' . e($p['name'])
        . '" data-price="' . e(number_format((float)$p['price'], 2, '.', '')) . '" data-img="' . ($hasA ? e($a) : '') . '" data-size="' . e($firstSize)
        . '" data-stock="' . e($firstStock)
        . '" data-color="' . e($firstColor) . '">';
    $h .= '<div class="pcard__media">';
    $h .= '<a class="pcard__link" href="product.php?id=' . e($p['id']) . '" aria-label="View ' . e($p['name']) . '">';
    $h .= '<span class="pcard__img"' . ($hasA ? bg($a) : '') . '>' . ($hasA ? '' : '<span class="pcard__ph">' . logo_svg() . '</span>') . '</span>';
    if ($hasB)       $h .= '<span class="pcard__img pcard__img--b"' . bg($b) . '></span>';
    elseif (!$hasA)  $h .= '<span class="pcard__img pcard__img--b"></span>';
    $h .= '</a>';
    $h .= '<ul class="pcard__sizes" aria-label="Choose a size">';
    foreach ($p['sizes'] as $i => $sz) {
        $quantity = (int)($stock[$sz] ?? 0);
              $h .= '<li><button class="size-chip" type="button" data-size="' . e($sz) . '" data-stock="' . e($quantity)
            . '" aria-label="' . e($quantity > 0 ? $sz : $sz . ', out of stock') . '" aria-pressed="' . ($sz === $firstSize ? 'true' : 'false') . '"'
            . ($quantity <= 0 ? ' disabled' : '') . '>' . e($sz) . '</button></li>';
    }
    $h .= '</ul></div>';
    $h .= '<button class="pcard__bar" type="button" data-add aria-label="Add ' . e($p['name']) . ' to cart">'
        . '<span class="pcard__info"><span class="pcard__name">' . e($p['name']) . '</span><span class="pcard__price">&#8369;' . number_format((float)$p['price'], 2) . '</span></span>'
        . '<span class="pcard__add">Add to cart</span></button>';
    return $h . '</article>';
}

function logo_svg(string $class = ''): string {
    // Uses images/logo.png when it exists, otherwise the built-in placeholder logo.
    if (file_exists(__DIR__ . '/images/logo.png')) {
        return '<img class="logo ' . $class . '" src="images/logo.png" alt="Krooked logo">';
    }
    return '<svg class="logo ' . $class . '" viewBox="0 0 48 48" role="img" aria-label="Krooked logo">
      <circle cx="24" cy="24" r="22" fill="none" stroke="currentColor" stroke-width="2"/>
      <path d="M16 13v22M16 25l10-12M18 24l11 11M33 13v22" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square"/>
    </svg>';
}
function social_icon(string $name): string {
    switch ($name) {
        case 'facebook':
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M14 8V6.5c0-.7.2-1 1.1-1H17V2h-2.8C11.2 2 10 3.7 10 6.2V8H8v3.5h2V22h4V11.5h2.7L17 8z"/></svg>';
        case 'instagram':
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="17" height="17" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17" cy="7" r="1.2" fill="currentColor"/></svg>';
        default:
            return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16.6 2h-3.2v13.2a2.9 2.9 0 1 1-2.9-2.9c.3 0 .6 0 .8.1V9.1a6.1 6.1 0 1 0 5.3 6V8.6a7.5 7.5 0 0 0 4.4 1.4V6.8a4.4 4.4 0 0 1-4.4-4.8z"/></svg>';
    }
}

// ---------- Page frame: top (head, header, pop-ups) ----------
function page_start(string $title, string $htmlClass = '', bool $isHome = false): void {
    global $brand, $products, $shopUrl;
?>
<!DOCTYPE html>
<html lang="en"<?= $htmlClass ? ' class="' . e($htmlClass) . '"' : '' ?>>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e($title) ?> — <?= e($brand) ?></title>
  <meta name="description" content="Shop Krooked clothing for women and men.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;600;800&family=DM+Sans:wght@300;400;500&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css">
</head>
<body id="top"<?= current_user() ? ' data-signed-in="1"' : '' ?>>
  
  <header class="header" id="header">
    <a href="<?= $isHome ? '#top' : 'index.php' ?>" class="header__logo" aria-label="<?= e($brand) ?> home"><?= logo_svg() ?></a>
  </header>

  <!-- Quick actions: top-right on desktop, bottom bar on mobile -->
  <nav class="actions" aria-label="Quick actions">
      <button class="icon-btn" id="searchBtn" aria-label="Search" aria-expanded="false" aria-controls="searchPanel">
        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.6" fill="none"/><path d="M16.5 16.5L21 21" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
      </button>
      <button class="icon-btn" id="accountBtn" aria-label="Account" aria-expanded="false" aria-controls="accountPanel">
        <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4.5" stroke="currentColor" stroke-width="1.6" fill="none"/><path d="M3.5 21.5c.8-5 4-7 8.5-7s7.700 2 8.500 7" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
      </button>
      <button class="icon-btn" id="cartBtn" aria-label="Cart" aria-expanded="false" aria-controls="cartPanel">
        <svg viewBox="0 0 24 24"><path d="M2 3.500h3l2.500 11.500h11l2.300-8.500H6" stroke="currentColor" stroke-width="1.6" fill="none"/><circle cx="9.500" cy="19.500" r="1.400" stroke="currentColor" stroke-width="1.4" fill="none"/><circle cx="17" cy="19.500" r="1.400" stroke="currentColor" stroke-width="1.4" fill="none"/></svg>
        <span class="cart-badge" id="cartBadge" hidden>0</span>
      </button>
  </nav>

  <!-- Search -->
  <section class="panel panel--search" id="searchPanel" aria-label="Search" aria-hidden="true">
    <div class="search__head">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.6" fill="none"/><path d="M16.5 16.5L21 21" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
      <input type="search" id="searchInput" placeholder="Search Krooked" aria-label="Search Krooked" autocomplete="off">
      <button class="panel__close" type="button" data-close aria-label="Close search">
        <svg viewBox="0 0 24 24"><path d="M5 5l14 14M19 5L5 19" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
      </button>
    </div>
    <ul class="results" id="results">
      <?php foreach ($products as $p): ?>
        <li class="result" data-name="<?= e(strtolower($p['name'])) ?>">
          <a href="<?= e('product.php?id=' . $p['id']) ?>">
            <span class="result__img"<?= bg(product_photos($p)[0] ?? '') ?>></span>
            <span class="result__bar"><span class="result__name"><?= e($p['name']) ?></span><span><?= '₱' . number_format($p['price']) ?></span></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="results__empty" id="resultsEmpty" hidden>No products found.</p>
  </section>

  <!-- Account: sign in / create account / forgot password / verification code / new password -->
  <section class="panel panel--account" id="accountPanel" aria-label="Account" aria-hidden="true">
    <div class="account__head">
      <h2 id="authTitle">Sign in or Create Account</h2>
      <button class="panel__close" type="button" data-close aria-label="Close account">
        <svg viewBox="0 0 24 24"><path d="M5 5l14 14M19 5L5 19" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
      </button>
    </div>

    <!-- Sign in -->
    <form class="auth" data-view="signin" novalidate>
      <?= field('E-mail address', 'email', 'email', 'name@email.com', 'email', '', 'loginEmail') ?>
      <?= field('Password', 'password', 'password', 'Your password', 'current-password') ?>
      <button class="auth__forgot" type="button" data-go="forgot">Forgot Password <span aria-hidden="true">?</span></button>
      <button class="outline-btn" type="submit">Sign in</button>
      <p class="auth__note" role="status"></p>
      <button class="auth__switch" type="button" data-go="signup">Don't have an account yet?</button>
    </form>

    <!-- Create account -->
    <form class="auth" data-view="signup" hidden novalidate>
      <?= field('E-mail address', 'email', 'email', 'name@email.com', 'email') ?>
      <?= field('Password', 'password', 'password', 'Create a password', 'new-password', 'At least 8 characters.') ?>
      <button class="outline-btn" type="submit">Create Account</button>
      <p class="auth__note" role="status"></p>
      <button class="auth__switch" type="button" data-go="signin">Already have an account?</button>
    </form>

    <!-- Forgot password -->
    <form class="auth" data-view="forgot" hidden novalidate>
      <?= field('E-mail address', 'email', 'email', 'name@email.com', 'email', "We'll send a 6-digit code to this address.") ?>
      <button class="outline-btn" type="submit">Confirm Email</button>
      <p class="auth__note" role="status"></p>
      <button class="auth__switch" type="button" data-go="signin">Back to sign in</button>
    </form>

    <!-- Verification code (used for both new accounts and password resets) -->
    <form class="auth" data-view="code" hidden novalidate>
      <div class="field" role="group" aria-label="6-digit verification code">
        <span class="field__label">6-digit code</span>
        <div class="code">
          <?php for ($i = 1; $i <= 6; $i++): ?>
            <input type="text" inputmode="numeric" pattern="[0-9]*" aria-label="Digit <?= $i ?>" autocomplete="<?= $i === 1 ? 'one-time-code' : 'off' ?>">
          <?php endfor; ?>
        </div>
      </div>
      <button class="outline-btn" type="submit">Confirm Code</button>
      <p class="auth__note" role="status"></p>
      <div class="auth__links">
        <button class="auth__switch" type="button" id="resendBtn">Resend code</button>
        <button class="auth__switch" type="button" id="wrongEmail">Wrong email?</button>
      </div>
    </form>

    <!-- New password -->
    <form class="auth" data-view="newpass" hidden novalidate>
      <?= field('New password', 'password', 'password', 'Create a password', 'new-password', 'At least 8 characters.') ?>
      <?= field('Re-enter password', 'password2', 'password', 'Type it again', 'new-password') ?>
      <button class="outline-btn" type="submit">Confirm Password</button>
      <p class="auth__note" role="status"></p>
    </form>
  </section>

  <!-- Cart -->
  <div class="scrim" id="scrim"></div>
  <aside class="cart" id="cartPanel" aria-label="Cart" aria-hidden="true">
    <button class="panel__close cart__close" type="button" data-close-cart aria-label="Close cart">
      <svg viewBox="0 0 24 24"><path d="M5 5l14 14M19 5L5 19" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
    </button>
    <h2 class="cart__title" id="cartTitle" hidden>Your cart</h2>
    <p class="cart__empty" id="cartEmpty">Cart is empty</p>
    <ul class="cart__items" id="cartItems"></ul>
    <div class="cart__foot" id="cartFoot" hidden>
      <div class="cart__total"><span>Total</span><strong id="cartTotal">&#8369;0</strong></div>
      <a class="outline-btn" id="checkoutBtn" href="checkout.php">Checkout</a>
      <p class="auth__note" id="checkoutNote" role="status"></p>
    </div>
    <button class="outline-btn cart__continue" type="button" data-close-cart<?= $isHome ? ' data-href="' . e($shopUrl) . '"' : '' ?>>Continue Shopping</button>
  </aside>

  <main>
<?php
}

// ---------- Page frame: bottom (footer, script) ----------
function page_end(): void {
    global $brand, $socials, $contactEmail;
?>
  </main>

  <footer class="footer" id="connect">
    <div class="footer__inner">
      <div class="footer__intro">
        <h2 class="footer__title">Connect<br>with us.</h2>
        <p class="footer__text">Questions, collabs, or just saying hi. We read everything.</p>
        <!-- <a class="footer__mail" href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a> -->
      </div>

      <ul class="socials">
        <?php foreach ($socials as $s): ?>
          <li>
            <a class="social" href="<?= e($s['href']) ?>" target="_blank" rel="noopener" aria-label="<?= e($s['name']) ?>">
              <span class="social__icon"><?= social_icon($s['icon']) ?></span>
              <span class="social__text">
                <span class="social__name"><?= e($s['name']) ?></span>
              </span>
              <svg class="social__arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8" stroke="currentColor" stroke-width="2" fill="none"/></svg>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="footer__bar">
      <?= logo_svg('footer__logo') ?>
      <small class="footer__copy">&copy;<?= date('Y') - 2 ?>–<?= date('Y') ?> <?= e($brand) ?></small>
    </div>
  </footer>

  <script src="js/main.js"></script>
</body>
</html>
<?php
}