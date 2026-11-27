<?php
/**
 * admin/profile.php — the logged-in admin's own profile (display name, contact email, bio, photo).
 * Any role may edit their OWN profile. The login name is changed on the Team page.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_admin.php';

$loggedRole = require_admin(); // admin_id/role are re-read from DB
$admin_id = (int) $_SESSION['admin_id'];

csrf_protect_post();

$adminData = db_one('
    SELECT a.id, a.adminname, a.role, a.created_at, a.last_login_at,
           p.admin_id AS has_profile, p.email, p.full_name, p.bio, p.profile_pic
    FROM admins a
    LEFT JOIN admin_profiles p ON a.id = p.admin_id
    WHERE a.id = ?', [$admin_id]);

if (!$adminData) {
    logout_all();
    redirect(route('login', ['tab' => 'admin']));
}

$adminname   = (string) $adminData['adminname'];
$role        = (string) $adminData['role'];
$email       = (string) ($adminData['email'] ?? '');
$full_name   = (string) ($adminData['full_name'] ?? '');
$bio         = (string) ($adminData['bio'] ?? '');
$profile_pic = (string) ($adminData['profile_pic'] ?? '');

$errors = [];   // field => message
$old = ['editName' => $full_name, 'editEmail' => $email, 'editBio' => $bio];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['saveProfile'])) {
    $newFullName = post_str('editName', 100);
    $newEmail    = post_str('editEmail', 191);
    $newBio      = post_str('editBio', 500);
    $old = ['editName' => $newFullName, 'editEmail' => $newEmail, 'editBio' => $newBio];

    if ($newEmail !== '' && !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $errors['editEmail'] = 'Enter a full email address, like name@example.com, or leave it empty.';
    }

    $newPic = $profile_pic;
    // Profile picture upload (images only, random name, MIME-checked by save_upload)
    if (!$errors && isset($_FILES['profilePic']) && is_array($_FILES['profilePic'])
        && ($_FILES['profilePic']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = save_upload($_FILES['profilePic'], 'admin', false);
        if (isset($up['error'])) {
            $errors['profilePic'] = $up['error'] . ' Choose a different photo, or leave the field empty to keep your current one.';
        } else {
            $newPic = $up['path'];
        }
    }

    if (!$errors) {
        if ($adminData['has_profile'] !== null) {
            db_query(
                'UPDATE admin_profiles SET full_name = ?, email = ?, bio = ?, profile_pic = ? WHERE admin_id = ?',
                [$newFullName, $newEmail, $newBio, $newPic, $admin_id]
            );
        } else {
            db_query(
                'INSERT INTO admin_profiles (admin_id, full_name, email, bio, profile_pic) VALUES (?, ?, ?, ?, ?)',
                [$admin_id, $newFullName, $newEmail, $newBio, $newPic]
            );
        }
        // Remove the previous avatar file once the new one is stored.
        if ($newPic !== $profile_pic) {
            delete_upload($profile_pic);
        }
        // NOTE: the login name (admins.adminname) is intentionally NOT changed here; rename on the Team page.
        flash('success', 'Profile saved');
        redirect(route('admin_profile'));
    }
}

$roleLabels = ['superadmin' => 'Superadmin', 'editor' => 'Editor', 'viewer' => 'Viewer'];
$canRename = in_array($loggedRole, ['superadmin', 'editor'], true);
$display = $full_name !== '' ? $full_name : $adminname;

function prof_when(?string $dt): string
{
    $ts = $dt ? strtotime($dt) : false;
    return $ts ? date('j M Y', $ts) : 'Not yet';
}

/** aria attributes for a field with an error. */
function prof_invalid(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . e($field) . '-err"' : '';
}

admin_header('Your profile', 'profile', ['description' => 'Your admin profile.']);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Your profile</h1>
        <p>How you appear to other admins on the Team page.</p>
    </div>
</header>

<div class="adb-profile">
    <section class="sf-panel adb-profile__card" aria-label="Profile summary">
        <img class="sf-avatar sf-avatar--xl" src="<?= e(avatar_url($profile_pic)) ?>" alt="" width="112" height="112">
        <h2 class="adb-profile__name sf-display"><?= e($display) ?></h2>
        <span class="sf-badge adb-role adb-role--<?= e($role) ?>"><?= e($roleLabels[$role] ?? $role) ?></span>
        <?php if ($bio !== ''): ?>
            <p class="adb-profile__bio sf-usertext"><?= nl2br(e($bio)) ?></p>
        <?php endif; ?>
        <dl class="adb-facts">
            <div><dt>Login name</dt><dd><?= e($adminname) ?></dd></div>
            <div><dt>Contact email</dt><dd><?= $email !== '' ? e($email) : '<span class="sf-muted">Not set</span>' ?></dd></div>
            <div><dt>Admin since</dt><dd><?= e(prof_when($adminData['created_at'] ?? null)) ?></dd></div>
        </dl>
    </section>

    <section class="sf-panel" aria-labelledby="edit-title">
        <div class="sf-panel__head"><h2 class="sf-panel__title" id="edit-title">Edit profile</h2></div>
        <?php if ($errors): ?>
            <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div>Your profile was not saved. Fix the highlighted field and save again.</div></div>
        <?php endif; ?>
        <form method="post" action="<?= e(route('admin_profile')) ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <div class="sf-field">
                <label class="sf-label" for="editName">Display name <span class="sf-optional">(optional)</span></label>
                <input class="sf-input" id="editName" type="text" name="editName" maxlength="100" value="<?= e($old['editName']) ?>" autocomplete="name">
            </div>
            <div class="sf-field">
                <label class="sf-label" for="editEmail">Contact email <span class="sf-optional">(optional)</span></label>
                <input class="sf-input" id="editEmail" type="email" name="editEmail" maxlength="191" value="<?= e($old['editEmail']) ?>" autocomplete="email"<?= prof_invalid($errors, 'editEmail') ?>>
                <?php if (isset($errors['editEmail'])): ?><p class="sf-error" id="editEmail-err"><?= e($errors['editEmail']) ?></p><?php endif; ?>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="editBio">Bio <span class="sf-optional">(optional)</span></label>
                <textarea class="sf-textarea" id="editBio" name="editBio" maxlength="500" rows="3" data-autogrow><?= e($old['editBio']) ?></textarea>
                <p class="sf-help">Up to 500 characters.</p>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="profilePic">Photo <span class="sf-optional">(optional)</span></label>
                <input class="sf-input adb-file" id="profilePic" type="file" name="profilePic" accept="image/jpeg,image/png,image/gif,image/webp"<?= prof_invalid($errors, 'profilePic') ?>>
                <?php if (isset($errors['profilePic'])): ?>
                    <p class="sf-error" id="profilePic-err"><?= e($errors['profilePic']) ?></p>
                <?php else: ?>
                    <p class="sf-help">JPG, PNG, GIF or WEBP, up to <?= (int) round(UPLOAD_MAX_BYTES / 1048576) ?> MB. Leave empty to keep your current photo.</p>
                <?php endif; ?>
            </div>
            <p class="sf-small sf-muted">
                Your login name is changed on the Team page<?php if (!$canRename): ?> by an editor or superadmin<?php endif; ?>.
                <?php if ($canRename): ?><a href="<?= e(route('admin_team', ['edit' => $admin_id])) ?>#edit">Change login name</a><?php endif; ?>
            </p>
            <div class="sf-form-actions">
                <button type="submit" name="saveProfile" value="1" class="sf-btn sf-btn--primary">Save profile</button>
            </div>
        </form>
    </section>
</div>
<?php admin_footer();
