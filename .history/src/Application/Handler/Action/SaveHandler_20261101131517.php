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
        array $formData
    ): array {

        // 1. Formular-ID aus POST lesen

        $formId = trim((string)($postData['form_id'] ?? ''));

        if ($formId === '') {
            throw new RuntimeException(
                'SaveHandler: POST-Formular-ID fehlt.'
            );
        }

        // 2. Passendes Formular in den bereits geladenen
        //    Formulardaten suchen

        $formConfig = null;

        foreach ($formData as $form) {

            if (!is_array($form)) {
                continue;
            }

            $loadedFormId = trim(
                (string)($form['form_id'] ?? '')
            );

            if ($loadedFormId !== $formId) {
                continue;
            }

            $formConfig = $form;
            break;
        }

        if ($formConfig === null) {
            throw new RuntimeException(
                'SaveHandler: Kein geladenes Formular gefunden für form_id: '
                . $formId
            );
        }

        // 3. Fach-Handler aus der Formular-Konfiguration ermitteln

        $handlerMeta = $formConfig['config']['entity']['handler'] ?? [];

        $type = trim((string)($handlerMeta['ordner_type'] ?? ''));
        $module = trim((string)($handlerMeta['module'] ?? ''));
        $handler = trim((string)($handlerMeta['handler_class'] ?? ''));

        if ($type === '' || $module === '' || $handler === '') {
            throw new RuntimeException(
                'SaveHandler: Fach-Handler fehlt für form_id: '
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

        if (!method_exists($fachHandler, 'saveFromPost')) {
            throw new RuntimeException(
                'SaveHandler: Methode saveFromPost() fehlt in '
                . $handlerClass
            );
        }

        // 6. POST-Daten unverändert weitergeben

        return $fachHandler->saveFromPost($postData);
    }
}