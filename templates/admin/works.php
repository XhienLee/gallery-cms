<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Security\Csrf $csrf
 * @var list<array<string, mixed>> $works
 * @var array{total: int, featured: int, hidden: int} $counts
 * @var int $max_mb
 * @var int $max_mp
 */
$last = count($works) - 1;
?>
<header class="page-head">
  <h1>Works</h1>
  <p class="muted" id="work-counts"><?= e($counts['total']) ?> <?= $counts['total'] === 1 ? 'work' : 'works' ?> · <?= e($counts['featured']) ?> featured · <?= e($counts['hidden']) ?> hidden</p>
</header>

<?php if (($demo_count ?? 0) > 0): ?>
  <div class="demo-banner" role="note">
    <p><strong>This site is showing <?= e($demo_count) ?> sample <?= $demo_count === 1 ? 'piece' : 'pieces' ?>.</strong> They’re marked <span class="badge badge-sample">Sample</span> below. Remove them when you’re ready to add your own work.</p>
    <form method="post" action="/admin/demo/remove" data-confirm="Remove all sample pieces?" data-confirm-text="Only pieces marked Sample are removed, with their images. Your own work is not touched." data-confirm-ok="Remove samples">
      <?= $csrf->field() ?>
      <button type="submit" class="btn btn-ghost btn-sm">Remove sample content</button>
    </form>
  </div>
<?php endif ?>

<section class="panel" aria-label="Upload">
  <form class="dropzone" id="upload-form" method="post" action="/admin/works/upload" enctype="multipart/form-data">
    <?= $csrf->field() ?>
    <span class="dz-icon"><?= $view::icon('upload', 32) ?></span>
    <p class="dz-title">Drop images here</p>
    <p class="muted small">JPEG, PNG or WebP · up to <?= e($max_mb) ?> MB each · max <?= e($max_mp) ?> megapixels · several at once</p>
    <label class="btn btn-primary" for="upload-input"><?= $view::icon('upload') ?>Choose images</label>
    <input class="visually-hidden" id="upload-input" name="files[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
    <button type="submit" class="btn no-js-only">Upload</button>
  </form>
  <ul class="upload-list" id="upload-list" aria-label="Upload progress" hidden></ul>
  <template id="upload-row">
    <li>
      <div class="ul-head"><span class="ul-name"></span><span class="ul-status"></span></div>
      <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>
    </li>
  </template>
</section>

<?php if ($works === []): ?>
  <p class="panel empty">No works yet. Upload your first images above. New pieces start hidden, so you can add titles and alt text first.</p>
<?php else: ?>
  <p class="muted">Drag rows or use the arrows to change the order on the site. Order saves automatically.</p>
  <template id="row-icons">
    <span data-icon="eye"><?= $view::icon('eye', 20) ?></span>
    <span data-icon="eye-off"><?= $view::icon('eye-off', 20) ?></span>
  </template>
  <ol class="work-list" id="work-list">
    <?php foreach ($works as $i => $work): ?>
      <li class="work-row" id="work-<?= e($work['id']) ?>" data-id="<?= e($work['id']) ?>" draggable="true">
        <span class="grip" aria-hidden="true"><?= $view::icon('grip', 16) ?></span>
        <div class="row-move">
          <form method="post" action="/admin/works/<?= e($work['id']) ?>/move" data-inline="move">
            <?= $csrf->field() ?><input type="hidden" name="direction" value="up">
            <button type="submit" class="icon-btn move-up" aria-label="Move <?= e($work['title']) ?> up"<?= $i === 0 ? ' disabled' : '' ?>><?= $view::icon('chevron-up') ?></button>
          </form>
          <form method="post" action="/admin/works/<?= e($work['id']) ?>/move" data-inline="move">
            <?= $csrf->field() ?><input type="hidden" name="direction" value="down">
            <button type="submit" class="icon-btn move-down" aria-label="Move <?= e($work['title']) ?> down"<?= $i === $last ? ' disabled' : '' ?>><?= $view::icon('chevron-down') ?></button>
          </form>
        </div>
        <span class="thumb mat-<?= e($work['mat']) ?><?= $work['visible'] ? '' : ' is-hidden' ?>" aria-hidden="true">
          <img src="<?= e($view->src($work, 400)) ?>" width="<?= e($work['width']) ?>" height="<?= e($work['height']) ?>" alt="" loading="lazy" decoding="async">
        </span>
        <div class="row-text">
          <a class="row-title" href="/admin/works/<?= e($work['id']) ?>/edit"><?= e($work['title']) ?></a>
          <span class="row-meta">
            <?= e($work['category_name'] ?? 'No category') ?>
            <?php if ($work['is_demo']): ?><span class="badge badge-sample">Sample</span><?php endif ?>
            <span class="badge badge-featured" data-badge="featured"<?= $work['featured'] ? '' : ' hidden' ?>>Featured</span>
            <span class="badge" data-badge="hidden"<?= $work['visible'] ? ' hidden' : '' ?>>Hidden</span>
            <?php if (trim((string) $work['alt']) === ''): ?><a class="badge badge-warn" href="/admin/works/<?= e($work['id']) ?>/edit#alt" title="Screen readers will hear the title instead">No alt text</a><?php endif ?>
          </span>
        </div>
        <div class="row-actions">
          <form method="post" action="/admin/works/<?= e($work['id']) ?>/feature" data-inline="feature">
            <?= $csrf->field() ?><input type="hidden" name="featured" value="<?= $work['featured'] ? '0' : '1' ?>">
            <button type="submit" class="icon-btn star<?= $work['featured'] ? ' is-on' : '' ?>" aria-pressed="<?= $work['featured'] ? 'true' : 'false' ?>" aria-label="Featured on the home page: <?= e($work['title']) ?>"><?= $view::icon('star', 20) ?></button>
          </form>
          <form method="post" action="/admin/works/<?= e($work['id']) ?>/visibility" data-inline="visibility">
            <?= $csrf->field() ?><input type="hidden" name="visible" value="<?= $work['visible'] ? '0' : '1' ?>">
            <button type="submit" class="icon-btn" aria-pressed="<?= $work['visible'] ? 'true' : 'false' ?>" aria-label="Visible on the site: <?= e($work['title']) ?>"><?= $view::icon($work['visible'] ? 'eye' : 'eye-off', 20) ?></button>
          </form>
          <a class="icon-btn" href="/admin/works/<?= e($work['id']) ?>/edit" aria-label="Edit <?= e($work['title']) ?>"><?= $view::icon('edit', 19) ?></a>
          <a class="icon-btn danger" href="/admin/works/<?= e($work['id']) ?>/delete" aria-label="Delete <?= e($work['title']) ?>" data-delete="/admin/works/<?= e($work['id']) ?>/delete" data-delete-title="Delete “<?= e($work['title']) ?>”?" data-delete-text="This removes it from the site and deletes all its image sizes and the private original. You can’t undo this."><?= $view::icon('trash', 19) ?></a>
        </div>
      </li>
    <?php endforeach ?>
  </ol>
<?php endif ?>
