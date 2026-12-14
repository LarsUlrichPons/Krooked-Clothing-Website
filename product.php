<?php
require __DIR__ . '/shared.php';

$requestedId = $_GET['id'] ?? '';
$productId = is_scalar($requestedId) && ctype_digit((string)$requestedId)
    ? (int)$requestedId
    : null;
$p = $productId === null ? null : find_product($productId);
if (!$p) {
    http_response_code(404);
    page_start('Product not found', 'is-shop');
    ?>
    <section class="pdp pdp--missing">
      <h1 class="pdp__title">Product not found</h1>
      <p class="pdp__desc">That product doesn't exist or was removed.</p>
      <a class="pdp__add pdp__add--link" href="<?= e($shopUrl) ?>">Back to shop</a>
    </section>
    <?php
    page_end();
    exit;
}

// Product photos (see $photoKeys in shared.php): the first is the big photo,
// the others become the small thumbnails on the left.
$gallery = product_photos($p);

// "You may also like": products sharing a category first
$related = array_values(array_filter($products, fn($x) => $x['id'] !== $p['id']));
usort($related, fn($a, $b) => count(array_intersect($b['categories'], $p['categories'])) <=> count(array_intersect($a['categories'], $p['categories'])));
$related = array_slice($related, 0, 3);

$primaryCategory = $p['categories'][0] ?? '';
$catLabel = $categories[$primaryCategory]['label'] ?? ucfirst($primaryCategory);
$stockJson = json_encode($p['stock'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$firstAvailableSize = '';
foreach ($p['sizes'] as $size) {
    if (($p['stock'][$size] ?? 0) > 0) {
        $firstAvailableSize = $size;
        break;
    }
}
page_start($p['name'], 'is-shop');
?>
    <section class="pdp" data-id="<?= e($p['id']) ?>" data-name="<?= e($p['name']) ?>" data-price="<?= e(number_format((float)$p['price'], 2, '.', '')) ?>" data-img="<?= e($gallery[0] ?? '') ?>" data-stocks="<?= e($stockJson) ?>">
      <div class="pdp__inner">

        <div class="pdp__gallery">
          <ul class="pdp__thumbs" aria-label="Product photos">
            <?php if ($gallery): foreach ($gallery as $i => $img): ?>
              <li><button class="pdp__thumb" type="button" data-src="<?= e($img) ?>" aria-label="Photo <?= $i + 1 ?>" aria-current="<?= $i === 0 ? 'true' : 'false' ?>"<?= bg($img) ?>></button></li>
            <?php endforeach; else: for ($i = 0; $i < 4; $i++): ?>
              <li><span class="pdp__thumb pdp__thumb--empty"></span></li>
            <?php endfor; endif; ?>
          </ul>
          <div class="pdp__main" id="pdpMain" role="img" aria-label="<?= e($p['name']) ?>"<?= $gallery ? bg($gallery[0]) : '' ?>>
            <?php if (!$gallery): ?><span class="pdp__ph"><?= logo_svg() ?></span><?php endif; ?>
          </div>
        </div>

        <div class="pdp__info">
          <p class="pdp__crumbs"><a href="<?= e($shopUrl) ?>">Shop</a> / <a href="<?= e($shopUrl . ($primaryCategory ? '?cat=' . $primaryCategory : '')) ?>"><?= e($catLabel) ?></a></p>
          <h1 class="pdp__title"><?= e($p['name']) ?></h1>
          <p class="pdp__price">&#8369;<?= number_format((float)$p['price'], 2) ?></p>

          <?php
          // Swatches are filled with each product's own color from the database.
          // Only real hex codes are accepted, so a bad value can't break the page.
          $safeHex = fn($h) => preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', (string)$h) ? $h : '#cccccc';
          $swatchText = function (string $hex): string {
            $hex = ltrim($hex, '#');
            if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
            $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b);
            return $luminance > 150 ? '#111111' : '#ffffff';
          };
          ?>
          <fieldset class="opts opts--color">
            <legend>Color</legend>
            <?php foreach ($p['colors'] as $i => [$cname, $hex]): ?>
              <?php $safeColor = $safeHex($hex); ?>
              <label class="swatch" title="<?= e($cname) ?>">
                <input type="radio" name="color" value="<?= e($cname) ?>" aria-label="<?= e($cname) ?>"<?= $i === 0 ? ' checked' : '' ?>>
                <span style="--swatch:<?= e($safeColor) ?>;--swatch-text:<?= e($swatchText($safeColor)) ?>"><?= e($cname) ?></span>
              </label>
            <?php endforeach; ?>
          </fieldset>

          <fieldset class="opts">
            <legend>Size</legend>
            <?php foreach ($p['sizes'] as $i => $sz): ?>
              <?php $quantity = (int)($p['stock'][$sz] ?? 0); ?>
              <label class="opt<?= $quantity <= 0 ? ' opt--out' : '' ?>">
                <input type="radio" name="size" value="<?= e($sz) ?>"<?= $sz === $firstAvailableSize ? ' checked' : '' ?><?= $quantity <= 0 ? ' disabled' : '' ?>>
                <span><b><?= e($sz) ?></b></span>
              </label>
            <?php endforeach; ?>
          </fieldset>

          <!-- Stock for the selected size, shown on its own line under the sizes -->
          <p class="pdp__stock" id="pdpStock" role="status" aria-live="polite"></p>

          <button class="pdp__add" type="button" id="pdpAdd"><span class="pdp__add-label">Add to cart</span></button>

          <p class="pdp__desc"><?= e($p['desc']) ?></p>
        </div>
      </div>

      <div class="pdp__inner pdp__related">
        <h2 class="pdp__related-title">You may also like</h2>
        <div class="pgrid pgrid--related">
          <?php foreach ($related as $r) echo product_card($r); ?>
        </div>
      </div>
    </section>
<?php page_end(); ?>