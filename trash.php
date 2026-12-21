<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/auth.php';
require __DIR__ . '/config/helpers.php';

purge_old_trash($pdo);

$pageTitle  = 'Trash';
$activePage = 'trash';
$userId     = (int) $currentUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $_SESSION['flash_error'] = 'Your session expired. Please try again.';
    } else {
        $ids = [];
        $do  = '';

        if (isset($_POST['single_restore'])) {
            $ids = [(int) $_POST['single_restore']];
            $do  = 'restore';
        } elseif (isset($_POST['single_delete'])) {
            $ids = [(int) $_POST['single_delete']];
            $do  = 'delete';
        } elseif (in_array($_POST['bulk'] ?? '', ['restore', 'delete'], true)) {
            $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
            $do  = $_POST['bulk'];
        }

        $ids = array_values(array_unique(array_filter($ids, fn($i) => $i > 0)));

        if (!$ids) {
            $_SESSION['flash_error'] = 'Select at least one task first.';
        } else {
            $marks  = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge($ids, [$userId]);

            if ($do === 'restore') {
                $sql = "UPDATE tasks SET
                            due_at = CASE
                                WHEN status = 'pending' AND due_at IS NOT NULL
                                     AND due_at < (NOW() - INTERVAL 24 HOUR)
                                THEN NOW() + INTERVAL 1 DAY ELSE due_at END,
                            completed_at = CASE
                                WHEN status = 'done'
                                     AND COALESCE(completed_at, due_at) < (NOW() - INTERVAL 24 HOUR)
                                THEN NOW() ELSE completed_at END,
                            deleted_at = NULL
                        WHERE id IN ($marks) AND user_id = ? AND deleted_at IS NOT NULL";
                $msg = count($ids) === 1 ? 'Task restored.' : count($ids) . ' tasks restored.';
            } else {
                $sql = "DELETE FROM tasks
                        WHERE id IN ($marks) AND user_id = ? AND deleted_at IS NOT NULL";
                $msg = count($ids) === 1 ? 'Task deleted permanently.' : count($ids) . ' tasks deleted permanently.';
            }

            $pdo->prepare($sql)->execute($params);
            $_SESSION['flash'] = $msg;
        }
    }

    header('Location: trash.php');
    exit;
}

$flash      = $_SESSION['flash'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_error']);

$stmt = $pdo->prepare(
    "SELECT id, title, description, status, due_at, deleted_at,
            TIMESTAMPDIFF(MINUTE, NOW(), DATE_ADD(deleted_at, INTERVAL 7 DAY)) AS mins_left
     FROM tasks WHERE user_id = ? AND deleted_at IS NOT NULL
     ORDER BY deleted_at DESC"
);
$stmt->execute([$userId]);
$trashed = $stmt->fetchAll();

function time_left_label(int $mins): string
{
    $mins  = max(0, $mins);
    $days  = intdiv($mins, 1440);
    $hours = intdiv($mins % 1440, 60);

    if ($days >= 1) {
        return $days . ($days === 1 ? ' day' : ' days');
    }
    if ($hours >= 1) {
        return $hours . ($hours === 1 ? ' hour' : ' hours');
    }
    return 'less than an hour';
}

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-1">
    <h1 class="h3 fw-bold mb-0">Trash</h1>
    <a href="index.php" class="btn btn-sm btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i>Dashboard
    </a>
</div>
<p class="text-muted small mb-3">Tasks in the trash are deleted permanently after 7 days.</p>

<?php if ($flash): ?>
    <div class="alert alert-success py-2 small"><?= htmlspecialchars($flash) ?></div>
<?php endif; ?>
<?php if ($flashError): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($flashError) ?></div>
<?php endif; ?>

<?php if (!$trashed): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <i class="fa-solid fa-trash-can fa-2x text-muted mb-3"></i>
            <h2 class="h5">Trash is empty</h2>
            <p class="text-muted mb-0">Deleted tasks will show up here.</p>
        </div>
    </div>
<?php else: ?>
    <form method="POST" action="trash.php" id="trashForm">
        <?= csrf_field() ?>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <div class="form-check mb-0 me-2">
                <input class="form-check-input" type="checkbox" id="trashAll">
                <label class="form-check-label small" for="trashAll" id="trashCount">Select tasks</label>
            </div>
            <button type="submit" name="bulk" value="restore" class="btn btn-sm btn-outline-secondary bulk-btn" disabled>
                <i class="fa-solid fa-rotate-left me-1"></i>Restore selected
            </button>
            <button type="submit" name="bulk" value="delete" class="btn btn-sm btn-outline-danger bulk-btn" disabled
                data-confirm="Permanently delete the selected tasks? This cannot be undone.">
                <i class="fa-solid fa-trash me-1"></i>Delete selected
            </button>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="list-group list-group-flush">
                <?php foreach ($trashed as $t): ?>
                    <div class="list-group-item py-3">
                        <div class="d-flex align-items-start gap-3">
                            <input class="form-check-input mt-1 trash-check" type="checkbox"
                                name="ids[]" value="<?= (int) $t['id'] ?>"
                                aria-label="Select <?= htmlspecialchars($t['title']) ?>">

                            <div class="task-main flex-grow-1">
                                <div class="fw-semibold text-break"><?= htmlspecialchars($t['title']) ?></div>
                                <div class="small text-muted">
                                    Deleted <?= htmlspecialchars(date('M j, Y g:i A', strtotime($t['deleted_at']))) ?>
                                    &middot; permanently deleted in
                                    <strong><?= htmlspecialchars(time_left_label((int) $t['mins_left'])) ?></strong>
                                </div>
                            </div>

                            <div class="d-flex gap-2 flex-shrink-0">
                                <button type="submit" name="single_restore" value="<?= (int) $t['id'] ?>"
                                    class="btn btn-sm btn-outline-secondary" aria-label="Restore">
                                    <i class="fa-solid fa-rotate-left"></i>
                                </button>
                                <button type="submit" name="single_delete" value="<?= (int) $t['id'] ?>"
                                    class="btn btn-sm btn-outline-danger" aria-label="Delete permanently"
                                    data-confirm="Permanently delete this task? This cannot be undone.">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>