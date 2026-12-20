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
