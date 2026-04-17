<?php
/**
 * Authentication Check
 * Include this file at the top of protected pages/handlers
 */

require_once __DIR__ . '/db.php';

/**
 * Check if user is logged in
 */
function isLoggedIn()
{
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Check if user has specific role
 */
function hasRole($role)
{
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

/**
 * Require login - redirect to login page if not authenticated
 */
function requireLogin()
{
    if (!isLoggedIn()) {
        header('Location: ../public/login.html');
        exit;
    }
}

/**
 * Require specific role
 */
function requireRole($role)
{
    requireLogin();
    if (!hasRole($role)) {
        header('Location: ../public/login.html?error=unauthorized');
        exit;
    }
}

/**
 * Get current user ID
 */
function getCurrentUserId()
{
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user role
 */
function getCurrentUserRole()
{
    return $_SESSION['role'] ?? null;
}

/**
 * Logout user
 */
function logout()
{
    session_destroy();
    header('Location: ../public/login.html');
    exit;
}
?>