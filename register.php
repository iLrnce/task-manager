<?php
header('Cache-Control: no-store');
session_start();
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/mailer.php';

$errors = [];
// inside the POST block, replacing the old $old = [...] line
$old = ['username' => '', 'email' => '', 'password' => '', 'confirm_password' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    $old = [
        'username'         => $username,
        'email'            => $email,
        'password'         => $password,
        'confirm_password' => $confirm,
    ];

    // 2. Validate the username
    if (!preg_match('/^[A-Za-z0-9]{6,30}$/', $username)) {
        $errors['username'] = 'Use 6-30 characters: letters and numbers only.';
    }

    // 3. Validate the email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }

    // 4. Validate the password, one rule at a time
    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    } elseif (preg_match('/\s/', $password)) {
        $errors['password'] = 'Password cannot contain spaces.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errors['password'] = 'Add at least one uppercase letter.';
    } elseif (!preg_match('/\d/', $password)) {
        $errors['password'] = 'Add at least one number.';
    } elseif (!preg_match('/[^A-Za-z0-9\s]/', $password)) {
        $errors['password'] = 'Add at least one special character, like . or !';
    }

    // 5. Confirm password
    if ($confirm === '') {
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    // 6. Check that username and email are free (only if their format is OK)
    if (!isset($errors['username'])) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors['username'] = 'That username is taken.';
        }
    }

    if (!isset($errors['email'])) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors['email'] = 'That email is already registered.';
        }
    }

    // 7. No errors: save the user
    // 7. Anti-spam: don't resend to the same email within 60 seconds
    if (!$errors) {
        $stmt = $pdo->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, last_sent_at, NOW())
             FROM pending_registrations WHERE email = ?'
        );
        $stmt->execute([$email]);
        $since = $stmt->fetchColumn();

        if ($since !== false && (int) $since < 60) {
            $errors['email'] = 'A code was just sent. Please wait a minute before trying again.';
        }
    }

    // 8. Save a pending registration and email the code
    if (!$errors) {
        $otp = generate_otp();

        try {
            $pdo->prepare('DELETE FROM pending_registrations WHERE email = ?')->execute([$email]);

            $stmt = $pdo->prepare(
                'INSERT INTO pending_registrations
                    (username, email, password_hash, otp_hash, attempts, expires_at, last_sent_at)
                 VALUES (?, ?, ?, ?, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())'
            );
            $stmt->execute([
                $username,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                password_hash($otp, PASSWORD_DEFAULT),
            ]);

            if (send_otp_email($email, $username, $otp)) {
                $_SESSION['pending_email'] = $email;
                header('Location: verify.php');
                exit;
            }

            $errors['general'] = 'We could not send the verification email. Please try again later.';
        } catch (PDOException $e) {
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
    <title>Create account | Task Manager</title>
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
                <i class="fa-solid fa-user-plus"></i>
            </div>
            <h1 class="h4 fw-bold mb-0">Create account</h1>
            <p class="text-muted small mb-0">Sign up to start managing tasks</p>
        </div>

        <?php if (isset($errors['general'])): ?>
            <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
        <?php endif; ?>

        <form method="POST" action="register.php" novalidate>
            <div class="mb-2">
                <label for="username" class="form-label small mb-1">Username</label>
                <input type="text"
                    class="form-control <?= isset($errors['username']) ? 'is-invalid' : '' ?>"
                    id="username" name="username"
                    value="<?= htmlspecialchars($old['username']) ?>"
                    placeholder="letters, numbers, underscore" maxlength="30" required autofocus>
                <?php if (isset($errors['username'])): ?>
                    <div class="invalid-feedback"><?= htmlspecialchars($errors['username']) ?></div>
                <?php endif; ?>
            </div>

            <div class="mb-2">
                <label for="email" class="form-label small mb-1">Email</label>
                <input type="email"
                    class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                    id="email" name="email"
                    value="<?= htmlspecialchars($old['email']) ?>"
                    placeholder="you@example.com" required>
                <?php if (isset($errors['email'])): ?>
                    <div class="invalid-feedback"><?= htmlspecialchars($errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <div class="mb-2">
                <label for="password" class="form-label small mb-1">Password</label>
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
                <label for="confirm_password" class="form-label small mb-1">Confirm password</label>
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
                </ul>
            </div>

            <button type="submit" class="btn btn-primary w-100">Create account</button>
        </form>

        <p class="text-center text-muted small mt-3 mb-0">
            Already have an account? <a href="login.php">Log in</a>
        </p>
    </main>

    <script src="assets/js/app.js"></script>
</body>

</html>