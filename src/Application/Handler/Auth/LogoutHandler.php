<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Auth;

class LogoutHandler
{
    public function handle(): void
    {
        $wantsJson = str_contains(
            strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')),
            'application/json'
        );

        $csrfPost = $_POST['_csrf'] ?? '';
        $csrfSession = $_SESSION['_csrf'] ?? '';

        ini_set('log_errors', '1');
        ini_set('error_log', dirname(__DIR__, 4).'/var/log/logout-csrf.log');

        error_log('LOGOUT CSRF DEBUG: '.json_encode([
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

            if ($wantsJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'CSRF-Prüfung fehlgeschlagen.',
                ]);
            } else {
                header('Content-Type: text/plain; charset=utf-8');
                echo 'CSRF-Prüfung fehlgeschlagen. Bitte lade die Seite neu und versuche es erneut.';
            }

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

        $redirect = '/'.$language.'/startseite';

        if (! $wantsJson) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Location: '.$redirect, true, 303);
            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'redirect' => $redirect,
        ]);
    }
}
