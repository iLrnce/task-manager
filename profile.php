<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/auth.php';
require __DIR__ . '/config/validation.php';
require __DIR__ . '/config/mailer.php';
require __DIR__ . '/config/helpers.php';

const AVATAR_DIR       = __DIR__ . '/uploads/avatars/';
const AVATAR_MAX_BYTES = 2 * 1024 * 1024;

// Returns [filename, null] on success or [null, error message]
function save_avatar(array $file): array
{
    if (!extension_loaded('gd')) {
        return [null, 'Image processing is not available on this server.'];
    }

    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return [null, 'Choose an image first.'];
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'Upload failed. Try an image under 2 MB.'];
    }
    if ($file['size'] > AVATAR_MAX_BYTES) {
        return [null, 'Image must be 2 MB or smaller.'];
    }

    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        return [null, 'That file is not a valid image.'];
    }
    [$w, $h, $type] = $info;
    if ($w > 6000 || $h > 6000) {
        return [null, 'That image is too large. Use one under 6000 pixels.'];
    }

    $src = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']),
        IMAGETYPE_PNG  => @imagecreatefrompng($file['tmp_name']),
        IMAGETYPE_WEBP => @imagecreatefromwebp($file['tmp_name']),
        default        => false,
    };
    if (!$src) {
        return [null, 'Use a JPG, PNG, or WebP image.'];
    }

    // Center-crop to a square, shrink to 256x256, save as a fresh JPEG
    $side = min($w, $h);
    $out  = imagecreatetruecolor(256, 256);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 256, 256, $side, $side);

    if (!is_dir(AVATAR_DIR)) {
        mkdir(AVATAR_DIR, 0755, true);
    }
    $name = 'u' . bin2hex(random_bytes(10)) . '.jpg';
    if (!imagejpeg($out, AVATAR_DIR . $name, 85)) {
        return [null, 'Could not save the image.'];
    }
    return [$name, null];
}

function current_password_hash(PDO $pdo, int $userId): ?string
{
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $hash = $stmt->fetchColumn();
    return $hash === false ? null : $hash;
}

// Saves a pending change and emails the code. Returns an error message, or null on success.
function start_change(PDO $pdo, array $user, string $field, string $newValue, string $sendTo): ?string
{
    $stmt = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) FROM profile_changes WHERE user_id = ?'
    );
    $stmt->execute([$user['id']]);
    $since = $stmt->fetchColumn();
    if ($since !== false && (int) $since < 60) {
        return 'A code was just sent. Please wait a minute before trying again.';
    }

    $otp = generate_otp();
    $pdo->prepare('DELETE FROM profile_changes WHERE user_id = ?')->execute([$user['id']]);
    $pdo->prepare(
        'INSERT INTO profile_changes (user_id, field, new_value, otp_hash, attempts, expires_at, last_sent_at)
         VALUES (?, ?, ?, ?, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())'
    )->execute([$user['id'], $field, $newValue, password_hash($otp, PASSWORD_DEFAULT)]);

    if (!send_profile_code_email($sendTo, $user['username'] ?? '', $otp, $field)) {
        $pdo->prepare('DELETE FROM profile_changes WHERE user_id = ?')->execute([$user['id']]);
        return 'We could not send the verification email. Please try again later.';
    }
    return null;
}

$pageTitle  = 'Profile';
$activePage = 'profile';
$userId     = (int) $currentUser['id'];

$errors = [];
$open   = ''; // which edit section stays open after an error
$old    = [
    'username' => '',
    'new_email' => '',
    'email_password' => '',
    'current_password' => '',
    'password' => '',
    'confirm_password' => '',
];

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'avatar') {
        [$name, $err] = save_avatar($_FILES['avatar'] ?? []);
        if ($err) {
            $errors['avatar'] = $err;
        } else {
            $pdo->prepare('UPDATE users SET avatar = ? WHERE id = ?')->execute([$name, $userId]);
            if (!empty($currentUser['avatar'])) {
                @unlink(AVATAR_DIR . basename($currentUser['avatar']));
            }
            $_SESSION['flash'] = 'Photo updated.';
            header('Location: profile.php');
            exit;
        }
    } elseif ($action === 'remove_avatar') {
        if (!empty($currentUser['avatar'])) {
            $pdo->prepare('UPDATE users SET avatar = NULL WHERE id = ?')->execute([$userId]);
            @unlink(AVATAR_DIR . basename($currentUser['avatar']));
        }
        $_SESSION['flash'] = 'Photo removed.';
        header('Location: profile.php');
        exit;
    } elseif ($action === 'username') {
        $open = 'username';
        $username = trim($_POST['username'] ?? '');
        $old['username'] = $username;

        if (!preg_match('/^[A-Za-z0-9]{6,30}$/', $username)) {
            $errors['username'] = 'Use 6-30 characters: letters and numbers only.';
        } elseif (strcasecmp($username, (string) $currentUser['username']) === 0) {
            $errors['username'] = 'That is already your username.';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ?');
            $stmt->execute([$username, $userId]);
            if ($stmt->fetch()) {
                $errors['username'] = 'That username is taken.';
            }
        }

        if (!$errors) {
            $err = start_change($pdo, $currentUser, 'username', $username, $currentUser['email']);
            if ($err) {
                $errors['general'] = $err;
            } else {
                header('Location: profile-verify.php');
                exit;
            }
        }
    } elseif ($action === 'email') {
        $open = 'email';
        $newEmail = strtolower(trim($_POST['new_email'] ?? ''));
        $pw       = $_POST['email_password'] ?? '';
        $old['new_email']      = $newEmail;
        $old['email_password'] = $pw;

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $errors['new_email'] = 'Enter a valid email address.';
        } elseif ($newEmail === strtolower($currentUser['email'])) {
            $errors['new_email'] = 'That is already your email.';
        }

        $hash = current_password_hash($pdo, $userId);
        if ($pw === '') {
            $errors['email_password'] = 'Enter your current password.';
        } elseif ($hash === null || !password_verify($pw, $hash)) {
            $errors['email_password'] = 'Incorrect password.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
            $stmt->execute([$newEmail, $userId]);
            if ($stmt->fetch()) {
                $errors['new_email'] = 'That email is already registered.';
            }
        }

        if (!$errors) {
            // The code goes to the NEW address, which proves it is yours
            $err = start_change($pdo, $currentUser, 'email', $newEmail, $newEmail);
            if ($err) {
                $errors['general'] = $err;
            } else {
                header('Location: profile-verify.php');
                exit;
            }
        }
    } elseif ($action === 'password') {
        $open = 'password';
        $cur     = $_POST['current_password'] ?? '';
        $new     = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $old['current_password'] = $cur;
        $old['password']         = $new;
        $old['confirm_password'] = $confirm;

        $hash = current_password_hash($pdo, $userId);
        if ($cur === '') {
            $errors['current_password'] = 'Enter your current password.';
        } elseif ($hash === null || !password_verify($cur, $hash)) {
            $errors['current_password'] = 'Incorrect password.';
        }

        if ($msg = validate_password($new)) {
            $errors['password'] = $msg;
        } elseif ($new === $cur) {
            $errors['password'] = 'Choose a password different from your current one.';
        }

        if ($confirm === '') {
            $errors['confirm_password'] = 'Please confirm your new password.';
        } elseif ($new !== $confirm) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if (!$errors) {
            $err = start_change(
                $pdo,
                $currentUser,
                'password',
                password_hash($new, PASSWORD_DEFAULT),
                $currentUser['email']
            );
            if ($err) {
                $errors['general'] = $err;
            } else {
                header('Location: profile-verify.php');
                exit;
            }
        }
    } else {
        // An upload bigger than the server's limit arrives with no form data at all
        $errors['avatar'] = 'That file is too large. Use an image under 2 MB.';
    }
}

$displayName = $currentUser['username'] ?? '';
$initial     = strtoupper(mb_substr($displayName !== '' ? $displayName : $currentUser['email'], 0, 1));

$extraHead = '<link href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css" rel="stylesheet">';
$extraFoot = '<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>';
require __DIR__ . '/includes/header.php';
?>

<div class="mx-auto profile-wrap">
    <?php if ($flash): ?>
        <div class="alert alert-success py-2 small"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>

    <?php if (isset($errors['general'])): ?>
        <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
    <?php endif; ?>

    <div class="text-center mb-4">
        <!-- Photo -->
        <form method="POST" action="profile.php" enctype="multipart/form-data" id="avatarForm">
            <input type="hidden" name="action" value="avatar">
            <input type="file" name="avatar" id="avatarInput"
                accept="image/jpeg,image/png,image/webp" hidden>
            <div class="avatar-wrap mx-auto">
                <span class="avatar avatar-lg">
                    <?php if (!empty($currentUser['avatar'])): ?>
                        <img src="uploads/avatars/<?= htmlspecialchars($currentUser['avatar']) ?>" alt="Your photo">
                    <?php else: ?>
                        <?= htmlspecialchars($initial) ?>
                    <?php endif; ?>
                </span>
                <button type="button" class="avatar-edit" id="avatarButton" aria-label="Change photo">
                    <i class="fa-solid fa-camera"></i>
                </button>
            </div>
        </form>

        <div class="text-danger small mt-2" id="avatarClientError"></div>
        <?php if (isset($errors['avatar'])): ?>
            <div class="text-danger small mt-2"><?= htmlspecialchars($errors['avatar']) ?></div>
        <?php endif; ?>

        <?php if (!empty($currentUser['avatar'])): ?>
            <form method="POST" action="profile.php" class="mt-2">
                <input type="hidden" name="action" value="remove_avatar">
                <button type="submit" class="btn btn-link btn-sm text-muted p-0">Remove photo</button>
            </form>
        <?php endif; ?>

        <!-- Username -->
        <div class="d-flex justify-content-center align-items-center gap-2 mt-3">
            <h1 class="h4 fw-bold mb-0"><?= htmlspecialchars($displayName) ?></h1>
            <button class="btn btn-sm btn-outline-secondary edit-toggle" type="button"
                data-bs-toggle="collapse" data-bs-target="#editUsername"
                aria-expanded="<?= $open === 'username' ? 'true' : 'false' ?>" aria-controls="editUsername"
                aria-label="Edit username">
                <span class="when-closed"><i class="fa-solid fa-pen"></i></span>
                <span class="when-open"><i class="fa-solid fa-xmark"></i></span>
            </button>
        </div>

        <div class="collapse <?= $open === 'username' ? 'show' : '' ?>" id="editUsername">
            <form method="POST" action="profile.php" class="text-start mt-3" novalidate>
                <input type="hidden" name="action" value="username">
                <label for="username" class="form-label small mb-1">New username</label>
                <input type="text"
                    class="form-control <?= isset($errors['username']) ? 'is-invalid' : '' ?>"
                    id="username" name="username" maxlength="30"
                    value="<?= htmlspecialchars($old['username']) ?>"
                    placeholder="letters and numbers only">
                <?php if (isset($errors['username'])): ?>
                    <div class="invalid-feedback"><?= htmlspecialchars($errors['username']) ?></div>
                <?php endif; ?>
                <div class="form-text">We'll email a code to confirm the change.</div>
                <button type="submit" class="btn btn-primary w-100 mt-2">Send code</button>
            </form>
        </div>
    </div>

    <!-- Email and password -->
    <div class="card border-0 shadow-sm">
        <div class="list-group list-group-flush">

            <div class="list-group-item py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">Email</div>
                        <div class="fw-semibold"><?= htmlspecialchars(mask_email($currentUser['email'])) ?></div>
                    </div>
                    <button class="btn btn-sm btn-outline-secondary edit-toggle" type="button"
                        data-bs-toggle="collapse" data-bs-target="#editEmail"
                        aria-expanded="<?= $open === 'email' ? 'true' : 'false' ?>" aria-controls="editEmail">
                        <span class="when-closed">Edit</span>
                        <span class="when-open">Close</span>
                    </button>
                </div>

                <div class="collapse <?= $open === 'email' ? 'show' : '' ?>" id="editEmail">
                    <form method="POST" action="profile.php" class="mt-3" novalidate>
                        <input type="hidden" name="action" value="email">

                        <div class="mb-2">
                            <label for="new_email" class="form-label small mb-1">New email</label>
                            <input type="email"
                                class="form-control <?= isset($errors['new_email']) ? 'is-invalid' : '' ?>"
                                id="new_email" name="new_email"
                                value="<?= htmlspecialchars($old['new_email']) ?>"
                                placeholder="you@example.com">
                            <?php if (isset($errors['new_email'])): ?>
                                <div class="invalid-feedback"><?= htmlspecialchars($errors['new_email']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-2">
                            <label for="email_password" class="form-label small mb-1">Current password</label>
                            <div class="input-group">
                                <input type="password"
                                    class="form-control <?= isset($errors['email_password']) ? 'is-invalid' : '' ?>"
                                    id="email_password" name="email_password" autocomplete="current-password"
                                    value="<?= htmlspecialchars($old['email_password']) ?>">
                                <button class="btn btn-outline-secondary toggle-password" type="button"
                                    data-target="email_password">Show</button>
                            </div>
                            <?php if (isset($errors['email_password'])): ?>
                                <div class="invalid-feedback d-block"><?= htmlspecialchars($errors['email_password']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="form-text">We'll send a code to the new address.</div>
                        <button type="submit" class="btn btn-primary w-100 mt-2">Send code</button>
                    </form>
                </div>
            </div>

            <div class="list-group-item py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small">Password</div>
                        <div class="fw-semibold">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</div>
                    </div>
                    <button class="btn btn-sm btn-outline-secondary edit-toggle" type="button"
                        data-bs-toggle="collapse" data-bs-target="#editPassword"
                        aria-expanded="<?= $open === 'password' ? 'true' : 'false' ?>" aria-controls="editPassword">
                        <span class="when-closed">Edit</span>
                        <span class="when-open">Close</span>
                    </button>
                </div>

                <div class="collapse <?= $open === 'password' ? 'show' : '' ?>" id="editPassword">
                    <form method="POST" action="profile.php" class="mt-3" novalidate>
                        <input type="hidden" name="action" value="password">

                        <div class="mb-2">
                            <label for="current_password" class="form-label small mb-1">Current password</label>
                            <div class="input-group">
                                <input type="password"
                                    class="form-control <?= isset($errors['current_password']) ? 'is-invalid' : '' ?>"
                                    id="current_password" name="current_password" autocomplete="current-password"
                                    value="<?= htmlspecialchars($old['current_password']) ?>">
                                <button class="btn btn-outline-secondary toggle-password" type="button"
                                    data-target="current_password">Show</button>
                            </div>
                            <?php if (isset($errors['current_password'])): ?>
                                <div class="invalid-feedback d-block"><?= htmlspecialchars($errors['current_password']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-2">
                            <label for="password" class="form-label small mb-1">New password</label>
                            <div class="input-group">
                                <input type="password"
                                    class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                    id="password" name="password" autocomplete="new-password"
                                    value="<?= htmlspecialchars($old['password']) ?>">
                                <button class="btn btn-outline-secondary toggle-password" type="button"
                                    data-target="password">Show</button>
                            </div>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback d-block"><?= htmlspecialchars($errors['password']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-2">
                            <label for="confirm_password" class="form-label small mb-1">Confirm new password</label>
                            <div class="input-group">
                                <input type="password"
                                    class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                                    id="confirm_password" name="confirm_password" autocomplete="new-password"
                                    value="<?= htmlspecialchars($old['confirm_password']) ?>">
                                <button class="btn btn-outline-secondary toggle-password" type="button"
                                    data-target="confirm_password">Show</button>
                            </div>
                            <?php if (isset($errors['confirm_password'])): ?>
                                <div class="invalid-feedback d-block"><?= htmlspecialchars($errors['confirm_password']) ?></div>
                            <?php endif; ?>
                            <ul class="pw-rules" id="pwRules">
                                <li data-rule="length">At least 8 characters</li>
                                <li data-rule="upper">One uppercase letter</li>
                                <li data-rule="number">One number</li>
                                <li data-rule="special">One special character (e.g. . ! @ #)</li>
                                <li data-rule="nospace">No spaces</li>
                            </ul>
                        </div>

                        <div class="form-text">We'll email a code to confirm the change.</div>
                        <button type="submit" class="btn btn-primary w-100 mt-2">Send code</button>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="cropModal" tabindex="-1" aria-labelledby="cropModalLabel"
    aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cropModalLabel">Adjust your photo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="crop-stage">
                    <img id="cropImage" alt="Photo to crop">
                </div>
                <div class="d-flex align-items-center gap-2 mt-3">
                    <i class="fa-solid fa-image small text-muted"></i>
                    <input type="range" class="form-range" id="cropZoom" min="0" max="1" step="0.01" value="0"
                        aria-label="Zoom">
                    <i class="fa-solid fa-image text-muted"></i>
                </div>
                <p class="text-muted small text-center mb-0 mt-2">
                    Drag to move the photo. Use the slider or scroll to zoom.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="cropSave">Save photo</button>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>