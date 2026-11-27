# SocialFlow — PHP Social Media Platform

A full-stack social media web app built with **PHP 8, MySQL/MariaDB, Bootstrap 5, jQuery and PHPMailer**: posts with media, likes, comments, follows, direct messages, notifications, user settings, and an admin panel with roles.

> **2026 security overhaul:** the original 2023 code had 222 audit findings (plaintext passwords, SQL injection, XSS, no CSRF, broken auth). All of them were fixed. See [AUDIT.md](AUDIT.md).

---

## Features

**Users:** registration with validation, login (email + password, optional Google OAuth), password reset by email OTP, profile with bio and avatar, posts (text, image or video, drafts), likes, comments, follow/unfollow, direct messages, notifications, privacy, language and auto-logout settings, change email/phone/password, delete account, and a feedback form.

**Admins:** dashboard stats, user management (suspend, block, delete), post moderation, feedback review, admin accounts with roles (**superadmin** > **editor** > **viewer**, where viewer is read-only), and an admin profile.

**Security:** hashed passwords (with automatic upgrade of old plaintext ones), prepared statements everywhere, output escaping, CSRF tokens, secure sessions, login throttling, safe uploads, `.htaccess` hardening, HTTPS redirect, and secrets kept out of git.

---

## Project layout

```
main/
  app.php              shared core: config, session, DB, CSRF, auth, uploads, helpers
  config.sample.php    copy to config.php and fill in (config.php is git-ignored)
  database.sql         import this into your database
  setup_admin.php      ONE-TIME: create the first superadmin, then delete this file
  index.php            landing page
  login.php / register.php / forget.php / logout.php / google_*.php / complete_profile.php
  feed.php / post.php / profile.php / search.php / messages.php / notifications.php / setting.php / feedback.php
  admin_*.php / control.php / review.php
  inc_*.php            page-group helpers
  uploads/             user uploads (scripts blocked by uploads/.htaccess)
  phpmailer/           PHPMailer library
```

---

## Run locally (XAMPP)

1. Copy the project to `C:\xampp\htdocs\php-social-media-main\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. In phpMyAdmin (http://localhost/phpmyadmin), create a database named `socialflow` (collation `utf8mb4_unicode_ci`). Select it, open **Import**, and import `main/database.sql`.
4. Copy `main/config.sample.php` to `main/config.php` and set:
   ```php
   define('APP_ENV', 'development');
   define('BASE_URL', 'http://localhost/php-social-media-main/main');
   define('DB_HOST', 'localhost'); define('DB_USER', 'root'); define('DB_PASS', ''); define('DB_NAME', 'socialflow');
   ```
5. Open http://localhost/php-social-media-main/main/setup_admin.php, create your superadmin, then **delete `setup_admin.php`**.
6. Open http://localhost/php-social-media-main/main/ and register a user.

---

## Deploy to InfinityFree (free hosting)

1. **Create the account and site:** sign up at infinityfree.com, then create a hosting account with a free subdomain such as `yoursite.infinityfreeapp.com`, or your own domain.
2. **Create the database:** in the Control Panel (VistaPanel), open **MySQL Databases** and create one, for example `socialflow`. Note the **MySQL host** (like `sqlXXX.infinityfree.com`, *not* localhost), the **username** (`if0_XXXXXXX`), the **database name** (`if0_XXXXXXX_socialflow`) and your **account password** (shown in the client area as "MySQL password").
3. **Import the schema:** open **phpMyAdmin** from the Control Panel, select the new database, then **Import** `main/database.sql`.
4. **Create the config:** on your PC, copy `main/config.sample.php` to `main/config.php` and fill in:
   - `APP_ENV` → `'production'`
   - `BASE_URL` → `'https://yoursite.infinityfreeapp.com'` (no trailing slash)
   - `DB_HOST` / `DB_USER` / `DB_PASS` / `DB_NAME` from step 2
   - SMTP: your Gmail address and a **Gmail App Password** (Google Account → Security → 2-Step Verification → App passwords). Without this, password reset emails won't send.
   - Google login (optional): in Google Cloud Console, create an OAuth Client ID (Web) with redirect URI `https://yoursite.infinityfreeapp.com/google_callback.php` and paste the client ID and secret. Leave both empty to hide Google login.
5. **Upload the files:** use the **Online File Manager** or FTP (FileZilla, using the FTP details in the client area). Upload the **contents of `main/`**, including `.htaccess`, `uploads/` and your `config.php`, into **`htdocs/`**. Delete InfinityFree's default `index2.html` if it is there.
6. **Turn on HTTPS:** in the client area, open **SSL Certificates** and request the free certificate, then wait for it to become active. The `.htaccess` file already redirects HTTP to HTTPS.
7. **Create your admin:** visit `https://yoursite.infinityfreeapp.com/setup_admin.php`, create the superadmin, then **delete `setup_admin.php`** in the File Manager.
8. **Check the site:** register a user, make a post with an image, and log in as admin.

**InfinityFree notes:** uploads are capped by `UPLOAD_MAX_BYTES` (5 MB by default; the host allows about 10 MB). PHP errors are hidden in production; check **Control Panel → Error Logs** if something fails. Free hosting adds a short browser security check on the first visit, which is normal.

### Migrating an old (2023) database

If you already have the old database with data, **do not** import `database.sql` over it, because it drops tables. Instead:
- Run `ALTER TABLE users MODIFY password VARCHAR(255) NULL; ALTER TABLE admins MODIFY password VARCHAR(255) NOT NULL;`
- Create the `login_attempts` table (copy its `CREATE TABLE` block from `database.sql`).
- Make sure `users.status` uses `'active'/'suspended'/'blocked'`.

Old plaintext passwords keep working and are converted to secure hashes automatically on each user's next login.

---

## Git: connect the downloaded ZIP to GitHub

If you downloaded the ZIP instead of cloning, run these in the project folder (PowerShell or Git Bash):

```bash
git init
git remote add origin https://github.com/Dishankcodes/php-social-media.git
git fetch origin
git reset --soft origin/main      # adopt GitHub's history; your files stay as they are
git branch -M main
git branch -u origin/main
git config core.autocrlf true     # Windows: avoid whole-file line-ending diffs
git status                         # review what changed
git add -A
git commit -m "Security overhaul"
git push origin main
```

`config.php` and `uploads/*` are in `.gitignore`, so your passwords and user files are never pushed. Always check `git status` before committing.

---

## Tech stack

| Technology | Purpose |
|---|---|
| PHP 8.x (mysqli, prepared statements) | Backend |
| MySQL / MariaDB (InnoDB, utf8mb4) | Database |
| Bootstrap 5 + Bootstrap Icons | UI |
| jQuery / Fetch API | AJAX |
| PHPMailer | SMTP email (OTP) |
