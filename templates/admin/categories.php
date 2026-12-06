<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Security\Csrf $csrf
 * @var list<array<string, mixed>> $categories
 * @var array<string, string> $mats
 * @var string $error
 * @var string $new_name
 */
$last = count($categories) - 1;
?>
<header class="page-head">
  <h1>Categories</h1>
  <p class="muted">Shown as filter buttons on the Gallery page, in this order. Each category has its own mat colour.</p>
</header>
<?php if ($error !== ''): ?><p class="flash flash-error" role="alert"><?= e($error) ?></p><?php endif ?>

<form class="panel inline-form" method="post" action="/admin/categories">
  <?= $csrf->field() ?>
  <div class="field grow">
    <label for="new-name">New category</label>
    <input id="new-name" name="name" type="text" maxlength="<?= e(Gallery\Categories::MAX_NAME) ?>" required value="<?= e($new_name) ?>" placeholder="e.g. Illustration">
  </div>
  <div class="field">
    <label for="new-mat">Mat</label>
    <select id="new-mat" name="mat">
      <?php foreach ($mats as $key => $label): ?>
        <option value="<?= e($key) ?>"<?= $key === 'grey' ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <button type="submit" class="btn btn-primary"><?= $view::icon('plus', 16) ?>Add category</button>
</form>

<div class="panel table-wrap">
  <table class="table">
    <thead>
      <tr>
        <th scope="col">Order</th>
        <th scope="col">Name</th>
        <th scope="col">Mat</th>
        <th scope="col">Works</th>
        <th scope="col">On the site</th>
        <th scope="col"><span class="visually-hidden">Actions</span></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($categories as $i => $category): $cid = (int) $category['id']; ?>
        <tr>
          <td class="nowrap">
            <form method="post" action="/admin/categories/<?= e($cid) ?>/move" class="inline">
              <?= $csrf->field() ?><input type="hidden" name="direction" value="up">
              <button type="submit" class="icon-btn" aria-label="Move <?= e($category['name']) ?> up"<?= $i === 0 ? ' disabled' : '' ?>><?= $view::icon('chevron-up') ?></button>
            </form>
            <form method="post" action="/admin/categories/<?= e($cid) ?>/move" class="inline">
              <?= $csrf->field() ?><input type="hidden" name="direction" value="down">
              <button type="submit" class="icon-btn" aria-label="Move <?= e($category['name']) ?> down"<?= $i === $last ? ' disabled' : '' ?>><?= $view::icon('chevron-down') ?></button>
            </form>
          </td>
          <td>
            <span class="name-cell">
              <span class="swatch mat-<?= e($category['mat']) ?>" aria-hidden="true"></span>
              <label class="visually-hidden" for="cat-name-<?= e($cid) ?>">Name</label>
              <input id="cat-name-<?= e($cid) ?>" form="cat-<?= e($cid) ?>" name="name" type="text" required maxlength="<?= e(Gallery\Categories::MAX_NAME) ?>" value="<?= e($category['name']) ?>">
            </span>
          </td>
          <td>
            <label class="visually-hidden" for="cat-mat-<?= e($cid) ?>">Mat for <?= e($category['name']) ?></label>
            <select id="cat-mat-<?= e($cid) ?>" form="cat-<?= e($cid) ?>" name="mat">
              <?php foreach ($mats as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $key === $category['mat'] ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach ?>
            </select>
          </td>
          <td class="num"><?= e($category['works']) ?></td>
          <td class="nowrap">
            <a class="site-link mono" href="/gallery?category=<?= e(rawurlencode((string) $category['slug'])) ?>" target="_blank" rel="noopener" aria-label="Open <?= e($category['name']) ?> on the site">/gallery?category=<?= e($category['slug']) ?><?= $view::icon('external', 14) ?></a>
          </td>
          <td class="nowrap actions-cell">
            <form id="cat-<?= e($cid) ?>" method="post" action="/admin/categories/<?= e($cid) ?>" class="inline">
              <?= $csrf->field() ?>
              <button type="submit" class="btn btn-ghost btn-sm">Save</button>
            </form>
            <?php if ((int) $category['works'] === 0): ?>
              <form method="post" action="/admin/categories/<?= e($cid) ?>/delete" class="inline" data-confirm="Delete “<?= e($category['name']) ?>”?" data-confirm-text="It has no works, so nothing else changes.">
                <?= $csrf->field() ?>
                <button type="submit" class="btn btn-text danger btn-sm">Delete</button>
              </form>
            <?php else: ?>
              <span class="muted small">Move its works to delete</span>
            <?php endif ?>
          </td>
        </tr>
      <?php endforeach ?>
    </tbody>
  </table>
</div>
