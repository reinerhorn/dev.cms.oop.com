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
        array $resolved,


    ): array {
        error_log('FORM RESOLVED: '.print_r($resolved, true));
        try {

            // -------------------------------------------------
            // 1. POST-Daten lesen
            // -------------------------------------------------

            error_log('SAVE POST form_id: '.var_export($postData['form_id'] ?? null, true));
            error_log('SAVE CONFIG form_id: '.var_export($formConfig['form_id'] ?? null, true));


            $formId = trim((string) ($postData['form_id'] ?? ''));
            $action = trim((string) ($postData['action'] ?? ''));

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
                || ! hash_equals(
                    (string) $_SESSION['_csrf'],
                    (string) $postData['_csrf']
                )
            ) {
                throw new RuntimeException(
                    'Invalid CSRF token.'
                );
            }


            // -------------------------------------------------
            // 3. Aktions-Handler über action ermitteln

            $pluginKey = $action;

            if ($pluginKey === '') {
                throw new RuntimeException(
                    'Kein plugin_key für die Aktion vorhanden.'
                );
            }


            // 4. POST-Handler über plugin_key ermitteln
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

            if (! $stmt) {
                throw new RuntimeException(
                    'Plugin-Abfrage fehlgeschlagen: '
                    .$this->db->error
                );
            }

            $stmt->bind_param('s', $pluginKey);

            if (! $stmt->execute()) {
                throw new RuntimeException(
                    'Plugin-Abfrage fehlgeschlagen: '
                    .$stmt->error
                );
            }

            $handlerMeta = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (! $handlerMeta) {
                throw new RuntimeException(
                    'Kein aktiver POST-Handler für plugin_key gefunden: '
                    .$pluginKey
                );
            }


            // -------------------------------------------------
            // 5. Handler-Metadaten prüfen
            // -------------------------------------------------

            $type = trim((string) $handlerMeta['ordner_type']);
            $module = trim((string) $handlerMeta['module']);
            $handlerClass = trim((string) $handlerMeta['handler_class']);

            if (
                $type === ''
                || $module === ''
                || $handlerClass === ''
            ) {
                throw new RuntimeException(
                    'Unvollständige Handler-Metadaten für: '
                    .$pluginKey
                );
            }


            // -------------------------------------------------
            // 6. Handler-Klasse zusammensetzen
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

            if ($handlerClass === null || $handlerClass === '') {
                throw new RuntimeException(
                    'Ungültiger Handler-Klassenname.'
                );
            }

            if (! str_contains($handlerClass, '\\')) {
                $handlerClass =
                    'CMS\\Application\\'
                    .$type.'\\'
                    .$module.'\\'
                    .$handlerClass;
            }


            // -------------------------------------------------
            // 7. Handler laden
            // -------------------------------------------------

            if (! class_exists($handlerClass)) {
                throw new RuntimeException(
                    'POST-Handler nicht gefunden: '
                    .$handlerClass
                );
            }

            $reflection = new \ReflectionClass($handlerClass);
            $constructor = $reflection->getConstructor();

            if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
                $handler = $reflection->newInstance();
            } else {
                $handler = $reflection->newInstance($this->db);
            }

            if (! method_exists($handler, 'handle')) {
                throw new RuntimeException(
                    'Handler besitzt keine handle()-Methode: '
                    .$handlerClass
                );
            }


            // -------------------------------------------------
            // 8. POST-Daten an Handler übergeben
            // -------------------------------------------------

            $result = $handler->handle(
                $postData,
                $resolved
            );

            if (! is_array($result)) {
                throw new RuntimeException(
                    'Der POST-Handler muss ein Array zurückgeben.'
                );
            }


            // -------------------------------------------------
            // 9. JSON / AJAX
            // -------------------------------------------------

            if (self::isJsonRequest()) {
                return $result;
            }


            // -------------------------------------------------
            // 10. HTML-Request
            // -------------------------------------------------

            // Generator-Eingaben während der Bestätigung erhalten
            if (! empty($result['confirmation'])) {
                $result['form_values'] = $postData;
            }

            $_SESSION['form_result'] = $result;

            $redirect = $result['redirect']
                ?? ($_SERVER['HTTP_REFERER'] ?? '/');

            header('Location: '.$redirect);
            exit;

        } catch (\Throwable $e) {

            error_log(
                'FORM ACTION ERROR: '.$e->getMessage()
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
                'Location: '.($_SERVER['HTTP_REFERER'] ?? '/')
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
