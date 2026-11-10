<?php

declare(strict_types=1);

namespace CMS\Application\Handler\Action;

use mysqli;
use RuntimeException;

final class SaveHandler
{
    public function __construct(
        private mysqli $db
    ) {}

    public function handle(
        array $postData,
        array $resolved
    ): array {

        // 1. Formular-ID aus POST lesen
        $formId = trim((string)($postData['form_id'] ?? ''));

        if ($formId === '') {
            throw new RuntimeException(
                'SaveHandler: POST-Formular-ID fehlt.'
            );
        }
        error_log('SESSION ID: ' . session_id());

        error_log(
            'ALLE FORM HANDLER IN SESSION: '
                . print_r($_SESSION['form_handlers'] ?? [], true)
        );

        error_log('GESUCHTE FORM ID: ' . $formId);
        // 2. Fach-Handler aus der Session lesen
        $handlerMeta = $_SESSION['form_handlers'][$formId] ?? null;

        if (!is_array($handlerMeta)) {
            throw new RuntimeException(
                'SaveHandler: Kein Fach-Handler in der Session für form_id: '
                    . $formId
            );
        }

        // 3. Handler-Metadaten prüfen
        $type = trim((string)($handlerMeta['ordner_type'] ?? ''));
        $module = trim((string)($handlerMeta['module'] ?? ''));
        $handler = trim((string)($handlerMeta['handler_class'] ?? ''));

        if ($type === '' || $module === '' || $handler === '') {
            throw new RuntimeException(
                'SaveHandler: Ungültige Handler-Metadaten für form_id: '
                    . $formId
            );
        }

        // 4. Fach-Handler dynamisch aufbauen
        $handlerClass = sprintf(
            'CMS\\Application\\%s\\%s\\%s',
            $type,
            $module,
            $handler
        );

        if (!class_exists($handlerClass)) {
            throw new RuntimeException(
                'SaveHandler: Fach-Handler-Klasse nicht gefunden: '
                    . $handlerClass
            );
        }

        // 5. Fach-Handler instanziieren
        $fachHandler = new $handlerClass($this->db);

        if (!method_exists($fachHandler, 'handle')) {
            throw new RuntimeException(
                'SaveHandler: Methode handle() fehlt in '
                    . $handlerClass
            );
        }

        return $fachHandler->handle($postData, $resolved);

        // 6. POST-Daten an den Fach-Handler weitergeben
        return $fachHandler->saveFromPost($postData);
    }
}
