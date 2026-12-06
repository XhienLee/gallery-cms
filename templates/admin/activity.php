<?php
/**
 * @var Gallery\View $view
 * @var list<array<string, mixed>> $entries
 * @var array<string, string> $kinds
 * @var string|null $kind
 */
$tone = static fn (string $event): string => match ($event) {
    'Locked' => 'bad',
    'Failed sign-in', 'Upload rejected' => 'warn',
    'Signed in', 'Uploaded', 'Password changed' => 'ok',
    default => 'neutral',
};
?>
<header class="page-head">
  <h1>Activity log</h1>
  <p class="muted">Every sign-in and admin change from the last 90 days. Read-only.</p>
</header>

<nav aria-label="Filter events">
  <ul class="pills">
    <li><a href="/admin/activity"<?= $kind === null ? ' aria-current="page"' : '' ?>>All</a></li>
    <?php foreach ($kinds as $key => $label): ?>
      <li><a href="/admin/activity?kind=<?= e($key) ?>"<?= $kind === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
    <?php endforeach ?>
  </ul>
</nav>

<?php if ($entries === []): ?>
  <p class="panel empty">Nothing logged yet.</p>
<?php else: ?>
  <div class="panel table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th scope="col">When</th>
          <th scope="col">Event</th>
          <th scope="col">Details</th>
          <th scope="col">IP address</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($entries as $entry): ?>
          <tr>
            <td class="nowrap num"><time datetime="<?= e(date('c', (int) $entry['at'])) ?>"><?= e(date('j M Y, H:i', (int) $entry['at'])) ?></time></td>
            <td class="nowrap"><span class="event"><span class="dot dot-<?= e($tone((string) $entry['event'])) ?>" aria-hidden="true"></span><?= e($entry['event']) ?></span></td>
            <td><?= e($entry['detail']) ?></td>
            <td class="nowrap mono"><?= e($entry['ip']) ?></td>
          </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <p class="muted small">Showing <?= e(count($entries)) ?> most recent <?= count($entries) === 1 ? 'event' : 'events' ?>.</p>
<?php endif ?>
