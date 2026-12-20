<?php
header('Cache-Control: no-store');
session_start();
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/validation.php';

const MAX_ATTEMPTS = 5;

$email = $_SESSION['reset_email'] ?? '';
if ($email === '') {
    header('Location: forgot-password.php');
    exit;
}

$errors  = [];
$success = false;
$old = ['password' => '', 'confirm_password' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code     = trim($_POST['code'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    $old = ['password' => $password, 'confirm_password' => $confirm];

    if (!preg_match('/^\d{6}$/', $code)) {
        $errors['code'] = 'Enter the 6-digit code.';
    }

    if ($msg = validate_password($password)) {
        $errors['password'] = $msg;
    }

    if ($confirm === '') {
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'SELECT *, (expires_at <= NOW()) AS expired
                 FROM password_resets WHERE email = ?'
            );
            $stmt->execute([$email]);
            $row = $stmt->fetch();

            $generic = 'That code is incorrect or has expired.';

            if (!$row || $row['expired'] || (int) $row['attempts'] >= MAX_ATTEMPTS) {
                $errors['code'] = $generic;
            } elseif (!password_verify($code, $row['otp_hash'])) {
                $pdo->prepare('UPDATE password_resets SET attempts = attempts + 1 WHERE email = ?')
                    ->execute([$email]);
                $errors['code'] = $generic;
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE email = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $email]);
                $pdo->prepare('DELETE FROM password_resets WHERE email = ?')->execute([$email]);
                $pdo->commit();

                unset($_SESSION['reset_email']);
                $success = true;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors['general'] = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset password | Task Manager</title>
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
                <h1 class="h4 fw-bold mb-1">Password updated!</h1>
                <p class="text-muted small mb-3">Redirecting you to the login page...</p>
                <div class="redirect-track" role="progressbar" aria-label="Redirecting to login">
                    <div class="redirect-fill"></div>
                </div>
                <a href="login.php" class="small d-inline-block mt-3">Go now</a>
            </div>
        <?php else: ?>
            <div class="text-center mb-3">
                <div class="brand-icon mx-auto mb-2">
                    <i class="fa-solid fa-lock"></i>
                </div>
                <h1 class="h4 fw-bold mb-0">Reset password</h1>
                <p class="text-muted small mb-0">
                    If an account exists for <strong><?= htmlspecialchars($email) ?></strong>,
                    we sent a 6-digit code.
                </p>
            </div>

            <?php if (isset($errors['general'])): ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
            <?php endif; ?>

            <form method="POST" action="reset-password.php" novalidate>
                <div class="mb-2">
                    <label for="code" class="form-label small mb-1">Verification code</label>
                    <input type="text"
                        class="form-control otp-input <?= isset($errors['code']) ? 'is-invalid' : '' ?>"
                        id="code" name="code" inputmode="numeric" maxlength="6"
                        autocomplete="one-time-code" placeholder="000000" required autofocus>
                    <?php if (isset($errors['code'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['code']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-2">
                    <label for="password" class="form-label small mb-1">New password</label>
                    <div class="input-group">
                        <input type="password"
                            class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                            id="password" name="password" autocomplete="new-password"
                            value="<?= htmlspecialchars($old['password']) ?>" required>
                        <button class="btn btn-outline-secondary toggle-password" type="button"
                            data-target="password">Show</button>
                    </div>
                    <?php if (isset($errors['password'])): ?>
                        <div class="invalid-feedback d-block"><?= htmlspecialchars($errors['password']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="confirm_password" class="form-label small mb-1">Confirm new password</label>
                    <div class="input-group">
                        <input type="password"
                            class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                            id="confirm_password" name="confirm_password" autocomplete="new-password"
                            value="<?= htmlspecialchars($old['confirm_password']) ?>" required>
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

                <button type="submit" class="btn btn-primary w-100">Reset password</button>
            </form>

            <p class="text-center text-muted small mt-3 mb-0">
                Didn't get a code? <a href="forgot-password.php">Try again</a>
                &middot; <a href="login.php">Back to log in</a>
            </p>
        <?php endif; ?>
    </main>

    <script src="assets/js/app.js"></script>
</body>

</html>