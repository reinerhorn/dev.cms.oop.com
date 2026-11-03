<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Action;

use mysqli;
use RuntimeException;

final class SaveHandler
{
    public function __construct(
        private mysqli $db
    ) {
    }

    public function handle(
        array $postData,
        array $formConfig
    ): array {
        // 1. Formular identifizieren

        $formId = trim((string)($postData['form_id'] ?? ''));
        $configFormId = trim((string)($formConfig['form_id'] ?? ''));

        if ($formId === '' || $configFormId === '') {
            throw new RuntimeException(
                'SaveHandler: Formular-ID fehlt.'
            );
        }

        if ($formId !== $configFormId) {
            throw new RuntimeException(
                'SaveHandler: POST-Formular-ID stimmt nicht mit der geladenen Formular-Konfiguration überein.'
            );
        }

        // 2. Fach-Handler aus der geladenen Konfiguration ermitteln

        $handlerMeta = $formConfig['entity']['handler'] ?? [];

        $type = trim((string)($handlerMeta['ordner_type'] ?? ''));
        $module = trim((string)($handlerMeta['module'] ?? ''));
        $handler = trim((string)($handlerMeta['handler_class'] ?? ''));

        if ($type === '' || $module === '' || $handler === '') {
            throw new RuntimeException(
                'SaveHandler: Fach-Handler fehlt in der Formular-Konfiguration.'
            );
        }

        $handlerClass = sprintf(
            'CMS\\Application\\%s\\%s\\%s',
            $type,
            $module,
            $handler
        );

        if (!class_exists($handlerClass)) {
            throw new RuntimeException(
                'SaveHandler: Fach-Handler-Klasse nicht gefunden: ' . $handlerClass
            );
        }

        // 3. Fach-Handler instanziieren

        $fachHandler = new $handlerClass($this->db);

        if (!method_exists($fachHandler, 'saveFromPost')) {
            throw new RuntimeException(
                'SaveHandler: Fach-Handler besitzt keine Methode saveFromPost().'
            );
        }

        // 4. POST-Daten unverändert weitergeben

        return $fachHandler->saveFromPost($postData);
    }
}