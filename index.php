<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/auth.php';

$pageTitle  = 'Dashboard';
$activePage = 'dashboard';

$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'pending'), 0) AS pending,
            COALESCE(SUM(status = 'done'), 0) AS done
     FROM tasks WHERE user_id = ?"
);
$stmt->execute([$currentUser['id']]);
$stats = $stmt->fetch();

require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 fw-bold mb-1">
    Welcome, <?= htmlspecialchars($currentUser['username'] ?? '') ?>!
</h1>
<p class="text-muted mb-4">Here's an overview of your tasks.</p>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Total tasks</div>
                <div class="display-6 fw-bold"><?= (int) $stats['total'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Pending</div>
                <div class="display-6 fw-bold text-warning"><?= (int) $stats['pending'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Done</div>
                <div class="display-6 fw-bold text-success"><?= (int) $stats['done'] ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5">
        <i class="fa-solid fa-clipboard-list fa-2x text-muted mb-3"></i>
        <h2 class="h5">No tasks to show yet</h2>
        <p class="text-muted mb-0">Your task list will appear here once we build it.</p>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>