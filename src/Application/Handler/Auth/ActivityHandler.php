<?php

declare(strict_types=1);

namespace CMS\Application\Handler\Auth;

final class ActivityHandler
{
    public function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        if (empty($_SESSION['user_id'])) {
            http_response_code(401);

            echo json_encode([
                'success' => false,
                'message' => 'Nicht angemeldet.',
            ]);

            return;
        }

        $csrfPost = $_POST['_csrf'] ?? '';
        $csrfSession = $_SESSION['_csrf'] ?? '';

        if (
            ! is_string($csrfPost)
            || ! is_string($csrfSession)
            || $csrfPost === ''
            || ! hash_equals($csrfSession, $csrfPost)
        ) {
            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'CSRF-Prüfung fehlgeschlagen.',
            ]);

            return;
        }

        $_SESSION['last_activity'] = time();

        echo json_encode([
            'success' => true,
        ]);
    }
}
