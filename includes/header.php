<?php

/** @var array{id: int, username: ?string, email: string} $currentUser */
// Expects: $currentUser (from auth.php), $pageTitle, $activePage
$displayName = $currentUser['username'] ?? '';
$initial     = strtoupper(mb_substr($displayName !== '' ? $displayName : $currentUser['email'], 0, 1));
$activePage  = $activePage ?? '';
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle ?? 'Task Manager') ?> | Task Manager</title>
    <script>
        document.documentElement.setAttribute(
            'data-bs-theme', localStorage.getItem('theme') || 'light'
        );
    </script>
    <script src="https://kit.fontawesome.com/7da880ac67.js" crossorigin="anonymous"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <?= $extraHead ?? '' ?>
</head>

<body class="app-page">
    <nav class="navbar bg-body border-bottom sticky-top">
        <div class="container-fluid px-3 px-md-4">
            <a href="index.php" class="d-flex align-items-center gap-2 text-decoration-none text-body">
                <span class="avatar">
                    <?php if (!empty($currentUser['avatar'])): ?>
                        <img src="uploads/avatars/<?= htmlspecialchars($currentUser['avatar']) ?>" alt="">
                    <?php else: ?>
                        <?= htmlspecialchars($initial) ?>
                    <?php endif; ?>
                </span>
                <span class="fw-semibold text-truncate navbar-username">
                    <?= htmlspecialchars($displayName !== '' ? $displayName : $currentUser['email']) ?>
                </span>
            </a>

            <button class="btn btn-outline-secondary menu-toggle" type="button"
                data-bs-toggle="offcanvas" data-bs-target="#mainMenu"
                aria-controls="mainMenu" aria-label="Open menu">
                <i class="fa-solid fa-bars"></i>
            </button>
        </div>
    </nav>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="mainMenu" aria-labelledby="mainMenuLabel">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title" id="mainMenuLabel">Menu</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>

        <div class="offcanvas-body d-flex flex-column">
            <nav class="nav nav-pills flex-column gap-1">
                <a class="nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>" href="index.php">
                    <i class="fa-solid fa-gauge fa-fw me-2"></i>Dashboard
                </a>
                <a class="nav-link <?= $activePage === 'profile' ? 'active' : '' ?>" href="profile.php">
                    <i class="fa-solid fa-user fa-fw me-2"></i>Profile
                </a>
                <a class="nav-link <?= $activePage === 'tasks' ? 'active' : '' ?>" href="tasks.php">
                    <i class="fa-solid fa-list-check fa-fw me-2"></i>My tasks
                </a>
                <a class="nav-link <?= $activePage === 'trash' ? 'active' : '' ?>" href="trash.php">
                    <i class="fa-solid fa-trash-can fa-fw me-2"></i>Trash
                </a>
            </nav>

            <div class="mt-auto d-grid gap-2 pt-3">
                <button type="button" id="themeToggle" class="btn btn-outline-secondary theme-btn">
                    <i class="fa-solid fa-moon icon-moon me-2"></i>
                    <i class="fa-solid fa-sun icon-sun me-2"></i>Switch theme
                </button>
                <a href="logout.php" class="btn btn-outline-danger">
                    <i class="fa-solid fa-right-from-bracket me-2"></i>Log out
                </a>
            </div>
        </div>
    </div>

    <main class="container py-4">