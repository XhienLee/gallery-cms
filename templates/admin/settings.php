<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Security\Csrf $csrf
 * @var array<string, mixed> $values
 * @var list<array{platform: string, url: string}> $links
 * @var list<string> $platforms
 * @var int $max_links
 * @var list<array<string, mixed>> $devices
 * @var array<string, string> $errors
 * @var int $min_password
 */
$err = static fn (string $key): string => isset($errors[$key]) ? '<p class="field-error" id="err-' . e($key) . '">' . e($errors[$key]) . '</p>' : '';
$inv = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';
$rows = $links;
if (count($rows) < $max_links) {
    $rows[] = ['platform' => $platforms[min(count($rows), count($platforms) - 1)], 'url' => ''];
}
$others = count(array_filter($devices, static fn (array $d): bool => !$d['current']));
?>
<header class="page-head"><h1>Settings</h1></header>

<form class="settings-form" method="post" action="/admin/settings">
  <?= $csrf->field() ?>

  <section class="panel" aria-labelledby="s-site">
    <h2 id="s-site">Site</h2>
    <div class="field">
      <label for="site_name">Site name</label>
      <input id="site_name" name="site_name" type="text" required maxlength="80" value="<?= e($values['site_name']) ?>"<?= $inv('site_name') ?>>
      <?= $err('site_name') ?>
    </div>
    <div class="field">
      <label for="owner_name">Your name <span class="muted">(shown on the home and About pages)</span></label>
      <input id="owner_name" name="owner_name" type="text" maxlength="80" value="<?= e($values['owner_name']) ?>"<?= $inv('owner_name') ?>>
      <?= $err('owner_name') ?>
    </div>
    <div class="field">
      <label for="intro">Home page intro</label>
      <textarea id="intro" name="intro" rows="3" maxlength="500"<?= $inv('intro') ?>><?= e($values['intro']) ?></textarea>
      <?= $err('intro') ?>
    </div>
    <div class="field">
      <label for="search_description">Search description <span class="muted">(about 155 characters)</span></label>
      <textarea id="search_description" name="search_description" rows="2" maxlength="200"<?= $inv('search_description') ?>><?= e($values['search_description']) ?></textarea>
      <?= $err('search_description') ?>
    </div>
  </section>

  <section class="panel" aria-labelledby="s-about">
    <h2 id="s-about">About page</h2>
    <div class="field">
      <label for="about">About text</label>
      <textarea id="about" name="about" rows="8" maxlength="5000" aria-describedby="about-help"<?= isset($errors['about']) ? ' aria-invalid="true"' : '' ?>><?= e($values['about']) ?></textarea>
      <p class="help" id="about-help">Plain text. Leave a blank line to start a new paragraph.</p>
      <?= $err('about') ?>
    </div>
  </section>

  <section class="panel" aria-labelledby="s-stats">
    <h2 id="s-stats">Visitor statistics</h2>
    <p class="help">Optional. Only cookieless services are offered, so visitors are not asked for cookie consent. Google Analytics is not offered because it sets cookies and would need a cookie banner.</p>
    <fieldset class="field">
      <legend>Service</legend>
      <label class="check"><input type="radio" name="analytics_provider" value=""<?= ($values['analytics_provider'] ?? '') === '' ? ' checked' : '' ?>>None</label>
      <?php foreach (Gallery\Settings::ANALYTICS as $key => $provider): ?>
        <label class="check"><input type="radio" name="analytics_provider" value="<?= e($key) ?>"<?= ($values['analytics_provider'] ?? '') === $key ? ' checked' : '' ?>><?= e($provider['name']) ?></label>
      <?php endforeach ?>
    </fieldset>
    <div class="field">
      <label for="analytics_site">Site domain (Plausible) or website ID (Umami)</label>
      <input id="analytics_site" name="analytics_site" type="text" autocomplete="off" spellcheck="false" value="<?= e($values['analytics_site'] ?? '') ?>"<?= $inv('analytics_site') ?>>
      <?= $err('analytics_site') ?>
    </div>
    <div class="field">
      <label for="analytics_host">Your own server <span class="muted">(only if you host Plausible or Umami yourself)</span></label>
      <input id="analytics_host" name="analytics_host" type="text" autocomplete="off" spellcheck="false" placeholder="stats.example.com" value="<?= e($values['analytics_host'] ?? '') ?>" aria-describedby="analytics-host-help"<?= $inv('analytics_host') ?>>
      <p class="help" id="analytics-host-help">Leave empty to use plausible.io or cloud.umami.is. The site’s security policy allows only this one address, and only on public pages.</p>
      <?= $err('analytics_host') ?>
    </div>
  </section>

  <section class="panel" aria-labelledby="s-privacy">
    <h2 id="s-privacy">Privacy page</h2>
    <div class="field">
      <div class="label-row">
        <label for="privacy">Privacy text <span class="muted">(shown at /privacy and linked in the footer when filled in)</span></label>
        <button type="button" class="btn btn-ghost btn-sm js-only" id="privacy-starter-btn">Insert starter text</button>
      </div>
      <textarea id="privacy" name="privacy" rows="10" maxlength="20000" aria-describedby="privacy-help"<?= isset($errors['privacy']) ? ' aria-invalid="true"' : '' ?>><?= e($values['privacy'] ?? '') ?></textarea>
      <p class="help" id="privacy-help">Plain text. Leave a blank line between paragraphs; start a line with “# ” for a heading. The starter text describes what this site actually does; fill in the parts in [brackets] and check it fits you.</p>
      <?= $err('privacy') ?>
    </div>
    <template id="privacy-starter"><?= e($privacy_starter) ?></template>
  </section>

  <section class="panel" aria-labelledby="s-contact">
    <h2 id="s-contact">Contact</h2>
    <div class="field">
      <label for="contact_email">Contact email</label>
      <input id="contact_email" name="contact_email" type="email" value="<?= e($values['contact_email']) ?>" aria-describedby="contact-email-help"<?= $inv('contact_email') ?>>
      <p class="help" id="contact-email-help">Shown on the public site, and contact form messages are sent here. It doesn’t have to be your sign-in email.</p>
      <?= $err('contact_email') ?>
    </div>
    <fieldset class="field">
      <legend>The contact section shows</legend>
      <label class="check"><input type="radio" name="contact_mode" value="form"<?= $values['contact_mode'] !== 'email' ? ' checked' : '' ?>>Email link and contact form</label>
      <label class="check"><input type="radio" name="contact_mode" value="email"<?= $values['contact_mode'] === 'email' ? ' checked' : '' ?>>Email link only</label>
    </fieldset>
  </section>

  <section class="panel" aria-labelledby="s-social">
    <h2 id="s-social">Social links</h2>
    <p class="help">Shown in the footer and on the About page, in this order. Up to <?= e($max_links) ?> links, https:// only. Clear an address to remove it.</p>
    <?= $err('links') ?>
    <ul class="link-rows" id="link-rows" data-max="<?= e($max_links) ?>">
      <?php foreach ($rows as $i => $link): ?>
        <li class="link-row">
          <span class="link-icon" aria-hidden="true"><?= $view::platformIcon($link['platform']) ?></span>
          <label class="visually-hidden" for="lp-<?= e($i) ?>">Platform for link <?= e($i + 1) ?></label>
          <select id="lp-<?= e($i) ?>" name="link_platform[]">
            <?php foreach ($platforms as $platform): ?>
              <option value="<?= e($platform) ?>"<?= $platform === $link['platform'] ? ' selected' : '' ?>><?= e($view::platformLabel($platform)) ?></option>
            <?php endforeach ?>
          </select>
          <label class="visually-hidden" for="lu-<?= e($i) ?>">Address for link <?= e($i + 1) ?></label>
          <input id="lu-<?= e($i) ?>" name="link_url[]" type="url" placeholder="https://" value="<?= e($link['url']) ?>">
          <button type="button" class="icon-btn link-remove" aria-label="Remove link <?= e($i + 1) ?>"><?= $view::icon('close', 16) ?></button>
        </li>
      <?php endforeach ?>
    </ul>
    <button type="button" class="btn btn-ghost js-only" id="link-add"><?= $view::icon('plus', 16) ?>Add link</button>
    <template id="platform-icons">
      <?php foreach ($platforms as $platform): ?>
        <span data-platform="<?= e($platform) ?>"><?= $view::platformIcon($platform) ?></span>
      <?php endforeach ?>
    </template>
  </section>

  <div class="form-actions sticky-save">
    <button type="submit" class="btn btn-primary">Save settings</button>
  </div>
</form>

<section class="panel" id="site-images" aria-labelledby="s-images">
  <h2 id="s-images">Site icon and share image</h2>
  <div class="site-image-row">
    <div class="site-image-preview icon-preview" aria-hidden="true">
      <?php if ($icon !== ''): ?><img src="<?= e(Gallery\Image\SiteAssets::iconUrl($media_url, $icon, 192)) ?>" alt="" width="96" height="96"><?php else: ?><span class="muted small">None</span><?php endif ?>
    </div>
    <div class="site-image-text">
      <h3>Site icon</h3>
      <p class="help">Shown in browser tabs and when someone adds the site to their phone’s home screen. Use a square image, at least 512 × 512 px. It is fitted, never cropped.</p>
      <?= $err('icon') ?>
      <form class="inline-upload" method="post" action="/admin/site-image" enctype="multipart/form-data">
        <?= $csrf->field() ?><input type="hidden" name="kind" value="icon">
        <label class="visually-hidden" for="icon-file">Site icon image</label>
        <input id="icon-file" name="image" type="file" accept="image/jpeg,image/png,image/webp" required>
        <button type="submit" class="btn btn-ghost btn-sm"><?= $icon !== '' ? 'Replace' : 'Upload' ?></button>
      </form>
      <?php if ($icon !== ''): ?>
        <form method="post" action="/admin/site-image/remove" data-confirm="Remove the site icon?" data-confirm-ok="Remove">
          <?= $csrf->field() ?><input type="hidden" name="kind" value="icon">
          <button type="submit" class="btn btn-text danger btn-sm">Remove</button>
        </form>
      <?php endif ?>
    </div>
  </div>
  <div class="site-image-row">
    <div class="site-image-preview share-preview" aria-hidden="true">
      <?php if ($share_image !== ''): ?><img src="<?= e(Gallery\Image\SiteAssets::shareUrl($media_url, $share_image)) ?>" alt="" width="240" height="126"><?php else: ?><span class="muted small">None</span><?php endif ?>
    </div>
    <div class="site-image-text">
      <h3>Default share image</h3>
      <p class="help">Shown when a page is shared on social media and has no piece of its own to show. Made into 1200 × 630 px on the wall colour, never cropped.</p>
      <?= $err('share_image') ?>
      <form class="inline-upload" method="post" action="/admin/site-image" enctype="multipart/form-data">
        <?= $csrf->field() ?><input type="hidden" name="kind" value="share">
        <label class="visually-hidden" for="share-file">Share image</label>
        <input id="share-file" name="image" type="file" accept="image/jpeg,image/png,image/webp" required>
        <button type="submit" class="btn btn-ghost btn-sm"><?= $share_image !== '' ? 'Replace' : 'Upload' ?></button>
      </form>
      <?php if ($share_image !== ''): ?>
        <form method="post" action="/admin/site-image/remove" data-confirm="Remove the share image?" data-confirm-ok="Remove">
          <?= $csrf->field() ?><input type="hidden" name="kind" value="share">
          <button type="submit" class="btn btn-text danger btn-sm">Remove</button>
        </form>
      <?php endif ?>
    </div>
  </div>
</section>

<section class="panel" id="security" aria-labelledby="s-security">
  <h2 id="s-security">Account and security</h2>
  <form class="form" method="post" action="/admin/password">
    <?= $csrf->field() ?>
    <?= $err('password') ?>
    <div class="grid-3">
      <div class="field">
        <label for="current_password">Current password</label>
        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
      </div>
      <div class="field">
        <label for="new_password">New password</label>
        <input id="new_password" name="new_password" type="password" autocomplete="new-password" required minlength="<?= e($min_password) ?>" aria-describedby="pw-help">
      </div>
      <div class="field">
        <label for="repeat_password">Repeat new password</label>
        <input id="repeat_password" name="repeat_password" type="password" autocomplete="new-password" required minlength="<?= e($min_password) ?>">
      </div>
    </div>
    <p class="help" id="pw-help">At least <?= e($min_password) ?> characters. Changing it signs out every other device.</p>
    <div class="form-actions"><button type="submit" class="btn btn-ghost">Change password</button></div>
  </form>

  <div class="devices">
    <div class="devices-head">
      <h3>Where you’re signed in <span class="muted">· <?= e(count($devices)) ?> <?= count($devices) === 1 ? 'device' : 'devices' ?></span></h3>
      <?php if ($others > 0): ?>
        <form method="post" action="/admin/devices/others/signout" data-confirm="Sign out all other devices?" data-confirm-text="They will need your password to sign in again." data-confirm-ok="Sign out">
          <?= $csrf->field() ?>
          <button type="submit" class="btn btn-ghost btn-sm">Sign out all other devices</button>
        </form>
      <?php endif ?>
    </div>
    <ul class="device-list">
      <?php foreach ($devices as $device): ?>
        <li>
          <span class="device-icon" aria-hidden="true"><?= $view::icon($device['phone'] ? 'phone' : 'desktop', 22) ?></span>
          <span class="device-text">
            <span class="device-name"><?= e($device['label']) ?><?php if ($device['current']): ?> <span class="badge badge-ok">This device</span><?php endif ?></span>
            <span class="muted small">
              <?= $device['current'] ? 'Signed in ' . e($view::timeAgo($device['created_at'])) : 'Last active ' . e($view::timeAgo($device['last_seen_at'])) ?>
              · IP <?= e($device['ip']) ?>
            </span>
          </span>
          <?php if (!$device['current']): ?>
            <form method="post" action="/admin/devices/<?= e($device['id']) ?>/signout">
              <?= $csrf->field() ?>
              <button type="submit" class="btn btn-ghost btn-sm" aria-label="Sign out <?= e($device['label']) ?>">Sign out</button>
            </form>
          <?php endif ?>
        </li>
      <?php endforeach ?>
    </ul>
    <p class="help">Not you? Sign that device out, then change your password. Each sign-in is also in the activity log.</p>
  </div>
</section>

<section class="panel" id="backup" aria-labelledby="s-backup">
  <h2 id="s-backup">Backup and restore</h2>
  <?php if (!$zip_available): ?>
    <p class="flash flash-error" role="alert">Backups need PHP’s zip extension, which is not installed on this server. Ask your host to enable it.</p>
  <?php endif ?>

  <p class="backup-status <?= $last_backup_at > 0 && time() - $last_backup_at < 30 * 86400 ? '' : 'is-stale' ?>">
    <?php if ($last_backup_at > 0): ?>
      Last backup downloaded <?= e($view::timeAgo($last_backup_at)) ?>.
    <?php else: ?>
      No backup downloaded yet. Download one now and keep it somewhere safe.
    <?php endif ?>
  </p>

  <form class="form" method="post" action="/admin/backup">
    <?= $csrf->field() ?>
    <h3>Download a backup</h3>
    <p class="help">A zip with your works, categories, settings, account, activity log and every original image.</p>
    <label class="check"><input type="checkbox" name="include_media" value="1">Also include the resized images</label>
    <p class="help indent">Bigger file, but nothing has to be rebuilt after restoring. Best when moving the site to a new server.</p>
    <?= $err('backup') ?>
    <div class="grid-3">
      <div class="field">
        <label for="backup_password">Confirm your password</label>
        <input id="backup_password" name="backup_password" type="password" autocomplete="current-password" required>
      </div>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary"<?= $zip_available ? '' : ' disabled' ?>>Download backup</button></div>
  </form>

  <form class="form restore-form" method="post" action="/admin/restore" enctype="multipart/form-data"
        data-confirm="Replace everything with this backup?"
        data-confirm-text="Your works, categories, settings and account will be replaced by the backup’s. A safety copy of the current site is kept in the storage folder. You will be signed out."
        data-confirm-ok="Restore">
    <?= $csrf->field() ?>
    <h3>Restore from a backup</h3>
    <p class="help">Uploads up to <?= e($upload_limit > 0 ? format_bytes($upload_limit) : 'the server’s limit') ?> work here. For bigger backups, run <code>php bin/restore.php your-backup.zip</code> on the server.</p>
    <?= $err('restore') ?>
    <div class="field">
      <label for="backup_file">Backup file (.zip)</label>
      <input id="backup_file" name="backup_file" type="file" accept=".zip,application/zip" required>
    </div>
    <div class="grid-3">
      <div class="field">
        <label for="restore_password">Confirm your password</label>
        <input id="restore_password" name="restore_password" type="password" autocomplete="current-password" required>
      </div>
    </div>
    <label class="check"><input type="checkbox" name="restore_confirm" value="1" required>I understand this replaces everything on the site</label>
    <div class="form-actions"><button type="submit" class="btn btn-danger"<?= $zip_available ? '' : ' disabled' ?>>Restore</button></div>
  </form>
</section>
