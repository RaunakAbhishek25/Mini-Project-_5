<?php
/**
 * Authentication and Role-Based Authorization
 * HomeServices Booking Marketplace
 */

/**
 * Check if a user is currently authenticated
 * 
 * @return bool
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

/**
 * Get current authenticated user array
 * 
 * @return array|null
 */
function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Get current authenticated user ID
 * 
 * @return int|null
 */
function currentUserId(): ?int
{
    return isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
}

/**
 * Get current authenticated user role
 * 
 * @return string|null
 */
function currentUserRole(): ?string
{
    return $_SESSION['user']['role'] ?? null;
}

/**
 * Check if current user has a specific role or one of given roles
 * 
 * @param string|array $roles
 * @return bool
 */
function hasRole(string|array $roles): bool
{
    if (!isLoggedIn()) {
        return false;
    }
    $currentRole = currentUserRole();
    if (is_array($roles)) {
        return in_array($currentRole, $roles, true);
    }
    return $currentRole === $roles;
}

/**
 * Guard route: Require user to be logged in
 * 
 * @param bool $redirectBack Whether to save return URL
 */
function requireLogin(bool $redirectBack = true): void
{
    if (!isLoggedIn()) {
        if ($redirectBack && isset($_SERVER['REQUEST_URI'])) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        }
        setFlash('warning', 'Please sign in to access that page.');
        redirect('login.php');
    }
}

/**
 * Guard route: Require specific role or roles
 * 
 * @param string|array $roles
 */
function requireRole(string|array $roles): void
{
    requireLogin();

    if (!hasRole($roles)) {
        setFlash('danger', 'Unauthorized access! You do not have permission to view that section.');
        // Redirect according to actual role
        $role = currentUserRole();
        if ($role === ROLE_ADMIN) {
            redirect('admin/dashboard.php');
        } elseif ($role === ROLE_PROVIDER) {
            redirect('provider/dashboard.php');
        } else {
            redirect('customer/dashboard.php');
        }
    }
}

/**
 * Guard route: Require provider to be approved by admin before performing actions
 * 
 * @param PDO $db
 * @return array Provider profile record
 */
function requireApprovedProvider(PDO $db): array
{
    requireRole(ROLE_PROVIDER);
    $userId = currentUserId();

    $stmt = $db->prepare("
        SELECT p.*, u.status as user_status 
        FROM provider_profiles p
        JOIN users u ON u.id = p.user_id
        WHERE p.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $profile = $stmt->fetch();

    if (!$profile || (int)$profile['is_approved'] !== 1) {
        setFlash('warning', 'Your provider account is currently pending administrator verification. Service creation is disabled until approval.');
        redirect('provider/dashboard.php');
    }

    if ($profile['user_status'] === 'suspended') {
        logoutUser();
        setFlash('danger', 'Your account has been suspended. Please contact support.');
        redirect('login.php');
    }

    return $profile;
}

/**
 * Log in a user securely
 * 
 * @param array $user User database record
 */
function loginUser(array $user): void
{
    // Prevent session fixation
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id'     => (int)$user['id'],
        'name'   => $user['name'],
        'email'  => $user['email'],
        'phone'  => $user['phone'] ?? '',
        'role'   => $user['role'],
        'status' => $user['status'],
        'avatar' => $user['avatar'] ?? null
    ];
}

/**
 * Refresh current user session data from database
 * 
 * @param PDO $db
 * @return array|null
 */
function refreshCurrentUser(PDO $db): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    $stmt = $db->prepare("SELECT id, name, email, phone, role, status, avatar FROM users WHERE id = ?");
    $stmt->execute([currentUserId()]);
    $user = $stmt->fetch();

    if ($user) {
        $_SESSION['user'] = [
            'id'     => (int)$user['id'],
            'name'   => $user['name'],
            'email'  => $user['email'],
            'phone'  => $user['phone'] ?? '',
            'role'   => $user['role'],
            'status' => $user['status'],
            'avatar' => $user['avatar'] ?? null
        ];
        return $_SESSION['user'];
    }

    logoutUser();
    return null;
}

/**
 * Log out user safely and clear all session data
 */
function logoutUser(): void
{
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
}
