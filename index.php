<?php
require __DIR__ . '/shared.php';

// ---------- Home page content (edit here) ----------
// Put photos in /images with these names. Missing files show a dark placeholder.
$slides = [
    ['img' => 'images/hero-1.jpg', 'alt' => 'The Krooked crew hanging out under the tent'],
    ['img' => 'images/hero-2.jpg', 'alt' => 'Krooked tees on the rack'],
    ['img' => 'images/hero-3.jpg', 'alt' => 'Krooked community portrait'],
];
$tiles = [
    ['label' => 'Shop women', 'href' => 'shop.php?cat=womens', 'img' => 'images/women.jpg', 'class' => 'tile--women'],
    ['label' => 'Shop men',   'href' => 'shop.php?cat=mens', 'img' => 'images/men.jpg',   'class' => 'tile--men'],
];
$feature = ['label' => 'Shop now', 'href' => 'shop.php', 'img' => 'images/feature.jpg',
            'alt' => 'Community of the Krooked, by the Krooked, for the Krooked'];

page_start('Community clothing', '', true);
?>
    <section class="hero" aria-roledescription="carousel" aria-label="Featured">
      <?php foreach ($slides as $i => $s): ?>
        <div class="hero__slide<?= $i === 0 ? ' is-active' : '' ?>"><?= photo($s['img'], $s['alt']) ?></div>
      <?php endforeach; ?>
      <a class="btn btn--shop hero__cta" href="<?= e($shopUrl) ?>">Shop now</a>
      <div class="hero__dots">
        <?php foreach ($slides as $i => $s): ?>
          <button class="dot<?= $i === 0 ? ' is-active' : '' ?>" aria-label="Slide <?= $i + 1 ?>" data-index="<?= $i ?>"></button>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="split">
      <?php foreach ($tiles as $t): ?>
        <a class="tile <?= e($t['class']) ?>" id="<?= $t['class'] === 'tile--women' ? 'women' : 'men' ?>" href="<?= e($t['href']) ?>">
          <span class="tile__img"<?= bg($t['img']) ?>></span>
          <span class="btn btn--shop"><?= e($t['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </section>

    <a class="feature" href="<?= e($feature['href']) ?>" aria-label="<?= e($feature['alt']) ?>">
      <span class="feature__img"><?= photo($feature['img'], $feature['alt']) ?></span>
      <span class="btn btn--shop"><?= e($feature['label']) ?></span>
    </a>
<?php page_end(); ?>