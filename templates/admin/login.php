<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Settings $settings
 * @var Gallery\Security\Csrf $csrf
 * @var string $title
 * @var string $email
 * @var string $error
 * @var bool $locked
 */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&amp;family=IBM+Plex+Mono&amp;family=Schibsted+Grotesk:wght@400;500;600&amp;display=swap">
<link rel="stylesheet" href="/assets/css/admin.css">
<script src="/assets/js/admin.js" defer></script>
</head>
<body class="login-body">
<main class="login">
  <p class="login-brand"><?= e($settings->get('site_name')) ?> <span class="tag">Admin</span></p>
  <div class="panel">
    <h1>Sign in</h1>
    <?php foreach ($flash ?? [] as $item): ?>
      <p class="flash flash-<?= e($item['type']) ?>" role="<?= $item['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($item['message']) ?></p>
    <?php endforeach ?>
    <?php if ($error !== ''): ?>
      <p class="alert <?= $locked ? 'alert-error' : 'alert-warn' ?>" role="alert"><?= $locked ? $view::icon('lock') : '' ?><span><?= e($error) ?></span></p>
    <?php endif ?>
    <form method="post" action="/admin/login" class="form">
      <?= $csrf->field() ?>
      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="username" required value="<?= e($email) ?>"<?= $locked ? ' readonly' : '' ?>>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required<?= $locked ? ' readonly' : '' ?>>
      </div>
      <button type="submit" class="btn btn-primary btn-block"<?= $locked ? ' disabled' : '' ?>>Sign in</button>
    </form>
  </div>
  <a class="back" href="/"><?= $view::icon('arrow-left', 16) ?>Back to the site</a>
</main>
</body>
</html>
