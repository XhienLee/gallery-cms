# The Gallery (gallery-cms)

A small, self-hosted portfolio CMS for one person who makes design, art and photography. The owner uploads and arranges work in `/admin`; visitors see every piece whole, never cropped, in fast responsive sizes.

Plain PHP 8.3, SQLite and GD. No framework, no build step, and no third-party code at runtime.

## Features

### Public site
- Home page that opens on featured work, with a short intro
- Gallery in **justified rows**: every row shares one height and each piece keeps its own aspect ratio, so nothing is cropped and pieces read in the order set in admin
- Categories with a filter (`/gallery?category=photography`); each category has its own mat colour
- Title, caption and alt text for every piece
- Lightbox: full screen, arrows, ← → keys, swipe on phones, Esc to close; focus goes back to the piece you opened, at the same scroll position
- Lazy loading and responsive `srcset` (about 400, 1000 and 2000 px WebP)
- About page and contact section (email link, or email link plus a form)
- SEO basics: page titles, meta descriptions, canonical URLs, Open Graph and Twitter card tags
- `/sitemap.xml` (with image entries for image search) and `/robots.txt` (keeps `/admin` out of search engines)
- Structured data (schema.org): you as a **Person** linked to your social profiles, each gallery as an **ImageGallery** of **ImageObject**s with title, caption and description
- A 404 page that links to the gallery, each category, About and Contact
- Site icon (favicon and phone home-screen icons) and a default 1200 × 630 share image, both fitted on a mat, never cropped
- Privacy page, edited in Settings, with a starter text that describes what the site actually does; linked in the footer and next to the contact form
- Optional cookieless visitor statistics with Plausible or Umami (cloud or self-hosted); the security policy allows only that one address, on public pages only, and no cookie banner is needed

### Admin (`/admin`)
- Owner sign-in with lockout
- Upload one or many images at once, with per-file progress; drag and drop or **Choose images**
- Edit title, caption, category and alt text. Alt text is recommended, not required: when it's empty, the title is used, and the piece shows a "No alt text" reminder in admin
- Reorder by dragging, or with up/down buttons for keyboards and phones; mark as featured; show or hide. These update in place without reloading the page
- Delete with a confirmation page
- Categories: add, rename, choose the mat colour, reorder, delete (only when empty), and open each category's page on the site
- Settings: site name, your name, intro, search description, About and privacy text, contact email and mode, up to 8 social links on any platform, site icon and share image
- Signed-in devices: see each session (browser, device, last active, IP) and sign out any of them
- Activity log of sign-ins, failed attempts, lockouts and every content or settings change, kept for 90 days
- Help page (`/admin/help`): a built-in guide to uploading, alt text, ordering, categories, settings, backups and recovering from a lockout, for handing the site over
- Backup and restore: download a zip of the database and every original, optionally with the resized images for moving servers; restore it from Settings or the command line

### Image processing
1. Size limit, then the type is read from the file's content with `finfo`, never from the name or the browser
2. The image is decoded to prove it's real; the pixel limit (40 MP by default) is checked
3. **EXIF rotation is applied first**, so phone photos come out upright
4. Re-encoded to WebP at about 400, 1000 and 2000 px (never upscaled). GD writes no metadata, so **all EXIF, GPS and camera data is removed** from public files
5. The original is kept privately in `storage/originals/` under a random name, so sizes can be remade later

### Security
- Argon2id password hashing (`password_hash`), with rehash on sign-in when settings change
- Lockout after 5 failed attempts for 15 minutes, per account and per IP; unknown emails are checked against a dummy hash so timing gives nothing away
- CSRF token on every form and every fetch request
- Session cookies are `HttpOnly`, `SameSite=Strict` and `Secure` on HTTPS (`__Host-` prefix); the session ID is regenerated at sign-in; every session is tied to a device record that can be revoked
- Upload checks: size limit, pixel limit, allowed types only, random filenames
- Uploads live where PHP can't run them (`public/media/.htaccess`; Nginx rule below)
- Every value printed through `e()`; strict Content-Security-Policy with no inline script or style (the only outside script allowed is the analytics host you choose, on public pages), plus `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` and HSTS on HTTPS
- Contact form: honeypot field and a per-IP rate limit (5 an hour by default)

## Requirements

- PHP 8.3 with `gd` (WebP, JPEG and PNG support), `pdo_sqlite`, `fileinfo`, `exif`, `mbstring` and `zip` (for backups)
- Apache or Nginx, with the document root set to `public/`
- For uploads, `upload_max_filesize` and `post_max_size` of at least 20M in `php.ini`
- For the contact form, a working `mail()` setup on the server
- Composer, only to run the tests

## Getting started

```bash
git clone https://github.com/XhienLee/gallery-cms.git
```

```bash
cd gallery-cms
```

```bash
php bin/setup.php --email=you@example.com
```

Setup creates `config.php` from `config.example.php`, builds the SQLite database with the default categories (Design, Art, Photography), and asks for the owner password (at least 8 characters).

Run it locally with PHP's built-in server:

```bash
php -d upload_max_filesize=25M -d post_max_size=30M -S 127.0.0.1:8000 -t public public/index.php
```

Then open http://127.0.0.1:8000 and sign in at http://127.0.0.1:8000/admin. For local HTTP, set `'cookie_secure' => false` in `config.php`.

To reset the owner password later (this also signs out every device):

```bash
php bin/setup.php --email=you@example.com --reset-password
```

## Configuration

Copy `config.example.php` to `config.php` (setup does this for you). Every key is optional:

| Key | Default | Meaning |
|---|---|---|
| `site_url` | `''` | Public address, used for canonical and share URLs |
| `storage_path` | `storage/` | Database and private originals. Keep outside the web root |
| `media_path` / `media_url` | `public/media` / `/media` | Generated WebP sizes |
| `upload_max_bytes` | 20 MB | Per-file limit |
| `upload_max_pixels` | 40,000,000 | Per-image pixel limit |
| `image_widths` | `[400, 1000, 2000]` | Sizes to generate |
| `webp_quality` | 82 | WebP quality, 0–100 |
| `login_max_attempts` / `login_window_seconds` | 5 / 900 | Lockout rule |
| `contact_max_per_hour` | 5 | Contact form limit per IP |
| `mail_from` | `no-reply@localhost` | Sender for contact form mail |
| `cookie_secure` | auto | `true` behind a TLS-terminating proxy |

## Backup and restore

**Settings → Backup and restore** downloads a zip after you confirm your password:

```
gallery-backup-2026-11-14-031500.zip
├── manifest.json      format version, date, counts, SHA-256 checksum of every file
├── database.sqlite    works, categories, settings, your account, activity log
├── originals/         every private original
└── media/             only with "Also include the resized images"
```

Without the resized images the zip is smaller, and they are remade from the originals after a restore. With them, nothing has to be rebuilt, which is best when moving to a new server. Signed-in devices and rate-limit counters are never included.

Restoring checks everything before changing anything: only expected file names (no `../` paths, no scripts), the unpacked size and free disk space, every checksum, and the database's integrity. The current site is then moved to `storage/pre-restore-<date>/` and the backup swapped in; if anything fails, the previous state is put back. Everyone is signed out afterwards, and you sign in with the password from the backup.

From the command line, for big sites or automatic backups:

```bash
php bin/backup.php --with-images --keep=7
```

```bash
php bin/restore.php storage/backups/gallery-backup-2026-11-14-031500.zip
```

A nightly cron entry, keeping the last 7: `15 3 * * * cd /path/to/gallery-cms && php bin/backup.php --keep=7`. Copy backups off the server as well.

## Sample content for previews

To show the site before real work exists (for example to a client):

```bash
php bin/demo.php
```

This adds 12 generated sample pieces across the three categories, captioned as samples and marked **Sample** in the admin. It refuses to run on a site that already has real work (`--force` overrides). Remove them with the **Remove sample content** button on Works, or:

```bash
php bin/demo.php --remove
```

Only pieces marked as samples are removed; real work is never touched.

## Updating

Replace the app files with the new version and open any page: pending database migrations run automatically, each one in a transaction, so a failed migration changes nothing. To run them on purpose right after deploying, or to check the version:

```bash
php bin/migrate.php --status
```

```bash
php bin/migrate.php
```

Backups record their database version. Restoring an older backup upgrades it; a backup from a newer version of the app is refused until the app is updated.

For developers: add a new numbered entry to `src/Migrations.php` for every schema change, and never edit one that has shipped.

## Deployment

Point the web server's document root at `public/`. Everything else (`src/`, `templates/`, `storage/`, `config.php`) stays outside it.

**Apache** works with the included `.htaccess` files: `public/.htaccess` routes requests to `index.php`, and `public/media/.htaccess` turns PHP off for uploads.

**Nginx**:

```nginx
server {
    root /var/www/gallery-cms/public;
    index index.php;
    client_max_body_size 25m;

    location /media/ {
        location ~ \.php$ { return 403; }
        try_files $uri =404;
        add_header X-Content-Type-Options nosniff;
        expires 30d;
    }

    location / {
        try_files $uri /index.php$is_args$args;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ \.php$ { return 404; }
}
```

Make `storage/` and `public/media/` writable by the PHP user, and serve the site over HTTPS. To back up, copy `storage/` (database and originals); the WebP sizes can be remade from the originals.

## Tests

```bash
composer install
```

```bash
composer test
```

The PHPUnit suite covers the upload checks (fake images, disguised PHP, wrong types, damaged files, size and pixel limits), the image pipeline (three sizes, no upscaling, all eight EXIF orientations, EXIF and GPS removal, transparency, regenerate and delete), sign-in (Argon2id, lockout and recovery, device revocation, password change), CSRF, escaping, social link validation, ordering and categories.

## Project layout

```
public/            Web root: index.php, assets, generated media (PHP disabled)
src/               Application code
  Controller/      Public site and admin
  Http/            Request, response and router
  Backup/          Backup and restore
  Image/           Upload validation and the image pipeline
  Security/        Sign-in, devices, CSRF and rate limits
templates/         Escaped PHP templates (public and admin/)
bin/setup.php      Database setup and owner account
bin/backup.php     Command-line backup (cron-friendly)
bin/restore.php    Command-line restore
bin/migrate.php    Show the database version and apply migrations
bin/demo.php       Add or remove sample content for previews
storage/           Database, private originals and sessions (not committed)
tests/             PHPUnit tests
```

## Roadmap (version 2)

- Publish to static: generate a static copy and upload it to Cloudflare Pages
- Multiple admin users with roles
- Project pages that group several images with a write-up
- Image focus point for better thumbnails

## License

[MIT](LICENSE)
