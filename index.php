<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/auth.php';
require __DIR__ . '/config/helpers.php';

purge_old_trash($pdo);
purge_expired_tasks($pdo);

// Returns [errors, DateTime|null]. Error keys: title, description, due_at
function validate_task(string $title, string $description, string $dueRaw): array
{
    $errors = [];

    if ($title === '') {
        $errors['title'] = 'Enter a task name.';
    } elseif (mb_strlen($title) > 150) {
        $errors['title'] = 'Keep the name under 150 characters.';
    }

    if (mb_strlen($description) > 1000) {
        $errors['description'] = 'Keep the description under 1000 characters.';
    }

    $due = null;
    if ($dueRaw === '') {
        $errors['due_at'] = 'Choose a deadline.';
    } else {
        $due = DateTime::createFromFormat('Y-m-d\TH:i', $dueRaw);
        if (!$due || $due->format('Y-m-d\TH:i') !== $dueRaw) {
            $errors['due_at'] = 'Enter a valid date and time.';
        }
    }

    return [$errors, $due];
}

$pageTitle  = 'Dashboard';
$activePage = 'dashboard';
$userId     = (int) $currentUser['id'];

$errors      = [];
$old         = ['title' => '', 'description' => '', 'due_at' => ''];
$editOld     = ['id' => '', 'title' => '', 'description' => '', 'due_at' => ''];
$openModalId = '';

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $errors['general'] = 'Your session expired. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $openModalId = 'taskModal';
            $title       = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $dueRaw      = trim($_POST['due_at'] ?? '');
            $old = ['title' => $title, 'description' => $description, 'due_at' => $dueRaw];

            [$errors, $due] = validate_task($title, $description, $dueRaw);

            if (!$errors) {
                $pdo->prepare(
                    'INSERT INTO tasks (user_id, title, description, due_at) VALUES (?, ?, ?, ?)'
                )->execute([
                    $userId,
                    $title,
                    $description !== '' ? $description : null,
                    $due->format('Y-m-d H:i:00'),
                ]);

                $_SESSION['flash'] = 'Task added.';
                header('Location: index.php');
                exit;
            }
        } elseif ($action === 'edit') {
            $openModalId = 'editModal';
            $taskId      = (int) ($_POST['edit_id'] ?? 0);
            $title       = trim($_POST['edit_title'] ?? '');
            $description = trim($_POST['edit_description'] ?? '');
            $dueRaw      = trim($_POST['edit_due_at'] ?? '');
            $editOld = [
                'id' => $taskId,
                'title' => $title,
                'description' => $description,
                'due_at' => $dueRaw,
            ];

            // The task must exist, belong to this user, and not be in the trash
            $stmt = $pdo->prepare('SELECT id FROM tasks WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
            $stmt->execute([$taskId, $userId]);

            if (!$stmt->fetch()) {
                $errors['general'] = 'That task no longer exists.';
                $openModalId = '';
            } else {
                [$found, $due] = validate_task($title, $description, $dueRaw);
                foreach ($found as $key => $msg) {
                    $errors['edit_' . $key] = $msg;
                }

                if (!$errors) {
                    $pdo->prepare(
                        'UPDATE tasks SET title = ?, description = ?, due_at = ?
                         WHERE id = ? AND user_id = ? AND deleted_at IS NULL'
                    )->execute([
                        $title,
                        $description !== '' ? $description : null,
                        $due->format('Y-m-d H:i:00'),
                        $taskId,
                        $userId,
                    ]);

                    $_SESSION['flash'] = 'Task updated.';
                    header('Location: index.php');
                    exit;
                }
            }
        } elseif ($action === 'toggle') {
            $taskId = (int) ($_POST['id'] ?? 0);
            $done   = ($_POST['done'] ?? '') === '1';

            if ($done) {
                $sql = "UPDATE tasks SET status = 'done', completed_at = NOW()
                        WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
            } else {
                $sql = "UPDATE tasks SET status = 'pending', completed_at = NULL
                        WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
            }
            $pdo->prepare($sql)->execute([$taskId, $userId]);

            $_SESSION['flash'] = $done ? 'Task completed.' : 'Task moved back to pending.';
            header('Location: index.php');
            exit;
        } elseif ($action === 'delete') {
            $taskId = (int) ($_POST['id'] ?? 0);

            $pdo->prepare(
                'UPDATE tasks SET deleted_at = NOW() WHERE id = ? AND user_id = ? AND deleted_at IS NULL'
            )->execute([$taskId, $userId]);

            $_SESSION['flash'] = 'Task moved to trash.';
            header('Location: index.php');
            exit;
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT id, title, description, status, due_at, completed_at,
            (due_at IS NOT NULL AND due_at < NOW()) AS is_overdue,
            CASE
                WHEN status = 'done' THEN DATE_ADD(COALESCE(completed_at, due_at), INTERVAL 24 HOUR)
                WHEN due_at IS NOT NULL THEN DATE_ADD(due_at, INTERVAL 24 HOUR)
            END AS purge_at
     FROM tasks WHERE user_id = ? AND deleted_at IS NULL
     ORDER BY (status = 'done') ASC, due_at IS NULL ASC, due_at ASC, id DESC"
);
$stmt->execute([$userId]);
$tasks = $stmt->fetchAll();

// Stat cards come from the same list, so they always match what you see
$total   = count($tasks);
$pending = 0;
$done    = 0;
foreach ($tasks as $t) {
    if ($t['status'] === 'done') {
        $done++;
    } else {
        $pending++;
    }
}

if ($openModalId !== '') {
    $extraFoot = '<script>document.addEventListener("DOMContentLoaded",function(){'
        . 'new bootstrap.Modal(document.getElementById("' . $openModalId . '")).show();});</script>';
}

require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 fw-bold mb-1">
    Welcome, <?= htmlspecialchars($currentUser['username'] ?? '') ?>!
</h1>
<p class="text-muted mb-4">Here's an overview of your tasks.</p>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-4">
        <div class="card stat-card stat-total border-0 shadow-sm h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">Total tasks</div>
                    <div class="display-6 fw-bold"><?= $total ?></div>
                </div>
                <span class="stat-icon"><i class="fa-solid fa-list-check"></i></span>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-4">
        <div class="card stat-card stat-pending border-0 shadow-sm h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">Pending</div>
                    <div class="display-6 fw-bold"><?= $pending ?></div>
                </div>
                <span class="stat-icon"><i class="fa-solid fa-hourglass-half"></i></span>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-4">
        <div class="card stat-card stat-done border-0 shadow-sm h-100">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small">Done</div>
                    <div class="display-6 fw-bold"><?= $done ?></div>
                </div>
                <span class="stat-icon"><i class="fa-solid fa-circle-check"></i></span>
            </div>
        </div>
    </div>
</div>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h5 fw-bold mb-0">Your tasks</h2>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#taskModal">
            <i class="fa-solid fa-plus me-1"></i>Add task
        </button>
        <a href="trash.php" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-trash-can me-1"></i>Trash
        </a>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-success py-2 small"><?= htmlspecialchars($flash) ?></div>
<?php endif; ?>

<?php if (isset($errors['general'])): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errors['general']) ?></div>
<?php endif; ?>

<?php if (!$tasks): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <i class="fa-solid fa-clipboard-list fa-2x text-muted mb-3"></i>
            <h3 class="h5">No tasks yet</h3>
            <p class="text-muted">Add your first task to get started.</p>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#taskModal">
                <i class="fa-solid fa-plus me-2"></i>Add a task
            </button>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 pb-5">
        <?php foreach ($tasks as $task): ?>
            <?php $isDone = $task['status'] === 'done'; ?>
            <div class="col-12">
                <div class="card border-0 shadow-sm task-card <?= $isDone ? 'task-done' : '' ?>">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start gap-3">
                            <div class="task-main">
                                <h3 class="h6 fw-bold mb-1 task-title text-break">
                                    <?= htmlspecialchars($task['title']) ?>
                                </h3>

                                <?php if (!empty($task['description'])): ?>
                                    <p class="text-muted small mb-2 task-desc text-break">
                                        <?= htmlspecialchars($task['description']) ?>
                                    </p>
                                <?php endif; ?>

                                <?php if ($task['due_at']): ?>
                                    <div class="small text-muted mb-1">
                                        <i class="fa-solid fa-calendar-day me-1"></i>
                                        Due <?= htmlspecialchars(date('M j, Y g:i A', strtotime($task['due_at']))) ?>
                                    </div>
                                    <?php if ($isDone): ?>
                                        <div class="small text-success fw-semibold">
                                            <i class="fa-solid fa-circle-check me-1"></i>Completed
                                        </div>
                                    <?php else: ?>
                                        <div class="small fw-semibold">
                                            <i class="fa-solid fa-hourglass-half me-1"></i>
                                            <span class="time-left"
                                                data-due="<?= htmlspecialchars(str_replace(' ', 'T', $task['due_at'])) ?>"></span>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php if (!empty($task['purge_at']) && ($isDone || $task['is_overdue'])): ?>
                                    <div class="small text-danger mt-1 purge-note"
                                        data-purge="<?= htmlspecialchars(str_replace(' ', 'T', $task['purge_at'])) ?>">
                                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                                        <span></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="task-actions d-flex flex-column align-items-end gap-2">
                                <form method="POST" action="index.php">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                    <input type="hidden" name="done" value="<?= $isDone ? '0' : '1' ?>">
                                    <?php if ($isDone): ?>
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Undo</button>
                                    <?php else: ?>
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <i class="fa-solid fa-check me-1"></i>Complete
                                        </button>
                                    <?php endif; ?>
                                </form>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="modal" data-bs-target="#editModal"
                                        data-id="<?= (int) $task['id'] ?>"
                                        data-title="<?= htmlspecialchars($task['title']) ?>"
                                        data-description="<?= htmlspecialchars($task['description'] ?? '') ?>"
                                        data-due="<?= $task['due_at'] ? htmlspecialchars(date('Y-m-d\TH:i', strtotime($task['due_at']))) : '' ?>"
                                        aria-label="Edit task">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>

                                    <form method="POST" action="index.php">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Move to trash">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- The + button -->
<button type="button" class="fab" data-bs-toggle="modal" data-bs-target="#taskModal" aria-label="Add task">
    <i class="fa-solid fa-plus"></i>
</button>

<!-- Add task window -->
<div class="modal fade" id="taskModal" tabindex="-1" aria-labelledby="taskModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="index.php" class="modal-content" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">

            <div class="modal-header">
                <h5 class="modal-title" id="taskModalLabel">New task</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label for="title" class="form-label small mb-1">Task name</label>
                    <input type="text"
                        class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>"
                        id="title" name="title" maxlength="150"
                        value="<?= htmlspecialchars($old['title']) ?>">
                    <?php if (isset($errors['title'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['title']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="description" class="form-label small mb-1">Description <span class="text-muted">(optional)</span></label>
                    <textarea
                        class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>"
                        id="description" name="description" rows="3" maxlength="1000"><?= htmlspecialchars($old['description']) ?></textarea>
                    <?php if (isset($errors['description'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['description']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-1">
                    <label for="due_at" class="form-label small mb-1">Deadline</label>
                    <input type="datetime-local"
                        class="form-control <?= isset($errors['due_at']) ? 'is-invalid' : '' ?>"
                        id="due_at" name="due_at"
                        value="<?= htmlspecialchars($old['due_at']) ?>">
                    <?php if (isset($errors['due_at'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['due_at']) ?></div>
                    <?php endif; ?>
                    <div class="form-text" id="dueRemaining">Pick a deadline to see the time remaining.</div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Add task</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit task window -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="index.php" class="modal-content" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="edit_id" id="edit_id" value="<?= htmlspecialchars((string) $editOld['id']) ?>">

            <div class="modal-header">
                <h5 class="modal-title" id="editModalLabel">Edit task</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label for="edit_title" class="form-label small mb-1">Task name</label>
                    <input type="text"
                        class="form-control <?= isset($errors['edit_title']) ? 'is-invalid' : '' ?>"
                        id="edit_title" name="edit_title" maxlength="150"
                        value="<?= htmlspecialchars($editOld['title']) ?>">
                    <?php if (isset($errors['edit_title'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['edit_title']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="edit_description" class="form-label small mb-1">Description <span class="text-muted">(optional)</span></label>
                    <textarea
                        class="form-control <?= isset($errors['edit_description']) ? 'is-invalid' : '' ?>"
                        id="edit_description" name="edit_description" rows="3" maxlength="1000"><?= htmlspecialchars($editOld['description']) ?></textarea>
                    <?php if (isset($errors['edit_description'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['edit_description']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-1">
                    <label for="edit_due_at" class="form-label small mb-1">Deadline</label>
                    <input type="datetime-local"
                        class="form-control <?= isset($errors['edit_due_at']) ? 'is-invalid' : '' ?>"
                        id="edit_due_at" name="edit_due_at"
                        value="<?= htmlspecialchars($editOld['due_at']) ?>">
                    <?php if (isset($errors['edit_due_at'])): ?>
                        <div class="invalid-feedback"><?= htmlspecialchars($errors['edit_due_at']) ?></div>
                    <?php endif; ?>
                    <div class="form-text" id="editDueRemaining">Pick a deadline to see the time remaining.</div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save changes</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>