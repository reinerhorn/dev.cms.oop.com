<?php
declare(strict_types=1);

namespace CMS\Core\Controller\Admin;

use CMS\Core\Service\NavigationOrderService;
use CMS\Config\DatabaseConnection;
use CMS\Application\Login\Auth\AuthService;

class NavigationOrderController
{
    private NavigationOrderService $service;

    public function __construct()
    {
        $db = DatabaseConnection::getConnection();
        $this->service = new NavigationOrderService($db);
    }

    /**
     * POST /admin/navigation/move-up
     */
    public function moveUp(): void
    {
        $navUuid = $_POST['nav_uuid'] ?? null;

        if (!$navUuid) {
            $this->jsonError('nav_uuid fehlt');
            return;
        }

        try {
            $this->service->moveUp($navUuid);
            $this->jsonSuccess();
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage());
        }
    }

    /**
     * POST /admin/navigation/move-down
     */
    public function moveDown(): void
    {
        $navUuid = $_POST['nav_uuid'] ?? null;

        if (!$navUuid) {
            $this->jsonError('nav_uuid fehlt');
            return;
        }

        try {
            $this->service->moveDown($navUuid);
            $this->jsonSuccess();
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage());
        }
    }

    /**
     * POST /admin/navigation/move-to-position
     */
    public function moveToPosition(): void
    {
        $auth = new AuthService();

        if (
            empty($_POST['_csrf'])
            || empty($_SESSION['_csrf'])
            || !hash_equals($_SESSION['_csrf'], $_POST['_csrf'])
        ) {
            $this->jsonError('Invalid CSRF token');
            return;
        }

        try {
            $auth->requireLogin();

            $navUuid = $_POST['nav_uuid'] ?? null;
            error_log('NAV ORDER POST: ' . json_encode([
                'nav_uuid' => $_POST['nav_uuid'] ?? null,
                'new_parent_id' => $_POST['new_parent_id'] ?? null,
                'new_position' => $_POST['new_position'] ?? null,
            ]));

            if (!$navUuid) {
                $this->jsonError('nav_uuid fehlt');
                return;
            }

            $db = DatabaseConnection::getConnection();

            $stmt = $db->prepare("
                SELECT context_id, parent_id
                FROM navigation
                WHERE nav_uuid = ?
                LIMIT 1
            ");

            $stmt->bind_param('s', $navUuid);
            $stmt->execute();

            $result = $stmt->get_result();
            $navigation = $result->fetch_assoc();

            $stmt->close();

            if (!$navigation) {
                $this->jsonError('Navigationseintrag nicht gefunden');
                return;
            }

            $context = $navigation['context_id'] ?? null;
            $audience = $auth->getAudience();

            if (
                $context === null
                || $context === ''
                || $context !== $audience
            ) {
                $this->jsonError('Keine Berechtigung');
                return;
            }

            /*
             * Eine Änderung der Hierarchie (parent_id) ist
             * ausschließlich für Administratoren erlaubt.
             */
            $newParentId = $_POST['new_parent_id'] ?? null;
            $newParentId = $newParentId !== '' ? $newParentId : null;

            if ($newParentId !== ($navigation['parent_id'] ?? null)) {
                if (!$auth->hasPermission('perm-view-admin')) {
                    $this->jsonError(
                        'Die Navigationsebene darf nur von einem Administrator geändert werden.'
                    );
                    return;
                }
            }

        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage());
            return;
        }
        $newParentId = $_POST["new_parent_id"] ?? null;
        $newPosition = $_POST["new_position"] ?? null;

        if (!$navUuid) {
            $this->jsonError("nav_uuid fehlt");
            return;
        }

        if ($newPosition === null || !is_numeric($newPosition)) {
            $this->jsonError("new_position fehlt oder ist ungültig");
            return;
        }

        $newParentId = $newParentId !== "" ? $newParentId : null;
        $newPosition = (int) $newPosition;

        try {
            $this->service->moveToPosition($navUuid, $newParentId, $newPosition);
            $this->jsonSuccess();
        } catch (\Throwable $e) {
            $this->jsonError($e->getMessage());
        }
    }

    /* ========================= */

    private function jsonSuccess(): void
    {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'ok'
        ]);
        exit;
    }

    private function jsonError(string $message): void
    {
        header('Content-Type: application/json', true, 400);
        echo json_encode([
            'status'  => 'error',
            'message' => $message
        ]);
        exit;
    }
}
