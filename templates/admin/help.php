<?php
/**
 * The hand-off guide: everything the site owner needs, inside the admin.
 *
 * @var Gallery\View $view
 * @var int $max_mb
 * @var int $max_mp
 * @var list<int> $widths
 * @var int $attempts
 * @var int $lock_minutes
 * @var int $last_backup_at
 * @var string $site_url
 */
$sections = [
    'start' => 'Getting started',
    'upload' => 'Adding work',
    'details' => 'Titles, captions and alt text',
    'order' => 'Order, featured and hidden',
    'categories' => 'Categories and mats',
    'settings' => 'Your details and the public pages',
    'backups' => 'Backups',
    'signin' => 'Signing in and staying safe',
    'visitors' => 'What visitors can do',
];
$widthList = implode(', ', array_map(static fn (int $w): string => number_format($w), $widths));
?>
<header class="page-head">
  <h1>Help</h1>
  <p class="muted">How to run the site. Your public site is at <a href="<?= e($site_url) ?>" target="_blank" rel="noopener"><?= e($site_url) ?></a>.</p>
</header>

<div class="help-layout">
  <nav class="panel help-toc" aria-label="On this page">
    <h2>On this page</h2>
    <ol>
      <?php foreach ($sections as $id => $label): ?>
        <li><a href="#<?= e($id) ?>"><?= e($label) ?></a></li>
      <?php endforeach ?>
    </ol>
  </nav>

  <div class="help-body">
    <section class="panel help-section" id="start" aria-labelledby="h-start">
      <h2 id="h-start">Getting started</h2>
      <ol>
        <li>Fill in <a href="/admin/settings">Settings</a>: site name, your name, a short intro and your contact email.</li>
        <li>Upload your first images on <a href="/admin/works">Works</a>.</li>
        <li>Give each piece a title and alt text, choose a category, then make it visible.</li>
        <li>Star a few pieces to feature them on the home page.</li>
        <li>Download a <a href="/admin/settings#backup">backup</a> and keep it somewhere safe.</li>
      </ol>
    </section>

    <section class="panel help-section" id="upload" aria-labelledby="h-upload">
      <h2 id="h-upload">Adding work</h2>
      <p>On <a href="/admin/works">Works</a>, drop images onto the box or press <strong>Choose images</strong>. You can add several at once and watch each one’s progress.</p>
      <ul>
        <li><strong>Files:</strong> JPEG, PNG or WebP, up to <?= e($max_mb) ?> MB and <?= e($max_mp) ?> megapixels each.</li>
        <li><strong>What happens:</strong> phone photos are turned the right way up, then saved in sizes of about <?= e($widthList) ?> px so pages load fast on any screen.</li>
        <li><strong>Your privacy:</strong> location, camera and date details are removed from every public image. The original you uploaded is kept privately, never shown.</li>
        <li><strong>New pieces start hidden</strong>, so you can add details before anyone sees them.</li>
        <li><strong>Sample pieces:</strong> if the site was set up with samples, they’re marked <em>Sample</em>. Remove them all with <em>Remove sample content</em> at the top of Works; your own pieces are never touched.</li>
      </ul>
      <p>If a file is refused, the message says why: too big, too many pixels, or not really an image (for example a PDF renamed to .jpg).</p>
    </section>

    <section class="panel help-section" id="details" aria-labelledby="h-details">
      <h2 id="h-details">Titles, captions and alt text</h2>
      <p>Click a piece’s title or the pencil to edit it.</p>
      <ul>
        <li><strong>Title:</strong> shown under the piece and in the full-screen view. It starts as the file name; change it.</li>
        <li><strong>Caption:</strong> optional. Shown in the full-screen view, for example the medium, size or story.</li>
        <li><strong>Alt text:</strong> what blind visitors hear instead of the image, and what search engines read. Describe what is in the picture in a sentence, for example “Calm harbour at dawn, pale sky over dark blue water”. Don’t start with “Image of”. If you leave it empty, the title is used, and the piece shows a <em>No alt text</em> reminder in Works.</li>
      </ul>
    </section>

    <section class="panel help-section" id="order" aria-labelledby="h-order">
      <h2 id="h-order">Order, featured and hidden</h2>
      <ul>
        <li><strong>Order:</strong> drag a row, or use the up and down arrows. The gallery shows pieces in this order, left to right. It saves by itself.</li>
        <li><strong>Featured</strong> (the star): featured pieces open the home page. The first one is the large piece at the top.</li>
        <li><strong>Visible</strong> (the eye): a hidden piece stays in admin but disappears from the site.</li>
        <li><strong>Delete</strong> (the bin): removes the piece, all its sizes and the private original. This can’t be undone, so you’re asked first.</li>
      </ul>
    </section>

    <section class="panel help-section" id="categories" aria-labelledby="h-categories">
      <h2 id="h-categories">Categories and mats</h2>
      <p>On <a href="/admin/categories">Categories</a> you can add, rename and reorder categories. They become the filter buttons on the gallery page, in this order.</p>
      <p>Each category has a <strong>mat</strong>: the coloured border around its pieces (white, ivory, black or grey). Visitors can tell categories apart at a glance. A category can only be deleted once no pieces use it.</p>
    </section>

    <section class="panel help-section" id="settings" aria-labelledby="h-settings">
      <h2 id="h-settings">Your details and the public pages</h2>
      <ul>
        <li><strong>Site and About:</strong> your name, the home page intro, the description search engines show, and your About text. Leave a blank line between paragraphs.</li>
        <li><strong>Contact:</strong> where messages go, and whether the About page shows a contact form or just your email.</li>
        <li><strong>Social links:</strong> up to 8, shown in the footer and on About.</li>
        <li><strong>Site icon and share image:</strong> the small icon in browser tabs, and the picture shown when someone shares a page that has no piece of its own.</li>
        <li><strong>Privacy page:</strong> press <em>Insert starter text</em>, fill in the parts in [brackets] and save. It appears in the footer.</li>
        <li><strong>Visitor statistics:</strong> optional, with Plausible or Umami. Neither uses cookies, so no cookie banner is needed.</li>
      </ul>
    </section>

    <section class="panel help-section" id="backups" aria-labelledby="h-backups">
      <h2 id="h-backups">Backups</h2>
      <p class="backup-status <?= $last_backup_at > 0 && time() - $last_backup_at < 30 * 86400 ? '' : 'is-stale' ?>">
        <?= $last_backup_at > 0 ? 'Last backup downloaded ' . e($view::timeAgo($last_backup_at)) . '.' : 'No backup downloaded yet.' ?>
      </p>
      <ul>
        <li><strong>Download one regularly</strong> (monthly, and before big changes) from <a href="/admin/settings#backup">Settings → Backup and restore</a>, and keep it off the server, for example in cloud storage.</li>
        <li>It contains everything: pieces, categories, settings, your account and every original image. Tick <em>Also include the resized images</em> when moving to a new server.</li>
        <li><strong>Restoring</strong> replaces everything with the backup. The current site is kept in the storage folder first, and you’re signed out. Sign in with the password from when the backup was made.</li>
        <li>Backups contain your password’s secure fingerprint and visitors’ IP addresses from the activity log, so store them privately.</li>
      </ul>
    </section>

    <section class="panel help-section" id="signin" aria-labelledby="h-signin">
      <h2 id="h-signin">Signing in and staying safe</h2>
      <ul>
        <li>After <?= e($attempts) ?> wrong passwords, signing in is locked for <?= e($lock_minutes) ?> minutes. Wait, then try again.</li>
        <li><strong>Forgot your password?</strong> Whoever manages the server can set a new one with <code>php bin/setup.php --email=you@example.com --reset-password</code>.</li>
        <li><a href="/admin/settings#security">Settings → Account and security</a> lists every device that’s signed in. Sign out any you don’t recognise, then change your password.</li>
        <li>The <a href="/admin/activity">Activity log</a> records every sign-in, failed attempt and change for 90 days.</li>
      </ul>
    </section>

    <section class="panel help-section" id="visitors" aria-labelledby="h-visitors">
      <h2 id="h-visitors">What visitors can do</h2>
      <ul>
        <li>Filter the gallery by category, and open any piece full screen.</li>
        <li>In the full-screen view: arrows or ← → keys to move, swipe on phones, Esc to close. Closing returns them to the same spot.</li>
        <li>Send you a message from the About page, if the contact form is on. Messages arrive by email and are not stored on the site.</li>
      </ul>
    </section>
  </div>
</div>
