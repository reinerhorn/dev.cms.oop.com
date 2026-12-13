<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Auth;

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
            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'CSRF-Prüfung fehlgeschlagen.',
            ]);

            return;
        }

        $language = $_SESSION['language'] ?? 'de';

        // Session-Daten löschen
        $_SESSION = [];

        // Session-Cookie ungültig machen
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }

        session_destroy();

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'redirect' => '/'.$language.'/startseite',
        ]);
    }
}
