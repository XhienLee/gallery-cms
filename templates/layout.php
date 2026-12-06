<?php
/**
 * Public layout.
 *
 * @var Gallery\View $view
 * @var Gallery\Settings $settings
 * @var string $path
 * @var string $title
 * @var string $content
 */
$siteName = $settings->get('site_name');
$owner = $settings->get('owner_name') !== '' ? $settings->get('owner_name') : $siteName;
$meta = $meta_description ?? '';
$siteUrl = (string) ($site_url ?? '');
$canonicalPath = $canonical ?? null;
$ogWork = $og_work ?? null;
$social = $social ?? $settings->socialLinks();
$email = $settings->get('contact_email');

$dev = [
    'name' => 'Segn Lee Buslon',
    'email' => 'segnleebirotbuslon@gmail.com',
    'links' => [
        ['facebook', 'Facebook', 'https://www.facebook.com/profile.php?id=61575147784787'],
        ['github', 'GitHub', 'https://github.com/XhienLee'],
    ],
];

$nav = [
    ['/', 'Home'],
    ['/gallery', 'Gallery'],
    ['/about', 'About'],
];
?>
<!doctype html>
<!-- Built by <?= e($dev['name']) ?> · <?= e($dev['email']) ?><?php foreach ($dev['links'] as [, , $url]): ?> · <?= e($url) ?><?php endforeach ?> -->
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<?php if ($meta !== ''): ?>
<meta name="description" content="<?= e($meta) ?>">
<?php endif ?>
<?php if ($siteUrl !== '' && $canonicalPath !== null): ?>
<link rel="canonical" href="<?= e($siteUrl . $canonicalPath) ?>">
<meta property="og:url" content="<?= e($siteUrl . $canonicalPath) ?>">
<?php endif ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<?php if ($meta !== ''): ?>
<meta property="og:description" content="<?= e($meta) ?>">
<?php endif ?>
<?php $shareImage = $settings->get('share_image'); $icon = $settings->get('icon'); ?>
<?php if (is_array($ogWork) && $ogWork['sizes'] !== []): ?>
<meta property="og:image" content="<?= e($siteUrl . $view->src($ogWork, 1200)) ?>">
<meta property="og:image:alt" content="<?= e($view::alt($ogWork)) ?>">
<meta name="twitter:card" content="summary_large_image">
<?php elseif ($shareImage !== ''): ?>
<meta property="og:image" content="<?= e($siteUrl . Gallery\Image\SiteAssets::shareUrl($view->mediaUrl(), $shareImage)) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="<?= e($siteName) ?>">
<meta name="twitter:card" content="summary_large_image">
<?php else: ?>
<meta name="twitter:card" content="summary">
<?php endif ?>
<?php foreach (($jsonld ?? []) as $block): ?>
<script type="application/ld+json"><?= json_encode($block, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endforeach ?>
<?php if ($icon !== ''): ?>
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(Gallery\Image\SiteAssets::iconUrl($view->mediaUrl(), $icon, 32)) ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?= e(Gallery\Image\SiteAssets::iconUrl($view->mediaUrl(), $icon, 192)) ?>">
<link rel="apple-touch-icon" href="<?= e(Gallery\Image\SiteAssets::iconUrl($view->mediaUrl(), $icon, 180)) ?>">
<?php endif ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&amp;family=IBM+Plex+Mono&amp;family=Schibsted+Grotesk:wght@400;500;600&amp;display=swap">
<link rel="stylesheet" href="/assets/css/site.css">
<?php $analytics = $settings->analytics(); ?>
<?php if ($analytics !== null && $analytics['provider'] === 'plausible'): ?>
<script defer data-domain="<?= e($analytics['site']) ?>" src="<?= e($analytics['src']) ?>"></script>
<?php elseif ($analytics !== null && $analytics['provider'] === 'umami'): ?>
<script defer data-website-id="<?= e($analytics['site']) ?>" src="<?= e($analytics['src']) ?>"></script>
<?php endif ?>
<script src="/assets/js/site.js" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header wrap">
  <a class="brand" href="/"><?= e($siteName) ?></a>
  <nav aria-label="Main">
    <ul class="nav">
      <?php foreach ($nav as [$href, $label]): ?>
        <li><a href="<?= e($href) ?>"<?= $path === $href ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
      <?php endforeach ?>
      <?php if ($email !== ''): ?>
        <li><a href="/about#contact">Contact</a></li>
      <?php endif ?>
    </ul>
  </nav>
</header>

<main id="main">
<?= $content ?>
</main>

<footer class="site-footer">
  <div class="wrap footer-inner">
    <?php if ($email !== ''): ?>
      <a class="footer-mail" href="mailto:<?= e($email) ?>"><?= $view::icon('mail', 22) ?><?= e($email) ?></a>
    <?php endif ?>
    <?php if ($social !== []): ?>
      <ul class="social" aria-label="Social links">
        <?php foreach ($social as $link): ?>
          <li><a href="<?= e($link['url']) ?>" rel="me noopener" target="_blank"><?= $view::platformIcon($link['platform']) ?><?= e($view::platformLabel($link['platform'])) ?></a></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
    <p class="copyright">© <?= e(date('Y')) ?> <?= e($owner) ?>. Every piece shown whole.<?php if ($settings->get('privacy') !== ''): ?> <a href="/privacy">Privacy</a><?php endif ?></p>
    <p class="dev-credit">Site by <?= e($dev['name']) ?><br><a href="mailto:<?= e($dev['email']) ?>"><?= $view::icon('mail', 16) ?><?= e($dev['email']) ?></a><?php foreach ($dev['links'] as [$icon, $label, $url]): ?> · <a href="<?= e($url) ?>" rel="noopener" target="_blank"><?= $view::icon($icon, 16) ?><?= e($label) ?></a><?php endforeach ?></p>
  </div>
</footer>
</body>
</html>
