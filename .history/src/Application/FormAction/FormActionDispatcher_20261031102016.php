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
        array $pageMeta
    ): array {

        try {

            // -------------------------------------------------
            // 1. POST-Daten lesen
            // -------------------------------------------------

            $formId = trim((string)($postData['form_id'] ?? ''));
            $buttonId = trim((string)($postData['button_id'] ?? ''));
            $action = trim((string)($postData['action'] ?? ''));

            if ($formId === '') {
                throw new RuntimeException('Keine form_id übergeben.');
            }

            if ($buttonId === '') {
                throw new RuntimeException('Keine button_id übergeben.');
            }

            if ($action === '') {
                throw new RuntimeException('Keine action übergeben.');
            }


            // -------------------------------------------------
            // 2. CSRF prüfen
            // -------------------------------------------------

            if (
                empty($postData['_csrf'])
                || empty($_SESSION['_csrf'])
                || !hash_equals(
                    (string)$_SESSION['_csrf'],
                    (string)$postData['_csrf']
                )
            ) {
                throw new RuntimeException('Invalid CSRF token.');
            }


            // -------------------------------------------------
            // 3. plugin_key aus pageMeta lesen
            // -------------------------------------------------

            $pluginKey = trim(
                (string)($pageMeta['plugin_key'] ?? '')
            );

            if ($pluginKey === '') {
                throw new RuntimeException(
                    'Kein plugin_key in pageMeta vorhanden.'
                );
            }


            // -------------------------------------------------
            // 4. Prüfen, ob der Button zum Formular gehört
            // -------------------------------------------------

            $sql = "
                SELECT
                    b.button_id,
                    b.button_action
                FROM form_button fb
                INNER JOIN ui_button b
                    ON b.button_id = fb.button_id
                WHERE fb.form_id = ?
                  AND fb.button_id = ?
                  AND b.enabled = 1
                LIMIT 1
            ";

            $stmt = $this->db->prepare($sql);

            if (!$stmt) {
                throw new RuntimeException(
                    'Button-Abfrage fehlgeschlagen: '
                    . $this->db->error
                );
            }

            $stmt->bind_param(
                'ss',
                $formId,
                $buttonId
            );

            if (!$stmt->execute()) {
                throw new RuntimeException(
                    'Button-Prüfung fehlgeschlagen: '
                    . $stmt->error
                );
            }

            $button = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$button) {
                throw new RuntimeException(
                    'Button gehört nicht zu diesem Formular: '
                    . $buttonId
                );
            }


            // -------------------------------------------------
            // 5. action mit ui_button prüfen
            // -------------------------------------------------

            if (
                trim((string)$button['button_action']) !== $action
            ) {
                throw new RuntimeException(
                    'Die übergebene action stimmt nicht mit dem Button überein.'
                );
            }


            // -------------------------------------------------
            // 6. POST-Handler über plugin_key ermitteln
            // -------------------------------------------------

            $sql = "
                SELECT
                    ordner_type,
                    module,
                    handler_class
                FROM plugin
                WHERE plugin_key = ?
                  AND is_active = 1
                  AND (
                      table_name IS NULL
                      OR TRIM(table_name) = ''
                  )
                LIMIT 1
            ";

            $stmt = $this->db->prepare($sql);

            if (!$stmt) {
                throw new RuntimeException(
                    'Plugin-Abfrage fehlgeschlagen: '
                    . $this->db->error
                );
            }

            $stmt->bind_param('s', $pluginKey);

            if (!$stmt->execute()) {
                throw new RuntimeException(
                    'Plugin-Abfrage fehlgeschlagen: '
                    . $stmt->error
                );
            }

            $handlerMeta = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$handlerMeta) {
                throw new RuntimeException(
                    'Kein aktiver POST-Handler für plugin_key gefunden: '
                    . $pluginKey
                );
            }


            // -------------------------------------------------
            // 7. Handler-Klasse zusammensetzen
            // -------------------------------------------------

            $type = trim((string)$handlerMeta['ordner_type']);
            $module = trim((string)$handlerMeta['module']);
            $handlerClass = trim((string)$handlerMeta['handler_class']);

            if (
                $type === ''
                || $module === ''
                || $handlerClass === ''
            ) {
                throw new RuntimeException(
                    'Unvollständige Handler-Metadaten für: '
                    . $pluginKey
                );
            }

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

            if ($handlerClass === null || $handlerClass === '') {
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
            // 8. Handler laden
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
            // 9. POST-Daten an Handler übergeben
            // -------------------------------------------------

            $result = $handler->handle(
                $postData,
                $pageMeta
            );

            if (!is_array($result)) {
                throw new RuntimeException(
                    'Der POST-Handler muss ein Array zurückgeben.'
                );
            }


            // -------------------------------------------------
            // 10. JSON / AJAX
            // -------------------------------------------------

            if (self::isJsonRequest()) {
                return $result;
            }


            // -------------------------------------------------
            // 11. HTML-Request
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
                (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')
            ) === 'xmlhttprequest'
        ) {
            return true;
        }

        return str_contains(
            (string)($_SERVER['HTTP_ACCEPT'] ?? ''),
            'application/json'
        );
    }
}