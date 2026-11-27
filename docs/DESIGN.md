# SocialFlow design system

## Brief
- **What:** SocialFlow is a small, calm social network for a circle of friends or classmates. It is an open-source student portfolio project.
- **Who:** members (students, friends), plus developers and recruiters looking at the project.
- **Primary job:** see what the people you follow posted, post your own, and talk one-to-one. Admins keep the place tidy.

## Concept: the stream
Conversation moves past you like water past stones. The one memorable element is **the thread line**: a 2px vertical line running down the left of the feed. Each post's avatar sits on it like a stone in a stream, and comments hang off it with short branches. The same line returns, quieter, in notifications (a day-grouped stream) and in a post's comment list. Everything else stays quiet and disciplined. Spend boldness only on the thread, the display type and the marigold "new" signal.

## Color tokens

| Token | Light | Dark | Use |
|---|---|---|---|
| `--paper` | `#F3F6F4` | `#0E1A1D` | page background (cool river-stone, not cream) |
| `--surface` | `#FFFFFF` | `#15252A` | panels, inputs, menus |
| `--pebble` | `#E9EFEC` | `#1B2E33` | hover fills, chips, quiet buttons |
| `--line` | `#D3DEDA` | `#24383D` | borders, dividers, the thread line |
| `--ink` | `#13262B` | `#E4EEEB` | main text (deep spruce, not #111) |
| `--ink-2` | `#4E646B` | `#9DB3B0` | secondary text, timestamps |
| `--stream` | `#0B7A75` | `#3BBFB6` | primary actions, links, active nav, thread nodes |
| `--on-stream` | `#FFFFFF` | `#06201F` | text on stream |
| `--marigold` | `#E9A23B` | `#F2B655` | **attention only**: unread dots, new badges |
| `--danger` | `#C4372F` | `#F0776E` | destructive actions, errors |
| `--ok` | `#2F8F5B` | `#5CC58C` | success |

Admin pages use an **ink rail** (`--ink` background, light text in light mode), so admins always know they're in the admin area.

## Type
- **Bricolage Grotesque** (variable, self-hosted, OFL) for display: wordmark, page titles, profile names, post author names (600), big numbers on the admin dashboard. Letter-spacing -0.01em on 25px and up.
- **Atkinson Hyperlegible** (400/700/italic, self-hosted, OFL) for body and UI. It was designed for legibility, which suits a calm reading app.
- Scale (major third, 16px base): 12.8 / 14 / 16 / 20 / 25 / 31 / 39 / 49. Body is 16/1.55, post text 17/1.55. Measure at most 70ch.
- Sentence case everywhere. **Banned:** all-caps eyebrow labels, accenting one word in a headline, middle-dot meta strings ("A · B"), monospace labels, "→" in button text.

## Layout
App (signed in), desktop 992px and up:
```
+---------+------------------------------+-------------+
| rail    | page column (max 640px)      | aside 300px |
| logo    | Page title          [action] | context:    |
| Feed    | |                            | suggestions,|
| Search  | o  Name   2h                 | profile     |
| Messages| |  post text...              | summary     |
| Notifs ●| |  [media]                   |             |
| Profile | |  ♥ 3   comment   share   ⋯ |             |
| Settings| o  Name ...                  |             |
| [New post]                             |             |
| me ▾    |                              |             |
+---------+------------------------------+-------------+
```
- From 768 to 991px, the rail collapses to a 72px icon rail and the aside is hidden.
- Below 768px there is a top bar (wordmark + notifications bell) and a bottom tab bar: Feed, Search, New post, Messages, Profile. Content is full width with a 16px gutter.
- Content is left-aligned. Center only auth cards and empty states.
- Auth pages (login, register, forgot password, complete profile): split screen on desktop.
  - The left panel is `--stream` with the thread motif drawn in light lines, one sentence on what SocialFlow is, and the open-source note.
  - The right side holds the form on `--paper`.
  - On mobile, only the wordmark and the form are shown.
- Admin uses the same grid, but the rail is ink-colored, the column is wider (up to 1100px), and tables are dense with sticky headers.

## Components
- **Radius hierarchy:** panels 16px, media 14px, inputs 10px, buttons and chips 999px, avatars 50%. No uniform radius on everything.
- **Shadows:** none on panels; borders do the work. A soft shadow appears only on floating layers (menus, modals, toasts).
- **Buttons:**
  - Primary is filled `--stream`.
  - Secondary is a 1px outline.
  - Quiet is text with a `--pebble` hover.
  - Danger is `--danger` outline, filled only in the final confirm.
  - Height is 40px, or 44px on touch.
- **Inputs:** 44px tall, 1px `--line` border, focus ring `0 0 0 3px` in stream at 35%, error text below in `--danger`.
- **Post:** not a card. Header (avatar on thread, name in Bricolage 600, time in `--ink-2` on the same line), text, optional media, then an action row (like with count, comment, share, and a "More" menu with Edit and Delete for the owner).
- **Toasts:** bottom-left on desktop and above the tab bar on mobile. Use the same verb as the action: "Publish post" gives "Post published".
- **Empty states** give direction plus one button. Example: "Your feed is empty. Follow a few people and their posts will show up here." with a "Find people" button.
- **Errors** say what happened and how to fix it, with no apology.

## Motion
- One orchestrated moment: a newly published post slides into the thread.
- Responses to user actions are allowed: heart pop on like, menu and modal open/close.
- No scroll-reveal fades and no hover lift on cards. Respect `prefers-reduced-motion`.

## Quality floor
Responsive down to 360px, visible `:focus-visible` rings, 4.5:1 text contrast, `aria-current` on nav, labels on every input, and icons always paired with text or `aria-label`. Everything is served locally: no CDNs and no Google Fonts requests.

## Implementation

This is the contract every page follows. The living reference is `htdocs/styleguide.php` (development only: `?shell=app|admin|auth|public`).

### Folders and routes
Pages live in `auth/`, `user/` and `admin/`; public pages stay at the web root. Never hard-code a page path: use the route name.

| Area | Route names (file) |
|---|---|
| Public | `home` (index.php), `about`, `help`, `contact`, `privacy`, `terms`, `sitemap` |
| Auth | `login` (auth/login.php), `register`, `forgot` (auth/forgot-password.php), `complete_profile` (auth/complete-profile.php), `logout`, `google_login` (auth/google-login.php), `google_callback` (auth/google-callback.php) |
| Member | `feed`, `post`, `profile`, `search`, `messages`, `notifications`, `settings`, `feedback` (all in user/) |
| Admin | `admin` (admin/index.php), `admin_users`, `admin_posts`, `admin_team`, `admin_feedback`, `admin_settings`, `admin_profile`, `admin_setup` (admin/setup.php) |

Helpers (includes/routes.php, loaded by app.php):
- `route(string $name, array $query = []): string` gives an absolute URL, for example `route('profile', ['id' => 7])`. While the move is in progress, a route whose new file does not exist yet points at the old root file (`LEGACY_ROUTES` in routes.php). Delete that map and its fallback once every page has moved.
- `asset(string $path): string` gives an absolute URL to `assets/$path` with `?v=<mtime>`, for example `asset('css/sf.css')`.
- `media_url(?string $uploadsPath): string` gives an absolute URL for a stored `uploads/...` path, or `''` for anything else.
- `avatar_url(?string $path): string` gives an absolute URL: the upload, a Google photo, or `asset('img/default-avatar.svg')`.
- `current_route_is(string $name): bool`.
- `redirect()` accepts relative paths and absolute URLs on this site (`redirect(route('feed'))`), and rejects everything else. `require_login()` and `require_admin()` send people to `route('login')`.

Old root URLs (login.php, feed.php, admin_dashboard.php and so on) get a 301 to the new folder in `.htaccess`, but only after the old file has been deleted.

### Writing a page
```php
<?php
require_once dirname(__DIR__) . '/includes/app.php';      // pages in auth/, user/, admin/
require_once dirname(__DIR__) . '/includes/layout_app.php';
$uid = require_login();
// handle POST (csrf_protect_post()), query data, then:
app_header('Feed', 'feed', ['aside' => function () { /* panels */ }]);
?>
<header class="sf-pagehead"><h1>Feed</h1></header>
<ol class="sf-thread"> ... </ol>
<?php app_footer();
```
- Root public pages use `require_once __DIR__ . '/includes/app.php';`.
- Every link, form action, image and script uses `route()`, `asset()`, `media_url()` or `avatar_url()`. Do not use relative `href="feed.php"`, because pages now live at different depths.
- Escape everything with `e()`; put PHP values in scripts with `js()`.
- No CDNs. No inline `<style>` blocks, except a tiny page-specific one when no class fits. No new colours: use the tokens.
- Report results with `flash('success', 'Post published')` or `flash('error', '...')`. The footer turns these, and the older `$_SESSION['success']` and `$_SESSION['error']`, into toasts.
- Titles are "Page | SocialFlow" (the layouts add the suffix). Never use middle dots.

### Layouts
| File | Functions | Shell |
|---|---|---|
| includes/layout_app.php | `app_header(string $title, string $active, array $opts = [])`, `app_footer()` | Rail, column and aside, with the mobile top bar and tab bar. `$active`: feed, search, messages, notifications, profile, settings, post, feedback. `$opts`: `aside` (callable), `wide` (bool, 960px column with no aside), `description`, `body_class`, `head`, `jquery` (default true), `msg_count_url` (turns on the messages badge poller) |
| includes/layout_admin.php | `admin_header(string $title, string $active, array $opts = [])`, `admin_footer()` | Ink rail. `$active`: dashboard, users, posts, feedback, team, settings, profile |
| includes/layout_auth.php | `auth_header(string $title, array $opts = [])`, `auth_footer()` | Split screen. `$opts['wide']` gives a 560px form column. It replaces auth_chrome.php; never include both, because both define `auth_footer()` |
| includes/public_layout.php | `public_header(string $title, string $active, string $description = '')`, `public_footer()` | Public header and footer. The body is `.pub.sf-public` and the page classes are `pub-*` |

All four layouts load bootstrap.min.css, bootstrap-icons.min.css and sf.css, and set the theme before paint. At the end they load bootstrap.bundle, `csrf_script()` and sf.js; the app and admin layouts also load jQuery. The shared pieces are in includes/layout_common.php.

### CSS classes (assets/css/sf.css)
- **Tokens:**
  - Colour: `--paper --surface --pebble --line --line-strong --ink --ink-2 --stream --stream-hover --stream-soft --on-stream --marigold --danger --danger-soft --ok --ok-soft`.
  - Type: `--font-display --font-text --fs-xs` up to `--fs-4xl`, and `--fs-post`.
  - Radii: `--r-panel` 16px, `--r-media` 14px, `--r-float` 12px, `--r-input` 10px, `--r-pill`.
  - Dark mode is `[data-theme=dark]` on `<html>`.
- **Buttons:** `.sf-btn` with `--primary`, `--secondary`, `--quiet` or `--danger`. Add `--solid` to a danger button only in the final confirm. Sizes are `--sm`, `--lg`, `--block` and `--icon`. Group buttons in `.sf-btnrow`.
- **Forms:** `.sf-field` holds `.sf-label`, then `.sf-input`, `.sf-select` or `.sf-textarea[data-autogrow]`, then `.sf-help` or `.sf-error`. Mark invalid inputs with `aria-invalid="true"`. Also `.sf-check`, `.sf-switch`, `.sf-inputgroup`, `.sf-form-actions` and `.sf-hp` (honeypot).
- **Containers:** `.sf-panel` (`__head`, `__title`, `--flush`, `--quiet`), `.sf-list`, `.sf-stats > .sf-stat` (`__num`, `__label`), `.sf-pagehead` (h1, p, `__actions`) and `.sf-section-title`.
- **People:** `.sf-avatar--sm`, `--md`, `--lg` and `--xl`, `.sf-avatar--initials`, and `.sf-name` for author names in Bricolage.
- **Signals:** `.sf-badge` (`--stream`, `--ok`, `--danger`, `--new`), `.sf-count[data-unread-badge]` (marigold, hidden when empty), `.sf-dot`, and `.sf-chip` (with `aria-pressed` or `.is-active`).
- **Navigation and data:**
  - Tabs: `.sf-tabs`, with `aria-current="page"` on the active tab.
  - Tables: `.sf-table-wrap > .sf-table`, with `.sf-num`, `.sf-actions` and `.sf-table__person`.
  - Menus: `.sf-menuwrap` holds `button[data-sf-menu][aria-controls]` and `.sf-menu`, which holds `.sf-menu__item` (`--danger`) and `.sf-menu__sep`.
- **Feedback:** `.sf-alert--error`, `--ok` and `--info`; `.sf-empty` (`__icon`, `__title`, a p and one button); `.sf-skel` (`--circle`, `--media`).
- **The thread:**
  - Each post is `ol.sf-thread > li.sf-post`. Add `--new` for a freshly published post.
  - Inside a post: `.sf-post__node` (the avatar), then `.sf-post__main`, which holds `__head` (`.sf-name` and `.sf-post__time`), `__body`, `__media` and `__actions` (`.sf-action`, `.is-liked`).
  - Comments: `ol.sf-comments > li.sf-comment` (avatar, `__bubble`, `__head`, `__body`, `__tools`), then `.sf-comment-form`.
  - The composer is `li.sf-post.sf-composer` with `textarea#composer`.
  - Comments outside a thread use `.sf-comments--standalone`.
- **Messages:** `.sf-chat` (`__list`, `__pane`, `__log`, `__form`, and `.is-open` on phones), `.sf-convo` (`.is-unread`), and `.sf-bubbles`, which holds `.sf-bubble--me` or `--them` followed by `.sf-bubble__meta`, plus `.sf-bubble__day`.
- **Notifications:** `.sf-stream > .sf-stream__day`, which holds `.sf-stream__dayname` (an h2 or h3) and `ol.sf-stream__list`. Each `li.sf-stream__item` (`.is-unread`) holds `__node`, `__text` (with `__time`) and an optional `.sf-dot`.
- **Auth pages:** the content goes inside `.sf-auth__card`: `h1`, `p.sf-auth__lead`, the form, `.sf-or`, `.sf-btn--google` and `p.sf-auth__alt`.
- **Utilities:** `.sf-muted .sf-small .sf-xs .sf-measure .sf-usertext .sf-visually-hidden .sf-row .sf-grow .sf-truncate .sf-stack .sf-divider`.

### JavaScript (assets/js/sf.js)
- `SF.toast(message, type)` shows a toast. The type is `'ok'`, `'error'` or `'info'`.
- `SF.confirm(message, confirmLabel, {title, danger})` returns a Promise of a boolean.
- `SF.setTheme('light' | 'dark')`, `SF.setUnread(n)`, `SF.initMenus(scope)` (call it after injecting menus) and `SF.autogrow(scope)`.
- Declarative hooks:
  - `data-theme-toggle`
  - `data-sf-menu`
  - `textarea[data-autogrow]`
  - `data-sf-confirm`, with `data-sf-confirm-label`, on forms, buttons or links
  - `data-sf-compose`
  - `[data-unread-badge]` and `[data-unread-msg-badge]`
- The unread poller reads `<body data-count-url>`, which the app layout sets to `route('notifications', ['count' => 1])`. It expects `{success, unread}` JSON, so user/notifications.php must keep its `?count=1` JSON branch.
