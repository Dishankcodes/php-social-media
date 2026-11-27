# Security & Quality Audit — SocialFlow (2023 → 2026 hardening)

Audit of the original 2023 code (GitHub `main` before this change) by 6 parallel reviewers, followed by 6 fixers + 6 independent re-reviewers, then live end-to-end and penetration testing on a local server.

## Summary

**222 findings** in the original code: 32 critical, 62 high, 72 medium, 56 low.

| Most common categories | Count |
|---|---|
| broken-feature | 17 |
| csrf | 16 |
| xss | 15 |
| logic | 14 |
| quality | 14 |
| broken-auth | 12 |
| plaintext-password | 8 |
| authorization | 8 |
| sql-injection | 7 |
| validation | 6 |
| auth | 5 |
| hosting | 5 |

## What changed (high level)

- **New shared core `app.php`** — secure session cookies (HttpOnly, SameSite, Secure on HTTPS), strict mode, `session_regenerate_id` on login, CSRF tokens for every form and AJAX call, `e()`/`js()` escaping, prepared-statement helpers, auth/role guards that re-check the DB (blocked users and removed admins lose access immediately), generic error pages (no `mysqli_error` leaks), security headers.
- **Passwords** — `password_hash`/`password_verify` everywhere. Legacy plaintext passwords are upgraded to hashes automatically on the user's next login. Empty-password login on Google accounts is closed.
- **SQL injection** — every query is now a prepared statement.
- **XSS** — all user content escaped on output, including JSON rendered by JavaScript.
- **CSRF** — all state-changing actions are POST + token (old GET deletes/likes/logout removed). New `logout.php`.
- **Authorization** — admin role matrix enforced server-side (superadmin > editor > viewer), ownership checks on posts/comments/messages.
- **Uploads** — MIME-checked, random filenames, size limit, `uploads/.htaccess` blocks script execution.
- **Password reset** — `random_int` OTP stored as HMAC, 10-min expiry, 5 attempts, resend cooldown, no step skipping, no user enumeration.
- **Login throttling** — `login_attempts` table (per account + per IP).
- **Google login** — `state` parameter, cURL with SSL verification, verified-email check, config-driven redirect URI.
- **Config** — secrets moved to `config.php` (git-ignored); `config.sample.php` template; `.htaccess` blocks config/includes and forces HTTPS on the live site.
- **Missing pieces added** — `database.sql` (was missing), `index.php` landing page, `setup_admin.php` (one-time), `logout.php`.

## Original findings


### Critical (32)

- **admin_dashboard.php:1** — Admin dashboard has no authentication check at all
- **admin_dashboard.php:2** — Admin dashboard has no authentication check
- **admin_profiles.php:44** — Admin profile picture upload: arbitrary extension -> RCE, and unescaped path -> SQL injection
- **admin_profiles.php:46** — Unrestricted file upload -> RCE (and SQLi via extension)
- **admin_setting.php:45** — Password change stores plaintext password
- **admin_user.php:19** — SQL injection in update_status through POST 'status'
- **admin_user.php:19** — SQL injection in update_status via $_POST['status']
- **complete_profile.php:31** — Raw password inserted unescaped (SQL injection) and in plaintext
- **control.php:21** — New admin passwords stored in plaintext
- **control.php:40** — SQL injection via POST id in update_admin role lookup
- **control.php:40** — SQL injection via $_POST['id'] and $_GET['delete']
- **control.php:44** — Editor can promote anyone (including self) to superadmin; role not whitelisted
- **control.php:44** — Editor can promote any non-superadmin (including self) to superadmin; role values not validated
- **control.php:61** — SQL injection via GET delete param (lookup and DELETE)
- **forget.php:49** — OTP check uses loose comparison with no expiry, attempt limit, or step check
- **forget.php:100** — Password reset only requires verified_user, so the OTP step can be skipped
- **forget.php:100** — Password reset step 3 skips OTP verification
- **forget.php:103** — Reset stores the new password in plaintext with no strength check
- **google_callback.php:74** — Existing local account taken over via Google with an unverified email; status not checked
- **login.php:18** — Admin passwords stored and compared in plaintext
- **login.php:47** — User passwords stored and compared in plaintext
- **login.php:47** — Google accounts with empty password can be logged into with an empty password; login skips login_type
- **login.php:47** — Google-created accounts can be logged into with an empty password; passwords compared in plaintext
- **post.php:61** — Media upload relies only on client filename extension; no MIME/content check, no size limit, no error check, PHP-executable dir
- **profile.php:68** — Profile picture upload accepts any extension (e.g. .php) into web-served uploads/ -> remote code execution
- **profile.php:69** — Unrestricted profile picture upload allows PHP webshell (RCE)
- **profile.php:90** — SQL injection through profile_pic (upload filename extension and second-order DB value)
- **profile.php:90** — SQL injection and stored XSS via profile_pic path derived from uploaded filename
- **register.php:24** — Registration stores raw password unescaped and in plaintext (also SQL injection)
- **search.php:401** — Stored XSS in user search results (innerHTML with user-controlled names/emails)
- **setting.php:83** — Passwords stored and compared in plaintext; 3-character minimum; no current-password check
- **setting.php:94** — Account deletion, password, email, phone and settings changes all lack CSRF protection

### High (62)

- **.htaccess** — No .htaccess: no HTTPS redirect, directory listing, executable uploads, exposed includes
- **admin_post.php:15** — GET-based delete/publish/draft of posts is CSRF-able
- **admin_post.php:15** — Post delete/publish/unpublish done via GET links
- **admin_profiles.php:79** — Saving profile overwrites admins.adminname with email (lockout / identity confusion)
- **admin_profiles.php:79** — Saving admin profile overwrites admins.adminname (the login id) with unvalidated email
- **admin_setting.php:13** — $_SESSION['admin_id'] never set: non-superadmins can never change own password
- **admin_setting.php:19** — Password change has no CSRF protection or current-password check
- **admin_setting.php:409** — DOM/JS-context XSS via adminname in onclick handler
- **admin_user.php:14** — No CSRF protection on update_status / delete_user / get_user POST actions
- **admin_user.php:17** — Viewer role can change user status (privilege escalation)
- **admin_user.php:17** — Viewer role can suspend/block users; no CSRF on any admin AJAX action
- **admin_user.php:27** — Stored XSS in get_user AJAX response injected with jQuery .html()
- **admin_user.php:27** — Stored XSS against admins in get_user HTML and AJAX user cards
- **admin_user.php:464** — Stored XSS in AJAX search results built with a template literal and innerHTML
- **complete_profile.php:31** — Complete profile stores plaintext password, leaks DB errors, can be skipped
- **complete_profile.php:37** — Sets $_SESSION['user_email'], which no other page reads; session state is inconsistent
- **control.php:59** — GET-based admin delete and unprotected POST add/update (CSRF)
- **control.php:370** — Stored XSS: role and id printed unescaped
- **db_connect.php:2** — Hardcoded localhost/root credentials and an empty DB name
- **db_connect.php:2** — Hardcoded localhost root credentials, empty DB name, no charset, error leakage, PHP 8.1 exception mode
- **feed.php:14** — User resolved by session email; missing user falls back to user_id 0 and continues; blocked/suspended status not enforced
- **feed.php:20** — No CSRF protection on like/comment/delete_post AJAX actions
- **feed.php:20** — All AJAX state changes (like, comment, delete) lack CSRF protection; suspended/blocked users can still act
- **feedback.php:9** — No validation of feedback input; undefined index when no rating selected
- **forget.php:23** — OTP generated with rand()
- **forget.php:23** — Weak OTP: rand(), no expiry check, no attempt limit, loose comparison, unlimited resend
- **forget.php:105** — Reset stores new password in plaintext with no strength check
- **google_callback.php:5** — Empty client_id and client_secret, wrong redirect_uri
- **google_callback.php:5** — Google OAuth broken and insecure: empty secrets, redirect mismatch, no state, SQLi, allow_url_fopen dependency
- **google_callback.php:10** — No state validation
- **google_callback.php:44** — file_get_contents on a remote URL with the token in the query string
- **google_callback.php:51** — Google name and email interpolated into SQL unescaped
- **google_callback.php:66** — New Google user is fully logged in before completing the profile; no session_regenerate_id
- **google_login.php:3** — Hardcoded localhost redirect URI, inconsistent with the callback
- **google_login.php:10** — No OAuth state parameter (login CSRF / account swap); URL params not encoded
- **index.html:1** — index.html is empty, so the site root shows a blank page on InfinityFree
- **login.php:4** — No CSRF token on the login forms (login CSRF), and no brute-force throttling
- **login.php:15** — No session_regenerate_id, no rate limiting, user enumeration, blocked users can log in, error leakage
- **login.php:20** — No session_regenerate_id on admin or user login
- **login.php:44** — Blocked or suspended users can still log in
- **login.php:318** — There is no logout: every 'Logout' link just goes to login.php and the session stays alive
- **messages.php:74** — Messages can be sent to any arbitrary or nonexistent user id; no CSRF
- **messages.php:74** — Send message: no CSRF, can message self/non-existent/blocked users, undefined index
- **messages.php:650** — Unescaped profile_pic in img src (stored XSS shared with profile.php)
- **post.php:42** — No CSRF protection on create_post/toggle_like/add_comment/delete_post/publish_draft
- **post.php:61** — Post media upload: no MIME/size check, client filename kept, 0777 directory, media stored inside content
- **post.php:85** — Media path stored inside post content with '||MEDIA||' delimiter; users can inject arbitrary media URLs
- **post.php:712** — DOM XSS: new comment inserted via innerHTML without escaping
- **profile.php:49** — No CSRF protection on profile edit
- **profile.php:318** — Logout link does not end the session
- **profile.php:357** — Unescaped profile_pic in img src attribute
- **register.php:16** — No server-side validation of email, phone, country code, names, or password
- **register.php:23** — Registration stores plaintext password, no server-side validation, error leakage, no CSRF
- **review.php:17** — Any admin role (incl. viewer) can delete feedback; no CSRF token
- **review.php:312** — str_repeat with unclamped rating throws ValueError (stored DoS of admin page)
- **review.php:312** — str_repeat() with negative count throws ValueError (PHP 8) -> review page DoS
- **search.php:17** — Search endpoint exposes every user's email address and enables enumeration
- **search.php:50** — Follow/unfollow toggle has no CSRF protection and allows self-follow and nonexistent targets
- **search.php:404** — Stored XSS: user names and emails inserted with innerHTML
- **setting.php:83** — Password change needs no current password; min length 3; compare uses escaped value
- **setting.php:101** — Account deletion leaves orphaned data and files
- **setting.php:192** — Email change without verification and with plaintext password check

### Medium (72)

- **README.md:1** — README references a missing database.sql, wrong DB config, localhost-only setup, no hosting/security notes
- **admin_dashboard.php:18** — 'Active' count queries status=1 but statuses are strings
- **admin_dashboard.php:93** — mysqli error output leaks SQL details; on PHP 8.1+ a query failure is a fatal exception
- **admin_post.php:20** — Post delete leaves likes, comments and media file orphaned; result not checked; $msg never shown
- **admin_profiles.php:25** — die('Admin not found') after renaming self in control.php
- **admin_profiles.php:37** — Profile update and avatar upload lack CSRF protection
- **admin_profiles.php:308** — htmlspecialchars(null) deprecation when admin has no profile row
- **admin_setting.php:13** — admin_id never set in session so non-superadmins can never change their own password; passwords stored plaintext; no CSRF
- **admin_setting.php:409** — JS-context XSS in onclick via addslashes(htmlspecialchars())
- **admin_user.php:36** — delete_user leaves orphaned data and always reports success
- **admin_user.php:347** — 'View Profile' links to a file that does not exist (view_user.php)
- **admin_user.php:391** — jQuery loaded twice and Bootstrap bundle loaded four times; dropdowns break
- **admin_user.php:391** — jQuery and Bootstrap bundle loaded multiple times; dropdowns break
- **bootstrap-icons.css:1** — Local Bootstrap Icons CSS points to ./fonts/ which does not exist
- **complete_profile.php:14** — No CSRF token; no phone validation; unchecked query result
- **complete_profile.php:107** — Error echoed unescaped, including mysqli_error
- **contact.html:211** — Contact form is fake: random success/failure, sends nothing
- **control.php:15** — Duplicate adminname allowed; no validation; add success message never shown
- **control.php:41** — Missing target row treated as non-superadmin; null access warnings
- **db_connect.php:1** — database.sql referenced by the README is missing from the repo
- **db_connect.php:9** — connect_error printed to the user; no charset; no strict error mode
- **feed.php:6** — Blocked/suspended enforcement inconsistent across pages
- **feed.php:23** — Like/comment accepted on any post id including other users' drafts and non-existent posts
- **feed.php:37** — Notification spam on like/unlike/like cycles; like toggle race
- **feed.php:52** — Comments: no server-side empty/length validation; legacy escaping with string-built SQL
- **feed.php:85** — Deleting a post leaves orphan likes, comments, notifications and the uploaded media file
- **feed.php:454** — Logout link just goes to login.php without destroying the session
- **feed.php:484** — N+1 queries and no pagination in feed
- **feed.php:484** — N+1 queries in feed (2 extra queries per post) and unbounded feed
- **feedback.php:5** — Feedback endpoint is unauthenticated, no CSRF/rate limit; spam vector
- **feedback.php:5** — Feedback: no validation, no rate limit, error leak, messages never shown
- **feedback.php:14** — Success/error messages never displayed; fetched feedback list unused; no PRG
- **feedback.php:16** — mysqli_error exposed in message
- **forget.php:12** — No CSRF tokens on any forget.php POST action
- **forget.php:20** — mysqli_num_rows on a possibly-false result; verify step allows user enumeration
- **forget.php:105** — Session email interpolated unescaped into the UPDATE
- **google_callback.php:56** — INSERT result unchecked; whole name stored in first_name; phone '' conflicts
- **google_login.php:3** — Hardcoded localhost redirect URI, unencoded query, no state
- **login.php:2** — No logout: admin pages' 'Logout' link points to login.php, which does not destroy the session
- **login.php:8** — Queries built by string concatenation (escaped, but fragile)
- **login.php:12** — mysqli_error output with die()
- **login.php:29** — Distinct error messages reveal which emails and admin names exist
- **login.php:50** — $user['username'] probably does not exist
- **login.php:240** — Unescaped $_SESSION['reset_link'] printed into an href
- **mail_helper.php:13** — SMTP credentials meant to be hardcoded in source (currently empty, so mail is broken)
- **mail_helper.php:13** — SMTP credentials hardcoded as constants in a web file; no timeout; HTML body without escaping
- **messages.php:36** — Lists every user in the system with 2 extra queries each (N+1, privacy)
- **messages.php:44** — Conversation list = every user in the system with 2 queries each (N+1)
- **messages.php:650** — profile_pic echoed unescaped into img src; dead placeholder service
- **notify.php:5** — addNotification opens a new DB connection on every call via include inside function; ignores user notification settings
- **post.php:46** — Suspended users can still like and comment (server-side restriction list incomplete)
- **post.php:46** — Suspension only blocks create/delete/publish; like and comment still allowed; post.php like/comment do not notify
- **post.php:57** — Double escaping: real_escape_string before prepared statements corrupts stored text
- **post.php:57** — Double escaping: real_escape_string before prepared statement stores backslashes
- **post.php:170** — Bootstrap JS loaded twice (local + CDN) breaking dropdowns
- **post.php:712** — Comment echoed back with innerHTML
- **privacy.html:244** — Privacy policy makes false claims and has a self-updating date
- **profile.php:49** — Profile edit: no CSRF, no length limits, null deprecations, broken follower list
- **profile.php:59** — Missing input validation and undefined-index on name and bio
- **profile.php:361** — showList() is undefined, so the followers/following lists never open
- **register.php:5** — No CSRF token on registration, no rate limiting or captcha
- **register.php:31** — die(mysqli_error)
- **review.php:43** — Bootstrap bundle loaded twice (local + CDN) - dropdown/modal toggles double-fire
- **search.php:17** — User search exposes every user's email address and ignores privacy settings and blocked status
- **search.php:35** — N+1 query for follow status
- **search.php:50** — Follow/unfollow: no CSRF, can follow self or non-existent ids, races on duplicate
- **search.php:442** — Request on every keyup and notification polling every 5s will hit InfinityFree limits
- **setting.php:56** — Auto-logout enforced only on setting.php; disabling it is impossible; JS state diverges from DB
- **setting.php:130** — Settings values not allow-listed; defaults mismatch options
- **setting.php:130** — Settings values not whitelisted; auto logout cannot be disabled and only enforced on this page
- **setting.php:167** — Phone country_code not validated; phone and email updates use escaping instead of prepared statements
- **setting.php:232** — Email change without verification; deleting account leaves orphans and files

### Low (56)

- **about.html:4** — Malformed document: <title> and stylesheet links inside <body>, duplicate head/body tags
- **admin_dashboard.php:31** — N+1 style counting: about 14 separate COUNT queries plus an unbounded UNION
- **admin_dashboard.php:90** — UNION over 4 tables can fail with 'Illegal mix of collations' and computes with full scans
- **admin_dashboard.php:453** — strtotime(null) deprecation and misleading admin activity label
- **admin_post.php:350** — Logout link only goes to login.php; the session is never destroyed
- **admin_post.php:386** — Media path is taken from user-controlled post text (||MEDIA|| delimiter injection)
- **admin_profiles.php:2** — No shared bootstrap/auth include; session cookie flags not set for HTTPS on InfinityFree
- **admin_profiles.php:53** — Upload errors ignored; move_uploaded_file result unchecked; old avatar with different extension left behind
- **admin_setting.php:56** — All admins (incl. viewer) see full admin list and superadmin-only form
- **admin_user.php:1** — File contract (admin pages)
- **admin_user.php:15** — Undefined index warnings on missing POST params
- **admin_user.php:25** — get_user uses SELECT * (password column fetched); search returns all users with no limit
- **admin_user.php:242** — Undefined CSS variable --card-bg; unknown status shows the blocked dot
- **admin_user.php:347** — 'View Profile' links to non-existent view_user.php
- **admin_user.php:491** — Duplicate event handlers: delegated plus re-bound handlers fire twice
- **control.php:76** — SELECT * loads password column for the admin list
- **control.php:329** — Logout links go to login.php without destroying session
- **control.php:370** — Unescaped output of id/role in admin table
- **feed.php:48** — JSON endpoints send no Content-Type and ignore query failures
- **feed.php:444** — Invalid HTML: duplicate </style>, stray </main>, unescaped echo of ints
- **feed.php:508** — Incorrect MIME types for media <source> elements
- **feed.php:535** — Stray </main> and broken layout tags; search filter only filters loaded posts
- **feedback.php:332** — Broken nested anchors in sidebar
- **forget.php:6** — DEV_MODE constant defined but unused; mail failure message leaks SMTP state
- **forget.php:17** — Phone must exactly match the stored concatenated format (e.g. +919876543210)
- **google_callback.php:12** — die() with raw messages; curl errors unhandled
- **google_login.php:2** — Client ID hardcoded in source (and empty in the callback)
- **help.html:6** — Wrong page title; CDN-only Bootstrap
- **login.php:272** — Admin name field is type=email
- **login.php:299** — Dead forgot-password modal posts to forgot_password.php, which does not exist
- **mail_helper.php:6** — phpmailer/ directory publicly accessible
- **mail_helper.php:47** — Exceptions swallowed silently; no timeout; no plain-text body
- **messages.php:6** — Inconsistent login check (session email instead of user_id)
- **messages.php:92** — Read-receipt marking happens on every GET and for auto-selected user
- **messages.php:714** — Invalid HTML and missing logout
- **notifications.php:13** — Count endpoint returns JSON without content type; list marks all as read; no pagination
- **notifications.php:23** — INNER JOIN drops notifications from deleted senders; no pagination; no link to post/profile; blocked users not checked
- **notifications.php:43** — Duplicate CSS/JS includes and unused jQuery
- **notifications.php:174** — Marks ALL notifications read on page GET, including ones arriving after the list was fetched
- **notify.php:5** — addNotification opens a new DB connection on every call and ignores user notification settings
- **post.php:13** — User identified by session email rather than user_id; no session_regenerate_id at login
- **post.php:58** — Undefined array key post_status / post_content / post_id
- **post.php:695** — Share link post.php?post=ID is not handled anywhere
- **post.php:711** — Newly added comment is prepended above existing comments and counts not updated
- **profile.php:1** — File contract (user pages)
- **profile.php:14** — User is looked up by session email instead of session user_id
- **profile.php:27** — die() / alert-based flow and no error handling on queries
- **profile.php:123** — Bootstrap CSS and JS loaded twice (CDN plus local)
- **register.php:18** — Registration reveals whether an email or phone is registered
- **register.php:44** — Bootstrap loaded twice (CDN + local), bundle JS included twice
- **register.php:149** — Google sign-in button points to a broken OAuth flow
- **review.php:13** — Query runs before delete handler; created_at unescaped; markup errors
- **search.php:9** — Unused variables and undefined CSS variables
- **search.php:461** — Notification badge polls every 5 seconds
- **setting.php:29** — Blocked/suspended handling via inline alert scripts and duplicated user lookup by email
- **setting.php:513** — Wrong page heading, duplicate alerts, global JS name clash
