<?php
/**
 * Admin layout.
 *
 * @var Gallery\View $view
 * @var Gallery\Settings $settings
 * @var Gallery\Security\Csrf $csrf
 * @var string $path
 * @var string $title
 * @var string $content
 * @var list<array{type: string, message: string}> $flash
 */
$nav = [
    ['/admin/works', 'Works', 'works'],
    ['/admin/categories', 'Categories', 'categories'],
    ['/admin/settings', 'Settings', 'settings'],
    ['/admin/activity', 'Activity log', 'activity'],
    ['/admin/help', 'Help', 'help'],
];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e($csrf->token()) ?>">
<title><?= e($title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&amp;family=IBM+Plex+Mono&amp;family=Schibsted+Grotesk:wght@400;500;600&amp;display=swap">
<link rel="stylesheet" href="/assets/css/admin.css">
<script src="/assets/js/early.js"></script>
<script src="/assets/js/admin.js" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="shell">
  <aside class="rail">
    <div class="rail-top">
      <a class="rail-brand" href="/admin/works"><?= e($settings->get('site_name')) ?> <span class="tag">Admin</span></a>
      <button type="button" class="menu-toggle" aria-expanded="false" aria-controls="rail-menu">
        <span class="when-closed"><?= $view::icon('menu', 20) ?>Menu</span>
        <span class="when-open"><?= $view::icon('close', 20) ?>Close</span>
      </button>
    </div>
    <div class="rail-menu" id="rail-menu">
    <nav aria-label="Admin">
      <ul class="rail-nav">
        <?php foreach ($nav as [$href, $label, $icon]): ?>
          <li><a href="<?= e($href) ?>"<?= str_starts_with($path, $href) ? ' aria-current="page"' : '' ?>><?= $view::icon($icon) ?><?= e($label) ?></a></li>
        <?php endforeach ?>
      </ul>
    </nav>
    <ul class="rail-foot">
      <li><a href="/" target="_blank" rel="noopener">View site <?= $view::icon('external', 14) ?></a></li>
      <li>
        <form method="post" action="/admin/logout">
          <?= $csrf->field() ?>
          <button type="submit">Sign out</button>
        </form>
      </li>
    </ul>
    </div>
  </aside>

  <main id="main" class="content">
    <?php foreach ($flash as $item): ?>
      <p class="flash flash-<?= e($item['type']) ?>" role="<?= $item['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($item['message']) ?></p>
    <?php endforeach ?>
    <?= $content ?>
  </main>
</div>

<div class="toast" id="toast" role="status" aria-live="polite" hidden></div>

<dialog class="confirm" id="confirm" aria-labelledby="confirm-title" aria-describedby="confirm-text">
  <form method="dialog">
    <h2 id="confirm-title"></h2>
    <p id="confirm-text"></p>
    <div class="actions">
      <button type="submit" value="cancel" class="btn btn-ghost" autofocus>Cancel</button>
      <button type="submit" value="ok" class="btn btn-danger" id="confirm-ok">Delete</button>
    </div>
  </form>
</dialog>
</body>
</html>
