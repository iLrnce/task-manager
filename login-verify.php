<?php
header('Cache-Control: no-store');
session_start();
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/mailer.php';
require __DIR__ . '/config/helpers.php';

const MAX_ATTEMPTS   = 5;
const RESEND_SECONDS = 60;

// Already fully logged in? Go to the app.
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$userId = $_SESSION['login_pending_user'] ?? 0;
if (!$userId) {
    header('Location: login.php');
    exit;
}

function load_login_otp(PDO $pdo, int $userId)
{
    $stmt = $pdo->prepare(
        'SELECT o.*, u.username, u.email,
                TIMESTAMPDIFF(SECOND, o.last_sent_at, NOW()) AS since_sent,
                (o.expires_at <= NOW()) AS expired
         FROM login_otps o
         JOIN users u ON u.id = o.user_id
         WHERE o.user_id = ?'
    );
    $stmt->execute([$userId]);
    return $stmt->fetch();
}

$row = load_login_otp($pdo, (int) $userId);
if (!$row) {
    unset($_SESSION['login_pending_user']);
    header('Location: login.php');
    exit;
}

$errors      = [];
$info        = '';
$success     = false;
$welcomeName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'resend') {
        $wait = RESEND_SECONDS - (int) $row['since_sent'];

        if ($wait > 0) {
            $errors['general'] = "Please wait $wait seconds before requesting a new code.";
        } else {
            $otp = generate_otp();
            $pdo->prepare(
                'UPDATE login_otps
                 SET otp_hash = ?, attempts = 0,
                     expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE), last_sent_at = NOW()
                 WHERE user_id = ?'
            )->execute([password_hash($otp, PASSWORD_DEFAULT), $userId]);

            if (send_login_code_email($row['email'], $row['username'], $otp)) {
                $info = 'A new code was sent to your email.';
            } else {
                $errors['general'] = 'We could not send the email. Please try again later.';
            }
        }
    } else {
        $code = trim($_POST['code'] ?? '');

        if (!preg_match('/^\d{6}$/', $code)) {
            $errors['code'] = 'Enter the 6-digit code.';
        } elseif ($row['expired']) {
            $errors['code'] = 'This code has expired. Request a new one.';
        } elseif ((int) $row['attempts'] >= MAX_ATTEMPTS) {
            $errors['code'] = 'Too many wrong attempts. Request a new code.';
        } elseif (!password_verify($code, $row['otp_hash'])) {
            $pdo->prepare('UPDATE login_otps SET attempts = attempts + 1 WHERE user_id = ?')
                ->execute([$userId]);
            $left = MAX_ATTEMPTS - ((int) $row['attempts'] + 1);
            $errors['code'] = $left > 0
                ? "Incorrect code. $left attempt(s) left."
                : 'Incorrect code. Request a new one.';
        } else {
            // Correct code: this is the moment the user becomes logged in
            $pdo->prepare('DELETE FROM login_otps WHERE user_id = ?')->execute([$userId]);

            session_regenerate_id(true);
            unset($_SESSION['login_pending_user']);
            $_SESSION['user_id'] = (int) $userId;

            $success     = true;
            $welcomeName = $row['username'];
        }
    }

    if (!$success) {
        $row = load_login_otp($pdo, (int) $userId) ?: $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confirm login | Task Manager</title>
    <?php if ($success): ?>
        <meta http-equiv="refresh" content="3;url=index.php">
    <?php endif; ?>
    <script>
        document.documentElement.setAttribute(
            'data-bs-theme', localStorage.getItem('theme') || 'light'
        );
    </script>
    <script src="https://kit.fontawesome.com/7da880ac67.js" crossorigin="anonymous"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>

<body class="auth-page">
    <button type="button" id="themeToggle" class="btn btn-outline-secondary theme-toggle"
        aria-label="Toggle light/dark theme">
        <i class="fa-solid fa-moon icon-moon"></i>
        <i class="fa-solid fa-sun icon-sun"></i>
    </button>

    <main class="auth-card card border-0 shadow-lg p-4">
        <?php if ($success): ?>
            <div class="text-center py-2">
                <div class="success-icon mx-auto mb-3">
                    <i class="fa-solid fa-check"></i>
                </div>
                <h1 class="h4 fw-bold mb-1">Welcome back, <?= htmlspecialchars($welcomeName) ?>!</h1>
                <p class="text-muted small mb-3">Taking you to your tasks...</p>
                <div class="redirect-track" role="progressbar" aria-label="Redirecting to your tasks">
                    <div class="redirect-fill"></div>
                </div>
                <a href="index.php" class="small d-inline-block mt-3">Go now</a>
            </div>
        <?php else: ?>
            <div class="text-center mb-3">
                <div class="brand-icon mx-auto mb-2">
                    <i class="fa-solid fa-shield-halved" style="font-size: 1.75rem;"></i>
                </div>
                <h1 class="h4 fw-bold mb-0">Confirm it's you</h1>
                <p class="text-muted small mb-0">
                    We sent a 6-digit code to <strong><?= htmlspecialchars(mask_email($row['email'])) ?></strong>
                </p>
            </div>

            <?php if ($info): ?>
                <div class="alert alert-success py-2 small"><?= htmlspecialchars($info) ?></div>
            <?php endif; ?>

            <?php if (isset($errors['general'])): ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
            <?php endif; ?>

            <form method="POST" action="login-verify.php" novalidate>
                <input type="hidden" name="action" value="verify">
                <div class="mb-3">
                    <label for="code" class="form-label small mb-1">Login code</label>
                    <input type="text"
                        class="form-control otp-input <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                        id="code" name="code" inputmode="numeric" maxlength="6"
                        autocomplete="one-time-code" placeholder="000000" required autofocus>
                    <?php if (isset($errors['code'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['code']) ?></div>
                    <?php endif; ?>
                </div>
                <button type="submit" class="btn btn-primary w-100">Verify and log in</button>
            </form>

            <form method="POST" action="login-verify.php" class="text-center mt-3">
                <input type="hidden" name="action" value="resend">
                <span class="text-muted small">Didn't get it?</span>
                <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Resend code</button>
            </form>

            <p class="text-center text-muted small mt-2 mb-0">
                <a href="login.php">Back to log in</a>
            </p>
        <?php endif; ?>
    </main>

    <script src="assets/js/app.js"></script>
</body>

</html>