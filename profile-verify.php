<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/auth.php';
require __DIR__ . '/config/mailer.php';
require __DIR__ . '/config/helpers.php';

const MAX_ATTEMPTS   = 5;
const RESEND_SECONDS = 60;

$userId = (int) $currentUser['id'];

function load_change(PDO $pdo, int $userId)
{
    $stmt = $pdo->prepare(
        'SELECT *,
                TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) AS since_sent,
                (expires_at <= NOW()) AS expired
         FROM profile_changes WHERE user_id = ?'
    );
    $stmt->execute([$userId]);
    return $stmt->fetch();
}

$change = load_change($pdo, $userId);
if (!$change) {
    header('Location: profile.php');
    exit;
}

$labels = ['username' => 'username', 'email' => 'email address', 'password' => 'password'];
$what   = $labels[$change['field']];
// An email change sends the code to the NEW address, the rest to the current one
$sendTo = $change['field'] === 'email' ? $change['new_value'] : $currentUser['email'];

$pageTitle  = 'Confirm change';
$activePage = 'profile';
$errors     = [];
$info       = '';
$success    = false;
$blocked    = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'cancel') {
        $pdo->prepare('DELETE FROM profile_changes WHERE user_id = ?')->execute([$userId]);
        header('Location: profile.php');
        exit;
    }

    if ($action === 'resend') {
        $wait = RESEND_SECONDS - (int) $change['since_sent'];

        if ($wait > 0) {
            $errors['general'] = "Please wait $wait seconds before requesting a new code.";
        } else {
            $otp = generate_otp();
            $pdo->prepare(
                'UPDATE profile_changes
                 SET otp_hash = ?, attempts = 0,
                     expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE), last_sent_at = NOW()
                 WHERE user_id = ?'
            )->execute([password_hash($otp, PASSWORD_DEFAULT), $userId]);

            if (send_profile_code_email($sendTo, $currentUser['username'] ?? '', $otp, $change['field'])) {
                $info = 'A new code was sent.';
            } else {
                $errors['general'] = 'We could not send the email. Please try again later.';
            }
        }
    } else {
        $code = trim($_POST['code'] ?? '');

        if (!preg_match('/^\d{6}$/', $code)) {
            $errors['code'] = 'Enter the 6-digit code.';
        } elseif ($change['expired']) {
            $errors['code'] = 'This code has expired. Request a new one.';
        } elseif ((int) $change['attempts'] >= MAX_ATTEMPTS) {
            $errors['code'] = 'Too many wrong attempts. Request a new code.';
        } elseif (!password_verify($code, $change['otp_hash'])) {
            $pdo->prepare('UPDATE profile_changes SET attempts = attempts + 1 WHERE user_id = ?')
                ->execute([$userId]);
            $left = MAX_ATTEMPTS - ((int) $change['attempts'] + 1);
            $errors['code'] = $left > 0
                ? "Incorrect code. $left attempt(s) left."
                : 'Incorrect code. Request a new one.';
        } else {
            // Correct code: apply the change
            $column = ['username' => 'username', 'email' => 'email', 'password' => 'password_hash'][$change['field']];

            try {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE users SET $column = ? WHERE id = ?")
                    ->execute([$change['new_value'], $userId]);
                $pdo->prepare('DELETE FROM profile_changes WHERE user_id = ?')->execute([$userId]);
                $pdo->commit();

                if ($change['field'] === 'password') {
                    session_regenerate_id(true);
                }
                $success = true;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    // Someone else took that username or email in the meantime
                    $pdo->prepare('DELETE FROM profile_changes WHERE user_id = ?')->execute([$userId]);
                    $blocked = true;
                    $errors['general'] = "That $what was taken in the meantime. Please try another.";
                } else {
                    $errors['general'] = 'Something went wrong. Please try again.';
                }
            }
        }
    }

    if (!$success && !$blocked) {
        $change = load_change($pdo, $userId) ?: $change;
    }
}

if ($success) {
    $extraHead = '<meta http-equiv="refresh" content="3;url=profile.php">';
}

require __DIR__ . '/includes/header.php';
?>

<div class="mx-auto profile-wrap">
    <div class="card border-0 shadow-sm p-4">

        <?php if ($success): ?>
            <div class="text-center py-2">
                <div class="success-icon mx-auto mb-3">
                    <i class="fa-solid fa-check"></i>
                </div>
                <h1 class="h4 fw-bold mb-1">Profile updated!</h1>
                <p class="text-muted small mb-3">Your <?= htmlspecialchars($what) ?> was changed. Taking you back to your profile...</p>
                <div class="redirect-track" role="progressbar" aria-label="Redirecting to your profile">
                    <div class="redirect-fill"></div>
                </div>
                <a href="profile.php" class="small d-inline-block mt-3">Go now</a>
            </div>

        <?php elseif ($blocked): ?>
            <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
            <a href="profile.php" class="btn btn-primary w-100">Back to profile</a>

        <?php else: ?>
            <div class="text-center mb-3">
                <div class="brand-icon mx-auto mb-2">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <h1 class="h4 fw-bold mb-0">Confirm your change</h1>
                <p class="text-muted small mb-0">
                    We sent a 6-digit code to
                    <strong><?= htmlspecialchars(mask_email($sendTo)) ?></strong>
                    to confirm changing your <?= htmlspecialchars($what) ?>.
                </p>
            </div>

            <?php if ($info): ?>
                <div class="alert alert-success py-2 small"><?= htmlspecialchars($info) ?></div>
            <?php endif; ?>

            <?php if (isset($errors['general'])): ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
            <?php endif; ?>

            <form method="POST" action="profile-verify.php" novalidate>
                <input type="hidden" name="action" value="verify">
                <div class="mb-3">
                    <label for="code" class="form-label small mb-1">Verification code</label>
                    <input type="text"
                        class="form-control otp-input <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                        id="code" name="code" inputmode="numeric" maxlength="6"
                        autocomplete="one-time-code" placeholder="000000" autofocus>
                    <?php if (isset($errors['code'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['code']) ?></div>
                    <?php endif; ?>
                </div>
                <button type="submit" class="btn btn-primary w-100">Confirm change</button>
            </form>

            <form method="POST" action="profile-verify.php" class="text-center mt-3">
                <input type="hidden" name="action" value="resend">
                <span class="text-muted small">Didn't get it?</span>
                <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Resend code</button>
            </form>

            <form method="POST" action="profile-verify.php" class="text-center mt-2">
                <input type="hidden" name="action" value="cancel">
                <button type="submit" class="btn btn-link btn-sm text-muted p-0">Cancel this change</button>
            </form>
        <?php endif; ?>

    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>