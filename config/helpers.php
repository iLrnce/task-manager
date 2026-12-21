<?php
// "taskmanager.lrnce@gmail.com" -> "ta****@g****.com"
function mask_email(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        return '****';
    }

    [$local, $domain] = $parts;

    // Keep 2 characters of the name (1 if it's very short), hide the rest
    $visible     = strlen($local) > 2 ? 2 : 1;
    $maskedLocal = substr($local, 0, $visible) . '****';

    // Keep the first letter of the domain name and the ending (.com, .ph, ...)
    $dot = strrpos($domain, '.');
    if ($dot === false) {
        $maskedDomain = substr($domain, 0, 1) . '****';
    } else {
        $maskedDomain = substr($domain, 0, 1) . '****' . substr($domain, $dot);
    }

    return $maskedLocal . '@' . $maskedDomain;
}

// CSRF protection: a secret per session, included in every POST form
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    return hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '');
}

// Permanently remove tasks that have been in the trash for over 7 days
function purge_old_trash(PDO $pdo): void
{
    $pdo->exec('DELETE FROM tasks WHERE deleted_at IS NOT NULL AND deleted_at < (NOW() - INTERVAL 7 DAY)');
}

// Permanently remove tasks 24 hours after they were completed,
// and pending tasks 24 hours after their deadline passed.
// Tasks already in the trash are left to the trash's own 7-day rule.
function purge_expired_tasks(PDO $pdo): void
{
    $pdo->exec(
        "DELETE FROM tasks
         WHERE deleted_at IS NULL
           AND (
                (status = 'done'
                 AND COALESCE(completed_at, due_at) < (NOW() - INTERVAL 24 HOUR))
             OR (status = 'pending'
                 AND due_at IS NOT NULL
                 AND due_at < (NOW() - INTERVAL 24 HOUR))
           )"
    );
}
