<?php
/**
 * @var list<array{0: string, 1: string}> $blocks
 */
?>
<article class="wrap prose" aria-labelledby="privacy-h">
  <h1 id="privacy-h">Privacy</h1>
  <?php foreach ($blocks as [$type, $text]): ?>
    <?php if ($type === 'h'): ?>
      <h2><?= e($text) ?></h2>
    <?php else: ?>
      <p><?= nl2br(e($text), false) ?></p>
    <?php endif ?>
  <?php endforeach ?>
</article>
