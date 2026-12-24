<?php

declare(strict_types=1);

namespace CMS\Application\FormAction\Plugin;

use CMS\Application\FormAction\FormConfigProcessor;

final class PluginEntryEditor
{
    public static function loadByUuid(
        \mysqli $db,
        string $uuid,
        string $language
    ): array {
        return (new self($db))->load($uuid);
    }

    public function __construct(
        private \mysqli $db
    ) {
    }

    public function load(string $id): array
    {
        error_log('PLUGIN ENTRY EDITOR UUID: '.$id);

        $stmt = $this->db->prepare("
            SELECT
                id,
                config_json,
                headline,
                fk_language_id
            FROM p_content_formular
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->bind_param('s', $id);
        $stmt->execute();

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (! $row) {
            error_log(
                'PLUGIN ENTRY EDITOR: FORM NOT FOUND FOR UUID: '.$id
            );

            return [
                'plugin_key' => 'forms',
                'id' => '',
                'headline' => '',
                'language' => null,
                'fields' => [],
                'form_id' => null,
                'method' => 'POST',
                'form' => [
                    'fields' => [],
                    'form_id' => null,
                    'method' => 'POST',
                    'config' => []
                ]
            ];
        }

        $config = FormConfigProcessor::fromJson(
            $row['config_json'] ?? null
        );

        $config = FormConfigProcessor::resolveOptions(
            $this->db,
            $config
        );

        error_log(
            'ENTRY EDITOR CONFIG: '
            .print_r($config, true)
        );

        /*
         * ---------------------------------------------------------
         * ENTITY DATA LOAD
         * ---------------------------------------------------------
         *
         * Wird verwendet, wenn ein bestehender Datensatz
         * über load_id geladen werden soll.
         */

        $entityRow = null;

        $requestData = array_merge(
            $_GET,
           // $_POST
        );

        $recordListConfig = is_array(
            $config['ui']['record_list'] ?? null
        )
            ? $config['ui']['record_list']
            : [];

        $recordListEnabled =
            ($recordListConfig['enabled'] ?? false) === true;

        $records = [];

        if ($recordListEnabled) {
            $table = $config['entity']['table'] ?? null;
            $dateField = $recordListConfig['date_field'] ?? '';
            $idField = $recordListConfig['id_field'] ?? 'id';

            if (
                is_string($table)
                && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)
                && is_string($idField)
                && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $idField)
            ) {
                $orderBy = '`'.$idField.'` DESC';

                if (
                    is_string($dateField)
                    && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $dateField)
                    && $dateField !== $idField
                ) {
                    $orderBy = '`'.$dateField.'` DESC, '.$orderBy;
                }

                $recordsStmt = $this->db->prepare(
                    "SELECT * FROM `{$table}` ORDER BY {$orderBy}"
                );

                if ($recordsStmt && $recordsStmt->execute()) {
                    $records = $recordsStmt
                        ->get_result()
                        ->fetch_all(\MYSQLI_ASSOC);
                    $recordsStmt->close();
                } elseif ($recordsStmt) {
                    error_log(
                        'ENTRY EDITOR RECORD LIST QUERY ERROR: '
                        .$recordsStmt->error
                    );
                    $recordsStmt->close();
                } else {
                    error_log(
                        'ENTRY EDITOR RECORD LIST PREPARE ERROR: '
                        .$this->db->error
                    );
                }
            }
        }

        error_log('ENTRY EDITOR REQUEST DATA: '.print_r($requestData, true));

        $loadId = null;

        foreach ($requestData as $key => $value) {

            if (
                is_string($key)
                && str_ends_with($key, '_load_id')
            ) {
                $loadId = $value;
                break;
            }

            if ($key === 'load_id') {
                $loadId = $value;
                break;
            }
        }

        if ($loadId === '') {
            $loadId = null;
        }

        if ($loadId !== null && ! $recordListEnabled) {

            error_log(
                'ENTRY EDITOR LOAD_ID: '.$loadId
            );

            $entity = $config['entity'] ?? [];

            $table = $entity['table'] ?? null;

            $primaryKey =
                $entity['primary_key']
                ?? 'id';

            if (! $table) {

                error_log(
                    'ENTRY EDITOR: entity table missing'
                );
            } else {

                /*
                 * Tabellenname und Primary-Key stammen
                 * aus der Generator-Konfiguration.
                 */
                $primaryKeys = is_array($primaryKey)
                    ? array_values($primaryKey)
                    : [$primaryKey];

                $queryTable = $table;
                $queryPrimaryKeys = $primaryKeys;
                $keyValues = [];

                $validConfig =
                    is_string($queryTable)
                    && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $queryTable)
                    && ! empty($queryPrimaryKeys);

                foreach ($queryPrimaryKeys as $column) {
                    if (
                        ! is_string($column)
                        || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)
                    ) {
                        $validConfig = false;
                        break;
                    }
                }

                if (! $validConfig) {
                    error_log(
                        'ENTRY EDITOR: ungültige Entity-/Primary-Key-Konfiguration: '
                        .print_r($entity, true)
                    );
                    $queryTable = 'invalid_table';
                    $queryPrimaryKeys = ['id'];
                    $keyValues = null;

                } elseif (is_array($loadId)) {

                    // Schlüsselwerte sind als Array übergeben.
                    foreach ($queryPrimaryKeys as $index => $column) {
                        if (array_key_exists($column, $loadId)) {
                            $keyValues[] = $loadId[$column];
                        } elseif (array_key_exists($index, $loadId)) {
                            $keyValues[] = $loadId[$index];
                        } else {
                            $keyValues = null;
                            break;
                        }
                    }

                } elseif (count($queryPrimaryKeys) === 1) {

                    // Einfacher Primary Key: ein einzelner Wert.
                    $keyValues[] = $loadId;

                } else {

                    // Zusammengesetzter Primary Key:
                    // Werte anhand der Spaltennamen aus dem Request lesen.
                    foreach ($queryPrimaryKeys as $column) {
                        if (! array_key_exists($column, $requestData)) {
                            $keyValues = null;
                            break;
                        }

                        $keyValues[] = $requestData[$column];
                    }
                }

                if (
                    is_array($keyValues)
                    && count($keyValues) !== count($queryPrimaryKeys)
                ) {
                    $keyValues = null;
                }

                if (is_array($keyValues)) {
                    foreach ($keyValues as $value) {
                        if (! is_scalar($value) && $value !== null) {
                            $keyValues = null;
                            break;
                        }
                    }
                }

                if ($keyValues === null) {
                    error_log(
                        'ENTRY EDITOR: Primary-Key-Werte fehlen oder sind ungültig. '
                        .'Spalten: '.implode(', ', $queryPrimaryKeys)
                        .' | Load ID: '.print_r($loadId, true)
                    );
                }

                $conditions = array_map(
                    static fn ($column) => "`{$column}` = ?",
                    $queryPrimaryKeys
                );

                $sql = sprintf(
                    'SELECT * FROM `%s` WHERE %s LIMIT 1',
                    $queryTable,
                    implode(' AND ', $conditions)
                );

                $entityStmt = $this->db->prepare($sql);

                if (! $entityStmt) {

                    error_log(
                        'ENTRY EDITOR ENTITY QUERY ERROR: '
                        .$this->db->error
                    );
                } else {

                    if ($keyValues === null) {

                        $entityRow = null;

                    } else {

                        $types = str_repeat('s', count($keyValues));
                        $bindParams = [$types];

                        foreach ($keyValues as &$value) {
                            $bindParams[] = &$value;
                        }
                        unset($value);

                        call_user_func_array(
                            [$entityStmt, 'bind_param'],
                            $bindParams
                        );

                        $entityStmt->execute();

                        $entityRow = $entityStmt
                            ->get_result()
                            ->fetch_assoc();
                    }

                    error_log(
                        'ENTITY TABLE: '
                        .$table
                        .' | PRIMARY: '
                        .(is_array($primaryKey) ? implode(', ', $primaryKey) : $primaryKey)
                    );

                    error_log(
                        'ENTRY EDITOR ENTITY ROW: '
                        .print_r(
                            $entityRow,
                            true
                        )
                    );

                    $entityStmt->close();
                }
            }
        }

        /*
         * ---------------------------------------------------------
         * FIELDS
         * ---------------------------------------------------------
         */

        $fields = $config['fields'] ?? [];

        if (! is_array($fields)) {
            $fields = [];
        }

        /*
         * ---------------------------------------------------------
         * FIELD VALUE MAPPING
         * ---------------------------------------------------------
         *
         * Datenbankwerte werden in bestehende Form-Felder
         * eingesetzt.
         */

        foreach ($fields as &$field) {

            $name = $field['name'] ?? null;

            /*
             * load_id bzw. xxx_load_id beibehalten.
             */
            if (
                $loadId
                && $name
                && (
                    $name === 'load_id'
                    || str_ends_with(
                        $name,
                        '_load_id'
                    )
                )
            ) {
                $field['value'] = $loadId;

                continue;
            }

            if (! array_key_exists('value', $field)) {
                $field['value'] = null;
            }

            $dbFieldName = $name;

            /*
             * Unterstützt Felder wie:
             *
             * customer__email
             *
             * => email
             */
            if (
                is_string($name)
                && str_contains(
                    $name,
                    '__'
                )
            ) {
                [,
                    $dbFieldName
                ] = explode(
                    '__',
                    $name,
                    2
                );
            }

            if (
                $dbFieldName
                && is_array($entityRow)
                && array_key_exists(
                    $dbFieldName,
                    $entityRow
                )
            ) {

                $field['value'] =
                    $entityRow[$dbFieldName];

                error_log(
                    'FIELD VALUE SET: '
                    .$dbFieldName
                    .' => '
                    .print_r(
                        $entityRow[$dbFieldName],
                        true
                    )
                );
            }
        }

        unset($field);

        /*
         * ---------------------------------------------------------
         * OPTIONS RESOLVER
         * ---------------------------------------------------------
         *
         * WICHTIG:
         *
         * Der Generator benutzt:
         *
         * "options_source": {
         *     "type": "tables"
         * }
         *
         * Deshalb darf hier NICHT nur nach
         * $src['table'] gesucht werden.
         */

        foreach ($fields as &$field) {

            if (
                ($field['ui']['type'] ?? null)
                !== 'select'
            ) {
                continue;
            }

            if (
                ! isset(
                $field['ui']['options_source']
            )
            ) {
                continue;
            }

            $src =
                $field['ui']['options_source'];

            if (! is_array($src)) {
                continue;
            }

            $sourceType =
                $src['type'] ?? null;

            /*
             * -----------------------------------------------------
             * MYSQL TABLE LIST
             * -----------------------------------------------------
             *
             * options_source:
             *
             * {
             *     "type": "tables"
             * }
             */

            if ($sourceType === 'tables') {

                $options = [];

                error_log(
                    'ENTRY EDITOR TABLE RESOLVER START'
                );

                $result = $this->db->query(
                    'SHOW TABLES'
                );

                if (! $result) {

                    error_log(
                        'ENTRY EDITOR SHOW TABLES ERROR: '
                        .$this->db->error
                    );
                } else {

                    while (
                        $tableRow =
                        $result->fetch_array(
                            MYSQLI_NUM
                        )
                    ) {

                        $tableName =
                            (string) (
                                $tableRow[0]
                                ?? ''
                            );

                        if ($tableName === '') {
                            continue;
                        }

                        $options[] = [
                            'value' => $tableName,
                            'label' => $tableName
                        ];
                    }

                    $result->free();
                }

                /*
                 * Beide Varianten setzen:
                 *
                 * ui.options
                 * options
                 *
                 * Damit sind sowohl forms.twig
                 * als auch ältere Renderer kompatibel.
                 */

                $field['ui']['options'] =
                    $options;

                $field['options'] =
                    $options;

                error_log(
                    'ENTRY EDITOR TABLE OPTIONS FOUND: '
                    .count($options)
                );

                continue;
            }

            /*
             * -----------------------------------------------------
             * PERMISSIONS
             * -----------------------------------------------------
             */

            if ($sourceType === 'permissions') {

                $options = [];

                $result = $this->db->query(
                    "SELECT id AS value, name AS label
                     FROM permissions
                     ORDER BY name"
                );

                if (! $result) {

                    error_log(
                        'ENTRY EDITOR PERMISSIONS QUERY ERROR: '
                        .$this->db->error
                    );
                } else {

                    while (
                        $rowOpt =
                        $result->fetch_assoc()
                    ) {

                        $options[] = [
                            'value' =>
                                $rowOpt['value'],

                            'label' =>
                                $rowOpt['label']
                        ];
                    }

                    $result->free();
                }

                $field['ui']['options'] =
                    $options;

                $field['options'] =
                    $options;

                continue;
            }

            /*
             * -----------------------------------------------------
             * PAGES
             * -----------------------------------------------------
             */

            if ($sourceType === 'pages') {

                $options = [];

                $result = $this->db->query(
                    "SELECT page_uuid AS value, name AS label
                     FROM page
                     ORDER BY slug"
                );

                if (! $result) {

                    error_log(
                        'ENTRY EDITOR PAGES QUERY ERROR: '
                        .$this->db->error
                    );
                } else {

                    while (
                        $rowOpt =
                        $result->fetch_assoc()
                    ) {

                        $options[] = [
                            'value' =>
                                $rowOpt['value'],

                            'label' =>
                                $rowOpt['label']
                        ];
                    }

                    $result->free();
                }

                $field['ui']['options'] =
                    $options;

                $field['options'] =
                    $options;

                continue;
            }

            /*
             * -----------------------------------------------------
             * SLUGS FROM PAGE
             * -----------------------------------------------------
             */

            if ($sourceType === 'slugs') {

                $options = [];

                $result = $this->db->query(
                    "SELECT slug AS value, slug AS label
                     FROM page
                     WHERE slug IS NOT NULL
                       AND slug <> ''
                     ORDER BY slug"
                );

                if (! $result) {

                    error_log(
                        'ENTRY EDITOR SLUG QUERY ERROR: '
                        .$this->db->error
                    );
                } else {

                    while (
                        $rowOpt =
                        $result->fetch_assoc()
                    ) {

                        $options[] = [
                            'value' =>
                                $rowOpt['value'],

                            'label' =>
                                $rowOpt['label']
                        ];
                    }

                    $result->free();
                }

                $field['ui']['options'] =
                    $options;

                $field['options'] =
                    $options;

                continue;
            }

            /*
             * -----------------------------------------------------
             * SLUG PLACEHOLDERS
             * -----------------------------------------------------
             */

            if ($sourceType === 'slug_placeholders') {

                $options = [];

                $result = $this->db->query(
                    "SELECT id AS value, id AS label
                     FROM slug_placeholder
                     ORDER BY id"
                );

                if (! $result) {

                    error_log(
                        'ENTRY EDITOR SLUG PLACEHOLDER QUERY ERROR: '
                        .$this->db->error
                    );
                } else {

                    while (
                        $rowOpt =
                        $result->fetch_assoc()
                    ) {

                        $options[] = [
                            'value' =>
                                $rowOpt['value'],

                            'label' =>
                                $rowOpt['label']
                        ];
                    }

                    $result->free();
                }

                $field['ui']['options'] =
                    $options;

                $field['options'] =
                    $options;

                continue;
            }

            /*
             * -----------------------------------------------------
             * NORMALER DB OPTIONS SOURCE
             * -----------------------------------------------------
             *
             * Beispiel:
             *
             * {
             *     "table": "customer",
             *     "value_field": "id",
             *     "label_field": "name"
             * }
             */

            if (isset($src['label_table'])) {

                continue;
            }

            $table =
                $src['table']
                ?? null;

            $valueField =
                $src['value_field']
                ?? 'id';

            $labelField =
                $src['label_field']
                ?? 'label';

            if (! $table) {
                continue;
            }

            $sql =
                "SELECT "
                .$valueField
                ." AS value, "
                .$labelField
                ." AS label "
                ."FROM "
                .$table;

            $result =
                $this->db->query($sql);

            $options = [];

            if (! $result) {

                error_log(
                    'ENTRY EDITOR OPTIONS QUERY ERROR: '
                    .$this->db->error
                );
            } else {

                while (
                    $rowOpt =
                    $result->fetch_assoc()
                ) {

                    $options[] = [
                        'value' =>
                            $rowOpt['value'],

                        'label' =>
                            $rowOpt['label']
                    ];
                }

                $result->free();
            }

            $field['ui']['options'] =
                $options;

            $field['options'] =
                $options;
        }

        unset($field);

        /*
         * ---------------------------------------------------------
         * RETURN
         * ---------------------------------------------------------
         */

        return [

            'plugin_key' => 'forms',

            'id' =>
                $row['id'],

            'headline' =>
                $row['headline'] ?? '',

            'text' =>
                $row['text'] ?? '',

            'language' =>
                $row['fk_language_id'] ?? null,

            /*
             * Flat structure
             */
            'fields' =>
                $fields,

            'records' =>
                $records,

            'selected_record_id' =>
                $loadId,

            'form_id' =>
                $config['form_id'] ?? null,

            'method' =>
                $config['method'] ?? 'POST',

            'config' =>
                $config,

            /*
             * Nested structure
             */
            'form' => [

                'fields' =>
                    $fields,

                'form_id' =>
                    $config['form_id'] ?? null,

                'method' =>
                    $config['method'] ?? 'POST',

                'config' =>
                    $config
            ]
        ];
    }
}
