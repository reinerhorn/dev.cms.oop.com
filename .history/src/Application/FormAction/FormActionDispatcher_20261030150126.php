<?php
declare(strict_types=1);

namespace CMS\Application\FormAction;

use RuntimeException;
use mysqli;
use CMS\Security\AccessResolver;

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

    public function dispatch(
        array $postData,
        array $pageMeta
    ): array {

        try {

            // -------------------------------------------------
            // 1. POST-Daten
            // -------------------------------------------------

            $action = trim((string)($postData['action'] ?? ''));
            $formId = trim((string)($postData['form_id'] ?? ''));

            if ($action === '') {
                throw new RuntimeException('Keine action übergeben.');
            }

            if ($formId === '') {
                throw new RuntimeException('Keine form_id übergeben.');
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
                throw new RuntimeException('Invalid CSRF token');
            }

            // -------------------------------------------------
            // 3. POST-Handler anhand der button_action laden
            // -------------------------------------------------

            $stmt = $this->db->prepare(
                "SELECT
                    plugin_key,
                    ordner_type,
                    module,
                    handler_class
                 FROM plugin
                 WHERE plugin_key = ?
                   AND is_active = 1
                 LIMIT 1"
            );

            if (!$stmt) {
                throw new RuntimeException(
                    'Plugin-Abfrage konnte nicht vorbereitet werden.'
                );
            }

            $stmt->bind_param('s', $action);
            $stmt->execute();

            $resultPlugin = $stmt->get_result();
            $plugin = $resultPlugin->fetch_assoc();

            $stmt->close();

            if (!$plugin) {
                throw new RuntimeException(
                    'Kein aktiver POST-Handler für action gefunden: '
                    . $action
                );
            }

            $pluginKey = trim((string)$plugin['plugin_key']);
            $type = trim((string)$plugin['ordner_type']);
            $module = trim((string)$plugin['module']);
            $handlerClass = trim((string)$plugin['handler_class']);

            error_log('POST ACTION: ' . $action);
            error_log('POST PLUGIN KEY: ' . $pluginKey);

            // -------------------------------------------------
            // 4. Handler-Metadaten prüfen
            // -------------------------------------------------

            if (
                $type === ''
                || $module === ''
                || $handlerClass === ''
            ) {
                throw new RuntimeException(
                    'Unvollständige POST-Handler-Metadaten: '
                    . $pluginKey
                );
            }

            // -------------------------------------------------
            // 5. Namespace aufbauen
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
            $handlerClass = preg_replace('/\.php$/i', '', $handlerClass);

            if ($handlerClass === null) {
                throw new RuntimeException('Ungültiger Handlername.');
            }

            if (!str_contains($handlerClass, '\\')) {
                $handlerClass =
                    'CMS\\Application\\'
                    . $type . '\\'
                    . $module . '\\'
                    . $handlerClass;
            }

            $handlerClass = preg_replace(
                '/\\\\+/',
                '\\\\',
                $handlerClass
            );

            if ($handlerClass === null) {
                throw new RuntimeException(
                    'Ungültiger Handler-Namespace.'
                );
            }

            // -------------------------------------------------
            // 6. Handler prüfen
            // -------------------------------------------------

            if (!class_exists($handlerClass)) {
                throw new RuntimeException(
                    'POST-Handler nicht gefunden: ' . $handlerClass
                );
            }

            // -------------------------------------------------
            // 7. Handler erzeugen
            // -------------------------------------------------

            $handler = new $handlerClass($this->db);

            if (!method_exists($handler, 'handle')) {
                throw new RuntimeException(
                    'Handler besitzt keine handle()-Methode: '
                    . $handlerClass
                );
            }

            // -------------------------------------------------
            // 8. POST-Daten übergeben
            // -------------------------------------------------

            $result = $handler->handle(
                $postData,
                $pageMeta
            );

            // -------------------------------------------------
            // 9. JSON / AJAX
            // -------------------------------------------------

            if (self::isJsonRequest()) {
                return $result;
            }

            // -------------------------------------------------
            // 10. HTML-Request
            // -------------------------------------------------

            $_SESSION['form_result'] = $result;

            $redirect = $result['redirect']
                ?? ($_SERVER['HTTP_REFERER'] ?? '/');

            header('Location: ' . $redirect);
            exit;

        } catch (\Throwable $e) {

            error_log('FORM ACTION ERROR: ' . $e->getMessage());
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
