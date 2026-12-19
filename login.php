<?php
$error = ''; // login logic will fill this in later
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in | Task Manager</title>
    <script>
        // Apply saved theme before the page paints (avoids a flash)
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
                <i class="fa-solid fa-clipboard-list" style="font-size: 1.75rem;"></i>
            </div>
            <h1 class="h4 fw-bold mb-0">Welcome</h1>
            <p class="text-muted small mb-0">Log in to manage your tasks</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <a href="#" class="btn btn-outline-secondary w-100 d-flex align-items-center justify-content-center gap-2 mb-2">
            <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z" />
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z" />
                <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z" />
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z" />
            </svg>
            Continue with Google
        </a>

        <div class="divider text-muted small my-2"><span>or</span></div>

        <form method="POST" action="login.php" novalidate>
            <div class="mb-2">
                <label for="email" class="form-label small mb-1">Email</label>
                <input type="email" class="form-control" id="email"
                    name="email" placeholder="you@example.com" required autofocus>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label small mb-1">Password</label>
                <div class="input-group">
                    <input type="password" class="form-control" id="password"
                        name="password" placeholder="Enter password" required>
                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">Show</button>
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