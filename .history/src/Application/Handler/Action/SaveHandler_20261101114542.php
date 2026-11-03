<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Action;

use CMS\Application\Interface\CrudHandlerInterface;
use mysqli;
use RuntimeException;

final class SaveHandler
{
    public function __construct(
        private mysqli $db
    ) {
    }

    /**
     * Speichert die Daten des bereits geladenen Formulars.
     *
     * $formConfig enthält die bereits aufgelöste Formular-Konfiguration:
     * form_id, entity.handler und fields.
     */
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
                'SaveHandler: Die POST-Formular-ID stimmt nicht mit der geladenen Formular-Konfiguration überein.'
            );
        }

        // 2. Zuständigen Fach-Handler aus der Konfiguration ermitteln

        $handlerMeta = $formConfig['entity']['handler'] ?? [];

        $type = trim((string)($handlerMeta['ordner_type'] ?? ''));
        $module = trim((string)($handlerMeta['module'] ?? ''));
        $handler = trim((string)($handlerMeta['handler_class'] ?? ''));

        if ($type === '' || $module === '' || $handler === '') {
            throw new RuntimeException(
                'SaveHandler: Fach-Handler ist nicht in der Formular-Konfiguration hinterlegt.'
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

        $fachHandler = new $handlerClass($this->db);

        if (!$fachHandler instanceof CrudHandlerInterface) {
            throw new RuntimeException(
                'SaveHandler: Fach-Handler implementiert CrudHandlerInterface nicht.'
            );
        }

        // 3. POST-Daten anhand der geladenen Formularfelder aufbereiten

        $fields = $formConfig['fields'] ?? [];

        if (!is_array($fields)) {
            throw new RuntimeException(
                'SaveHandler: Formularfelder sind ungültig.'
            );
        }

        $data = [];

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $fieldName = trim((string)($field['name'] ?? ''));
            $dbConfig = $field['db'] ?? [];

            if ($fieldName === '' || !is_array($dbConfig)) {
                continue;
            }

            // Virtuelle Felder werden nicht gespeichert.

            if (($dbConfig['type'] ?? '') !== 'column') {
                continue;
            }

            // Spaltenname aus der Konfiguration übernehmen.
            // Falls nicht vorhanden: Präfix vor __ entfernen.

            $column = trim((string)($dbConfig['column'] ?? ''));

            if ($column === '') {
                $position = strrpos($fieldName, '__');

                $column = $position !== false
                    ? substr($fieldName, $position + 2)
                    : $fieldName;
            }

            if ($column === '') {
                continue;
            }

            $required = (bool)($dbConfig['required'] ?? false);

            if (!array_key_exists($fieldName, $postData)) {
                if ($required) {
                    throw new RuntimeException(
                        'SaveHandler: Pflichtfeld fehlt: ' . $fieldName
                    );
                }

                $data[$column] = '';
                continue;
            }

            $data[$column] = $postData[$fieldName];
        }

        if ($data === []) {
            throw new RuntimeException(
                'SaveHandler: Keine speicherbaren Formularfelder vorhanden.'
            );
        }

        // 4. Speichern an den Fach-Handler delegieren

        $id = $fachHandler->save($data);

        return [
            'success' => true,
            'message' => 'Daten wurden gespeichert.',
            'id' => $id,
            'form_id' => $formId
        ];
    }
}
