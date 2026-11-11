
<?php
// Start a session if one has not already been started.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Require a logged-in user.
 */
function requireLogin(): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ../auth/login.php');
        exit;
    }
}

/**
 * Restrict access to specified roles.
 */
function requireRole(array $allowedRoles): void
{
    requireLogin();

    if (!in_array($_SESSION['user_role'] ?? '', $allowedRoles, true)) {
        http_response_code(403);
        exit('Access denied. You do not have permission to view this page.');
    }
}
