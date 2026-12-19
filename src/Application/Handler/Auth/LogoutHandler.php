<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Auth;


use CMS\Application\Login\Auth\AuthService;
use CMS\Application\Login\Auth\LoginLogger;
class LogoutHandler
{
    public function handle(): void
    {
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $wantsJson = str_contains($accept, 'application/json');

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

            if ($wantsJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'CSRF-Prüfung fehlgeschlagen.',
                ]);
            } else {
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Abmeldung fehlgeschlagen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.';
            }

            exit;
        }

        $language = $_SESSION['language'] ?? 'de';

        // Session zentral über AuthService beenden
        $authService = new AuthService();
        $authService->logout();

        $redirect = '/'.$language.'/startseite';

        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'redirect' => $redirect,
            ]);
        } else {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Location: '.$redirect, true, 303);
        }

        exit;
    }
}
