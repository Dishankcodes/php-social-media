# SocialFlow

A social media web app written in plain **PHP 8 + MySQL**, with no framework and no Composer, so it runs on any shared host, including free **InfinityFree** hosting.

Users can post text, images and videos, like and comment, follow each other, chat, and get notifications. Admins get a dashboard with moderation tools and role-based access.

![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4) ![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-InnoDB%20utf8mb4-00758f) ![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952b3)

---

## Features

**For users**
- Sign up and log in with email + password, or Google (optional)
- Password reset with a 6-digit code sent by email
- Profile with photo and bio, and follower/following lists
- Posts with an image or video, saved drafts, likes, comments and share links
- Search people and follow/unfollow
- Direct messages
- Notifications for likes, comments, follows and messages
- Settings: change password, email or phone, privacy (public/private), auto-logout, delete account
- Feedback form

**For admins**
- Dashboard with stats
- User management: view, suspend, block, delete
- Post moderation: publish, unpublish, delete
- Feedback review
- Admin accounts with three roles: **superadmin** (everything), **editor** (moderate), **viewer** (read-only)

**Security**
- Hashed passwords; old plain-text passwords are upgraded automatically on next login
- Prepared SQL statements everywhere
- Output escaping against XSS
- CSRF tokens on every form and AJAX call
- Secure session cookies, regenerated on login
- Login rate limiting
- Upload checks: file type and size, random file names, no script execution in `uploads/`
- `includes/` (config and libraries) blocked from the web
- HTTPS redirect

---

## Folder structure

```
php-social-media/
├── htdocs/                  ← everything the web server serves (upload THIS folder's contents)
│   ├── index.php            landing page
│   ├── about.php  help.php  contact.php  privacy.php  terms.php   public pages
│   ├── sitemap.php  robots.txt  .well-known/security.txt
│   ├── styleguide.php       living component catalogue (works only when APP_ENV is 'development')
│   ├── .htaccess            HTTPS redirect, 301s from the old page names, security headers, caching
│   ├── auth/                signing in and out
│   │   ├── login.php  register.php  forgot-password.php  logout.php
│   │   └── google-login.php  google-callback.php  complete-profile.php
│   ├── user/                pages for signed-in members
│   │   ├── feed.php  post.php  profile.php  search.php
│   │   └── messages.php  notifications.php  settings.php  feedback.php
│   ├── admin/               admin panel
│   │   ├── index.php (dashboard)  users.php  posts.php  team.php
│   │   ├── feedback.php  settings.php  profile.php
│   │   └── setup.php        ONE-TIME page to create the first admin (delete after use)
│   ├── assets/
│   │   ├── css/             sf.css (the design system), bootstrap, bootstrap-icons
│   │   ├── js/              sf.js (toasts, confirm dialogs, menus), feed.js, social.js, help.js, jquery, bootstrap
│   │   ├── fonts/           Bricolage Grotesque, Atkinson Hyperlegible, bootstrap-icons (licences: OFL-*.txt)
│   │   └── img/             logo, favicon, default avatar
│   ├── includes/            PHP-only code, blocked from browsers (.htaccess)
│   │   ├── app.php          core: config, session, DB, CSRF, auth, uploads, helpers
│   │   ├── routes.php       one map of every page: use route('feed'), asset(), media_url()
│   │   ├── layout_app.php  layout_admin.php  layout_auth.php  public_layout.php  layout_common.php
│   │   ├── config.sample.php → copy to config.php and fill in (git-ignored)
│   │   ├── auth_helpers.php  feed_lib.php  social_lib.php  notify.php  mail_helper.php
│   │   └── phpmailer/       PHPMailer library
│   └── uploads/             user photos/videos (scripts can't run here)
├── database/
│   └── schema.sql           all tables, import once
├── docs/
│   └── DESIGN.md            the design system: colours, type, components and writing rules
├── .github/workflows/       automatic PHP syntax check on every push
└── README.md
```

Pages never hard-code each other's paths. Every link, form action and redirect goes through `route('name')` from `includes/routes.php`, so moving a page means changing one line there.

### Design system and fonts

The look of every page comes from one stylesheet, `htdocs/assets/css/sf.css`, described in `docs/DESIGN.md` (colour tokens with a dark theme, type scale, components, and the writing rules for buttons, errors and empty states). With `APP_ENV` set to `'development'`, open `styleguide.php` to see every component and a link to each page.

The fonts are self-hosted in `htdocs/assets/fonts/`, so no CDN is needed: **Bricolage Grotesque** (headings) and **Atkinson Hyperlegible** (body text). Both are released under the SIL Open Font License 1.1; the licence texts are `OFL-bricolage.txt` and `OFL-atkinson.txt` in the same folder and must stay next to the font files.

---

## Deploy on InfinityFree (step by step)

### 1. Create the hosting account
1. Sign up at **infinityfree.com** and open the **Client Area**.
2. Click **Create Account**. Pick a free subdomain (for example `socialflow.infinityfreeapp.com`) or connect your own domain.
3. Wait until the account shows **Active** (usually a few minutes). Note your **account username** (`if0_XXXXXXXX`) and **account password**. The password is under **Account → Show password**.

### 2. Create the database
1. Open your account in the Client Area and click **Control Panel**.
2. Go to **MySQL Databases**, enter a name (for example `socialflow`), and click **Create Database**.
3. Write down the details shown on that page:
   - **MySQL Host name**, for example `sql123.infinityfree.com` (it is **not** `localhost`)
   - **MySQL User name**, for example `if0_XXXXXXXX`
   - **MySQL Password**, which is your hosting account password
   - **Database name**, for example `if0_XXXXXXXX_socialflow`

### 3. Import the tables
1. On the same MySQL page, click **Admin** (phpMyAdmin) next to your database.
2. Select the database on the left, open the **Import** tab, choose `database/schema.sql` from this project, and click **Go**.
3. You should now see 14 tables (users, posts, messages and so on).

### 4. Create your config file
1. In this project, copy `htdocs/includes/config.sample.php` to **`htdocs/includes/config.php`**.
2. Fill it in:
   ```php
   define('APP_ENV',  'production');
   define('BASE_URL', 'https://socialflow.infinityfreeapp.com');   // your site, no trailing slash
   define('DB_HOST',  'sql123.infinityfree.com');
   define('DB_USER',  'if0_XXXXXXXX');
   define('DB_PASS',  'your-hosting-account-password');
   define('DB_NAME',  'if0_XXXXXXXX_socialflow');
   ```
3. **Email (needed for password-reset codes):**
   1. Turn on 2-Step Verification on a Gmail account.
   2. Create an **App Password** at https://myaccount.google.com/apppasswords.
   3. Put your Gmail address in `SMTP_USER` and `SMTP_FROM`, and the 16-character app password in `SMTP_PASS`.
   4. If sending fails, try `SMTP_PORT` `465` instead of `587`.
4. **Google login (optional):** leave `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` empty and the Google button simply won't appear. To enable it:
   1. In Google Cloud Console, go to **APIs & Services → Credentials → Create OAuth client ID (Web application)**.
   2. Add the authorized redirect URI `https://YOUR-SITE/auth/google-callback.php` (it must match exactly, including `https://` and the `auth/` folder).
   3. Paste the client ID and secret into the config.

### 5. Upload the files
Use either the **Online File Manager** (Control Panel → File Manager) or **FTP** (FileZilla, with the FTP host, username and password shown in the Client Area; port 21).

1. Open the **`htdocs`** folder on the server and delete InfinityFree's default `index2.html`.
2. Upload **the contents of this project's `htdocs/` folder** into the server's `htdocs/`. That means `index.php`, `assets/`, `includes/` (with your `config.php`), `uploads/`, `.htaccess` and the rest go directly inside it, not into a sub-folder.
3. Make sure the hidden **`.htaccess`** files were uploaded: `htdocs/.htaccess`, `htdocs/includes/.htaccess` and `htdocs/uploads/.htaccess`. In FileZilla, turn on **Server → Force showing hidden files**.

### 6. Turn on HTTPS
- **Free subdomains** (`*.infinityfreeapp.com` and similar) usually get SSL automatically.
- **Your own domain:** go to Client Area → **SSL Certificates**, request a free certificate, add the DNS records it shows, then install it.
- `.htaccess` already redirects every visit to `https://`.

### 7. Create your admin account
1. Visit `https://YOUR-SITE/admin/setup.php`, enter your admin email and a strong password, and submit.
2. **Delete `admin/setup.php`** from the server in the File Manager. It stops working once an admin exists, but don't leave it there.
3. Log in at `https://YOUR-SITE/auth/login.php?tab=admin` (the **Admin** tab of the login page).

### 8. Test it
Register a normal user, upload a profile photo, make a post with an image, follow someone and send a message. Then check the admin dashboard.

### Troubleshooting
| Problem | Fix |
|---|---|
| "Database unavailable" | Check `DB_HOST`, which must be the `sqlXXX.infinityfree.com` host, not `localhost`, plus the user, password and database name. |
| "Missing includes/config.php" | You didn't upload `htdocs/includes/config.php`, or uploaded it to the wrong folder. |
| A blank page or "Something went wrong" | Temporarily set `APP_ENV` to `'development'` to see the error, or check Control Panel → **Error Logs**. Set it back afterwards. |
| Icons missing or the page has no styling | `assets/` wasn't uploaded next to `index.php`. |
| "Invalid or expired security token" | Refresh the page. The form was open too long or cookies are blocked. |
| Reset emails never arrive | Check the Gmail App Password and try port `465`. Look in the spam folder. |
| Uploads fail | Files must be JPG, PNG, GIF or WEBP images, or MP4/WEBM videos, under 5 MB (`UPLOAD_MAX_BYTES`). |

> InfinityFree shows a short browser check on the first visit and doesn't allow pure API/bot traffic. That's normal for free hosting and doesn't affect real visitors.

---

## Updating the live site

When you change the code later:

1. Upload the changed files to the server's `htdocs/`, replacing the old ones. You can also upload everything except `includes/config.php`, because **never overwrite the live config**. If you upload a zip, make sure it doesn't contain `includes/config.php` before you extract it.
2. If `database/schema.sql` gained a new table, run only that table's `CREATE TABLE ...;` block in phpMyAdmin → **SQL**. Don't re-import the whole file on a live site, because it drops existing tables and deletes your data.
3. Don't upload `admin/setup.php` again once an admin exists.

### After the move to auth/, user/ and admin/ folders

The pages used to sit directly in `htdocs/`. They now live in `htdocs/auth/`, `htdocs/user/` and `htdocs/admin/`. When you upload this version:

1. Upload the new `auth/`, `user/` and `admin/` folders, plus the updated `.htaccess`, `assets/`, `includes/` (without `config.php`) and the public pages.
2. Then **delete these old files from the server's `htdocs/`** (the root folder only, not the new folders). They are outdated copies, and while they exist the redirects below can't take over:

   ```
   login.php
   register.php
   forget.php
   complete_profile.php
   logout.php
   google_login.php
   google_callback.php
   feed.php
   post.php
   profile.php
   search.php
   messages.php
   notifications.php
   setting.php
   feedback.php
   admin_dashboard.php
   admin_user.php
   admin_post.php
   admin_setting.php
   admin_profiles.php
   control.php
   review.php
   setup_admin.php
   ```

   Also delete `includes/auth_chrome.php`, `assets/css/auth.css`, `assets/css/public.css` and `assets/js/public.js`, which are no longer used.
3. You don't need to fix old links or bookmarks. Once an old file is gone, `.htaccess` answers its address with a permanent (301) redirect to the new page and keeps the query string, so `profile.php?id=7` opens `user/profile.php?id=7`.
4. If you use Google login, change the redirect URI in Google Cloud Console to `https://YOUR-SITE/auth/google-callback.php`.

## If Chrome shows "Dangerous site"

Free hosting domains (`*.ct.ws`, `*.rf.gd`, `*.infinityfreeapp.com` and similar) are heavily abused by scammers, so Google Safe Browsing sometimes flags new sites on them, especially ones with a login form. Your code is not the problem. To get it cleared:

1. Open **Google Search Console**: https://search.google.com/search-console, click **Add property → URL prefix**, and enter `https://your-site/`.
2. Verify ownership with the **HTML file** method:
   1. Download the `googleXXXXXXXX.html` file Google gives you.
   2. Upload it into the server's `htdocs/`.
   3. Click **Verify**.
3. Open **Security & Manual Actions → Security issues** to see what was flagged.
4. Click **Request Review**. In the box, write something honest and specific, for example:
   > SocialFlow is my open-source student portfolio project (source: https://github.com/Dishankcodes/php-social-media). It is a small social network with its own accounts; it does not imitate any other service or ask for passwords of other sites. The site has an About page, Privacy Policy, Terms of Use and contact page, and serves no downloads. Please re-review.
5. Reviews usually take 1–3 days. You can check the status at https://transparencyreport.google.com/safe-browsing/search (enter your domain).
6. Also report it as a false positive at https://safebrowsing.google.com/safebrowsing/report_error/.

If free domains keep getting flagged, connect a cheap custom domain (InfinityFree supports this for free). That is the long-term fix.

## Run locally (XAMPP)

1. Copy the project folder into `C:\xampp\htdocs\`, so you have `C:\xampp\htdocs\php-social-media\htdocs\index.php`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin:
   1. Click **New** and create a database named `socialflow` with collation `utf8mb4_unicode_ci`.
   2. Open the database's **Import** tab and import `database/schema.sql`.
4. Copy `htdocs/includes/config.sample.php` to `htdocs/includes/config.php` and set:
   ```php
   define('APP_ENV',  'development');
   define('BASE_URL', 'http://localhost/php-social-media/htdocs');
   define('DB_HOST',  'localhost');
   define('DB_USER',  'root');
   define('DB_PASS',  '');
   define('DB_NAME',  'socialflow');
   ```
5. Open http://localhost/php-social-media/htdocs/admin/setup.php to create the admin, then open http://localhost/php-social-media/htdocs/.

---

## Git workflow

**First time (you downloaded the ZIP instead of cloning):**
```bash
git init
git remote add origin https://github.com/Dishankcodes/php-social-media.git
git fetch origin
git reset --soft origin/main      # attach to GitHub's history; your files stay unchanged
git branch -M main
git branch -u origin/main
git config core.autocrlf true     # Windows line endings
```

**Every time you make changes:**
```bash
git status                        # see what changed
git add -A
git commit -m "Describe your change"
git push
```

**Getting the project on another computer:**
```bash
git clone https://github.com/Dishankcodes/php-social-media.git
```
Then create `htdocs/includes/config.php` from the sample again. It is never committed.

`htdocs/includes/config.php` (your passwords) and the files in `htdocs/uploads/` are listed in `.gitignore`, so they are never pushed to GitHub. Run `git status` before committing to be sure.

---

## Upgrading an old (2023) database

If you already have the old database with real data, **don't** import `schema.sql`, because it drops and recreates the tables. Run these instead in phpMyAdmin → SQL:

```sql
ALTER TABLE users  MODIFY password VARCHAR(255) NULL;
ALTER TABLE admins MODIFY password VARCHAR(255) NOT NULL;
ALTER TABLE users  ADD COLUMN last_login_at DATETIME NULL;
ALTER TABLE admins ADD COLUMN last_login_at DATETIME NULL;
ALTER TABLE feedback ADD COLUMN user_id INT UNSIGNED NULL;
```

Then copy the `CREATE TABLE login_attempts` block from `database/schema.sql` and run it. Old plain-text passwords keep working and are converted to secure hashes automatically the next time each person logs in.

---

## Tech stack

| Part | Technology |
|---|---|
| Backend | PHP 8.1+ (mysqli, prepared statements) |
| Database | MySQL / MariaDB (InnoDB, utf8mb4) |
| Frontend | sf.css design system (docs/DESIGN.md) on Bootstrap 5, Bootstrap Icons, self-hosted fonts, vanilla JS (Fetch API), jQuery |
| Email | PHPMailer over SMTP (Gmail) |
| Hosting | Any Apache + PHP host; tested for InfinityFree |
