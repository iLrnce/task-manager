<?php
header('Cache-Control: no-store');
session_start();
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/mailer.php';
require __DIR__ . '/config/helpers.php';

const MAX_ATTEMPTS   = 5;
const RESEND_SECONDS = 60;

$email = $_SESSION['pending_email'] ?? '';
if ($email === '') {
    header('Location: register.php');
    exit;
}

function load_pending(PDO $pdo, string $email)
{
    $stmt = $pdo->prepare(
        'SELECT *,
                TIMESTAMPDIFF(SECOND, last_sent_at, NOW()) AS since_sent,
                (expires_at <= NOW()) AS expired
         FROM pending_registrations WHERE email = ?'
    );
    $stmt->execute([$email]);
    return $stmt->fetch();
}

$pending = load_pending($pdo, $email);
if (!$pending) {
    unset($_SESSION['pending_email']);
    header('Location: register.php');
    exit;
}

$errors  = [];
$info    = '';
$blocked = false;
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'resend') {
        $wait = RESEND_SECONDS - (int) $pending['since_sent'];

        if ($wait > 0) {
            $errors['general'] = "Please wait $wait seconds before requesting a new code.";
        } else {
            $otp = generate_otp();
            $pdo->prepare(
                'UPDATE pending_registrations
                 SET otp_hash = ?, attempts = 0,
                     expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE), last_sent_at = NOW()
                 WHERE email = ?'
            )->execute([password_hash($otp, PASSWORD_DEFAULT), $email]);

            if (send_otp_email($email, $pending['username'], $otp)) {
                $info = 'A new code was sent to your email.';
            } else {
                $errors['general'] = 'We could not send the email. Please try again later.';
            }
        }
    } else {
        $code = trim($_POST['code'] ?? '');

        if (!preg_match('/^\d{6}$/', $code)) {
            $errors['code'] = 'Enter the 6-digit code.';
        } elseif ($pending['expired']) {
            $errors['code'] = 'This code has expired. Request a new one.';
        } elseif ((int) $pending['attempts'] >= MAX_ATTEMPTS) {
            $errors['code'] = 'Too many wrong attempts. Request a new code.';
        } elseif (!password_verify($code, $pending['otp_hash'])) {
            $pdo->prepare('UPDATE pending_registrations SET attempts = attempts + 1 WHERE email = ?')
                ->execute([$email]);
            $left = MAX_ATTEMPTS - ((int) $pending['attempts'] + 1);
            $errors['code'] = $left > 0
                ? "Incorrect code. $left attempt(s) left."
                : 'Incorrect code. Request a new one.';
        } else {
            // Correct code: create the real account
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)'
                )->execute([$pending['username'], $pending['email'], $pending['password_hash']]);
                $pdo->prepare('DELETE FROM pending_registrations WHERE email = ?')->execute([$email]);
                $pdo->commit();

                unset($_SESSION['pending_email']);
                $success = true;
            } catch (PDOException $e) {
                $pdo->rollBack();
                if ($e->getCode() === '23000') {
                    // username or email got taken while they were verifying
                    $pdo->prepare('DELETE FROM pending_registrations WHERE email = ?')->execute([$email]);
                    unset($_SESSION['pending_email']);
                    $blocked = true;
                    $errors['general'] = 'That username or email was taken in the meantime. Please register again.';
                } else {
                    $errors['general'] = 'Something went wrong. Please try again.';
                }
            }
        }
    }

    if (!$blocked && !$success) {
        $pending = load_pending($pdo, $email);
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify email | Task Manager</title>
    <?php if ($success): ?>
        <meta http-equiv="refresh" content="3;url=login.php">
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
                <h1 class="h4 fw-bold mb-1">Account created!</h1>
                <p class="text-muted small mb-3">Redirecting you to the login page...</p>
                <div class="redirect-track" role="progressbar" aria-label="Redirecting to login">
                    <div class="redirect-fill"></div>
                </div>
                <a href="login.php" class="small d-inline-block mt-3">Go now</a>
            </div>
        <?php else: ?>
            <div class="text-center mb-3">
                <div class="brand-icon mx-auto mb-2">
                    <i class="fa-solid fa-envelope-circle-check"></i>
                </div>
                <h1 class="h4 fw-bold mb-0">Check your email</h1>
                <?php if (!$blocked): ?>
                    <p class="text-muted small mb-0">
                        We sent a 6-digit code to <strong><?= htmlspecialchars(mask_email($email)) ?></strong>
                    </p>
                <?php endif; ?>
            </div>

            <?php if ($info): ?>
                <div class="alert alert-success py-2 small"><?= htmlspecialchars($info) ?></div>
            <?php endif; ?>

            <?php if (isset($errors['general'])): ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
            <?php endif; ?>

            <?php if ($blocked): ?>
                <a href="register.php" class="btn btn-primary w-100">Back to register</a>
            <?php else: ?>
                <form method="POST" action="verify.php" novalidate>
                    <input type="hidden" name="action" value="verify">
                    <div class="mb-3">
                        <label for="code" class="form-label small mb-1">Verification code</label>
                        <input type="text"
                            class="form-control otp-input <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                            id="code" name="code" inputmode="numeric" maxlength="6"
                            autocomplete="one-time-code" placeholder="000000" required autofocus>
                        <?php if (isset($errors['code'])): ?>
                            <div class="invalid-feedback"><?= htmlspecialchars($errors['code']) ?></div>
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Verify and create account</button>
                </form>

                <form method="POST" action="verify.php" class="text-center mt-3">
                    <input type="hidden" name="action" value="resend">
                    <span class="text-muted small">Didn't get it?</span>
                    <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Resend code</button>
                </form>

                <p class="text-center text-muted small mt-2 mb-0">
                    Wrong email? <a href="register.php">Start over</a>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <script src="assets/js/app.js"></script>
</body>

</html>