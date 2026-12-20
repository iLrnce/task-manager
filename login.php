<?php
header('Cache-Control: no-store');
session_start();
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/mailer.php';

// Already logged in? Skip the login page.
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$errors  = [];
$old     = ['login' => '', 'password' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login    = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    $old['login']    = $login;
    $old['password'] = $password;

    // 1. Empty fields: these messages reveal nothing about accounts
    if ($login === '') {
        $errors['login'] = 'Enter your username or email.';
    }
    if ($password === '') {
        $errors['password'] = 'Enter your password.';
    }

    // 2. Look the user up
    if (!$errors) {
        if (str_contains($login, '@')) {
            $stmt = $pdo->prepare('SELECT id, username, email, password_hash FROM users WHERE email = ?');
            $stmt->execute([strtolower($login)]);
        } else {
            $stmt = $pdo->prepare('SELECT id, username, email, password_hash FROM users WHERE username = ?');
            $stmt->execute([$login]);
        }
        $user = $stmt->fetch();

        // 3. Check the password. A missing user or a Google-only account
        //    (NULL hash) fails the same way as a wrong password.
        $hash  = $user['password_hash'] ?? null;
        $valid = $hash !== null && password_verify($password, $hash);

        if (!$valid) {
            $errors['credentials'] = 'Wrong username or password.';
        } else {
            try {
                // Don't send a new code if one went out in the last 60 seconds
                $stmt = $pdo->prepare(
                    'SELECT TIMESTAMPDIFF(SECOND, last_sent_at, NOW())
                     FROM login_otps WHERE user_id = ?'
                );
                $stmt->execute([$user['id']]);
                $since = $stmt->fetchColumn();

                $sent = true;
                if ($since === false || (int) $since >= 60) {
                    $otp = generate_otp();

                    $pdo->prepare('DELETE FROM login_otps WHERE user_id = ?')->execute([$user['id']]);
                    $pdo->prepare(
                        'INSERT INTO login_otps (user_id, otp_hash, attempts, expires_at, last_sent_at)
                         VALUES (?, ?, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())'
                    )->execute([$user['id'], password_hash($otp, PASSWORD_DEFAULT)]);

                    $sent = send_login_code_email($user['email'], $user['username'], $otp);
                }

                if ($sent) {
                    session_regenerate_id(true);
                    $_SESSION['login_pending_user'] = (int) $user['id'];
                    header('Location: login-verify.php');
                    exit;
                }

                $errors['general'] = 'We could not send the login code. Please try again later.';
            } catch (PDOException $e) {
                $errors['general'] = 'Something went wrong. Please try again.';
            }
        }
    }
}

$loginInvalid    = isset($errors['login']) || isset($errors['credentials']);
$passwordInvalid = isset($errors['password']) || isset($errors['credentials']);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in | Task Manager</title>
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
        <div class="text-center mb-3">
            <div class="brand-icon mx-auto mb-2">
                <i class="fa-solid fa-clipboard-list"></i>
            </div>
            <h1 class="h4 fw-bold mb-0">Welcome</h1>
            <p class="text-muted small mb-0">Log in to manage your tasks</p>
        </div>

        <?php if (isset($errors['general'])): ?>
            <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" novalidate>
            <div class="mb-2">
                <label for="login" class="form-label small mb-1">Email or username</label>
                <input type="text"
                    class="form-control <?= $loginInvalid ? 'is-invalid' : '' ?>"
                    id="login" name="login"
                    value="<?= htmlspecialchars($old['login']) ?>"
                    autocomplete="username" required autofocus>
                <?php if (isset($errors['login'])): ?>
                    <div class="invalid-feedback"><?= htmlspecialchars($errors['login']) ?></div>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label small mb-1">Password</label>
                <div class="input-group">
                    <input type="password"
                        class="form-control <?= $passwordInvalid ? 'is-invalid' : '' ?>"
                        id="password" name="password"
                        value="<?= htmlspecialchars($old['password']) ?>"
                        autocomplete="current-password" required>
                    <button class="btn btn-outline-secondary toggle-password" type="button"
                        data-target="password">Show</button>
                </div>
                <?php if (isset($errors['password'])): ?>
                    <div class="invalid-feedback d-block"><?= htmlspecialchars($errors['password']) ?></div>
                <?php elseif (isset($errors['credentials'])): ?>
                    <div class="invalid-feedback d-block"><?= htmlspecialchars($errors['credentials']) ?></div>
                <?php endif; ?>
                <div class="text-end mt-1">
                    <a href="forgot-password.php" class="small">Forgot password?</a>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100">Log in</button>
        </form>

        <p class="text-center text-muted small mt-3 mb-0">
            No account yet? <a href="register.php">Create one</a>
        </p>

    </main>

    <script src="assets/js/app.js"></script>
</body>

</html>