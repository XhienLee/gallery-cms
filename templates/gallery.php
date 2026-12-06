<?php
/**
 * @var Gallery\View $view
 * @var list<array<string, mixed>> $works
 * @var list<array<string, mixed>> $categories
 * @var array<string, mixed>|null $current
 * @var int $total
 */
$heading = $current === null ? 'Gallery' : (string) $current['name'];
?>
<section class="wrap gallery-head">
  <h1><?= e($heading) ?></h1>
  <?php if ($categories !== []): ?>
    <nav aria-label="Categories">
      <ul class="swatches">
        <li>
          <a href="/gallery"<?= $current === null ? ' aria-current="page"' : '' ?>>
            <span class="swatch mat-all" aria-hidden="true"></span>All <span class="mono count"><?= e($total) ?></span>
          </a>
        </li>
        <?php foreach ($categories as $category): ?>
          <li>
            <a href="/gallery?category=<?= e(rawurlencode((string) $category['slug'])) ?>"<?= $current !== null && (int) $current['id'] === (int) $category['id'] ? ' aria-current="page"' : '' ?>>
              <span class="swatch mat-<?= e($category['mat']) ?>" aria-hidden="true"></span><?= e($category['name']) ?> <span class="mono count"><?= e($category['visible_works']) ?></span>
            </a>
          </li>
        <?php endforeach ?>
      </ul>
    </nav>
  <?php endif ?>
</section>

<?php if ($works === []): ?>
  <p class="wrap muted empty">Nothing here yet.</p>
<?php else: ?>
  <ul class="wrap justified" data-lightbox>
    <?php foreach ($works as $i => $work): ?>
      <li id="work-<?= e($work['id']) ?>" data-ratio="<?= e(round($work['width'] / max(1, $work['height']), 4)) ?>">
        <a class="piece mat mat-<?= e($work['mat']) ?>" href="<?= e($view->largest($work)) ?>"
           data-index="<?= e($i) ?>"
           data-full="<?= e($view->largest($work)) ?>"
           data-srcset="<?= e($view->srcset($work)) ?>"
           data-title="<?= e($work['title']) ?>"
           data-caption="<?= e($work['caption']) ?>"
           data-meta="<?= e($view::ratio($work)) ?><?= $work['category_name'] ? ' · ' . e($work['category_name']) : '' ?>"
           data-mat="<?= e($work['mat']) ?>"
           data-alt="<?= e($view::alt($work)) ?>">
          <span class="bevel">
            <img src="<?= e($view->src($work, 1000)) ?>" srcset="<?= e($view->srcset($work)) ?>"
                 sizes="(max-width: 600px) 92vw, <?= e((int) min(1200, round($work['width'] / max(1, $work['height']) * 360))) ?>px"
                 width="<?= e($work['width']) ?>" height="<?= e($work['height']) ?>" alt="<?= e($view::alt($work)) ?>"
                 <?= $i > 5 ? 'loading="lazy" ' : '' ?>decoding="async">
          </span>
        </a>
        <p class="piece-label">
          <span class="piece-title"><?= e($work['title']) ?></span>
          <span class="mono"><?= e($view::ratio($work)) ?></span>
        </p>
      </li>
    <?php endforeach ?>
    <li class="justified-end" aria-hidden="true"></li>
  </ul>

  <dialog class="lightbox" id="lightbox" aria-labelledby="lb-title">
    <div class="lb-top">
      <p class="lb-count mono" aria-live="polite"></p>
      <button type="button" class="lb-btn lb-close"><?= $view::icon('close', 16) ?>Close</button>
    </div>
    <div class="lb-stage">
      <button type="button" class="lb-btn lb-arrow lb-prev" aria-label="Previous piece"><?= $view::icon('chevron-left', 22) ?></button>
      <figure class="lb-figure">
        <span class="bevel"><img class="lb-img" src="data:," alt=""></span>
        <figcaption>
          <h2 class="lb-title" id="lb-title"></h2>
          <p class="lb-caption"></p>
          <p class="lb-meta mono"></p>
        </figcaption>
      </figure>
      <button type="button" class="lb-btn lb-arrow lb-next" aria-label="Next piece"><?= $view::icon('chevron-right', 22) ?></button>
    </div>
  </dialog>
<?php endif ?>
