<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use InvalidArgumentException;
use mysqli;
use RuntimeException;

final class JsonFormGenerator
{
    public function __construct(
        private mysqli $db
    ) {
    }

    /**
     * Liefert dieselben Felder, die der Generator für eine Tabelle erzeugt.
     *
     * @return array{fields:array<int,array<string,mixed>>,columns:array<int,string>}
     */
    public function previewFields(
        string $table,
        bool $inputOutputList = false
    ): array {
        $table = trim($table);
        $definition = $this->buildFormDefinition([
            'table' => $table,
            'form_type' => 'entry',
            'form_handler' => 'entry',
            'save_key' => $table,
            'input_output_list' => $inputOutputList,
            'handler' => $this->handlerForTable($table),
        ]);

        return [
            'fields' => $definition['fields'],
            'columns' => $definition['form_config']['ui']['record_list']['columns'] ?? [],
        ];
    }

    /**
     * Baut das JSON vor dem Speichern; die Vorschau und der Generator nutzen dieselbe Definition.
     *
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    public function previewConfig(array $config): array
    {
        return $this->buildFormDefinition($config)['form_config'];
    }

    /**
     * Generate a JSON form definition from a database table.
     *
     * The generated form is stored in:
     *
     *     p_content_formular
     *
     * The returned content UUID can later be used by:
     *
     *     page_config.plugin_content_uuid
     */
    public function generate(array $config): array
    {
        error_log(
            '========== JSON FORM GENERATOR START =========='
        );

        error_log(
            'JSON FORM GENERATOR CONFIG: '.
            print_r($config, true)
        );

        $definition = $this->buildFormDefinition($config);
        $table = $definition['table'];
        $formType = $definition['form_type'];
        $saveKey = $definition['save_key'];
        $formId = $saveKey;
        $fields = $definition['fields'];
        $formConfig = $definition['form_config'];

        /*
         * JSON encoding.
         */
        $configJson = json_encode(
            $formConfig,
            JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
        );

        if ($configJson === false) {
            throw new RuntimeException(
                'JsonFormGenerator: JSON konnte nicht erzeugt werden: '.
                json_last_error_msg()
            );
        }

        /*
         * Validate the generated JSON before sending it
         * to MariaDB.
         */
        json_decode(
            $configJson,
            true
        );

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException(
                'JsonFormGenerator: Erzeugtes JSON ist ungültig: '.
                json_last_error_msg()
            );
        }

        error_log(
            'JSON FORM GENERATOR JSON: '.
            $configJson
        );

        /*
         * ---------------------------------------------------------
         * HEADLINE
         * ---------------------------------------------------------
         */
        $headline = $this->buildHeadline(
            $config
        );

        /*
         * ---------------------------------------------------------
         * STORE FORM
         * ---------------------------------------------------------
         *
         * Reuse an existing identical form instead of creating
         * duplicate p_content_formular rows.
         */
        $contentUuid = $this->storeForm(
            $formType,
            $headline,
            $configJson
        );

        /*
         * Store the external default buttons for normal forms.
         * Login and register are handled separately.
         */
        $this->storeFormButtons(
            $formId,
            $formType
        );

        error_log(
            'JSON FORM GENERATOR CONTENT UUID: '.
            $contentUuid
        );

        error_log(
            '========== JSON FORM GENERATOR COMPLETE =========='
        );

        return [
            'success' => true,

            /*
             * Database content UUID.
             */
            'content_uuid' => $contentUuid,

            /*
             * Logical form ID.
             */
            'form_id' => $formId,

            'table' => $table,
            'form_type' => $formType,
            'save_key' => $saveKey,

            /*
             * Useful for page_config generation later.
             */
            'plugin_content_uuid' => $contentUuid,

            'field_count' => count($fields),

            'config_json' => $configJson,

            'fields' => $fields,
        ];
    }

    /**
     * @param array<string,mixed> $config
     * @return array{
     *   table:string,
     *   form_type:string,
     *   save_key:string,
     *   fields:array<int,array<string,mixed>>,
     *   form_config:array<string,mixed>
     * }
     */
    private function buildFormDefinition(array $config): array
    {
        $table = trim((string) ($config['table'] ?? ''));

        if (! $this->isValidIdentifier($table)) {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Ungültiger Tabellenname.'
            );
        }

        $formType = trim((string) ($config['form_type'] ?? 'entry'));

        if (! in_array($formType, ['entry', 'simple'], true)) {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Ungültiger Formulartyp: '.$formType
            );
        }

        $saveKey = trim((string) ($config['save_key'] ?? $table));

        if ($saveKey === '') {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Kein Save Key angegeben.'
            );
        }

        $inputOutputList = $this->boolValue(
            $config['input_output_list'] ?? false
        );
        $formHandler = trim((string) ($config['form_handler'] ?? 'entry'));

        if ($inputOutputList) {
            $formHandler = 'entry';
        }

        if (! in_array($formHandler, ['entry', 'formular'], true)) {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Ungültiger Formular-Handler: '.$formHandler
            );
        }

        $columns = $this->loadTableColumns($table);

        if ($columns === []) {
            throw new RuntimeException(
                'JsonFormGenerator: Die Tabelle "'.$table.'" besitzt keine verwendbaren Spalten.'
            );
        }

        error_log(
            'JSON FORM GENERATOR COLUMNS: '.print_r($columns, true)
        );

        $fields = [];

        if ($formType === 'entry') {
            $fields[] = [
                'name' => $table.'_load_id',
                'db' => ['type' => 'virtual'],
                'ui' => [
                    'type' => 'select',
                    'options_source' => [
                        'table' => $table,
                        'value_field' => $this->detectPrimaryKey($table),
                        'label_field' => $this->detectLabelField($table),
                    ],
                ],
                'label' => ['text' => 'Eintrag auswählen'],
            ];
        }

        foreach ($columns as $column) {
            $field = $this->buildField($column, $formType);

            if ($field !== null) {
                $fields[] = $field;
            }
        }

        if ($fields === []) {
            throw new RuntimeException(
                'JsonFormGenerator: Es konnten keine Formularfelder erzeugt werden.'
            );
        }

        $primaryKey = $this->detectPrimaryKey($table);
        $handler = is_array($config['handler'] ?? null)
            ? $config['handler']
            : $this->handlerForTable($table);

        $formConfig = [
            'form_id' => $saveKey,
            'form_handler' => $formHandler,
            'method' => $inputOutputList ? 'GET' : 'POST',
            'ui' => [
                'form_class' => 'form-'.$table,
            ],
            'fields' => $fields,
        ];

        if ($inputOutputList) {
            $listColumns = array_values(
                array_map(
                    static fn (array $field): string => (string) $field['name'],
                    array_filter(
                        $fields,
                        static fn (array $field): bool =>
                            ($field['db']['type'] ?? '') !== 'virtual'
                    )
                )
            );
            $dateField = $this->findDateField($columns);
            $filterField = $this->findFilterField($fields);

            $formConfig['ui']['record_list'] = [
                'enabled' => true,
                'id_field' => $primaryKey,
                ...($dateField !== null ? ['date_field' => $dateField] : []),
                ...($filterField !== null ? ['filter_field' => $filterField] : []),
                'columns' => $listColumns,
                'readonly' => true,
            ];
        }

        if ($formType === 'entry') {
            $formConfig['entity'] = [
                'table' => $table,
                'primary_key' => $primaryKey,
                'handler' => $handler,
            ];
        }

        return [
            'table' => $table,
            'form_type' => $formType,
            'save_key' => $saveKey,
            'fields' => $fields,
            'form_config' => $formConfig,
        ];
    }

    private function handlerForTable(string $table): array
    {
        $parts = preg_split('/[^a-zA-Z0-9]+/', $table) ?: [];
        $className = '';

        foreach ($parts as $part) {
            if ($part !== '') {
                $className .= ucfirst(strtolower($part));
            }
        }

        return [
            'ordner_type' => 'FormData',
            'module' => 'Handler\\'.$className,
            'handler_class' => $className.'Handler',
        ];
    }

    private function findDateField(array $columns): ?string
    {
        foreach ($columns as $column) {
            $type = strtolower((string) ($column['DATA_TYPE'] ?? ''));

            if (in_array($type, ['date', 'datetime', 'timestamp'], true)) {
                return (string) $column['COLUMN_NAME'];
            }
        }

        return null;
    }

    private function findFilterField(array $fields): ?string
    {
        foreach ($fields as $field) {
            if (($field['name'] ?? '') === 'besuchertyp') {
                return 'besuchertyp';
            }
        }

        foreach ($fields as $field) {
            $name = (string) ($field['name'] ?? '');
            $type = (string) ($field['ui']['type'] ?? '');

            if ($name !== '' && ! str_ends_with($name, '_load_id') && $type === 'select') {
                return $name;
            }
        }

        return null;
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            return in_array(
                strtolower(trim($value)),
                ['1', 'true', 'yes', 'ja', 'on'],
                true
            );
        }

        return false;
    }

    /**
     * Load columns from information_schema.
     */
    private function loadTableColumns(
        string $table
    ): array {
        /*
         * Never insert the table name as a normal SQL parameter
         * into a prepared statement.
         *
         * We therefore validate the identifier first.
         */
        if (! $this->isValidIdentifier($table)) {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Ungültiger Tabellenname: '.
                $table
            );
        }

        /*
         * Get the current database name from the connection.
         */
        $databaseResult = $this->db->query(
            'SELECT DATABASE() AS database_name'
        );

        if (! $databaseResult) {
            throw new RuntimeException(
                'JsonFormGenerator: Datenbank konnte nicht ermittelt werden: '.
                $this->db->error
            );
        }

        $databaseRow = $databaseResult->fetch_assoc();

        $database = trim(
            (string) (
                $databaseRow['database_name']
                ?? ''
            )
        );

        $databaseResult->free();

        if ($database === '') {
            throw new RuntimeException(
                'JsonFormGenerator: Keine aktive Datenbank ausgewählt.'
            );
        }

        /*
         * Validate database identifier as well.
         */
        if (! $this->isValidIdentifier($database)) {
            throw new RuntimeException(
                'JsonFormGenerator: Ungültiger Datenbankname.'
            );
        }

        /*
         * Use information_schema because this gives us
         * the complete column metadata.
         */
        $sql = "
            SELECT
                COLUMN_NAME,
                DATA_TYPE,
                COLUMN_TYPE,
                IS_NULLABLE,
                COLUMN_DEFAULT,
                EXTRA,
                COLUMN_KEY,
                ORDINAL_POSITION
            FROM information_schema.columns
            WHERE TABLE_SCHEMA = ?
              AND TABLE_NAME = ?
            ORDER BY ORDINAL_POSITION
        ";

        $stmt = $this->db->prepare(
            $sql
        );

        if (! $stmt) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare für Spaltenabfrage fehlgeschlagen: '.
                $this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $database,
            $table
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;

            $stmt->close();

            throw new RuntimeException(
                'JsonFormGenerator: Spaltenabfrage fehlgeschlagen: '.
                $error
            );
        }

        $result = $stmt->get_result();

        if (! $result) {
            $error = $stmt->error;

            $stmt->close();

            throw new RuntimeException(
                'JsonFormGenerator: Result der Spaltenabfrage konnte nicht gelesen werden: '.
                $error
            );
        }

        $columns = [];

        while ($row = $result->fetch_assoc()) {
            $columns[] = $row;
        }

        $result->free();
        $stmt->close();

        return $columns;
    }

    /**
     * Build one JSON form field from a database column.
     */
    private function buildField(
        array $column,
        string $formType
    ): ?array {
        $name = trim(
            (string) (
                $column['COLUMN_NAME']
                ?? ''
            )
        );

        if ($name === '') {
            return null;
        }

        $dataType = strtolower(
            trim(
                (string) (
                    $column['DATA_TYPE']
                    ?? ''
                )
            )
        );

        $columnType = strtolower(
            trim(
                (string) (
                    $column['COLUMN_TYPE']
                    ?? ''
                )
            )
        );

        $nullable = (
            ($column['IS_NULLABLE'] ?? 'YES')
            === 'YES'
        );

        $default = $column['COLUMN_DEFAULT']
            ?? null;

        $extra = strtolower(
            trim(
                (string) (
                    $column['EXTRA']
                    ?? ''
                )
            )
        );

        $columnKey = strtoupper(
            trim(
                (string) (
                    $column['COLUMN_KEY']
                    ?? ''
                )
            )
        );

        /*
         * ---------------------------------------------------------
         * AUTO GENERATED / SYSTEM COLUMNS
         * ---------------------------------------------------------
         *
         * These are generated by the database/application and
         * should not normally be entered manually.
         */
        if (
            str_contains($extra, 'auto_increment')
        ) {
            return null;
        }

        /*
         * UUID / generated identity columns.
         *
         * The current CMS uses UUID ids in several tables.
         * If a column has a generated UUID/default expression,
         * it should not become a manual form field.
         */
        if (
            $this->isGeneratedUuidColumn(
                $name,
                $default,
                $extra
            )
        ) {
            return null;
        }

        /*
         * created_at / updated_at are normally managed by
         * the database/application.
         */
        if (
            in_array(
                strtolower($name),
                [
                    'created_at',
                    'updated_at',
                ],
                true
            )
            && $default !== null
        ) {
            return null;
        }

        /*
         * ---------------------------------------------------------
         * UI TYPE
         * ---------------------------------------------------------
         */
        $uiType = $this->determineUiType(
            $dataType,
            $columnType
        );

        /*
         * ---------------------------------------------------------
         * DATABASE DEFINITION
         * ---------------------------------------------------------
         */
        $dbDefinition = [
            'type' => $dataType,
            'required' => ! $nullable,
        ];

        /*
         * Preserve default value where useful.
         */
        if ($default !== null) {
            $dbDefinition['default'] =
                (string) $default;
        }

        /*
         * Primary keys are metadata, but they should not normally
         * be edited through a newly generated entry form.
         *
         * UUID primary keys are therefore omitted.
         */
        if (
            $columnKey === 'PRI'
            && $this->isUuidLikeColumn(
                $name,
                $columnType
            )
        ) {
            return null;
        }

        /*
         * ---------------------------------------------------------
         * UI DEFINITION
         * ---------------------------------------------------------
         */
        $uiDefinition = [
            'type' => $uiType,
        ];

        /*
         * ENUM values become select options.
         */
        if ($dataType === 'enum') {
            preg_match_all(
                "/'((?:[^'\\\\]|\\\\.)*)'/",
                $columnType,
                $matches
            );

            $uiDefinition['options'] = array_map(
                static fn (string $value): array => [
                    'value' => stripcslashes($value),
                    'label' => stripcslashes($value),
                ],
                $matches[1] ?? []
            );
        }

        /*
         * Text-like fields get a sensible placeholder.
         */
        if (
            in_array(
                $uiType,
                [
                    'text',
                    'textarea',
                ],
                true
            )
        ) {
            $uiDefinition['placeholder'] =
                $name;
        }

        /*
         * Numeric fields get a number UI.
         */
        if (
            in_array(
                $uiType,
                [
                    'number',
                ],
                true
            )
        ) {
            $uiDefinition['inputmode'] =
                'numeric';
        }

        /*
         * ---------------------------------------------------------
         * FIELD
         * ---------------------------------------------------------
         */
        return [
            'name' => $name,

            'db' => $dbDefinition,

            'ui' => $uiDefinition,

            'label' => [
                'text' => $this->columnToLabel(
                    $name
                ),
            ],
        ];
    }

    /**
     * Determine the frontend UI type from the SQL type.
     */
    private function determineUiType(
        string $dataType,
        string $columnType
    ): string {
        /*
         * Boolean-like columns.
         */
        if (
            in_array(
                $dataType,
                [
                    'tinyint',
                    'boolean',
                    'bool',
                ],
                true
            )
            && (
                $dataType !== 'tinyint'
                || $columnType === 'tinyint(1)'
                || str_starts_with(
                    $columnType,
                    'tinyint(1)'
                )
            )
        ) {
            return 'checkbox';
        }

        /*
         * Integer / numeric.
         */
        if (
            in_array(
                $dataType,
                [
                    'int',
                    'integer',
                    'bigint',
                    'smallint',
                    'mediumint',
                    'decimal',
                    'numeric',
                    'float',
                    'double',
                ],
                true
            )
        ) {
            return 'number';
        }

        /*
         * Date/time.
         */
        if ($dataType === 'date') {
            return 'date';
        }

        if (
            in_array(
                $dataType,
                [
                    'datetime',
                    'timestamp',
                ],
                true
            )
        ) {
            return 'datetime-local';
        }

        if ($dataType === 'time') {
            return 'time';
        }

        /*
         * Long text.
         */
        if (
            in_array(
                $dataType,
                [
                    'text',
                    'mediumtext',
                    'longtext',
                ],
                true
            )
        ) {
            return 'textarea';
        }

        /*
         * JSON is represented as a textarea.
         */
        if ($dataType === 'json') {
            return 'textarea';
        }

        /*
         * Enum currently gets a select.
         */
        if ($dataType === 'enum') {
            return 'select';
        }

        /*
         * Everything else becomes a normal text field.
         */
        return 'text';
    }

    private function detectPrimaryKey(string $table): string
    {
        $sql = "SHOW COLUMNS FROM `{$table}`";
        $result = $this->db->query($sql);

        if (! $result) {
            throw new \RuntimeException(
                'PRIMARY KEY DETECTOR SQL ERROR: '.$this->db->error
            );
        }

        while ($row = $result->fetch_assoc()) {
            if (($row['Key'] ?? '') === 'PRI') {
                return $row['Field'];
            }
        }

        return 'id';
    }

    private function detectLabelField(string $table): string
    {
        $sql = "SHOW COLUMNS FROM `{$table}`";
        $result = $this->db->query($sql);

        if (! $result) {
            throw new \RuntimeException(
                'LABEL DETECTOR SQL ERROR: '.$this->db->error
            );
        }

        $preferred = [
            'name',
            'title',
            'label',
            'username',
            'email'
        ];

        $columns = [];

        while ($row = $result->fetch_assoc()) {
            $columns[] = $row['Field'];
        }

        foreach ($preferred as $field) {
            if (in_array($field, $columns, true)) {
                return $field;
            }
        }

        return $this->detectPrimaryKey($table);
    }

    /**
     * Create a human-readable field label.
     *
     * Examples:
     *
     * user_id
     *     -> User Id
     *
     * first_name
     *     -> First Name
     */
    private function columnToLabel(
        string $column
    ): string {
        $column = str_replace(
            [
                '_',
                '-',
            ],
            ' ',
            trim($column)
        );

        $column = preg_replace(
            '/\s+/',
            ' ',
            $column
        );

        if ($column === null) {
            return '';
        }

        return ucwords(
            strtolower($column)
        );
    }

    /**
     * Determine whether a column is an automatically generated UUID.
     */
    private function isGeneratedUuidColumn(
        string $name,
        mixed $default,
        string $extra
    ): bool {
        $lowerName = strtolower(
            trim($name)
        );

        /*
         * Do not automatically exclude every "id" field.
         *
         * Only UUID-looking primary/system fields are excluded.
         */
        if (
            ! in_array(
                $lowerName,
                [
                    'id',
                    'uuid',
                    'page_uuid',
                    'user_uuid',
                    'plugin_uuid',
                    'navigation_uuid',
                ],
                true
            )
        ) {
            return false;
        }

        $defaultString = strtolower(
            trim(
                (string) $default
            )
        );

        if (
            str_contains(
                $defaultString,
                'uuid'
            )
        ) {
            return true;
        }

        if (
            str_contains(
                $extra,
                'uuid'
            )
        ) {
            return true;
        }

        return false;
    }

    /**
     * Check whether a column looks like a UUID.
     */
    private function isUuidLikeColumn(
        string $name,
        string $columnType
    ): bool {
        $lowerName = strtolower(
            $name
        );

        if (
            str_contains(
                $lowerName,
                'uuid'
            )
        ) {
            return true;
        }

        /*
         * Common UUID storage formats.
         */
        if (
            preg_match(
                '/^char\(36\)$/',
                $columnType
            ) === 1
        ) {
            return true;
        }

        return false;
    }

    /**
     * Build a default headline for the generated form.
     */
    private function buildHeadline(
        array $config
    ): string {
        $context = strtolower(trim((string) ($config['context'] ?? '')));

        $entity = trim(
            (string) (
                $config['entity']
                ?? ''
            )
        );

        if ($entity !== '') {
            $label = $entity;
        } else {
            $table = trim(
                (string) (
                    $config['table']
                    ?? ''
                )
            );

            $label = $this->columnToLabel($table);
        }

        $contextLabel = $context === ''
            ? ''
            : str_replace(
                ' ',
                '-',
                ucwords(str_replace(['-', '_'], ' ', $context))
            );

        return $contextLabel !== ''
            ? $contextLabel.'-'.$label
            : $label;
    }

    /**
     * Store generated form in p_content_formular.
     */
    private function storeForm(
        string $formType,
        string $headline,
        string $configJson
    ): string {
        /*
         * ---------------------------------------------------------
         * REUSE EXISTING IDENTICAL FORM
         * ---------------------------------------------------------
         *
         * A generated form is identified by:
         *
         *   form_type
         *   form_id
         *   complete config_json
         *   headline (including its admin/member context)
         *
         * This prevents duplicate p_content_formular rows when
         * the generator is executed repeatedly.
         */
        $decodedConfig = json_decode(
            $configJson,
            true
        );

        $formId = $decodedConfig['form_id'] ?? null;

        if (! is_string($formId) || $formId === '') {
            throw new RuntimeException(
                'JsonFormGenerator: form_id fehlt in config_json.'
            );
        }

        $sqlExisting = "
            SELECT id
            FROM p_content_formular
            WHERE JSON_UNQUOTE(
                JSON_EXTRACT(config_json, '$.form_id')
            ) = ?
              AND config_json = ?
              AND headline = ?
            LIMIT 1
        ";

        $stmtExisting = $this->db->prepare(
            $sqlExisting
        );

        if (! $stmtExisting) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare Suche bestehendes Formular fehlgeschlagen: '.
                $this->db->error
            );
        }

        $stmtExisting->bind_param(
            'sss',
            $formId,
            $configJson,
            $headline
        );

        if (! $stmtExisting->execute()) {
            $error = $stmtExisting->error;

            $stmtExisting->close();

            throw new RuntimeException(
                'JsonFormGenerator: Suche bestehendes Formular fehlgeschlagen: '.
                $error
            );
        }

        $resultExisting = $stmtExisting->get_result();

        if ($row = $resultExisting->fetch_assoc()) {
            $existingUuid = (string) $row['id'];

            $stmtExisting->close();

            return $existingUuid;
        }

        $stmtExisting->close();

        $sqlHeadline = "
            SELECT id
            FROM p_content_formular
            WHERE headline = ?
            LIMIT 1
        ";

        $stmtHeadline = $this->db->prepare($sqlHeadline);

        if (! $stmtHeadline) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare Headline-Prüfung fehlgeschlagen: '.
                $this->db->error
            );
        }

        $stmtHeadline->bind_param('s', $headline);

        if (! $stmtHeadline->execute()) {
            $error = $stmtHeadline->error;
            $stmtHeadline->close();

            throw new RuntimeException(
                'JsonFormGenerator: Headline-Prüfung fehlgeschlagen: '.$error
            );
        }

        $headlineResult = $stmtHeadline->get_result();
        if ($headlineRow = $headlineResult->fetch_assoc()) {
            $existingUuid = (string) $headlineRow['id'];
            $stmtHeadline->close();

            throw new RuntimeException(
                'JsonFormGenerator: Die Headline "'.$headline
                .'" ist bereits vergeben (ID: '.$existingUuid.').'
            );
        }

        $stmtHeadline->close();

        /*
         * No identical form exists.
         * Create a new content UUID and insert it below.
         */
        $contentUuid = $this->generateUuid();

        /*
         * fk_language_id is deliberately NULL.
         *
         * The generated form configuration itself is language
         * neutral. Labels/content can be handled separately.
         */
        $sql = "
            INSERT INTO p_content_formular
            (
                id,
                headline,
                config_json,
                fk_language_id
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?
            )
        ";

        $stmt = $this->db->prepare(
            $sql
        );

        if (! $stmt) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare INSERT p_content_formular fehlgeschlagen: '.
                $this->db->error
            );
        }

        /*
         * The actual form definition lives in config_json.
         */
        $languageId = null;

        $stmt->bind_param(
            'ssss',
            $contentUuid,
            $headline,
            $configJson,
            $languageId
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;

            $stmt->close();

            throw new RuntimeException(
                'JsonFormGenerator: INSERT in p_content_formular fehlgeschlagen: '.
                $error
            );
        }

        $stmt->close();

        return $contentUuid;
    }

    /**
     * Store the default external buttons for a generated form.
     *
     * Login and register forms are handled separately and
     * therefore do not receive the normal form buttons.
     */
    private function storeFormButtons(
        string $formId,
        string $formType
    ): void {
        /*
         * Login and register use their own external buttons.
         */
        if (
            in_array(
                strtolower($formType),
                [
                    'login',
                    'register',
                    'auth_login',
                    'auth_register',
                ],
                true
            )
        ) {
            return;
        }

        $buttons = [
            [
                'button_id' => 'btn-save',
                'sort_order' => 10,
            ],
            [
                'button_id' => 'btn-delete',
                'sort_order' => 20,
            ],
            [
                'button_id' => 'btn-cancel',
                'sort_order' => 30,
            ],
        ];

        foreach ($buttons as $button) {
            $sqlExists = "
                SELECT id
                FROM form_button
                WHERE form_id = ?
                  AND button_id = ?
                LIMIT 1
            ";

            $stmtExists = $this->db->prepare($sqlExists);

            if (! $stmtExists) {
                throw new RuntimeException(
                    'JsonFormGenerator: Prepare Suche form_button fehlgeschlagen: '.
                    $this->db->error
                );
            }

            $stmtExists->bind_param(
                'ss',
                $formId,
                $button['button_id']
            );

            if (! $stmtExists->execute()) {
                $error = $stmtExists->error;
                $stmtExists->close();

                throw new RuntimeException(
                    'JsonFormGenerator: Suche form_button fehlgeschlagen: '.
                    $error
                );
            }

            $result = $stmtExists->get_result();
            $exists = $result->fetch_assoc();

            $stmtExists->close();

            if ($exists) {
                continue;
            }

            $id = $this->generateUuid();

            $sqlInsert = "
                INSERT INTO form_button
                (
                    id,
                    form_id,
                    button_id,
                    sort_order
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?
                )
            ";

            $stmtInsert = $this->db->prepare($sqlInsert);

            if (! $stmtInsert) {
                throw new RuntimeException(
                    'JsonFormGenerator: Prepare INSERT form_button fehlgeschlagen: '.
                    $this->db->error
                );
            }

            $sortOrder = (int) $button['sort_order'];

            $stmtInsert->bind_param(
                'sssi',
                $id,
                $formId,
                $button['button_id'],
                $sortOrder
            );

            if (! $stmtInsert->execute()) {
                $error = $stmtInsert->error;
                $stmtInsert->close();

                throw new RuntimeException(
                    'JsonFormGenerator: INSERT form_button fehlgeschlagen: '.
                    $error
                );
            }

            $stmtInsert->close();
        }
    }

    /**
     * Generate a UUID v4.
     */
    private function generateUuid(): string
    {
        $data = random_bytes(
            16
        );

        /*
         * UUID version 4.
         */
        $data[6] = chr(
            (ord($data[6]) & 0x0f) | 0x40
        );

        /*
         * RFC 4122 variant.
         */
        $data[8] = chr(
            (ord($data[8]) & 0x3f) | 0x80
        );

        return sprintf(
            '%s-%s-%s-%s-%s',
            bin2hex(
                substr($data, 0, 4)
            ),
            bin2hex(
                substr($data, 4, 2)
            ),
            bin2hex(
                substr($data, 6, 2)
            ),
            bin2hex(
                substr($data, 8, 2)
            ),
            bin2hex(
                substr($data, 10, 6)
            )
        );
    }

    /**
     * Validate SQL identifiers.
     */
    private function isValidIdentifier(
        string $identifier
    ): bool {
        return preg_match(
            '/^[a-zA-Z0-9_]+$/',
            $identifier
        ) === 1;
    }
}
