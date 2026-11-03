<?php

declare(strict_types=1);

namespace CMS\Application\FormAction;

use CMS\Security\AccessResolver;
use mysqli;
use RuntimeException;

final class FormActionDispatcher
{
    private mysqli $db;
    private AccessResolver $accessResolver;

    public function __construct(
        mysqli $db,
        AccessResolver $accessResolver
    ) {
        $this->db = $db;
        $this->accessResolver = $accessResolver;
    }

    /**
     * Verarbeitet ausschließlich POST-Anfragen.
     */
    public function dispatch(
        array $postData,
        array $resolved
    ): array {

        try {

            // -------------------------------------------------
            // 1. POST-Daten lesen
            // -------------------------------------------------

            $formId = trim((string)($postData['form_id'] ?? ''));
            $action = trim((string)($postData['action'] ?? ''));

            if ($formId === '') {
                throw new RuntimeException(
                    'Keine form_id übergeben.'
                );
            }

            if ($action === '') {
                throw new RuntimeException(
                    'Keine action übergeben.'
                );
            }


            // -------------------------------------------------
            // 2. CSRF prüfen
            // -------------------------------------------------

            if (
                empty($postData['_csrf'])
                || empty($_SESSION['_csrf'])
                || !hash_equals(
                    (string) $_SESSION['_csrf'],
                    (string) $postData['_csrf']
                )
            ) {
                throw new RuntimeException(
                    'Invalid CSRF token.'
                );
            }


            // -------------------------------------------------
            // 3. POST-Handler über Button-Aktion ermitteln
            // -------------------------------------------------

            $sql = "
                SELECT
                    b.button_action,
                    p.plugin_key,
                    p.ordner_type,
                    p.module,
                    p.handler_class
                FROM ui_button b

                INNER JOIN form_button fb
                    ON fb.button_id = b.button_id
                   AND fb.form_id = ?

                INNER JOIN plugin p
                    ON p.plugin_key COLLATE utf8mb4_general_ci
                     = CONCAT(
                           'auth_',
                           b.button_action
                       ) COLLATE utf8mb4_general_ci

                WHERE b.button_action = ?
                  AND b.enabled = 1
                  AND p.is_active = 1

                LIMIT 1
            ";

            $stmt = $this->db->prepare($sql);

            if (!$stmt) {
                throw new RuntimeException(
                    'POST-Handler-Abfrage konnte nicht vorbereitet werden: '
                    . $this->db->error
                );
            }

            $stmt->bind_param(
                'ss',
                $formId,
                $action
            );

            if (!$stmt->execute()) {
                throw new RuntimeException(
                    'POST-Handler-Abfrage fehlgeschlagen: '
                    . $stmt->error
                );
            }

            $handlerMeta = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$handlerMeta) {
                throw new RuntimeException(
                    'Kein aktiver POST-Handler für die Aktion gefunden: '
                    . $action
                );
            }


            // -------------------------------------------------
            // 4. Handler-Metadaten prüfen
            // -------------------------------------------------

            $pluginKey = trim(
                (string) $handlerMeta['plugin_key']
            );

            $type = trim(
                (string) $handlerMeta['ordner_type']
            );

            $module = trim(
                (string) $handlerMeta['module']
            );

            $handlerClass = trim(
                (string) $handlerMeta['handler_class']
            );

            if (
                $pluginKey === ''
                || $type === ''
                || $module === ''
                || $handlerClass === ''
            ) {
                throw new RuntimeException(
                    'Unvollständige Handler-Metadaten für plugin_key: '
                    . $pluginKey
                );
            }


            // -------------------------------------------------
            // 5. Handler-Klasse zusammensetzen
            // -------------------------------------------------

            $type = str_replace(
                ' ',
                '',
                ucwords(str_replace(['-', '_'], ' ', $type))
            );

            $module = str_replace(
                ' ',
                '',
                ucwords(str_replace(['-', '_'], ' ', $module))
            );

            $handlerClass = ltrim($handlerClass, '\\');

            $handlerClass = preg_replace(
                '/\.php$/i',
                '',
                $handlerClass
            );

            if (
                $handlerClass === null
                || $handlerClass === ''
            ) {
                throw new RuntimeException(
                    'Ungültiger Handler-Klassenname.'
                );
            }

            if (!str_contains($handlerClass, '\\')) {
                $handlerClass =
                    'CMS\\Application\\'
                    . $type . '\\'
                    . $module . '\\'
                    . $handlerClass;
            }


            // -------------------------------------------------
            // 6. Handler laden
            // -------------------------------------------------

            if (!class_exists($handlerClass)) {
                throw new RuntimeException(
                    'POST-Handler nicht gefunden: '
                    . $handlerClass
                );
            }

            $handler = new $handlerClass($this->db);

            if (!method_exists($handler, 'handle')) {
                throw new RuntimeException(
                    'Handler besitzt keine handle()-Methode: '
                    . $handlerClass
                );
            }


            // -------------------------------------------------
            // 7. POST-Daten an Handler übergeben
            // -------------------------------------------------

            $result = $handler->handle(
                $postData,
                $resolved
            );

            if (!is_array($result)) {
                throw new RuntimeException(
                    'Der POST-Handler muss ein Array zurückgeben.'
                );
            }


            // -------------------------------------------------
            // 8. JSON / AJAX
            // -------------------------------------------------

            if (self::isJsonRequest()) {
                return $result;
            }


            // -------------------------------------------------
            // 9. HTML-Request
            // -------------------------------------------------

            $_SESSION['form_result'] = $result;

            $redirect = $result['redirect']
                ?? ($_SERVER['HTTP_REFERER'] ?? '/');

            header('Location: ' . $redirect);
            exit;

        } catch (\Throwable $e) {

            error_log(
                'FORM ACTION ERROR: ' . $e->getMessage()
            );

            error_log($e->getTraceAsString());

            if (self::isJsonRequest()) {
                return [
                    'success' => false,
                    'message' => $e->getMessage(),
                ];
            }

            $_SESSION['form_result'] = [
                'success' => false,
                'message' => $e->getMessage(),
            ];

            header(
                'Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/')
            );

            exit;
        }
    }

    /**
     * Erkennt JSON- und AJAX-Anfragen.
     */
    private static function isJsonRequest(): bool
    {
        if (
            strtolower(
                (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')
            ) === 'xmlhttprequest'
        ) {
            return true;
        }

        return str_contains(
            (string) ($_SERVER['HTTP_ACCEPT'] ?? ''),
            'application/json'
        );
    }
}