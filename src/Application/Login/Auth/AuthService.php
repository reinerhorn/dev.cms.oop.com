<?php
declare(strict_types=1);

namespace CMS\Application\Login\Auth;

use CMS\Core\CMSApp;
use RuntimeException;

class AuthService
{
    private const SESSION_USER_ID = 'user_id';
    private const SESSION_ROLE_ID = 'role_id';

    // =========================
    // Basis
    // =========================

    public function isLoggedIn(): bool
    {
        return isset($_SESSION[self::SESSION_USER_ID]) && is_string($_SESSION[self::SESSION_USER_ID]);
    }

    public function getUserId(): ?string
    {
        return $_SESSION[self::SESSION_USER_ID] ?? null;
    }

    public function getRoleId(): ?string
    {
        return $_SESSION[self::SESSION_ROLE_ID] ?? null;
    }

    /**
     * Zentrale Session-Initialisierung.
     *
     * @return bool false, wenn ein Timeout festgestellt wurde.
     */
    public function initializeSession(int $timeoutSeconds = 900): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $lastActivity = $_SESSION['last_activity'] ?? null;

        if (
            $this->isLoggedIn()
            && is_numeric($lastActivity)
            && (time() - (int) $lastActivity) >= $timeoutSeconds
        ) {
            $this->logout('security', 'session_expired');
            return false;
        }

        $_SESSION['last_activity'] = time();

        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return true;
    }


    // =========================
    // Login / Logout
    // =========================

    public function login(string $userId, string $roleId): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!headers_sent()) {
            session_regenerate_id(true);
        }

        $_SESSION[self::SESSION_USER_ID] = $userId;
        $_SESSION[self::SESSION_ROLE_ID] = $roleId;
        $_SESSION['last_activity'] = time();

        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
    }

    public function logout(
        string $eventType = 'logout',
        ?string $reason = null
    ): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Logout protokollieren, bevor die Session gelöscht wird.
        $userId = $_SESSION[self::SESSION_USER_ID] ?? null;
        $email = null;

        if (is_string($userId) && $userId !== '') {
            try {
                $db = CMSApp::getDb();

                $stmt = $db->prepare(
                    "SELECT email FROM login_users WHERE id = ? LIMIT 1"
                );

                $stmt->bind_param('s', $userId);
                $stmt->execute();

                $userData = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $email = $userData['email'] ?? null;

            } catch (\Throwable $e) {
                error_log('LOGOUT USER LOOKUP ERROR: ' . $e->getMessage());
            }
        }

        (new LoginLogger())->record(
            is_string($userId) ? $userId : null,
            $email,
            $eventType,
            $reason
        );

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

    // =========================
    // Guards
    // =========================

    public function requireLogin(): void
    {
        if (! $this->isLoggedIn()) {
            throw new RuntimeException('Login erforderlich');
        }
    }

    public function requirePermission(string $permissionId): void
    {
        $this->requireLogin();

        if (! $this->hasPermission($permissionId)) {
            throw new RuntimeException('Keine Berechtigung');
        }
    }

    // =========================
    // Permission-Logik (KERN)
    // =========================

    public function hasPermission(string $permissionId): bool
    {
        $roleId = $this->getRoleId();
        if ($roleId === null) {
            return false;
        }

        $db = CMSApp::getDb();

        $sql = "
            SELECT 1
            FROM role_permissions rp
            INNER JOIN permissions p ON p.id = rp.permission_id
            WHERE rp.role_id = ?
              AND p.id = ?
            LIMIT 1
        ";

        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return false;
        }

        $stmt->bind_param('ss', $roleId, $permissionId);
        $stmt->execute();
        $stmt->store_result();

        $hasPermission = $stmt->num_rows > 0;
        $stmt->close();

        return $hasPermission;
    }

    // =========================
    // Audience / Context (KERN)
    // =========================

    /**
     * Liefert die Audience anhand der Rolle
     * Beispiele:
     *  - admin-role-001   → admin
     *  - member-role-001  → member
     *  - support-role-002 → support
     *  - guest / null     → public
     */
    public function getAudience(): string
    {
        $roleId = $this->getRoleId();

        if (! $roleId || $roleId === 'guest-role-000') {
            return 'public';
        }

        // Alles vor dem ersten "-" ist die Audience
        return explode('-', $roleId, 2)[0];
    }

    // =========================
    // Helper (optional)
    // =========================

    /**
     * Für Twig / Debug / Navigation
     */
    public function getAllPermissions(): array
    {
        $roleId = $this->getRoleId();
        if ($roleId === null) {
            return [];
        }

        $db = CMSApp::getDb();

        $sql = "
            SELECT p.id
            FROM role_permissions rp
            INNER JOIN permissions p ON p.id = rp.permission_id
            WHERE rp.role_id = ?
        ";

        $stmt = $db->prepare($sql);
        if ($stmt === false) {
            return [];
        }

        $stmt->bind_param('s', $roleId);
        $stmt->execute();
        $result = $stmt->get_result();

        $permissions = [];
        while ($row = $result->fetch_assoc()) {
            $permissions[] = $row['id'];
        }

        $stmt->close();

        return $permissions;
    }
}
