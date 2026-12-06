<?php
/**
 * @var string $title
 * @var string $message
 */
?>
<section class="wrap error-page">
  <h1><?= e($title) ?></h1>
  <p class="lede"><?= e($message) ?></p>
  <?php if (!empty($links)): ?>
    <nav aria-label="Where to go next">
      <ul class="error-links">
        <?php foreach ($links as [$href, $label]): ?>
          <li><a href="<?= e($href) ?>"><?= e($label) ?></a></li>
        <?php endforeach ?>
      </ul>
    </nav>
  <?php endif ?>
  <a class="more" href="/">Go to the home page</a>
</section>
