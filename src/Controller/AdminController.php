<?php

declare(strict_types=1);

namespace Gallery\Controller;

use Gallery\ActivityLog;
use Gallery\App;
use Gallery\Categories;
use Gallery\Http\Request;
use Gallery\Http\Response;
use Gallery\Http\Router;
use Gallery\Backup\BackupException;
use Gallery\Image\UploadException;
use Gallery\Security\Auth;
use Gallery\Settings;
use Gallery\Works;

final class AdminController
{
    /** @var array{id: int, email: string, device: string}|null */
    private ?array $user = null;

    public function __construct(private readonly App $app)
    {
    }

    public function routes(Router $router): void
    {
        $router->add('GET', '/admin', fn (Request $r): Response => $this->guard($r, fn () => Response::redirect('/admin/works')));
        $router->add('GET', '/admin/login', $this->loginForm(...));
        $router->add('POST', '/admin/login', $this->login(...));
        $router->add('POST', '/admin/logout', $this->logout(...));

        $protected = [
            ['GET', '/admin/works', 'works'],
            ['POST', '/admin/works/upload', 'upload'],
            ['POST', '/admin/works/reorder', 'reorder'],
            ['POST', '/admin/works/{id}/move', 'moveWork'],
            ['POST', '/admin/works/{id}/feature', 'feature'],
            ['POST', '/admin/works/{id}/visibility', 'visibility'],
            ['GET', '/admin/works/{id}/edit', 'editForm'],
            ['POST', '/admin/works/{id}/edit', 'edit'],
            ['POST', '/admin/works/{id}/regenerate', 'regenerate'],
            ['GET', '/admin/works/{id}/delete', 'deleteForm'],
            ['POST', '/admin/works/{id}/delete', 'delete'],
            ['GET', '/admin/categories', 'categories'],
            ['POST', '/admin/categories', 'addCategory'],
            ['POST', '/admin/categories/{id}', 'updateCategory'],
            ['POST', '/admin/categories/{id}/move', 'moveCategory'],
            ['POST', '/admin/categories/{id}/delete', 'deleteCategory'],
            ['GET', '/admin/settings', 'settings'],
            ['POST', '/admin/settings', 'saveSettings'],
            ['POST', '/admin/password', 'password'],
            ['POST', '/admin/devices/others/signout', 'signOutOthers'],
            ['POST', '/admin/devices/{token}/signout', 'signOutDevice'],
            ['GET', '/admin/activity', 'activity'],
            ['POST', '/admin/backup', 'downloadBackup'],
            ['POST', '/admin/restore', 'restoreBackup'],
            ['POST', '/admin/site-image', 'uploadSiteImage'],
            ['POST', '/admin/site-image/remove', 'removeSiteImage'],
            ['GET', '/admin/help', 'help'],
            ['POST', '/admin/demo/remove', 'removeDemo'],
        ];
        foreach ($protected as [$method, $pattern, $action]) {
            $router->add($method, $pattern, fn (Request $r, string ...$p): Response => $this->guard($r, fn () => $this->{$action}($r, ...$p)));
        }
    }

    // ---------------------------------------------------------------- sign-in

    public function loginForm(Request $request): Response
    {
        if ($this->app->auth()->user() !== null) {
            return Response::redirect('/admin/works');
        }
        return $this->loginPage(['email' => '', 'error' => '', 'locked' => false]);
    }

    public function login(Request $request): Response
    {
        $email = trim($request->input('email'));
        $result = $this->app->auth()->attempt($email, $request->input('password'), $request->ip(), $request->userAgent());
        if ($result['ok']) {
            $this->app->csrf()->rotate();
            return Response::redirect('/admin/works');
        }
        if ($result['locked']) {
            $minutes = max(1, (int) ceil($result['retry_after'] / 60));
            return $this->loginPage([
                'email' => $email,
                'locked' => true,
                'error' => 'Too many attempts. Sign-in is locked for ' . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.'),
            ], 429);
        }
        $left = $result['remaining'];
        return $this->loginPage([
            'email' => $email,
            'locked' => false,
            'error' => 'Email or password is wrong. ' . $left . ($left === 1 ? ' attempt' : ' attempts') . ' left before sign-in is locked.',
        ], 422);
    }

    public function logout(Request $request): Response
    {
        $this->app->auth()->logout();
        return Response::redirect('/admin/login');
    }

    // ---------------------------------------------------------------- works

    public function works(Request $request): Response
    {
        return $this->page('works', 'Works', [
            'works' => $this->app->works->all(),
            'demo_count' => count(array_filter($this->app->works->all(), static fn (array $w): bool => $w['is_demo'])),
            'counts' => $this->app->works->counts(),
            'max_mb' => (int) round((int) $this->app->config['upload_max_bytes'] / 1048576),
            'max_mp' => intdiv((int) $this->app->config['upload_max_pixels'], 1_000_000),
        ]);
    }

    public function upload(Request $request): Response
    {
        $files = array_merge($request->uploadedFiles('file'), $request->uploadedFiles('files'));
        if ($files === []) {
            return $this->respond($request, false, 'Choose at least one image.', '/admin/works');
        }

        $saved = [];
        $rejected = [];
        foreach ($files as $file) {
            $name = mb_substr(basename($file['name']), 0, 120);
            try {
                $info = $this->app->validator->validate($file);
                $image = $this->app->images->store($file['tmp_name'], $info['mime']);
                $this->app->works->create($image, self::titleFromFilename($name), null);
                $saved[] = $name;
                $this->app->log->add('content', 'Uploaded', '“' . $name . '” · ' . count($image['sizes']) . ' sizes', $request->ip());
            } catch (UploadException $e) {
                $rejected[] = $name . ': ' . $e->getMessage();
                $this->app->log->add('content', 'Upload rejected', '“' . $name . '” · ' . $e->getMessage(), $request->ip());
            }
        }

        if ($request->wantsJson()) {
            $ok = $saved !== [];
            return Response::json([
                'ok' => $ok,
                'message' => $ok ? 'Ready · sizes made · location and camera data removed' : preg_replace('/^.*?: /', '', $rejected[0] ?? 'Rejected.'),
            ], $ok ? 200 : 422);
        }

        if ($saved !== []) {
            $this->app->flash(count($saved) . ' of ' . count($files) . ' uploaded. New pieces start hidden; show them when they are ready.');
        }
        foreach ($rejected as $message) {
            $this->app->flash($message, 'error');
        }
        return Response::redirect('/admin/works');
    }

    public function reorder(Request $request): Response
    {
        $raw = $request->input('ids');
        $ids = array_values(array_filter(array_map('intval', explode(',', $raw)), static fn (int $id): bool => $id > 0));
        $this->app->works->reorder($ids);
        $this->app->log->add('content', 'Reordered', 'Works order changed', $request->ip());
        return $this->respond($request, true, 'Order saved', '/admin/works');
    }

    public function moveWork(Request $request, string $id): Response
    {
        $moved = $this->app->works->move((int) $id, $request->input('direction') === 'up' ? -1 : 1);
        if ($moved) {
            $this->app->log->add('content', 'Reordered', 'Works order changed', $request->ip());
        }
        return $this->respond($request, $moved, $moved ? 'Order saved' : 'It is already at the end of the list.', '/admin/works#work-' . (int) $id);
    }

    public function feature(Request $request, string $id): Response
    {
        $work = $this->app->works->find((int) $id);
        if ($work === null) {
            return $this->missing($request);
        }
        $on = $request->input('featured') === '1';
        $this->app->works->setFeatured((int) $id, $on);
        $this->app->log->add('content', $on ? 'Featured' : 'Unfeatured', '“' . $work['title'] . '”', $request->ip());
        return $this->respond($request, true, $on ? 'Featured on the home page' : 'Removed from featured', '/admin/works#work-' . (int) $id, ['featured' => $on]);
    }

    public function visibility(Request $request, string $id): Response
    {
        $work = $this->app->works->find((int) $id);
        if ($work === null) {
            return $this->missing($request);
        }
        $on = $request->input('visible') === '1';
        $error = $this->app->works->setVisible((int) $id, $on);
        if ($error !== null) {
            return $this->respond($request, false, $error, '/admin/works#work-' . (int) $id);
        }
        $this->app->log->add('content', $on ? 'Shown' : 'Hidden', '“' . $work['title'] . '”', $request->ip());
        $message = $on ? 'Now visible on the site' : 'Hidden from the site';
        if ($on && trim((string) $work['alt']) === '') {
            $message = 'Now visible. It has no alt text yet, so screen readers will hear its title.';
        }
        return $this->respond($request, true, $message, '/admin/works#work-' . (int) $id, ['visible' => $on]);
    }

    public function editForm(Request $request, string $id): Response
    {
        $work = $this->app->works->find((int) $id);
        if ($work === null) {
            return $this->missing($request);
        }
        return $this->page('edit', 'Edit piece', [
            'work' => $work,
            'categories' => $this->app->categories->all(),
            'error' => '',
            'old' => null,
        ]);
    }

    public function edit(Request $request, string $id): Response
    {
        $work = $this->app->works->find((int) $id);
        if ($work === null) {
            return $this->missing($request);
        }
        $categoryId = (int) $request->input('category_id');
        $data = [
            'title' => $request->input('title'),
            'caption' => $request->input('caption'),
            'alt' => $request->input('alt'),
            'category_id' => $categoryId > 0 && $this->app->categories->find($categoryId) !== null ? $categoryId : null,
            'featured' => $request->checked('featured'),
            'visible' => $request->checked('visible'),
        ];
        $error = $this->app->works->update((int) $id, $data);
        if ($error !== null) {
            return $this->page('edit', 'Edit piece', [
                'work' => $work,
                'categories' => $this->app->categories->all(),
                'error' => $error,
                'old' => $data,
            ], 422);
        }
        $this->app->log->add('content', 'Edited', '“' . trim($data['title']) . '”', $request->ip());
        $this->app->flash('Saved “' . trim($data['title']) . '”');
        return Response::redirect('/admin/works#work-' . (int) $id);
    }

    public function regenerate(Request $request, string $id): Response
    {
        $work = $this->app->works->find((int) $id);
        if ($work === null) {
            return $this->missing($request);
        }
        try {
            $result = $this->app->images->regenerate((string) $work['file_key'], (string) $work['original_ext'], $work['sizes']);
            $this->app->works->updateImage((int) $id, $result['width'], $result['height'], $result['sizes']);
            $this->app->log->add('content', 'Sizes remade', '“' . $work['title'] . '”', $request->ip());
            $this->app->flash('Sizes remade from the original');
        } catch (UploadException $e) {
            $this->app->flash($e->getMessage(), 'error');
        }
        return Response::redirect('/admin/works/' . (int) $id . '/edit');
    }

    public function deleteForm(Request $request, string $id): Response
    {
        $work = $this->app->works->find((int) $id);
        if ($work === null) {
            return $this->missing($request);
        }
        return $this->page('delete', 'Delete piece', ['work' => $work]);
    }

    public function delete(Request $request, string $id): Response
    {
        $work = $this->app->works->find((int) $id);
        if ($work === null) {
            return $this->missing($request);
        }
        $this->app->images->delete((string) $work['file_key'], (string) $work['original_ext'], $work['sizes']);
        $this->app->works->delete((int) $id);
        $this->app->log->add('content', 'Deleted', '“' . $work['title'] . '” · sizes and original removed', $request->ip());
        if ($request->wantsJson()) {
            return Response::json(['ok' => true, 'message' => 'Deleted “' . $work['title'] . '”', 'counts' => $this->app->works->counts()]);
        }
        $this->app->flash('Deleted “' . $work['title'] . '”');
        return Response::redirect('/admin/works');
    }

    // ---------------------------------------------------------------- categories

    public function categories(Request $request, string $error = '', string $newName = ''): Response
    {
        return $this->page('categories', 'Categories', [
            'categories' => $this->app->categories->all(),
            'error' => $error,
            'new_name' => $newName,
        ], $error === '' ? 200 : 422);
    }

    public function addCategory(Request $request): Response
    {
        $name = trim($request->input('name'));
        $error = $this->app->categories->add($name, $request->input('mat', 'grey'));
        if ($error !== null) {
            return $this->categories($request, $error, $name);
        }
        $this->app->log->add('content', 'Category added', '“' . $name . '”', $request->ip());
        $this->app->flash('Added “' . $name . '”');
        return Response::redirect('/admin/categories');
    }

    public function updateCategory(Request $request, string $id): Response
    {
        $category = $this->app->categories->find((int) $id);
        if ($category === null) {
            return $this->missing($request);
        }
        $name = trim($request->input('name'));
        $error = $this->app->categories->update((int) $id, $name, $request->input('mat', 'grey'));
        if ($error !== null) {
            return $this->categories($request, $error);
        }
        $this->app->log->add('content', 'Category changed', '“' . $category['name'] . '” → “' . $name . '”', $request->ip());
        $this->app->flash('Saved “' . $name . '”');
        return Response::redirect('/admin/categories');
    }

    public function moveCategory(Request $request, string $id): Response
    {
        $this->app->categories->move((int) $id, $request->input('direction') === 'up' ? -1 : 1);
        return $this->respond($request, true, 'Order saved', '/admin/categories');
    }

    public function deleteCategory(Request $request, string $id): Response
    {
        $category = $this->app->categories->find((int) $id);
        if ($category === null) {
            return $this->missing($request);
        }
        $error = $this->app->categories->delete((int) $id);
        if ($error !== null) {
            $this->app->flash($error, 'error');
        } else {
            $this->app->log->add('content', 'Category deleted', '“' . $category['name'] . '”', $request->ip());
            $this->app->flash('Deleted “' . $category['name'] . '”');
        }
        return Response::redirect('/admin/categories');
    }

    // ---------------------------------------------------------------- settings

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed>|null $old
     */
    public function settings(Request $request, array $errors = [], ?array $old = null): Response
    {
        $user = $this->user();
        return $this->page('settings', 'Settings', [
            'values' => $old ?? $this->app->settings->all(),
            'links' => $old['links'] ?? $this->app->settings->socialLinks(),
            'platforms' => Settings::PLATFORMS,
            'max_links' => Settings::MAX_SOCIAL_LINKS,
            'devices' => $this->app->auth()->devices($user['id'], $user['device']),
            'errors' => $errors,
            'min_password' => Auth::MIN_PASSWORD_LENGTH,
            'last_backup_at' => (int) $this->app->settings->get('last_backup_at'),
            'upload_limit' => self::uploadLimitBytes(),
            'zip_available' => class_exists(\ZipArchive::class),
            'icon' => $this->app->settings->get('icon'),
            'share_image' => $this->app->settings->get('share_image'),
            'media_url' => rtrim((string) $this->app->config['media_url'], '/'),
            'privacy_starter' => $this->privacyStarter(),
        ], $errors === [] ? 200 : 422);
    }

    public function saveSettings(Request $request): Response
    {
        $values = [
            'site_name' => trim($request->input('site_name')),
            'owner_name' => trim($request->input('owner_name')),
            'intro' => trim($request->input('intro')),
            'search_description' => trim($request->input('search_description')),
            'about' => trim($request->input('about')),
            'contact_email' => trim($request->input('contact_email')),
            'contact_mode' => $request->input('contact_mode') === 'email' ? 'email' : 'form',
            'privacy' => trim($request->input('privacy')),
            'analytics_provider' => isset(Settings::ANALYTICS[$request->input('analytics_provider')]) ? $request->input('analytics_provider') : '',
            'analytics_site' => trim($request->input('analytics_site')),
            'analytics_host' => trim($request->input('analytics_host')),
        ];

        $platforms = is_array($request->post['link_platform'] ?? null) ? $request->post['link_platform'] : [];
        $urls = is_array($request->post['link_url'] ?? null) ? $request->post['link_url'] : [];
        $rows = [];
        foreach ($urls as $i => $url) {
            $rows[] = ['platform' => is_string($platforms[$i] ?? null) ? $platforms[$i] : '', 'url' => is_string($url) ? trim($url) : ''];
        }

        $errors = [];
        if ($values['site_name'] === '' || mb_strlen($values['site_name']) > 80) {
            $errors['site_name'] = 'Give the site a name of up to 80 characters.';
        }
        foreach (['owner_name' => 80, 'intro' => 500, 'search_description' => 200, 'about' => 5000, 'privacy' => 20000] as $key => $max) {
            if (mb_strlen($values[$key]) > $max) {
                $errors[$key] = 'Keep this under ' . number_format($max) . ' characters.';
            }
        }
        if ($values['contact_email'] !== '' && filter_var($values['contact_email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['contact_email'] = 'That email address does not look complete.';
        }
        if ($values['analytics_provider'] !== '') {
            $siteError = Settings::analyticsSiteError($values['analytics_provider'], $values['analytics_site']);
            if ($siteError !== null) {
                $errors['analytics_site'] = $siteError;
            }
            if ($values['analytics_host'] !== '') {
                $host = Settings::normaliseHost($values['analytics_host']);
                if ($host === null) {
                    $errors['analytics_host'] = 'Enter just the server name, for example stats.example.com.';
                } else {
                    $values['analytics_host'] = $host === Settings::ANALYTICS[$values['analytics_provider']]['host'] ? '' : $host;
                }
            }
        } else {
            $values['analytics_site'] = '';
            $values['analytics_host'] = '';
        }
        foreach ($rows as $row) {
            if ($row['url'] !== '' && !Settings::isHttpsUrl($row['url'])) {
                $errors['links'] = 'Social links must be full addresses starting with https://.';
                break;
            }
        }

        if ($errors !== []) {
            $old = $values;
            $old['links'] = array_values(array_filter($rows, static fn (array $r): bool => $r['url'] !== ''));
            return $this->settings($request, $errors, $old);
        }

        $values['social_links'] = json_encode(Settings::cleanSocialLinks($rows), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $this->app->settings->save($values);
        $this->app->log->add('settings', 'Settings changed', 'Site, about, contact or social links', $request->ip());
        $this->app->flash('Settings saved');
        return Response::redirect('/admin/settings');
    }

    public function password(Request $request): Response
    {
        $user = $this->user();
        $error = $this->app->auth()->changePassword(
            $user['id'],
            $request->input('current_password'),
            $request->input('new_password'),
            $request->input('repeat_password'),
            $user['device'],
        );
        if ($error !== null) {
            return $this->settings($request, ['password' => $error]);
        }
        $this->app->log->add('settings', 'Password changed', 'Other devices signed out', $request->ip());
        $this->app->flash('Password changed. Other devices were signed out.');
        return Response::redirect('/admin/settings#security');
    }

    public function signOutDevice(Request $request, string $token): Response
    {
        $user = $this->user();
        if (hash_equals($user['device'], $token)) {
            $this->app->auth()->logout();
            return Response::redirect('/admin/login');
        }
        $label = $this->app->auth()->revoke($user['id'], $token);
        if ($label !== null) {
            $this->app->log->add('signin', 'Device signed out', $label, $request->ip());
            $this->app->flash('Signed out ' . $label);
        }
        return Response::redirect('/admin/settings#security');
    }

    public function signOutOthers(Request $request): Response
    {
        $user = $this->user();
        $count = $this->app->auth()->revokeOthers($user['id'], $user['device']);
        $this->app->log->add('signin', 'Devices signed out', $count . ' other ' . ($count === 1 ? 'device' : 'devices'), $request->ip());
        $this->app->flash('Signed out ' . $count . ' other ' . ($count === 1 ? 'device' : 'devices'));
        return Response::redirect('/admin/settings#security');
    }

    // ---------------------------------------------------------------- backup and restore

    public function downloadBackup(Request $request): Response
    {
        $user = $this->user();
        if (!$this->app->auth()->confirmPassword($user['id'], $request->input('backup_password'), $request->ip())) {
            return $this->settings($request, ['backup' => 'That password is not right. Enter the password you sign in with.']);
        }
        $withImages = $request->checked('include_media');
        try {
            $path = $this->app->backup()->create($withImages);
        } catch (BackupException $e) {
            return $this->settings($request, ['backup' => $e->getMessage()]);
        }
        $this->app->settings->save(['last_backup_at' => (string) time()]);
        $this->app->log->add('settings', 'Backup downloaded', ($withImages ? 'With image sizes' : 'Without image sizes') . ' · ' . format_bytes((int) filesize($path)), $request->ip());
        return Response::download($path, basename($path));
    }

    public function restoreBackup(Request $request): Response
    {
        $user = $this->user();
        if (!$request->checked('restore_confirm')) {
            return $this->settings($request, ['restore' => 'Tick the box to confirm that the backup should replace everything on the site.']);
        }
        if (!$this->app->auth()->confirmPassword($user['id'], $request->input('restore_password'), $request->ip())) {
            return $this->settings($request, ['restore' => 'That password is not right. Enter the password you sign in with.']);
        }
        $files = $request->uploadedFiles('backup_file');
        if (count($files) !== 1) {
            return $this->settings($request, ['restore' => 'Choose one backup file (.zip).']);
        }
        $file = $files[0];
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return $this->settings($request, ['restore' => 'That backup is larger than this server accepts as an upload. Restore it from the command line instead: php bin/restore.php your-backup.zip']);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return $this->settings($request, ['restore' => 'The upload did not finish. Try again.']);
        }

        $dir = rtrim((string) $this->app->config['storage_path'], '/') . '/restore-uploads';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $upload = $dir . '/' . bin2hex(random_bytes(12)) . '.zip';
        if (!move_uploaded_file($file['tmp_name'], $upload)) {
            return $this->settings($request, ['restore' => 'The backup could not be saved for checking. Check that the storage folder is writable.']);
        }

        try {
            $result = $this->app->backup()->restore($upload);
        } catch (BackupException $e) {
            return $this->settings($request, ['restore' => $e->getMessage()]);
        } finally {
            @unlink($upload);
        }

        $detail = $result['works'] . ' works · ' . ($result['media_included'] ? 'image sizes included' : $result['regenerated'] . ' image sizes remade');
        if ($result['missing'] !== []) {
            $detail .= ' · ' . count($result['missing']) . ' originals missing';
        }
        // The restored database replaced the activity log, so this lands in the restored one.
        $this->app->log->add('settings', 'Restored from backup', $detail, $request->ip());
        $this->app->auth()->logout();

        $message = 'Restored from backup: ' . $detail . '. Sign in with the password that was current when the backup was made.';
        if ($result['missing'] !== []) {
            $message .= ' These pieces have no original, so their images could not be remade: ' . implode(', ', array_slice($result['missing'], 0, 10)) . '.';
        }
        $this->app->flash($message);
        return Response::redirect('/admin/login');
    }

    // ---------------------------------------------------------------- site icon and share image

    public function uploadSiteImage(Request $request): Response
    {
        $kind = $request->input('kind') === 'share' ? 'share' : 'icon';
        $key = $kind === 'icon' ? 'icon' : 'share_image';
        $label = $kind === 'icon' ? 'Site icon' : 'Share image';
        $files = $request->uploadedFiles('image');
        if (count($files) !== 1) {
            return $this->settings($request, [$key => 'Choose one image.']);
        }
        try {
            $info = $this->app->validator->validate($files[0]);
            $ref = $this->app->siteAssets->store($kind, $files[0]['tmp_name'], $info['mime']);
        } catch (UploadException $e) {
            return $this->settings($request, [$key => $e->getMessage()]);
        }
        $old = $this->app->settings->get($key);
        $this->app->settings->save([$key => $ref]);
        if ($old !== '') {
            try {
                $this->app->siteAssets->delete($old);
            } catch (UploadException) {
            }
        }
        $this->app->log->add('settings', $label . ' changed', $info['width'] . ' × ' . $info['height'] . ' px', $request->ip());
        $message = $label . ' saved';
        if ($kind === 'icon' && min($info['width'], $info['height']) < 512) {
            $message .= '. It is smaller than 512 px, so it may look soft on phone home screens.';
        }
        $this->app->flash($message);
        return Response::redirect('/admin/settings#site-images');
    }

    public function removeSiteImage(Request $request): Response
    {
        $key = $request->input('kind') === 'share' ? 'share_image' : 'icon';
        $ref = $this->app->settings->get($key);
        if ($ref !== '') {
            try {
                $this->app->siteAssets->delete($ref);
            } catch (UploadException) {
            }
            $this->app->settings->save([$key => '']);
            $this->app->log->add('settings', ($key === 'icon' ? 'Site icon' : 'Share image') . ' removed', '', $request->ip());
            $this->app->flash($key === 'icon' ? 'Site icon removed' : 'Share image removed');
        }
        return Response::redirect('/admin/settings#site-images');
    }

    /**
     * Starter text for the privacy page, filled in with what the site really does.
     */
    private function privacyStarter(): string
    {
        $s = $this->app->settings;
        $name = $s->get('owner_name') !== '' ? $s->get('owner_name') : '[Your name]';
        $email = $s->get('contact_email') !== '' ? $s->get('contact_email') : '[your email]';
        $analytics = $s->analytics();
        $stats = $analytics === null
            ? ''
            : "\n\nVisits are counted with " . $analytics['name'] . ', which does not use cookies and does not collect personal information. It records which pages are viewed, the referring site, and the browser, device type and country, without identifying you.';
        return <<<TEXT
            # Who runs this site
            This website belongs to {$name}. You can reach me at {$email}.

            # What this site collects
            This site does not use advertising or tracking cookies. When you send a message through the contact form, a cookie is set only to protect the form from forgery. It is deleted when you close your browser.

            Like most websites, the server may keep access logs (IP address, browser and pages visited) for security. [Check with your host how long they keep these.]{$stats}

            # The contact form
            When you use the contact form, your name, email address and message are sent to me by email. They are not stored on this website. To limit spam, your IP address is kept for up to 24 hours.

            # Your rights
            You can ask me what personal information I hold about you, and ask me to correct or delete it, by emailing {$email}.

            # Changes
            Last updated: [date].
            TEXT;
    }

    public function removeDemo(Request $request): Response
    {
        $removed = $this->app->demo()->remove();
        if ($removed > 0) {
            $this->app->log->add('content', 'Sample content removed', $removed . ' sample pieces and their images', $request->ip());
            $this->app->flash('Removed ' . $removed . ' sample ' . ($removed === 1 ? 'piece' : 'pieces') . '. Your own work was not touched.');
        }
        return Response::redirect('/admin/works');
    }

    // ---------------------------------------------------------------- help

    public function help(Request $request): Response
    {
        return $this->page('help', 'Help', [
            'max_mb' => (int) round((int) $this->app->config['upload_max_bytes'] / 1048576),
            'max_mp' => intdiv((int) $this->app->config['upload_max_pixels'], 1_000_000),
            'widths' => array_map('intval', (array) $this->app->config['image_widths']),
            'attempts' => (int) $this->app->config['login_max_attempts'],
            'lock_minutes' => (int) ceil((int) $this->app->config['login_window_seconds'] / 60),
            'last_backup_at' => (int) $this->app->settings->get('last_backup_at'),
            'site_url' => $this->app->baseUrl($request),
        ]);
    }

    // ---------------------------------------------------------------- activity

    public function activity(Request $request): Response
    {
        $kind = $request->query('kind');
        $kind = isset(ActivityLog::KINDS[$kind]) ? $kind : null;
        $this->app->log->prune();
        $this->app->throttle->prune();
        return $this->page('activity', 'Activity log', [
            'entries' => $this->app->log->recent($kind),
            'kinds' => ActivityLog::KINDS,
            'kind' => $kind,
        ]);
    }

    // ---------------------------------------------------------------- helpers

    public static function uploadLimitBytes(): int
    {
        $parse = static function (string $value): int {
            $value = trim($value);
            $number = (int) $value;
            return match (strtolower(substr($value, -1))) {
                'g' => $number * 1024 ** 3,
                'm' => $number * 1024 ** 2,
                'k' => $number * 1024,
                default => $number,
            };
        };
        $limits = array_filter([$parse((string) ini_get('upload_max_filesize')), $parse((string) ini_get('post_max_size'))], static fn (int $b): bool => $b > 0);
        return $limits === [] ? 0 : min($limits);
    }

    public static function titleFromFilename(string $filename): string
    {
        $title = (string) preg_replace('/[_\-.]+/', ' ', pathinfo($filename, PATHINFO_FILENAME));
        $title = trim((string) preg_replace('/\s+/', ' ', $title));
        return $title === '' ? 'Untitled' : mb_substr($title, 0, Works::MAX_TITLE);
    }

    /**
     * @param callable(): Response $next
     */
    private function guard(Request $request, callable $next): Response
    {
        $this->user = $this->app->auth()->user();
        if ($this->user === null) {
            if ($request->wantsJson()) {
                return Response::json(['ok' => false, 'message' => 'You were signed out. Sign in again.'], 401);
            }
            return Response::redirect('/admin/login');
        }
        return $next();
    }

    /**
     * @return array{id: int, email: string, device: string}
     */
    private function user(): array
    {
        return $this->user ?? throw new \LogicException('Not signed in');
    }

    /**
     * @param array<string, mixed> $extra Extra state for JSON callers, such as the new toggle value.
     */
    private function respond(Request $request, bool $ok, string $message, string $redirect, array $extra = []): Response
    {
        if ($request->wantsJson()) {
            $counts = str_starts_with($redirect, '/admin/works') ? ['counts' => $this->app->works->counts()] : [];
            return Response::json(['ok' => $ok, 'message' => $message] + $extra + $counts, $ok ? 200 : 422);
        }
        $this->app->flash($message, $ok ? 'ok' : 'error');
        return Response::redirect($redirect);
    }

    private function missing(Request $request): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['ok' => false, 'message' => 'That item no longer exists.'], 404);
        }
        $this->app->flash('That item no longer exists.', 'error');
        return Response::redirect('/admin/works');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function page(string $template, string $title, array $data, int $status = 200): Response
    {
        $data += [
            'title' => $title . ' · Admin',
            'heading' => $title,
            'user' => $this->user(),
            'csrf' => $this->app->csrf(),
            'flash' => $this->app->takeFlash(),
            'mats' => Categories::MATS,
        ];
        return Response::html($this->app->view->page('admin/layout', 'admin/' . $template, $data), $status);
    }

    /**
     * @param array{email: string, error: string, locked: bool} $data
     */
    private function loginPage(array $data, int $status = 200): Response
    {
        return Response::html($this->app->view->render('admin/login', $data + [
            'csrf' => $this->app->csrf(),
            'title' => 'Sign in · Admin',
            'flash' => $this->app->takeFlash(),
        ]), $status);
    }
}
