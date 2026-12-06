<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Settings $settings
 * @var array<string, mixed>|null $hero
 * @var list<array<string, mixed>> $wall
 * @var list<array<string, mixed>> $categories
 */
$owner = $settings->get('owner_name') !== '' ? $settings->get('owner_name') : $settings->get('site_name');
$intro = $settings->get('intro');
?>
<?php if ($hero === null): ?>
  <section class="wrap empty-home">
    <h1><?= e($owner) ?></h1>
    <?php if ($intro !== ''): ?><p class="lede"><?= e($intro) ?></p><?php endif ?>
    <p class="muted">No work has been published yet.</p>
  </section>
<?php else: ?>
  <section class="wrap hero" aria-labelledby="owner">
    <a class="hero-piece mat mat-<?= e($hero['mat']) ?>" href="/gallery#work-<?= e($hero['id']) ?>">
      <span class="bevel">
        <img src="<?= e($view->src($hero, 1000)) ?>" srcset="<?= e($view->srcset($hero)) ?>" sizes="(max-width: 900px) 92vw, 60vw"
             width="<?= e($hero['width']) ?>" height="<?= e($hero['height']) ?>" alt="<?= e($view::alt($hero)) ?>" fetchpriority="high">
      </span>
    </a>
    <div class="hero-tag">
      <h1 id="owner"><?= e($owner) ?></h1>
      <?php if ($intro !== ''): ?><p class="lede"><?= e($intro) ?></p><?php endif ?>
      <div class="tag">
        <span class="tag-title"><?= e($hero['title']) ?></span>
        <?php if ($hero['caption'] !== ''): ?><span class="tag-caption"><?= e($hero['caption']) ?></span><?php endif ?>
        <span class="mono"><?= e($view::ratio($hero)) ?><?= $hero['category_name'] ? ' · ' . e($hero['category_name']) : '' ?></span>
      </div>
      <a class="more" href="/gallery">See all the work</a>
    </div>
  </section>

  <?php if ($wall !== []): ?>
    <section class="wall-band" aria-labelledby="wall-h">
      <div class="wrap">
        <h2 id="wall-h">Featured work</h2>
        <ul class="wall">
          <?php foreach ($wall as $work): ?>
            <li>
              <a class="hang" href="/gallery#work-<?= e($work['id']) ?>">
                <span class="mat mat-<?= e($work['mat']) ?>">
                  <span class="bevel">
                    <img src="<?= e($view->src($work, 400)) ?>" srcset="<?= e($view->srcset($work)) ?>" sizes="300px"
                         width="<?= e($work['width']) ?>" height="<?= e($work['height']) ?>" alt="<?= e($view::alt($work)) ?>" loading="lazy" decoding="async">
                  </span>
                </span>
                <span class="hang-label">
                  <span class="hang-title"><?= e($work['title']) ?></span>
                  <span class="mono"><?= e($view::ratio($work)) ?><?= $work['category_name'] ? ' · ' . e($work['category_name']) : '' ?></span>
                </span>
              </a>
            </li>
          <?php endforeach ?>
        </ul>
      </div>
    </section>
  <?php endif ?>

  <?php if (count($categories) > 1): ?>
    <nav class="wrap chain-wrap" aria-label="Categories">
      <ul class="chain">
        <?php foreach ($categories as $category): ?>
          <li>
            <a class="mat-<?= e($category['mat']) ?>" href="/gallery?category=<?= e(rawurlencode((string) $category['slug'])) ?>">
              <span class="corner" aria-hidden="true"></span>
              <span class="chain-name"><?= e($category['name']) ?></span>
              <span class="mono"><?= e($category['visible_works']) ?> <?= (int) $category['visible_works'] === 1 ? 'work' : 'works' ?></span>
            </a>
          </li>
        <?php endforeach ?>
      </ul>
    </nav>
  <?php endif ?>
<?php endif ?>
