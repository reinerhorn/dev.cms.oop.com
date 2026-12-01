<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;

final class PluginRegistrationGenerator
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Erstellt die Plugin-Konfiguration.
     *
     * Diese Methode registriert noch nichts in der Datenbank.
     *
     * @param array<string,mixed> $config
     *
     * @return array<string,mixed>
     */
    public function generate(
        array $config
    ): array {
        error_log(
            '========== PLUGIN REGISTRATION GENERATOR START =========='
        );

        $table = $this->stringValue(
            $config['table']
            ?? $config['db_table']
            ?? ''
        );

        $saveKey = $this->stringValue(
            $config['save_key']
            ?? ''
        );

        $formType = $this->stringValue(
            $config['form_type']
            ?? 'entry'
        );

        $formHandler = $this->stringValue(
            $config['form_handler']
            ?? 'entry'
        );

        /*
         * ---------------------------------------------------------
         * VALIDIERUNG
         * ---------------------------------------------------------
         */

        if ($saveKey === '') {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Kein save_key angegeben.'
            );
        }

        if (!preg_match(
            '/^[a-zA-Z0-9_]+$/',
            $saveKey
        )) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Ungültiger save_key "' .
                $saveKey .
                '".'
            );
        }

        if (
            $formType !== 'entry'
            && $formType !== 'simple'
        ) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Ungültiger form_type "' .
                $formType .
                '".'
            );
        }

        if (
            $formHandler !== 'entry'
            && $formHandler !== 'formular'
        ) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Ungültiger form_handler "' .
                $formHandler .
                '".'
            );
        }

        /*
         * ---------------------------------------------------------
         * TABLE NAME
         * ---------------------------------------------------------
         *
         * Bei einem normalen Formular wird die Tabelle registriert.
         *
         * Beim Generator selbst darf table_name leer sein.
         */

        $tableName = $table;

        /*
         * ---------------------------------------------------------
         * GET FORM HANDLER
         * ---------------------------------------------------------
         *
         * Der Generator registriert hier kein
         * FormData-POST-Handler-Plugin.
         *
         * Entry    -> PluginEntryEditor
         * Formular -> PluginFormular
         */

        if ($formHandler === 'entry') {
            $ordnerType = 'FormData';
            $module = 'admin';
            $handlerClass = 'PluginEntryEditor';
            $pluginUuid = '3dd63cdb-a557-4ba2-814f-b425140d88dd';
        } else {
            $ordnerType = 'FormAction';
            $module = 'Plugin';
            $handlerClass = 'PluginFormular';
            $pluginUuid = '3e9b715c-2b4e-11f1-8933-c26cf33f6ee6';
        }

        /*
         * ---------------------------------------------------------
         * PLUGIN KEY
         * ---------------------------------------------------------
         *
         * Beide GET-Formular-Handler verwenden den
         * bestehenden Plugin-Key "forms".
         */

        $pluginKey = 'forms';

        /*
         * ---------------------------------------------------------
         * UUID
         * ---------------------------------------------------------
         */



        /*
         * ---------------------------------------------------------
         * PLUGIN DEFINITION
         * ---------------------------------------------------------
         */

        $plugin = [
            'plugin_uuid' => $pluginUuid,
            'ordner_type' => $ordnerType,
            'plugin_key' => $pluginKey,
            'module' => $module,
            'handler_class' => $handlerClass,
            'is_active' => 1,
            'table_name' => $tableName,
            'path_twig' => 'blocks',
             
        ];

        /*
         * ---------------------------------------------------------
         * POST ENTRY HANDLER
         * ---------------------------------------------------------
         *
         * Bei form_handler = entry wird zusätzlich der
         * konkrete CRUD-Handler für die ausgewählte Tabelle
         * erzeugt.
         *
         * Beispiel:
         *
         * navigation
         *     ->
         * NavigationHandler
         *
         * Das POST-Plugin selbst benötigt keinen table_name.
         */

        $postPlugin = null;

        if ($formHandler === 'entry') {
            $crudHandlerGenerator =
                new CrudHandlerGenerator(
                    $this->db
                );

            $crudResult =
                $crudHandlerGenerator->generate(
                    [
                        'table' =>
                            $table,
                    ]
                );

            if (
                !isset(
                    $crudResult['class']
                )
            ) {
                throw new RuntimeException(
                    'PluginRegistrationGenerator: '
                    . 'CrudHandlerGenerator hat keinen '
                    . 'Handler-Klassennamen zurückgegeben.'
                );
            }

            $postPlugin = [
                'plugin_uuid' =>
                    $this->uuidV4(),

                'plugin_key' =>
                    'entity_entry',

                'module' =>
                    'Admin',

                'handler_class' =>
                    (string)
                    $crudResult['class'],

                'is_active' =>
                    1,

                'table_name' =>
                    '',

                'ordner_type' =>
                    'FormData',
            ];

            error_log(
                'PLUGIN POST ENTRY RESULT: '
                . print_r(
                    $postPlugin,
                    true
                )
            );
        }

        error_log(
            'PLUGIN GENERATOR RESULT: '
            . print_r(
                $plugin,
                true
            )
        );

        error_log(
            '========== PLUGIN REGISTRATION GENERATOR COMPLETE =========='
        );

        $plugin['post_plugin'] =
            $postPlugin;

        return $plugin;
    }

    /**
     * Registriert ein Plugin in der Tabelle plugin.
     *
     * Die Methode ist idempotent:
     *
     * - Plugin existiert mit gleicher Konfiguration:
     *   vorhandener Datensatz wird zurückgegeben.
     *
     * - Plugin existiert mit anderer Konfiguration:
     *   Exception.
     *
     * - Plugin existiert nicht:
     *   neuer Datensatz wird angelegt.
     *
     * @param array<string,mixed> $plugin
     *
     * @return array<string,mixed>
     */
    public function register(
        array $plugin
    ): array {
        error_log(
            '========== PLUGIN REGISTER START =========='
        );

        /*
         * ---------------------------------------------------------
         * REQUIRED FIELDS
         * ---------------------------------------------------------
         */

        $required = [
            'plugin_uuid',
            'plugin_key',
            'module',
            'handler_class',
            'table_name',
            'is_active',
        ];

        foreach ($required as $field) {
            if (!array_key_exists(
                $field,
                $plugin
            )) {
                throw new RuntimeException(
                    'PluginRegistrationGenerator: '
                    . 'Feld "' .
                    $field .
                    '" fehlt.'
                );
            }
        }

        /*
         * ---------------------------------------------------------
         * VALUES
         * ---------------------------------------------------------
         */

        $pluginUuid =
            (string) $plugin['plugin_uuid'];

        $pluginKey =
            (string) $plugin['plugin_key'];

        $module =
            (string) $plugin['module'];

        $handlerClass =
            (string) $plugin['handler_class'];

        $tableName =
            (string) (
                $plugin['table_name']
                ?? ''
            );

        $isActive =
            ((int) $plugin['is_active']) === 1
                ? 1
                : 0;


        /*
         * ---------------------------------------------------------
         * EXISTING PLUGIN
         * ---------------------------------------------------------
         */

        /*
         * ---------------------------------------------------------
         * EXISTING PLUGIN UUID
         * ---------------------------------------------------------
         */

        $existingByUuid =
            $this->findByPluginUuid(
                $pluginUuid
            );

        if ($existingByUuid !== null) {

            error_log(
                'PLUGIN REGISTER: '
                . 'Plugin-UUID bereits vorhanden. '
                . 'INSERT wird übersprungen: '
                . $pluginUuid
            );

            return $existingByUuid;
        }

        $existing =
            $this->findByPluginKey(
                $pluginKey,
                $module,
                $handlerClass
            );

        if ($existing !== null) {
            $existingTable =
                (string) (
                    $existing['table_name']
                    ?? ''
                );

            $existingHandler =
                (string) (
                    $existing['handler_class']
                    ?? ''
                );

            /*
             * Die Suche erfolgt bereits eindeutig über:
             *
             * plugin_key + module + handler_class
             *
             * Ist ein solcher Eintrag vorhanden, wird er
             * wiederverwendet.
             *
             * table_name bleibt Bestandteil des Plugin-Eintrags
             * und wird weiterhin für die PageConfig verwendet.
             */

            error_log(
                'PLUGIN REGISTER: '
                . 'Plugin bereits vorhanden.'
            );

            return $existing;
        }

        /*
         * ---------------------------------------------------------
         * INSERT
         * ---------------------------------------------------------
         *
         * Aktuelles Schema:
         *
         * plugin_uuid
         * ordner_type
         * module
         * handler_class
         * plugin_key
         * is_active
         * created_at
         * table_name
         *
         * Kein name.
         * Kein action_key.
         *
         * ordner_type wird aus dem aktuellen Generator-Kontext
         * übernommen bzw. standardmäßig auf FormData gesetzt.
         */

        $ordnerType =
            $this->stringValue(
                $plugin['ordner_type']
                ?? 'FormData'
            );

        $sql = '
            INSERT INTO plugin
            (
                plugin_uuid,
                ordner_type,
                module,
                handler_class,
                plugin_key,
                is_active,
                table_name,
                created_at
            )
            VALUES
            ( ?, ?, ?, ?, ?, ?, ?, 
                NOW()
            )
        ';

        $stmt =
            $this->db->prepare(
                $sql
            );

        if (!$stmt) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Prepare INSERT fehlgeschlagen: '
                . $this->db->error
            );
        }

        /*
         * Typen:
         *
         * s = plugin_uuid
         * s = ordner_type
         * s = module
         * s = handler_class
         * s = plugin_key
         * i = is_active
         * s = table_name
 
         */

        $stmt->bind_param(
            'sssssis',
            $pluginUuid,
            $ordnerType,
            $module,
            $handlerClass,
            $pluginKey,
            $isActive,
            $tableName,         
        );

        if (!$stmt->execute()) {
            $error =
                $stmt->error;

            $stmt->close();

            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'INSERT fehlgeschlagen: '
                . $error
            );
        }

        $stmt->close();

        /*
         * ---------------------------------------------------------
         * LOAD INSERTED PLUGIN
         * ---------------------------------------------------------
         *
         * Nicht einfach $plugin zurückgeben.
         *
         * Wir laden den tatsächlichen DB-Datensatz.
         */

        $registeredPlugin =
            $this->findByPluginKey(
                $pluginKey,
                $module,
                $handlerClass
            );

        if ($registeredPlugin === null) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Plugin wurde erfolgreich eingefügt, '
                . 'konnte danach aber nicht geladen werden.'
            );
        }

        error_log(
            'PLUGIN REGISTER COMPLETE: '
            . print_r(
                $registeredPlugin,
                true
            )
        );

        return $registeredPlugin;
    }

    /**
     * Sucht ein Plugin anhand seiner UUID.
     *
     * @return array<string,mixed>|null
     */
    private function findByPluginUuid(
        string $pluginUuid
    ): ?array {

        $sql = '
            SELECT
                plugin_uuid,
                ordner_type,
                module,
                handler_class,
                plugin_key,
                is_active,
                table_name
            FROM plugin
            WHERE plugin_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Prepare UUID-SELECT fehlgeschlagen: '
                . $this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $pluginUuid
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'UUID-SELECT fehlgeschlagen: '
                . $error
            );
        }

        $result = $stmt->get_result();

        if (!$result) {
            $stmt->close();

            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'UUID-Ergebnis konnte nicht gelesen werden.'
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        if ($row === null) {
            return null;
        }

        return [
            'plugin_uuid' => (string) $row['plugin_uuid'],
            'ordner_type' => (string) $row['ordner_type'],
            'plugin_key' => (string) $row['plugin_key'],
            'module' => (string) $row['module'],
            'handler_class' => (string) $row['handler_class'],
            'is_active' => (int) $row['is_active'],
            'table_name' => (string) $row['table_name'],
        ];
    }

    /**
     * Sucht ein Plugin anhand des plugin_key.
     *
     * @return array<string,mixed>|null
     */
    private function findByPluginKey(
        string $pluginKey,
        string $module,
        string $handlerClass
    ): ?array {
        $sql = '
            SELECT
                plugin_uuid,
                ordner_type,
                module,
                handler_class,
                plugin_key,
                is_active,
                table_name
            FROM plugin
            WHERE plugin_key = ?
              AND module = ?
              AND handler_class = ?
            LIMIT 1
        ';

        $stmt =
            $this->db->prepare(
                $sql
            );

        if (!$stmt) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Prepare SELECT fehlgeschlagen: '
                . $this->db->error
            );
        }

        $stmt->bind_param(
            'sss',
            $pluginKey,
            $module,
            $handlerClass
        );

        if (!$stmt->execute()) {
            $error =
                $stmt->error;

            $stmt->close();

            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'SELECT fehlgeschlagen: '
                . $error
            );
        }

        $result =
            $stmt->get_result();

        if (!$result) {
            $stmt->close();

            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'SELECT-Ergebnis konnte nicht gelesen werden.'
            );
        }

        $row =
            $result->fetch_assoc();

        $stmt->close();

        if ($row === null) {
            return null;
        }

        return [
            'plugin_uuid' =>
                (string) (
                    $row['plugin_uuid']
                    ?? ''
                ),

            'ordner_type' =>
                (string) (
                    $row['ordner_type']
                    ?? ''
                ),

            'plugin_key' =>
                (string) (
                    $row['plugin_key']
                    ?? ''
                ),

            'module' =>
                (string) (
                    $row['module']
                    ?? ''
                ),

            'handler_class' =>
                (string) (
                    $row['handler_class']
                    ?? ''
                ),

            'is_active' =>
                (int) (
                    $row['is_active']
                    ?? 0
                ),

            'table_name' =>
                (string) (
                    $row['table_name']
                    ?? ''
                ),
        ];
    }

    /**
     * Ermittelt den Modulnamen.
     *
     * Beispiele:
     *
     * customer
     * -> Customer
     *
     * p_customer
     * -> Customer
     *
     * customer_address
     * -> CustomerAddress
     *
     * Wenn keine Tabelle vorhanden ist, wird save_key verwendet.
     */
    private function deriveModuleName(
        string $table,
        string $saveKey
    ): string {
        $source =
            $table !== ''
                ? $table
                : $saveKey;

        /*
         * Tabellenprefix p_ entfernen.
         */

        if (str_starts_with(
            $source,
            'p_'
        )) {
            $source =
                substr(
                    $source,
                    2
                );
        }

        $parts =
            preg_split(
                '/[_-]+/',
                $source,
                -1,
                PREG_SPLIT_NO_EMPTY
            );

        if (
            $parts === false
            || $parts === []
        ) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Modulname konnte nicht ermittelt werden.'
            );
        }

        $module = '';

        foreach ($parts as $part) {
            $module .=
                ucfirst(
                    strtolower(
                        $part
                    )
                );
        }

        if ($module === '') {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Modulname konnte nicht ermittelt werden.'
            );
        }

        /*
         * Nur gültiger PHP-Klassenname.
         */

        if (!preg_match(
            '/^[A-Z][A-Za-z0-9]*$/',
            $module
        )) {
            throw new RuntimeException(
                'PluginRegistrationGenerator: '
                . 'Ungültiger Modulname "' .
                $module .
                '".'
            );
        }

        return $module;
    }

    /**
     * Normalisiert einen Wert auf String.
     */
    private function stringValue(
        mixed $value
    ): string {
        if ($value === null) {
            return '';
        }

        if (is_scalar($value)) {
            return trim(
                (string) $value
            );
        }

        return '';
    }

    /**
     * Erzeugt eine UUID v4.
     */
    private function uuidV4(): string
    {
        $data =
            random_bytes(
                16
            );

        $data[6] =
            chr(
                ord(
                    $data[6]
                )
                & 0x0f
                | 0x40
            );

        $data[8] =
            chr(
                ord(
                    $data[8]
                )
                & 0x3f
                | 0x80
            );

        return sprintf(
            '%s-%s-%s-%s-%s',
            bin2hex(
                substr(
                    $data,
                    0,
                    4
                )
            ),
            bin2hex(
                substr(
                    $data,
                    4,
                    2
                )
            ),
            bin2hex(
                substr(
                    $data,
                    6,
                    2
                )
            ),
            bin2hex(
                substr(
                    $data,
                    8,
                    2
                )
            ),
            bin2hex(
                substr(
                    $data,
                    10,
                    6
                )
            )
        );
    }
}