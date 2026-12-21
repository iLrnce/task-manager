<?php
// Requires $pdo (load config/db.php first)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Stop the browser showing a cached page after logout
header('Cache-Control: no-store');

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, username, email FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$currentUser = $stmt->fetch();

// Session exists but the account doesn't (deleted user): log them out
if (!$currentUser) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, username, email, avatar FROM users WHERE id = ?');
