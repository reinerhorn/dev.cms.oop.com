<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Auth;


use CMS\Application\Login\Auth\AuthService;
use CMS\Application\Login\Auth\LoginLogger;
class LogoutHandler
{
    public function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $csrfPost = $_POST['_csrf'] ?? '';
        $csrfSession = $_SESSION['_csrf'] ?? '';

        ini_set('log_errors', '1');
        ini_set('error_log', dirname(__DIR__, 4).'/var/log/logout-csrf.log');

       error_log('LOGOUT CSRF DEBUG: '.json_encode (
            [
            'post_exists' => isset($_POST['_csrf']),
            'post_length' => is_string($csrfPost) ? strlen($csrfPost) : -1,
            'session_exists' => isset($_SESSION['_csrf']),
            'session_length' => is_string($csrfSession) ? strlen($csrfSession) : -1,
            'matches' => is_string($csrfPost)
                && is_string($csrfSession)
                && $csrfPost !== ''
                && hash_equals($csrfSession, $csrfPost),
         ]));

        if (
            ! is_string($csrfPost)
            || ! is_string($csrfSession)
            || $csrfPost === ''
            || ! hash_equals($csrfSession, $csrfPost)
        ) {
            // Fehlgeschlagenen CSRF-Versuch protokollieren.
            (new LoginLogger())->record(
                isset($_SESSION['user_id'])
                    ? (string) $_SESSION['user_id']
                    : null,
                null,
                'security',
                'csrf_logout_failed'
            );

            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'CSRF-Prüfung fehlgeschlagen.',
            ]);

            exit;
        }

        $language = $_SESSION['language'] ?? 'de';

        // Session zentral über AuthService beenden
        $authService = new AuthService();
        $authService->logout();

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'redirect' => '/'.$language.'/startseite',
        ]);

        exit;
    }
}
