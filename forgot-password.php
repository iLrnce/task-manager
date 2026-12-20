<?php
header('Cache-Control: no-store');
session_start();
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/mailer.php';

$errors = [];
$old = ['email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $old['email'] = $email;

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);

            if ($stmt->fetch()) {
                // Only email if the last code was sent over 60 seconds ago
                $stmt = $pdo->prepare(
                    'SELECT TIMESTAMPDIFF(SECOND, last_sent_at, NOW())
                     FROM password_resets WHERE email = ?'
                );
                $stmt->execute([$email]);
                $since = $stmt->fetchColumn();

                if ($since === false || (int) $since >= 60) {
                    $otp = generate_otp();

                    $pdo->prepare('DELETE FROM password_resets WHERE email = ?')->execute([$email]);
                    $pdo->prepare(
                        'INSERT INTO password_resets (email, otp_hash, attempts, expires_at, last_sent_at)
                         VALUES (?, ?, 0, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())'
                    )->execute([$email, password_hash($otp, PASSWORD_DEFAULT)]);

                    send_reset_email($email, $otp);
                }
            }

            // Same result whether or not the account exists
            $_SESSION['reset_email'] = $email;
            header('Location: reset-password.php');
            exit;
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
    <title>Forgot password | Task Manager</title>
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
                <i class="fa-solid fa-key" style="font-size: 1.75rem;"></i>
            </div>
            <h1 class="h4 fw-bold mb-0">Forgot password?</h1>
            <p class="text-muted small mb-0">Enter your email and we'll send you a code</p>
        </div>

        <?php if (isset($errors['general'])): ?>
            <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
        <?php endif; ?>

        <form method="POST" action="forgot-password.php" novalidate>
            <div class="mb-3">
                <label for="email" class="form-label small mb-1">Email</label>
                <input type="email"
                    class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                    id="email" name="email"
                    value="<?= htmlspecialchars($old['email']) ?>"
                    placeholder="you@example.com" required autofocus>
                <?php if (isset($errors['email'])): ?>
                    <div class="invalid-feedback"><?= htmlspecialchars($errors['email']) ?></div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary w-100">Send code</button>
        </form>

        <p class="text-center text-muted small mt-3 mb-0">
            <a href="login.php">Back to log in</a>
        </p>
    </main>

    <script src="assets/js/app.js"></script>
</body>

</html>