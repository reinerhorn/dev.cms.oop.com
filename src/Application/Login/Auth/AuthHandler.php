<?php
declare(strict_types=1);

namespace CMS\Application\Login\Auth;

use CMS\Core\CMSApp;
use CMS\Application\Login\Auth\AuthService;
final class AuthHandler
{
    public function handle(array $data, array $pageMeta): array
    {
        $frontend = $pageMeta['frontend'] ?? null;
        $logger = new LoginLogger();
       // error_log('LOGIN HANDLER HIT');
      //  error_log('LOGIN DATA = '.json_encode($data));
       // error_log('LOGIN PAGE META = '.json_encode($pageMeta));

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        // -------------------------------------------------
        // 1) Validierung
        // -------------------------------------------------
        if ($email === '' || $password === '') {
            $logger->record(
                null,
                $email !== '' ? $email : null,
                'pending',
                'missing_credentials'
            );

            return [
                'status' => 'error',
                'message' => 'E-Mail oder Passwort fehlt',
                'redirect' => null,
                'errors' => [
                    'email' => $email === '' ? 'E-Mail fehlt' : null,
                    'password' => $password === '' ? 'Passwort fehlt' : null,
                ],
            ];
        }

        $db_start = microtime(true);
        $db = CMSApp::getDb();
        error_log('>>> LOGIN GETDB: '.number_format(microtime(true) - $db_start, 6).' sec');

        // -------------------------------------------------
        // 2) User laden
        // -------------------------------------------------
        $stmt = $db->prepare(
            "SELECT id, password, role_id, is_verified
             FROM login_users
             WHERE email = ?
             LIMIT 1"
        );
        $query_start = microtime(true);

        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        error_log('>>> LOGIN USER QUERY: '.number_format(microtime(true) - $query_start, 6).' sec');
        // Benutzer- und Passwort-Hash-Daten nicht protokollieren.

        $verify = false;
        if ($user && isset($user['password'])) {
          //  error_log('PASSWORD HASH FROM DB = '.$user['password']);

            $verify_start = microtime(true);

           // error_log('LOGIN PASSWORD LENGTH = '.strlen($password));
           // error_log('LOGIN PASSWORD SHA256 = '.hash('sha256', $password));

            $verify = password_verify($password, $user['password']);

            error_log('>>> LOGIN PASSWORD VERIFY: '.number_format(microtime(true) - $verify_start, 6).' sec');
            error_log('PASSWORD VERIFY RESULT = '.($verify ? 'YES' : 'NO'));
        }

        if (
            ! $user
            || ! isset($user['password'])
            || ! $verify
        ) {
            $logger->record(
                $user['id'] ?? null,
                $email,
                'failed',
                $user ? 'wrong_password' : 'unknown_email'
            );

            return [
                'status' => 'error',
                'message' => 'E-Mail oder Passwort ist falsch',
                'redirect' => null,
                'errors' => [],
            ];
        }
        // -------------------------------------------------
        // 2.1) Account noch nicht verifiziert
        // -------------------------------------------------
        if ((int) ($user['is_verified'] ?? 0) !== 1) {
            $logger->record(
                (string) $user['id'],
                $email,
                'pending',
                'account_unverified'
            );

            return [
                'status' => 'error',
                'message' => 'Bitte bestätige zuerst deine E-Mail-Adresse',
                'redirect' => null,
                'errors' => [
                    'form' => 'Account ist noch nicht verifiziert'
                ],
            ];
        }

        // -------------------------------------------------
        // 2.2) Prüfen, ob neue AGB / DSGVO akzeptiert werden müssen
        // -------------------------------------------------
        $stmt = $db->prepare(
            "SELECT ld.id, ld.type
             FROM legal_documents ld
             LEFT JOIN user_legal_acceptance ula
               ON ula.document_id = ld.id
              AND ula.user_id = ?
             WHERE ld.is_active = 1
               AND ula.id IS NULL"
        );
        $legal_start = microtime(true);

        $stmt->bind_param('s', $user['id']);
        $stmt->execute();
        $missingAcceptances = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        error_log('>>> LOGIN LEGAL QUERY: '.number_format(microtime(true) - $legal_start, 6).' sec');

        if (! empty($missingAcceptances)) {
            if ($frontend) {
                $frontend->addPageScript('/assets/js/injectLegalCheckbox.js');
                $frontend->setJsVar('requireLegalAcceptance', true);
            }
            // Checkbox wurde noch nicht bestätigt
            if (empty($data['agree'])) {
                $logger->record(
                    (string) $user['id'],
                    $email,
                    'pending',
                    'legal_acceptance_missing'
                );

                return [
                    'status' => 'error',
                    'message' => 'Bitte akzeptiere die aktualisierten AGB und Datenschutzbestimmungen',
                    'redirect' => null,
                    'errors' => [
                        'agree' => 'Zustimmung erforderlich'
                    ],
                ];
            }

            // Zustimmung speichern
            $stmt = $db->prepare(
                "INSERT INTO user_legal_acceptance
                 (id, user_id, document_id, accepted_at, ip_address)
                 VALUES (?, ?, ?, NOW(), ?)"
            );

            foreach ($missingAcceptances as $doc) {
                $uuid = bin2hex(random_bytes(16));
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

                $stmt->bind_param(
                    'ssss',
                    $uuid,
                    $user['id'],
                    $doc['id'],
                    $ip
                );
                $stmt->execute();
            }
            $stmt->close();
        }

        // -------------------------------------------------
        // 3) Login durchführen
        // -------------------------------------------------
        // Session-Fixation wird im AuthService behandelt
        $auth_start = microtime(true);

        $auth = new AuthService();
        $auth->login(
            (string) $user['id'],
            (string) $user['role_id']
        );

        error_log('>>> LOGIN AUTHSERVICE: '.number_format(microtime(true) - $auth_start, 6).' sec');

        $logger->record(
            (string) $user['id'],
            $email,
            'success',
            null
        );

        error_log('LOGIN SUCCESS USER_ID='.$user['id']);
        error_log('ROLE_ID BEFORE RESOLVE = '.($_SESSION['role_id'] ?? 'NULL'));


        // -------------------------------------------------
        // 4) Redirect-Ziel bestimmen (zentral & DB-basiert)
        // -------------------------------------------------

        // 1) Wurde der User vor dem Login abgefangen?
        if (! empty($_SESSION['login_redirect'])) {
            $redirect = (string) $_SESSION['login_redirect'];
            unset($_SESSION['login_redirect']);
        } else {
            // 2) Fallback: Startseite über AccessResolver (Rolle + Sprache)
            error_log('ROLE_ID IN SESSION = '.($_SESSION['role_id'] ?? 'NULL'));
            error_log('LANGUAGE IN SESSION = '.($_SESSION['language'] ?? 'de'));

            $roleService = CMSApp::getRoleService();
            $currentRoleId = (string) ($_SESSION['role_id'] ?? '');

            error_log('CURRENT ROLE FOR RESOLVER = '.($currentRoleId ?: 'EMPTY'));

            $role_start = microtime(true);

            $defaultPageId = $roleService->getDefaultPageId($currentRoleId);

            error_log('>>> LOGIN ROLE SERVICE: '.number_format(microtime(true) - $role_start, 6).' sec');
            error_log('DEFAULT PAGE ID = '.($defaultPageId ?? 'NULL'));

            $accessResolver = CMSApp::getAccessResolver();

            $resolver_start = microtime(true);

            $redirect = $accessResolver->resolveStartPage(
                $currentRoleId,
                (string) ($_SESSION['language'] ?? 'de')
            );

            error_log('>>> LOGIN ACCESS RESOLVER: '.number_format(microtime(true) - $resolver_start, 6).' sec');
            error_log('RESOLVE STARTPAGE RESULT = '.($redirect ?: 'NULL'));
        }

        error_log('LOGIN REDIRECT TO = '.($redirect ?: 'null'));

        return [
            'status' => 'ok',
            'message' => 'Login erfolgreich',
            'redirect' => $redirect,
            'errors' => [],
        ];
    }
}
