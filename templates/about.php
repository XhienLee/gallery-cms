<?php
/**
 * @var Gallery\View $view
 * @var Gallery\Settings $settings
 * @var list<array{platform: string, url: string}> $social
 * @var bool $show_form
 * @var bool $sent
 * @var array<string, string> $errors
 * @var array<string, string> $old
 * @var string $notice
 */
$owner = $settings->get('owner_name');
$email = $settings->get('contact_email');
$about = paragraphs($settings->get('about'));
$field = static fn (string $name): string => isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="c-' . $name . '-error"' : '';
?>
<section class="wrap about" aria-labelledby="about-h">
  <h1 id="about-h">About<?= $owner !== '' ? ' ' . e($owner) : '' ?></h1>
  <?php foreach ($about as $i => $paragraph): ?>
    <p class="<?= $i === 0 ? 'lede' : '' ?>"><?= nl2br(e($paragraph), false) ?></p>
  <?php endforeach ?>
</section>

<?php if ($email !== '' || $social !== []): ?>
<section id="contact" class="contact" aria-labelledby="contact-h">
  <div class="wrap contact-grid">
    <div class="contact-text">
      <h2 id="contact-h">Get in touch</h2>
      <?php if ($email !== ''): ?>
        <a class="contact-mail" href="mailto:<?= e($email) ?>"><?= $view::icon('mail', 22) ?><?= e($email) ?></a>
      <?php endif ?>
      <?php if ($social !== []): ?>
        <ul class="social" aria-label="Social links">
          <?php foreach ($social as $link): ?>
            <li><a href="<?= e($link['url']) ?>" rel="me noopener" target="_blank"><?= $view::platformIcon($link['platform']) ?><?= e($view::platformLabel($link['platform'])) ?></a></li>
          <?php endforeach ?>
        </ul>
      <?php endif ?>
    </div>

    <?php if ($show_form): ?>
      <div class="contact-card">
        <?php if ($sent): ?>
          <div role="status" class="sent">
            <h3>Message sent</h3>
            <p>Thanks for writing. It’s on its way.</p>
            <a href="/about#contact">Write another</a>
          </div>
        <?php else: ?>
          <form method="post" action="/contact" novalidate>
            <?= $csrf ?>
            <?php if ($notice !== ''): ?><p class="form-notice" role="alert"><?= e($notice) ?></p><?php endif ?>
            <div class="field">
              <label for="c-name">Name</label>
              <input id="c-name" name="name" type="text" autocomplete="name" required maxlength="100" value="<?= e($old['name']) ?>"<?= $field('name') ?>>
              <?php if (isset($errors['name'])): ?><p class="field-error" id="c-name-error"><?= e($errors['name']) ?></p><?php endif ?>
            </div>
            <div class="field">
              <label for="c-email">Email</label>
              <input id="c-email" name="email" type="email" autocomplete="email" required value="<?= e($old['email']) ?>"<?= $field('email') ?>>
              <?php if (isset($errors['email'])): ?><p class="field-error" id="c-email-error"><?= e($errors['email']) ?></p><?php endif ?>
            </div>
            <div class="field">
              <label for="c-message">Message</label>
              <textarea id="c-message" name="message" rows="6" required maxlength="5000"<?= $field('message') ?>><?= e($old['message']) ?></textarea>
              <?php if (isset($errors['message'])): ?><p class="field-error" id="c-message-error"><?= e($errors['message']) ?></p><?php endif ?>
            </div>
            <div class="hp" aria-hidden="true">
              <label for="c-website">Leave this empty</label>
              <input id="c-website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>
            <button type="submit" class="btn">Send message</button>
            <?php if ($settings->get('privacy') !== ''): ?>
              <p class="form-note">Your message is emailed to me and not stored on this site. <a href="/privacy">Privacy</a></p>
            <?php endif ?>
          </form>
        <?php endif ?>
      </div>
    <?php endif ?>
  </div>
</section>
<?php endif ?>
