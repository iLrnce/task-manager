<?php
require __DIR__ . '/config/db.php';
require __DIR__ . '/config/auth.php';
require __DIR__ . '/config/helpers.php';

$pageTitle  = 'My tasks';
$activePage = 'tasks';
$userId     = (int) $currentUser['id'];

$errors    = [];
$old       = ['title' => '', 'description' => '', 'due_at' => ''];
$openModal = false;

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        $errors['general'] = 'Your session expired. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $openModal   = true; // reopen the window if something is wrong
            $title       = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $dueRaw      = trim($_POST['due_at'] ?? '');
            $old = ['title' => $title, 'description' => $description, 'due_at' => $dueRaw];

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
                header('Location: tasks.php');
                exit;
            }
        } elseif ($action === 'toggle') {
            $taskId = (int) ($_POST['id'] ?? 0);
            $done   = ($_POST['done'] ?? '') === '1';

            // "AND user_id = ?" means you can only change your own tasks
            if ($done) {
                $sql = "UPDATE tasks SET status = 'done', completed_at = NOW() WHERE id = ? AND user_id = ?";
            } else {
                $sql = "UPDATE tasks SET status = 'pending', completed_at = NULL WHERE id = ? AND user_id = ?";
            }
            $pdo->prepare($sql)->execute([$taskId, $userId]);

            $_SESSION['flash'] = $done ? 'Task completed.' : 'Task moved back to pending.';
            header('Location: tasks.php');
            exit;
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT id, title, description, status, due_at, completed_at
     FROM tasks WHERE user_id = ?
     ORDER BY (status = 'done') ASC, due_at IS NULL ASC, due_at ASC, id DESC"
);
$stmt->execute([$userId]);
$tasks = $stmt->fetchAll();

if ($openModal) {
    $extraFoot = '<script>document.addEventListener("DOMContentLoaded",function(){'
        . 'new bootstrap.Modal(document.getElementById("taskModal")).show();});</script>';
}

require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 fw-bold mb-0">My tasks</h1>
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
            <h2 class="h5">No tasks yet</h2>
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
                                <h2 class="h6 fw-bold mb-1 task-title text-break">
                                    <?= htmlspecialchars($task['title']) ?>
                                </h2>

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
                            </div>

                            <form method="POST" action="tasks.php">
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
        <form method="POST" action="tasks.php" class="modal-content" novalidate>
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

<?php require __DIR__ . '/includes/footer.php'; ?>