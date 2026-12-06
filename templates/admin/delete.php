<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Security\Csrf $csrf
 * @var array<string, mixed> $work
 */
$id = (int) $work['id'];
?>
<a class="back" href="/admin/works#work-<?= e($id) ?>"><?= $view::icon('arrow-left', 16) ?>All works</a>
<header class="page-head"><h1>Delete “<?= e($work['title']) ?>”?</h1></header>
<div class="panel delete-panel">
  <span class="thumb thumb-lg mat-<?= e($work['mat']) ?>" aria-hidden="true">
    <img src="<?= e($view->src($work, 400)) ?>" width="<?= e($work['width']) ?>" height="<?= e($work['height']) ?>" alt="">
  </span>
  <div>
    <p>This removes it from the site and deletes all its image sizes and the private original. You can’t undo this.</p>
    <form method="post" action="/admin/works/<?= e($id) ?>/delete" class="form-actions">
      <?= $csrf->field() ?>
      <a class="btn btn-ghost" href="/admin/works#work-<?= e($id) ?>">Cancel</a>
      <button type="submit" class="btn btn-danger">Delete permanently</button>
    </form>
  </div>
</div>
