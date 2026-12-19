<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/auth.php';

$count = $pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn();
echo "Hello, database connected! Tasks in table: " . $count;
echo '<p><a href="logout.php">Log out</a></p>';
