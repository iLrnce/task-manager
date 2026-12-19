<?php
require __DIR__ . '/config/db.php';
$count = $pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn();
echo "Hello, database connected! Tasks in table: " . $count;
