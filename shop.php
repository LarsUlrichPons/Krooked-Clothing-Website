<?php
require __DIR__ . '/shared.php';

$cat = $_GET['cat'] ?? '';
if (!isset($categories[$cat])) $cat = '';

page_start('Shop', 'is-shop');
?>
    <section class="shop">
      <nav class="cats<?= $cat ? ' has-active' : '' ?>" aria-label="Categories">
        <?php foreach ($categories as $key => $c): ?>
          <a class="cat<?= $cat === $key ? ' is-active' : '' ?>" href="<?= e($shopUrl . '?cat=' . $key) ?>" data-cat="<?= e($key) ?>" style="--tone:<?= e($c['tone']) ?>">
            <span class="cat__img"<?= bg('images/cat-' . $key . '.jpg') ?>></span>
            <span class="cat__label"><?= e($c['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="shop__products">
        <div class="shop__bar">
          <p id="shopCount"><?php $n = count(array_filter($products, fn($p) => !$cat || in_array($cat, $p['categories'], true))); echo $n . ' product' . ($n === 1 ? '' : 's'); ?></p>
          <a class="shop__clear" id="shopClear" href="<?= e($shopUrl) ?>"<?= $cat ? '' : ' hidden' ?>>Clear filter</a>
        </div>
        <div class="pgrid" id="pgrid">
          <?php foreach ($products as $p) echo product_card($p, $cat && !in_array($cat, $p['categories'], true)); ?>
        </div>
        <p class="shop__empty" id="shopEmpty" hidden>No products in this category yet.</p>
      </div>
    </section>
<?php page_end(); ?>