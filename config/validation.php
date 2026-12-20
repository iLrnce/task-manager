<?php
// Returns an error message, or null if the password is acceptable.
function validate_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Use at least 8 characters.';
    }
    if (preg_match('/\s/', $password)) {
        return 'Password cannot contain spaces.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Add at least one uppercase letter.';
    }
    if (!preg_match('/\d/', $password)) {
        return 'Add at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9\s]/', $password)) {
        return 'Add at least one special character, like . or !';
    }
    return null;
}
