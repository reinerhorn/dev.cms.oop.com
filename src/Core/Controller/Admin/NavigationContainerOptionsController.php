<?php

declare(strict_types=1);

namespace CMS\Core\Controller\Admin;

use CMS\Application\FormAction\FormConfigProcessor;
use CMS\Application\Login\Auth\AuthService;
use CMS\Config\DatabaseConnection;

final class NavigationContainerOptionsController
{
    public function load(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $auth = new AuthService();

        if (
            empty($_POST['_csrf'])
            || empty($_SESSION['_csrf'])
            || !hash_equals(
                (string) $_SESSION['_csrf'],
                (string) $_POST['_csrf']
            )
        ) {
            $this->jsonError('Invalid CSRF token', 403);
            return;
        }

        try {
            $auth->requireLogin();

            if ($auth->getAudience() !== 'admin') {
                $this->jsonError('Keine Berechtigung', 403);
                return;
            }

            $context = $_POST['context'] ?? '';

            if (!is_string($context) || trim($context) === '') {
                $this->jsonError('Context fehlt', 422);
                return;
            }

            $context = trim($context);

            $db = DatabaseConnection::getConnection();

            // Nur tatsächlich vorhandene Context-Einträge zulassen.
            $stmt = $db->prepare(
                'SELECT id
                 FROM context_placeholder
                 WHERE id = ?
                 LIMIT 1'
            );

            if (!$stmt) {
                throw new \RuntimeException($db->error);
            }

            $stmt->bind_param('s', $context);
            $stmt->execute();

            $result = $stmt->get_result();
            $contextExists = $result->fetch_assoc() !== null;

            $result->free();
            $stmt->close();

            if (!$contextExists) {
                $this->jsonError('Ungültiger Context', 422);
                return;
            }

            $language = $_SESSION['language'] ?? 'de';

            $options = FormConfigProcessor::loadNavigationContainers(
                $db,
                (string) $language,
                $context
            );

            echo json_encode([
                'status'  => 'ok',
                'options' => $options,
            ], JSON_UNESCAPED_UNICODE);

        } catch (\Throwable $e) {
            error_log(
                'NAVIGATION CONTAINER OPTIONS ERROR: ' . $e->getMessage()
            );

            $this->jsonError('Optionen konnten nicht geladen werden', 500);
        }
    }

    private function jsonError(string $message, int $status): void
    {
        http_response_code($status);

        echo json_encode([
            'status'  => 'error',
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE);
    }
}
