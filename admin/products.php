<?php
require __DIR__ . '/_layout.php';
$admin = admin_require();

const PRODUCT_CATEGORIES = ['mens' => 'Mens', 'womens' => 'Womens', 'windbreaker' => 'Windbreaker'];
const UPLOADED_IMAGE = '#^images/products/p\d+-[a-f0-9]{12}\.(jpg|png|webp)$#';   // only photos added from this page may be deleted

/** Delete a product photo file, but only ones uploaded through this admin page. */
function delete_uploaded_image(string $path): void {
    if (preg_match(UPLOADED_IMAGE, $path) && is_file(__DIR__ . '/../' . $path)) @unlink(__DIR__ . '/../' . $path);
}

/** Read and check the product form. Returns [data, errors]. */
function parse_product_post(array $in): array {
    $err = [];
    $name  = clean_text($in['name'] ?? '', 255);
    $desc  = trim((string)($in['description'] ?? ''));
    $price = (float)str_replace(',', '', (string)($in['price'] ?? '0'));
    if ($name === '') $err[] = 'Enter a product name.';
    if ($price <= 0 || $price > 1000000) $err[] = 'Enter a price greater than 0.';
    if (mb_strlen($desc) > 2000) $desc = mb_substr($desc, 0, 2000);

    // Categories: the tick boxes plus any extra ones typed in (letters, numbers and dashes only)
    $cats = [];
    foreach ((array)($in['categories'] ?? []) as $c) if (isset(PRODUCT_CATEGORIES[$c])) $cats[$c] = true;
    foreach (explode(',', (string)($in['extra_categories'] ?? '')) as $c) {
        $c = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', trim($c)), '-'));
        if ($c !== '') $cats[$c] = true;
    }
    $cats = array_keys($cats);
    if (!$cats) $err[] = 'Pick at least one category.';

    // Sizes and the stock of each size
    $sizes = []; $stock = [];
    $sz = (array)($in['size'] ?? []); $qt = (array)($in['qty'] ?? []);
    foreach ($sz as $i => $s) {
        $s = clean_text($s, 10);
        if ($s === '') continue;
        if (isset($stock[$s])) { $err[] = "Size \"$s\" is listed twice."; continue; }
        $q = (int)($qt[$i] ?? 0);
        if ($q < 0 || $q > 99999) { $err[] = "Stock for size \"$s\" must be between 0 and 99999."; $q = 0; }
        $sizes[] = $s; $stock[$s] = $q;
    }
    if (!$sizes) $err[] = 'Add at least one size.';

    // Colors
    $colors = [];
    $cn = (array)($in['color_name'] ?? []); $ch = (array)($in['color_hex'] ?? []);
    foreach ($cn as $i => $n) {
        $n = clean_text($n, 30);
        if ($n === '') continue;
        $h = (string)($ch[$i] ?? '');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $h)) $h = '#cccccc';
        $colors[] = [$n, strtolower($h)];
    }
    if (!$colors) $err[] = 'Add at least one color.';

    return [[
        'name' => $name, 'description' => $desc, 'price' => $price,
        'categories' => $cats, 'sizes' => $sizes, 'stock' => $stock, 'colors' => $colors,
    ], $err];
}

/** Check uploaded photos. Returns [[tmpPath, ext], ...] or an error string. */
function check_uploads(?array $files) {
    $out = [];
    if (!$files || !isset($files['name']) || !is_array($files['name'])) return $out;
    foreach ($files['name'] as $i => $n) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        if ($files['error'][$i] !== UPLOAD_ERR_OK) return 'A photo failed to upload. Each one must be 5MB or smaller.';
        if ($files['size'][$i] > 5 * 1024 * 1024) return 'Each photo must be 5MB or smaller.';
        $tmp = $files['tmp_name'][$i];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if (!$ext || !@getimagesize($tmp)) return 'Photos must be JPG, PNG or WEBP images.';
        $out[] = [$tmp, $ext];
    }
    if (count($out) > 8) return 'You can upload up to 8 photos at a time.';
    return $out;
}

// ---------- Actions (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    a_check_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    // Quick "add stock" (dashboard + product list)
    if ($action === 'add_stock') {
        $err = add_stock($conn, $id, (string)($_POST['size'] ?? ''), (int)($_POST['amount'] ?? 0));
        if ($err !== '') a_flash('error', $err); else a_flash('ok', 'Stock added.');
        $back = (string)($_POST['back'] ?? 'products.php');
        a_back(in_array($back, ['index.php', 'products.php', 'products.php?low=1'], true) ? $back : 'products.php');
    }

    if ($action === 'delete') {
        $st = $conn->prepare('SELECT images FROM products WHERE id = ?');
        $st->bind_param('i', $id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if ($row) {
            $st = $conn->prepare('DELETE FROM products WHERE id = ?');
            $st->bind_param('i', $id);
            $st->execute();
            $st->close();
            foreach ((json_decode((string)$row['images'], true) ?: []) as $p) if (is_string($p)) delete_uploaded_image($p);
            a_flash('ok', 'Product deleted. Past orders keep their own copy of the item details.');
        }
        a_back('products.php');
    }

    if ($action === 'save') {
        [$d, $errs] = parse_product_post($_POST);
        $uploads = check_uploads($_FILES['new_images'] ?? null);
        if (is_string($uploads)) { $errs[] = $uploads; $uploads = []; }
        $back = 'products.php?' . ($id > 0 ? 'edit=' . $id : 'new=1');
        if ($errs) { $_SESSION['a_old'] = $_POST; a_flash('error', implode(' ', $errs)); a_back($back); }

        // Photos this product already has
        $existing = [];
        if ($id > 0) {
            $st = $conn->prepare('SELECT images FROM products WHERE id = ?');
            $st->bind_param('i', $id);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$row) { a_flash('error', 'Product not found.'); a_back('products.php'); }
            $existing = array_values(array_filter(json_decode((string)$row['images'], true) ?: [], 'is_string'));
        }
        $keep = array_values(array_intersect($existing, (array)($_POST['keep'] ?? [])));
        $main = (string)($_POST['main'] ?? '');
        if ($main !== '' && in_array($main, $keep, true)) $keep = array_merge([$main], array_values(array_diff($keep, [$main])));
        $removed = array_diff($existing, $keep);

        $catsJson   = json_encode($d['categories']);
        $sizesJson  = json_encode($d['sizes']);
        $stockJson  = json_encode($d['stock'], JSON_FORCE_OBJECT);
        $colorsJson = json_encode($d['colors']);

        try {
            if ($id === 0) {
                $emptyImages = '[]';
                $st = $conn->prepare('INSERT INTO products (name, categories, price, sizes, stock, colors, images, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $st->bind_param('ssdsssss', $d['name'], $catsJson, $d['price'], $sizesJson, $stockJson, $colorsJson, $emptyImages, $d['description']);
                $st->execute();
                $id = (int)$conn->insert_id;
                $st->close();
            }

            // Save newly uploaded photos
            $dir = __DIR__ . '/../images/products';
            if ($uploads && !is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Could not create the photo folder.');
            $new = [];
            foreach ($uploads as [$tmp, $ext]) {
                $file = 'p' . $id . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
                if (!move_uploaded_file($tmp, $dir . '/' . $file)) throw new RuntimeException('Could not save a photo.');
                $new[] = 'images/products/' . $file;
            }
            $images = array_merge($keep, $new);
            $imagesJson = json_encode($images);
            $first = $images[0] ?? null;

            $st = $conn->prepare('UPDATE products SET name = ?, categories = ?, price = ?, sizes = ?, stock = ?, colors = ?, image = ?, images = ?, description = ? WHERE id = ?');
            $st->bind_param('ssdssssssi', $d['name'], $catsJson, $d['price'], $sizesJson, $stockJson, $colorsJson, $first, $imagesJson, $d['description'], $id);
            $st->execute();
            $st->close();

            foreach ($removed as $p) delete_uploaded_image($p);
            a_flash('ok', 'Product saved.');
            a_back('products.php');
        } catch (Throwable $ex) {
            error_log('Krooked product save failed: ' . $ex->getMessage());
            $_SESSION['a_old'] = $_POST;
            a_flash('error', 'Could not save the product. Please try again.');
            a_back($back);
        }
    }

    a_back('products.php');
}

// ---------- Which view? ----------
$old = $_SESSION['a_old'] ?? [];
unset($_SESSION['a_old']);
$isNew  = isset($_GET['new']);
$editId = (int)($_GET['edit'] ?? 0);

if ($isNew || $editId > 0) {
    // ===== Add / edit form =====
    $row = null;
    if ($editId > 0) {
        $st = $conn->prepare('SELECT * FROM products WHERE id = ?');
        $st->bind_param('i', $editId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$row) { a_flash('error', 'Product not found.'); a_back('products.php'); }
    }

    // Values to show: what was just typed (after an error), the saved product, or blanks
    if ($old) {
        $v = [
            'name' => $old['name'] ?? '', 'description' => $old['description'] ?? '', 'price' => $old['price'] ?? '',
            'categories' => (array)($old['categories'] ?? []), 'extra' => $old['extra_categories'] ?? '',
            'sizes' => array_map(null, (array)($old['size'] ?? []), (array)($old['qty'] ?? [])),
            'colors' => array_map(null, (array)($old['color_name'] ?? []), (array)($old['color_hex'] ?? [])),
        ];
    } elseif ($row) {
        $cats = json_decode((string)$row['categories'], true) ?: [];
        $stk = json_decode((string)$row['stock'], true) ?: [];
        $v = [
            'name' => $row['name'], 'description' => $row['description'], 'price' => $row['price'],
            'categories' => array_values(array_intersect($cats, array_keys(PRODUCT_CATEGORIES))),
            'extra' => implode(', ', array_diff($cats, array_keys(PRODUCT_CATEGORIES))),
            'sizes' => array_map(fn($s) => [$s, $stk[$s] ?? 0], json_decode((string)$row['sizes'], true) ?: []),
            'colors' => json_decode((string)$row['colors'], true) ?: [],
        ];
    } else {
        $v = ['name' => 'Krooked Graphic Tee', 'description' => '', 'price' => '499', 'categories' => [], 'extra' => '',
              'sizes' => [['S', 15], ['M', 15], ['L', 15]], 'colors' => [['Black', '#111111']]];
    }
    if (!$v['sizes']) $v['sizes'] = [['', 0]];
    if (!$v['colors']) $v['colors'] = [['', '#111111']];

    $photos = [];
    if ($row) {
        foreach ((json_decode((string)$row['images'], true) ?: []) as $p) {
            if (is_string($p) && preg_match('#^images/[A-Za-z0-9_. /-]+$#', $p) && !str_contains($p, '..') && file_exists(__DIR__ . '/../' . $p)) $photos[] = $p;
        }
    }

    admin_start($row ? 'Edit product' : 'Add product', 'products', $admin);
?>
        <div class="a-head">
          <a class="a-back" href="products.php">&larr; All products</a>
          <h1 class="a-title"><?= $row ? 'Edit product' : 'Add product' ?></h1>
        </div>

        <form class="a-product-form" method="post" action="products.php" enctype="multipart/form-data">
          <?= a_csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= $row ? (int)$row['id'] : 0 ?>">

          <section class="a-card">
            <h2 class="a-card__title">Details</h2>
            <div class="a-form-grid">
              <label class="a-field a-field--wide"><span>Name*</span>
                <input class="a-input" type="text" name="name" maxlength="255" value="<?= e($v['name']) ?>" required></label>
              <label class="a-field"><span>Price (PHP)*</span>
                <input class="a-input" type="number" name="price" min="1" step="0.01" value="<?= e($v['price']) ?>" required></label>
              <label class="a-field a-field--wide"><span>Description (shown on the product page)</span>
                <textarea class="a-input" name="description" rows="3" maxlength="2000"><?= e($v['description']) ?></textarea></label>
            </div>
            <fieldset class="a-field a-field--plain">
              <legend>Categories*</legend>
              <div class="a-checks">
                <?php foreach (PRODUCT_CATEGORIES as $slug => $label): ?>
                  <label class="a-check"><input type="checkbox" name="categories[]" value="<?= e($slug) ?>"<?= in_array($slug, $v['categories'], true) ? ' checked' : '' ?>> <?= e($label) ?></label>
                <?php endforeach; ?>
              </div>
              <label class="a-field a-field--inline"><span>Other categories (comma separated)</span>
                <input class="a-input" type="text" name="extra_categories" value="<?= e($v['extra']) ?>" placeholder="e.g. hoodies, caps"></label>
            </fieldset>
          </section>

          <section class="a-card">
            <h2 class="a-card__title">Sizes &amp; stock</h2>
            <div class="a-rows" id="sizeRows">
              <?php foreach ($v['sizes'] as [$sz, $qt]): ?>
                <div class="a-row">
                  <label class="a-field"><span>Size</span><input class="a-input" type="text" name="size[]" maxlength="10" value="<?= e($sz) ?>" placeholder="M"></label>
                  <label class="a-field"><span>In stock</span><input class="a-input" type="number" name="qty[]" min="0" max="99999" value="<?= e($qt) ?>"></label>
                  <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-remove-row aria-label="Remove size">Remove</button>
                </div>
              <?php endforeach; ?>
            </div>
            <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-add-row="size">+ Add size</button>
          </section>

          <section class="a-card">
            <h2 class="a-card__title">Colors</h2>
            <div class="a-rows" id="colorRows">
              <?php foreach ($v['colors'] as [$cn, $ch]): ?>
                <div class="a-row">
                  <label class="a-field"><span>Color name</span><input class="a-input" type="text" name="color_name[]" maxlength="30" value="<?= e($cn) ?>" placeholder="Black"></label>
                  <label class="a-field"><span>Swatch</span><input class="a-input a-input--color" type="color" name="color_hex[]" value="<?= e(preg_match('/^#[0-9a-fA-F]{6}$/', (string)$ch) ? $ch : '#cccccc') ?>"></label>
                  <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-remove-row aria-label="Remove color">Remove</button>
                </div>
              <?php endforeach; ?>
            </div>
            <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-add-row="color">+ Add color</button>
          </section>

          <section class="a-card">
            <h2 class="a-card__title">Photos</h2>
            <p class="a-note">The first photo is the main one. The second is shown when a shopper hovers over the product.</p>
            <?php if ($photos): ?>
              <div class="a-imgs">
                <?php foreach ($photos as $i => $p): ?>
                  <div class="a-img">
                    <img src="<?= e(img_url($p)) ?>" alt="Product photo <?= $i + 1 ?>">
                    <label class="a-check"><input type="radio" name="main" value="<?= e($p) ?>"<?= $i === 0 ? ' checked' : '' ?>> Main</label>
                    <label class="a-check"><input type="checkbox" name="keep[]" value="<?= e($p) ?>" checked> Keep</label>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <label class="a-field a-field--plain"><span>Add photos (JPG, PNG or WEBP, max 5MB each)</span>
              <input class="a-input" type="file" id="newImages" name="new_images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
            <div class="a-imgs" id="newPreview" aria-live="polite"></div>
          </section>

          <div class="a-actions">
            <button class="a-btn" type="submit"><?= $row ? 'Save changes' : 'Add product' ?></button>
            <a class="a-btn a-btn--ghost" href="products.php">Cancel</a>
          </div>
        </form>

        <!-- Templates used by admin.js to add rows -->
        <template id="tplSize">
          <div class="a-row">
            <label class="a-field"><span>Size</span><input class="a-input" type="text" name="size[]" maxlength="10" placeholder="XL"></label>
            <label class="a-field"><span>In stock</span><input class="a-input" type="number" name="qty[]" min="0" max="99999" value="0"></label>
            <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-remove-row aria-label="Remove size">Remove</button>
          </div>
        </template>
        <template id="tplColor">
          <div class="a-row">
            <label class="a-field"><span>Color name</span><input class="a-input" type="text" name="color_name[]" maxlength="30" placeholder="White"></label>
            <label class="a-field"><span>Swatch</span><input class="a-input a-input--color" type="color" name="color_hex[]" value="#ffffff"></label>
            <button type="button" class="a-btn a-btn--ghost a-btn--sm" data-remove-row aria-label="Remove color">Remove</button>
          </div>
        </template>
<?php
    admin_end();
    exit;
}

// ===== Product list =====
$onlyLow = isset($_GET['low']);
$q = trim((string)($_GET['q'] ?? ''));

$list = array_values(array_filter($products, function ($p) use ($onlyLow, $q) {
    if ($q !== '' && stripos($p['name'] . ' ' . $p['desc'], $q) === false) return false;
    if ($onlyLow) {
        foreach ($p['sizes'] as $s) if ((int)($p['stock'][$s] ?? 0) <= LOW_STOCK_AT) return true;
        return false;
    }
    return true;
}));

admin_start('Products', 'products', $admin);
?>
        <div class="a-head a-head--row">
          <div>
            <h1 class="a-title">Products</h1>
            <p class="a-sub"><?= count($products) ?> product<?= count($products) === 1 ? '' : 's' ?> in the store</p>
          </div>
          <a class="a-btn" href="products.php?new=1">+ Add product</a>
        </div>

        <section class="a-card">
          <form class="a-search" method="get" action="products.php">
            <input class="a-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search products" aria-label="Search products">
            <label class="a-check"><input type="checkbox" name="low" value="1"<?= $onlyLow ? ' checked' : '' ?>> Low stock only</label>
            <button class="a-btn a-btn--sm" type="submit">Filter</button>
            <?php if ($q !== '' || $onlyLow): ?><a class="a-btn a-btn--ghost a-btn--sm" href="products.php">Clear</a><?php endif; ?>
          </form>

          <?php if (!$list): ?>
            <p class="a-empty">No products found.</p>
          <?php else: ?>
            <div class="a-table-wrap">
              <table class="a-table a-table--rows">
                <thead><tr><th>Product</th><th>Categories</th><th>Price</th><th>Stock by size</th><th>Add stock</th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($list as $p): $photo = product_photos($p)[0] ?? ''; ?>
                    <tr>
                      <td>
                        <span class="a-prod">
                          <?php if ($photo): ?><img class="a-thumb" src="<?= e(img_url($photo)) ?>" alt=""><?php else: ?><span class="a-thumb a-thumb--empty"></span><?php endif; ?>
                          <span><a href="?edit=<?= (int)$p['id'] ?>"><?= e($p['name']) ?></a><br><small><?= e($p['desc']) ?></small></span>
                        </span>
                      </td>
                      <td><?= e(implode(', ', array_map(fn($c) => $categories[$c]['label'] ?? $c, $p['categories']))) ?></td>
                      <td><?= peso($p['price']) ?></td>
                      <td>
                        <?php foreach ($p['sizes'] as $s): $n = (int)($p['stock'][$s] ?? 0); ?>
                          <span class="stock-chip <?= $n <= 0 ? 'is-out' : ($n <= LOW_STOCK_AT ? 'is-low' : '') ?>"><?= e($s) ?>: <?= $n ?></span>
                        <?php endforeach; ?>
                      </td>
                      <td>
                        <form class="a-inline" method="post" action="products.php">
                          <?= a_csrf_field() ?>
                          <input type="hidden" name="action" value="add_stock">
                          <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                          <input type="hidden" name="back" value="products.php">
                          <select class="a-input a-input--xs" name="size" aria-label="Size">
                            <?php foreach ($p['sizes'] as $s): ?><option><?= e($s) ?></option><?php endforeach; ?>
                          </select>
                          <input class="a-input a-input--xs" type="number" name="amount" min="1" max="9999" value="10" aria-label="Units to add">
                          <button class="a-btn a-btn--sm" type="submit">Add</button>
                        </form>
                      </td>
                      <td class="a-actions-cell">
                        <a class="a-btn a-btn--ghost a-btn--sm" href="?edit=<?= (int)$p['id'] ?>">Edit</a>
                        <form method="post" action="products.php" data-confirm="Delete this product? Customers will no longer be able to see it.">
                          <?= a_csrf_field() ?>
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                          <button class="a-btn a-btn--danger a-btn--sm" type="submit">Delete</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
<?php admin_end(); ?>