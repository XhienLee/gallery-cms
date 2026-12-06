<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Security\Csrf $csrf
 * @var array<string, mixed> $work
 * @var list<array<string, mixed>> $categories
 * @var array<string, string> $mats
 * @var string $error
 * @var array<string, mixed>|null $old
 */
$v = $old ?? $work;
$id = (int) $work['id'];
$matName = $mats[$work['mat']] ?? 'Grey';
?>
<a class="back" href="/admin/works#work-<?= e($id) ?>"><?= $view::icon('arrow-left', 16) ?>All works</a>
<header class="page-head"><h1>Edit piece</h1></header>
<?php if ($error !== ''): ?><p class="flash flash-error" role="alert"><?= e($error) ?></p><?php endif ?>

<div class="edit-grid">
  <div class="edit-side">
    <div class="preview mat-<?= e($work['mat']) ?>">
      <span class="bevel"><img src="<?= e($view->src($work, 1000)) ?>" width="<?= e($work['width']) ?>" height="<?= e($work['height']) ?>" alt=""></span>
    </div>
    <p class="mono muted"><?= e($work['category_name'] ?? 'No category') ?> · <?= e(strtolower($matName)) ?> mat · <?= e($view::ratio($work)) ?> · <?= e(number_format($work['width'])) ?> × <?= e(number_format($work['height'])) ?> px</p>

    <section class="panel" aria-labelledby="files-h">
      <h2 id="files-h">Image files</h2>
      <ul class="checklist">
        <?php foreach ($work['sizes'] as $size): ?>
          <li><?= $view::icon('check', 14) ?><span><strong><?= e(number_format($size)) ?> px WebP</strong></span></li>
        <?php endforeach ?>
        <li><?= $view::icon('check', 14) ?><span><strong>Rotation fixed</strong><span class="muted">Phone photos show the right way up</span></span></li>
        <li><?= $view::icon('check', 14) ?><span><strong>Location and camera data removed</strong><span class="muted">Nothing about where or how it was shot is published</span></span></li>
      </ul>
      <form method="post" action="/admin/works/<?= e($id) ?>/regenerate">
        <?= $csrf->field() ?>
        <button type="submit" class="btn btn-ghost">Remake sizes from original</button>
      </form>
    </section>
  </div>

  <form class="panel form" method="post" action="/admin/works/<?= e($id) ?>/edit">
    <?= $csrf->field() ?>
    <div class="field">
      <label for="title">Title</label>
      <input id="title" name="title" type="text" required maxlength="<?= e(Gallery\Works::MAX_TITLE) ?>" value="<?= e($v['title']) ?>">
    </div>
    <div class="field">
      <label for="caption">Caption <span class="muted">(optional, shown in the lightbox)</span></label>
      <textarea id="caption" name="caption" rows="3" maxlength="<?= e(Gallery\Works::MAX_CAPTION) ?>"><?= e($v['caption']) ?></textarea>
    </div>
    <div class="field">
      <label for="category_id">Category</label>
      <select id="category_id" name="category_id">
        <option value="">No category</option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= e($category['id']) ?>"<?= (int) $category['id'] === (int) ($v['category_id'] ?? 0) ? ' selected' : '' ?>><?= e($category['name']) ?></option>
        <?php endforeach ?>
      </select>
    </div>
    <div class="field">
      <div class="label-row">
        <label for="alt">Alt text <span class="muted">(recommended)</span></label>
        <span class="counter mono" data-counter-for="alt" aria-live="polite"></span>
      </div>
      <textarea id="alt" name="alt" rows="2" maxlength="<?= e(Gallery\Works::MAX_ALT) ?>" aria-describedby="alt-help"><?= e($v['alt']) ?></textarea>
      <p class="help" id="alt-help">Describe what the image shows for people using screen readers. Don’t start with “Image of”. If you leave it empty, the title is used instead.</p>
    </div>
    <fieldset class="field">
      <legend>On the site</legend>
      <label class="check"><input type="checkbox" name="visible" value="1"<?= !empty($v['visible']) ? ' checked' : '' ?>>Visible</label>
      <label class="check"><input type="checkbox" name="featured" value="1"<?= !empty($v['featured']) ? ' checked' : '' ?>>Featured on the home page</label>
    </fieldset>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Save changes</button>
      <a class="btn btn-ghost" href="/admin/works#work-<?= e($id) ?>">Cancel</a>
      <a class="btn btn-text danger push" href="/admin/works/<?= e($id) ?>/delete" data-delete="/admin/works/<?= e($id) ?>/delete" data-delete-title="Delete “<?= e($work['title']) ?>”?" data-delete-text="This removes it from the site and deletes all its image sizes and the private original. You can’t undo this." data-delete-then="/admin/works">Delete…</a>
    </div>
  </form>
</div>
