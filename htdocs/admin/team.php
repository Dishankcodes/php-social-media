<?php
/**
 * admin/team.php — admin accounts: list, add (superadmin), rename / change role, delete.
 *
 * Rules (unchanged from the old control.php):
 *  - any admin may view the list; viewers are read-only;
 *  - superadmins may add admins and edit/delete anyone;
 *  - editors may edit/delete editors and viewers, never superadmins, never grant superadmin,
 *    and may not change their own role;
 *  - nobody deletes their own account; the last superadmin can be neither demoted nor deleted.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_admin.php';

// Role and id are re-read from the DB on every request.
$loggedRole    = require_admin();
$loggedAdminId = (int) $_SESSION['admin_id'];
$canManage     = in_array($loggedRole, ['superadmin', 'editor'], true);
$isSuper       = $loggedRole === 'superadmin';

csrf_protect_post();

const TEAM_ROLES = ['superadmin', 'editor', 'viewer'];
const TEAM_ROLE_LABELS = ['superadmin' => 'Superadmin', 'editor' => 'Editor', 'viewer' => 'Viewer'];

/** Number of superadmins currently in the table. */
function team_superadmin_count(): int
{
    $r = db_one("SELECT COUNT(*) AS c FROM admins WHERE role = 'superadmin'");
    return (int) ($r['c'] ?? 0);
}

function team_validate_name(string $name): ?string
{
    if ($name === '') return 'Enter a login name, for example an email address.';
    if (mb_strlen($name) > 100) return 'That login name is too long. Use 100 characters or fewer.';
    if (!preg_match('/^[\p{L}\p{N} ._@+-]+$/u', $name)) return 'Login names can use letters, numbers, spaces and . _ @ + - only.';
    return null;
}

/** Roles $loggedRole may give to $target (null = new admin). */
function team_assignable_roles(string $loggedRole, int $loggedAdminId, ?array $target): array
{
    if ($loggedRole === 'superadmin') return TEAM_ROLES;
    if ($loggedRole === 'editor') {
        if ($target && (int) $target['id'] === $loggedAdminId) return [$target['role']]; // cannot change own role
        return ['editor', 'viewer'];
    }
    return [];
}

/** Can the logged-in admin edit/delete this row at all? */
function team_can_touch(string $loggedRole, array $row): bool
{
    if ($loggedRole === 'superadmin') return true;
    return $loggedRole === 'editor' && $row['role'] !== 'superadmin';
}

function team_done(string $message): void
{
    flash('success', $message);
    redirect(route('admin_team'));
}

const TEAM_NO_ACCESS = 'Your role cannot do that. Ask a superadmin to make this change.';

$addError  = null;
$addOld    = ['adminname' => '', 'role' => 'viewer'];
$editError = null;
$editOld   = null;
$editId    = get_int('edit');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ------------------------------------------------ add admin (superadmin only)
    if (isset($_POST['add_admin'])) {
        $name     = post_str('adminname', 100);
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $role     = post_str('role', 20);
        $addOld   = ['adminname' => $name, 'role' => in_array($role, TEAM_ROLES, true) ? $role : 'viewer'];

        if (!$isSuper) {
            $addError = TEAM_NO_ACCESS;
        } elseif ($err = team_validate_name($name)) {
            $addError = $err;
        } elseif (!in_array($role, TEAM_ROLES, true)) {
            $addError = 'Choose a role: superadmin, editor or viewer.';
        } elseif ($err = password_policy_error($password)) {
            $addError = $err;
        } elseif (db_one('SELECT id FROM admins WHERE adminname = ?', [$name])) {
            $addError = 'An admin with that login name already exists. Pick a different name.';
        } else {
            db_query('INSERT INTO admins (adminname, password, role) VALUES (?, ?, ?)', [$name, hash_password($password), $role]);
            team_done('Admin added');
        }
    }

    // ------------------------------------------------ edit admin (name + role)
    if (isset($_POST['update_admin'])) {
        $id     = post_int('id');
        $name   = post_str('adminname', 100);
        $role   = post_str('role', 20);
        $editId = $id;
        $editOld = ['adminname' => $name, 'role' => $role];
        $target = $id > 0 ? db_one('SELECT id, adminname, role FROM admins WHERE id = ?', [$id]) : null;

        if (!$canManage) {
            $editError = TEAM_NO_ACCESS;
        } elseif (!$target) {
            flash('error', 'That admin no longer exists. The list below is up to date.');
            redirect(route('admin_team'));
        } elseif ($err = team_validate_name($name)) {
            $editError = $err;
        } elseif (!in_array($role, TEAM_ROLES, true)) {
            $editError = 'Choose a role: superadmin, editor or viewer.';
        } elseif ($loggedRole === 'editor' && ($target['role'] === 'superadmin' || $role === 'superadmin')) {
            $editError = TEAM_NO_ACCESS;
        } elseif ($loggedRole === 'editor' && $id === $loggedAdminId && $role !== $target['role']) {
            $editError = 'You cannot change your own role. Ask a superadmin to do it.';
        } elseif ($target['role'] === 'superadmin' && $role !== 'superadmin' && team_superadmin_count() <= 1) {
            $editError = 'This is the only superadmin, so the role cannot change. Make someone else a superadmin first.';
        } elseif (db_one('SELECT id FROM admins WHERE adminname = ? AND id <> ?', [$name, $id])) {
            $editError = 'An admin with that login name already exists. Pick a different name.';
        } else {
            db_query('UPDATE admins SET adminname = ?, role = ? WHERE id = ?', [$name, $role, $id]);
            // Keep our own session in sync when renaming / re-roling ourselves.
            if ($id === $loggedAdminId) {
                $_SESSION['adminname'] = $name;
                $_SESSION['role'] = $role;
            }
            team_done('Changes saved');
        }
    }

    // ------------------------------------------------ delete admin
    if (isset($_POST['delete_admin'])) {
        $id = post_int('id');
        $target = $id > 0 ? db_one('SELECT id, adminname, role FROM admins WHERE id = ?', [$id]) : null;
        $err = null;
        if (!$canManage) $err = TEAM_NO_ACCESS;
        elseif (!$target) $err = 'That admin no longer exists. The list below is up to date.';
        elseif ($id === $loggedAdminId) $err = 'You cannot delete your own account. Ask another superadmin to do it.';
        elseif ($loggedRole === 'editor' && $target['role'] === 'superadmin') $err = TEAM_NO_ACCESS;
        elseif ($target['role'] === 'superadmin' && team_superadmin_count() <= 1) $err = 'This is the only superadmin, so it cannot be deleted.';

        if ($err !== null) {
            flash('error', $err);
            redirect(route('admin_team'));
        }
        $prof = db_one('SELECT profile_pic FROM admin_profiles WHERE admin_id = ?', [$id]);
        db_query('DELETE FROM admin_profiles WHERE admin_id = ?', [$id]);
        db_query('DELETE FROM admins WHERE id = ?', [$id]);
        if ($prof) delete_upload($prof['profile_pic'] ?? null);
        team_done('Admin deleted');
    }
}

// --- Admin list (never load the password column)
$admins = db_all(
    'SELECT a.id, a.adminname, a.role, a.last_login_at, a.created_at, p.full_name, p.profile_pic
       FROM admins a LEFT JOIN admin_profiles p ON p.admin_id = a.id
      ORDER BY FIELD(a.role, \'superadmin\', \'editor\', \'viewer\'), a.adminname ASC'
);
$byId = [];
foreach ($admins as $a) $byId[(int) $a['id']] = $a;

// Edit panel: only for a row the logged-in admin may touch.
$editRow = null;
if ($editId > 0 && $canManage && isset($byId[$editId]) && team_can_touch($loggedRole, $byId[$editId])) {
    $editRow = $byId[$editId];
} elseif ($editId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    flash('error', isset($byId[$editId]) ? TEAM_NO_ACCESS : 'That admin no longer exists. The list below is up to date.');
    redirect(route('admin_team'));
}
// Errors whose form is not on screen (role lost mid-way) become toasts.
if ($editError && !$editRow) flash('error', $editError);
if ($addError && !$isSuper) flash('error', $addError);
$editValues = $editRow ?($editOld ?? ['adminname' => $editRow['adminname'], 'role' => $editRow['role']]) : null;

function team_when(?string $dt): string
{
    if (!$dt) return 'Never';
    $ts = strtotime($dt);
    return $ts ? date('j M Y, H:i', $ts) : 'Never';
}

admin_header('Team', 'team', ['description' => 'Admin accounts and their roles.']);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Team</h1>
        <p>Everyone who can sign in to the admin area, and what their role lets them do.</p>
    </div>
    <?php if ($isSuper): ?>
    <div class="sf-pagehead__actions">
        <a class="sf-btn sf-btn--primary" href="#add-admin"><i class="bi bi-person-plus" aria-hidden="true"></i>Add admin</a>
    </div>
    <?php endif; ?>
</header>

<?php if (!$canManage): ?>
    <div class="sf-alert sf-alert--info"><i class="bi bi-info-circle-fill" aria-hidden="true"></i><div>Your role is viewer, so this list is read-only. A superadmin or editor can change it.</div></div>
<?php endif; ?>

<?php if ($editRow): $roles = team_assignable_roles($loggedRole, $loggedAdminId, $editRow); ?>
<section class="sf-panel adb-edit" aria-labelledby="edit-title" id="edit">
    <div class="sf-panel__head">
        <h2 class="sf-panel__title" id="edit-title">Edit <?= e($editRow['adminname']) ?></h2>
        <a class="sf-btn sf-btn--quiet sf-btn--sm" href="<?= e(route('admin_team')) ?>">Cancel</a>
    </div>
    <?php if ($editError): ?>
        <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div><?= e($editError) ?></div></div>
    <?php endif; ?>
    <form method="post" action="<?= e(route('admin_team', ['edit' => (int) $editRow['id']])) ?>" class="adb-formgrid">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $editRow['id'] ?>">
        <div class="sf-field">
            <label class="sf-label" for="edit-name">Login name</label>
            <input class="sf-input" id="edit-name" type="text" name="adminname" maxlength="100" required autocomplete="off"
                   value="<?= e($editValues['adminname']) ?>" aria-describedby="edit-name-help">
            <p class="sf-help" id="edit-name-help">Used to log in on the Admin tab. An email address works best.</p>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="edit-role">Role</label>
            <?php if (count($roles) === 1): ?>
                <input type="hidden" name="role" value="<?= e($roles[0]) ?>">
                <input class="sf-input" id="edit-role" type="text" value="<?= e(TEAM_ROLE_LABELS[$roles[0]] ?? $roles[0]) ?>" disabled aria-describedby="edit-role-help">
                <p class="sf-help" id="edit-role-help">You cannot change your own role.</p>
            <?php else: ?>
                <select class="sf-select" id="edit-role" name="role">
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= e($r) ?>"<?= $editValues['role'] === $r ? ' selected' : '' ?>><?= e(TEAM_ROLE_LABELS[$r]) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>
        <div class="sf-form-actions adb-formgrid__full">
            <button type="submit" name="update_admin" value="1" class="sf-btn sf-btn--primary">Save changes</button>
            <a class="sf-btn sf-btn--quiet" href="<?= e(route('admin_team')) ?>">Cancel</a>
        </div>
    </form>
</section>
<?php endif; ?>

<h2 class="sf-section-title">Admins <span class="sf-badge"><?= count($admins) ?></span></h2>
<div class="sf-table-wrap">
    <table class="sf-table adb-teamtable">
        <thead>
            <tr>
                <th scope="col">Admin</th>
                <th scope="col">Role</th>
                <th scope="col" class="adb-hide-sm">Last login</th>
                <?php if ($canManage): ?><th scope="col" class="sf-actions"><span class="sf-visually-hidden">Actions</span></th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($admins as $row):
            $rid = (int) $row['id'];
            $isSelf = $rid === $loggedAdminId;
            $full = trim((string) ($row['full_name'] ?? ''));
            $touch = $canManage && team_can_touch($loggedRole, $row);
        ?>
            <tr<?= $editRow && (int) $editRow['id'] === $rid ? ' class="is-selected"' : '' ?>>
                <td>
                    <span class="sf-table__person">
                        <img class="sf-avatar sf-avatar--sm" src="<?= e(avatar_url($row['profile_pic'] ?? null)) ?>" alt="" width="32" height="32" loading="lazy">
                        <span class="adb-who">
                            <span class="adb-who__name"><?= e($full !== '' ? $full : $row['adminname']) ?><?php if ($isSelf): ?> <span class="sf-badge sf-badge--stream">You</span><?php endif; ?></span>
                            <?php if ($full !== ''): ?><span class="adb-who__sub"><?= e($row['adminname']) ?></span><?php endif; ?>
                        </span>
                    </span>
                </td>
                <td><span class="sf-badge adb-role adb-role--<?= e($row['role']) ?>"><?= e(TEAM_ROLE_LABELS[$row['role']] ?? $row['role']) ?></span></td>
                <td class="sf-muted adb-hide-sm"><?= e(team_when($row['last_login_at'] ?? null)) ?></td>
                <?php if ($canManage): ?>
                <td class="sf-actions">
                    <?php if ($touch): ?>
                        <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('admin_team', ['edit' => $rid])) ?>#edit" aria-label="Edit <?= e($row['adminname']) ?>">Edit</a>
                        <?php if (!$isSelf): ?>
                        <form method="post" action="<?= e(route('admin_team')) ?>" class="adb-inline"
                              data-sf-confirm="Delete the admin account <?= e($row['adminname']) ?>? They will be signed out and cannot log in again." data-sf-confirm-label="Delete admin">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= $rid ?>">
                            <button type="submit" name="delete_admin" value="1" class="sf-btn sf-btn--danger sf-btn--sm" aria-label="Delete <?= e($row['adminname']) ?>">Delete</button>
                        </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="sf-xs sf-muted">Superadmins only</span>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<section class="adb-roles" aria-labelledby="roles-title">
    <h2 class="sf-section-title" id="roles-title">What each role can do</h2>
    <dl class="adb-roles__list">
        <div><dt><span class="sf-badge adb-role adb-role--superadmin">Superadmin</span></dt><dd>Everything, including adding admins and resetting their passwords.</dd></div>
        <div><dt><span class="sf-badge adb-role adb-role--editor">Editor</span></dt><dd>Moderates members, posts and feedback, and manages editors and viewers.</dd></div>
        <div><dt><span class="sf-badge adb-role adb-role--viewer">Viewer</span></dt><dd>Can look at everything but change nothing except their own profile and password.</dd></div>
    </dl>
</section>

<?php if ($isSuper): ?>
<section class="sf-panel adb-add" id="add-admin" aria-labelledby="add-title">
    <div class="sf-panel__head"><h2 class="sf-panel__title" id="add-title">Add admin</h2></div>
    <p class="sf-small sf-muted">Share the password with them privately. They can change it in Settings after logging in.</p>
    <?php if ($addError): ?>
        <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div><?= e($addError) ?></div></div>
    <?php endif; ?>
    <form method="post" action="<?= e(route('admin_team')) ?>#add-admin" class="adb-formgrid">
        <?= csrf_field() ?>
        <div class="sf-field">
            <label class="sf-label" for="add-name">Login name</label>
            <input class="sf-input" id="add-name" type="text" name="adminname" maxlength="100" required autocomplete="off"
                   value="<?= e($addOld['adminname']) ?>" placeholder="name@example.com" aria-describedby="add-name-help">
            <p class="sf-help" id="add-name-help">Used to log in on the Admin tab. An email address works best.</p>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="add-role">Role</label>
            <select class="sf-select" id="add-role" name="role">
                <?php foreach (TEAM_ROLES as $r): ?>
                    <option value="<?= e($r) ?>"<?= $addOld['role'] === $r ? ' selected' : '' ?>><?= e(TEAM_ROLE_LABELS[$r]) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="add-pw">Password</label>
            <input class="sf-input" id="add-pw" type="password" name="password" minlength="8" maxlength="72" required
                   autocomplete="new-password" aria-describedby="add-pw-help">
            <p class="sf-help" id="add-pw-help">At least 8 characters, with letters and numbers.</p>
        </div>
        <div class="sf-form-actions adb-formgrid__full">
            <button type="submit" name="add_admin" value="1" class="sf-btn sf-btn--primary">Add admin</button>
        </div>
    </form>
</section>
<?php endif; ?>
<?php admin_footer();
