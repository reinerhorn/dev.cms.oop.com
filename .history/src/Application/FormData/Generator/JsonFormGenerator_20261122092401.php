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
    ) {}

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
            'JSON FORM GENERATOR CONFIG: ' .
                print_r($config, true)
        );

        /*
         * ---------------------------------------------------------
         * TABLE
         * ---------------------------------------------------------
         */
        $table = trim(
            (string) ($config['table'] ?? '')
        );

        if ($table === '') {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Keine Tabelle angegeben.'
            );
        }

        /*
         * ---------------------------------------------------------
         * FORM TYPE
         * ---------------------------------------------------------
         */
        $formHandler = trim(
            (string) (
                $config['form_handler'] ?? 'formular'
            )
        );

        if (
            !in_array(
                $formHandler,
                ['entry', 'formular'],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Ungültiger Form-Handler: ' .
                    $formHandler
            );
        }

        /*
         * ---------------------------------------------------------
         * SAVE KEY
         * ---------------------------------------------------------
         */
        $saveKey = trim(
            (string) (
                $config['save_key']
                ?? ''
            )
        );

        if ($saveKey === '') {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Kein Save Key angegeben.'
            );
        }

        $buttons = is_array($config['buttons'] ?? null)
            ? $config['buttons']
            : [];

        /*
         * ---------------------------------------------------------
         * FORM ID
         * ---------------------------------------------------------
         *
         * The form_id is the logical identifier used by the
         * frontend and by ui_button.
         *
         * Example:
         *
         *     adressen_form
         *
         * It is NOT the database UUID.
         */
        $formId = $saveKey;

        /*
         * ---------------------------------------------------------
         * LOAD TABLE COLUMNS
         * ---------------------------------------------------------
         */
        $columns = $this->loadTableColumns(
            $table
        );

        if ($columns === []) {
            throw new RuntimeException(
                'JsonFormGenerator: Die Tabelle "' .
                    $table .
                    '" besitzt keine verwendbaren Spalten.'
            );
        }

        error_log(
            'JSON FORM GENERATOR COLUMNS: ' .
                print_r($columns, true)
        );

        /*
         * ---------------------------------------------------------
         * BUILD FORM FIELDS
         * ---------------------------------------------------------
         */
        $fields = [];

        $requiredPermissionId = trim(
            (string) ($config['required_permission_id'] ?? '')
        );

        $primaryKeys = $this->detectPrimaryKey($table);

        /*
         * Existing record selection:
         * Admin: all records
         * Member: own records
         * Guest: no primary-key selection
         */

        error_log(
            'LOAD SELECT DEBUG: ' . print_r([
                'form_handler' => $formHandler,
                'required_permission_id' => $requiredPermissionId,
                'primary_keys' => $primaryKeys,
            ], true)
        );

        if (
            $formHandler === 'entry'
            && count($primaryKeys) === 1
            && in_array(
                $requiredPermissionId,
                [
                    'perm-view-admin',
                    'perm-view-member',
                ],
                true
            )
        ) {
            $access = is_array($config['access'] ?? null)
                ? $config['access']
                : [];

            $access['scope'] =
                $requiredPermissionId === 'perm-view-member'
                ? 'owner'
                : 'all';

            $primaryKey = $primaryKeys[0];

            $fields[] = [
                'name' => $table . '_load_id',
                'db' => [
                    'type' => 'virtual',
                ],
                'ui' => [
                    'type' => 'select',
                    'options_source' => [
                        'table' => $table,
                        'value_field' => $primaryKey,
                        'label_field' => $this->detectLabelField($table),
                        'access' => $access,
                    ],
                ],
                'label' => [
                    'text' => 'Eintrag auswählen',
                ],
            ];
        }

        foreach ($columns as $column) {
            $columnName = trim(
                (string) ($column['COLUMN_NAME'] ?? '')
            );

            /*
             * Primary keys are never ordinary input fields.
             */
            if (in_array($columnName, $primaryKeys, true)) {
                continue;
            }

            $field = $this->buildField($column, $table);

            if ($field === null) {
                continue;
            }

            $fields[] = $field;
        }

        if ($fields === []) {
            throw new RuntimeException(
                'JsonFormGenerator: Es konnten keine Formularfelder erzeugt werden.'
            );
        }

        /*
         * ---------------------------------------------------------
         * FORM CONFIGURATION
         * ---------------------------------------------------------
         *
         * Keep the structure compatible with PluginFormular.
         *
         * There is intentionally NO button here.
         */

        $context = trim(
            (string) ($config['context'] ?? '')
        );

        $authVisibility = trim(
            (string) ($config['auth_visibility'] ?? '')
        );

        $requiredPermissionId =
            $config['required_permission_id'] ?? null;

        if ($requiredPermissionId === '') {
            $requiredPermissionId = null;
        }

        if ($context === '' || $authVisibility === '') {
            throw new RuntimeException(
                'JsonFormGenerator: context oder auth_visibility fehlt.'
            );
        }

        if (
            $requiredPermissionId !== null
            && !is_string($requiredPermissionId)
            && !is_numeric($requiredPermissionId)
        ) {
            throw new RuntimeException(
                'JsonFormGenerator: Ungültige required_permission_id.'
            );
        }

        if ($requiredPermissionId !== null) {
            $requiredPermissionId = (string) $requiredPermissionId;
        }

        $formConfig = [
            'form_id'      => $formId,
            'form_handler' => $formHandler,
            'method'       => 'POST',
            'generator_scope' => [
                'table' => $table,
                'context' => $context,
                'auth_visibility' => $authVisibility,
                'required_permission_id' => $requiredPermissionId,
            ],
            'fields' => $fields,
        ];

        if ($formHandler === 'entry') {
            $primaryKeys = $this->detectPrimaryKey($table);

            $primaryKey = count($primaryKeys) === 1
                ? $primaryKeys[0]
                : $primaryKeys;

            $formConfig['entity'] = [
                'table'       => $table,
                'primary_key' => $primaryKey,
                'handler'     => $config['handler'],
            ];
        } else {
            $formConfig['handler'] = $config['handler'];
        }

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
                'JsonFormGenerator: JSON konnte nicht erzeugt werden: ' .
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
                'JsonFormGenerator: Erzeugtes JSON ist ungültig: ' .
                    json_last_error_msg()
            );
        }

        error_log(
            'JSON FORM GENERATOR JSON: ' .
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
            $headline,
            $configJson
        );

        $this->storeFormButtons(
            $formId,
            $buttons
        );

        error_log(
            'JSON FORM GENERATOR CONTENT UUID: ' .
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
        if (!$this->isValidIdentifier($table)) {
            throw new InvalidArgumentException(
                'JsonFormGenerator: Ungültiger Tabellenname: ' .
                    $table
            );
        }

        /*
         * Get the current database name from the connection.
         */
        $databaseResult = $this->db->query(
            'SELECT DATABASE() AS database_name'
        );

        if (!$databaseResult) {
            throw new RuntimeException(
                'JsonFormGenerator: Datenbank konnte nicht ermittelt werden: ' .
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
        if (!$this->isValidIdentifier($database)) {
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

        if (!$stmt) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare für Spaltenabfrage fehlgeschlagen: ' .
                    $this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $database,
            $table
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'JsonFormGenerator: Spaltenabfrage fehlgeschlagen: ' .
                    $error
            );
        }

        $result = $stmt->get_result();

        if (!$result) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'JsonFormGenerator: Result der Spaltenabfrage konnte nicht gelesen werden: ' .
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
        string $table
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
            $name,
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
            'required' => !$nullable,
        ];

        /*
         * Preserve default value where useful.
         */
        if ($default !== null) {
            $dbDefinition['default'] =
                (string) $default;
        }

        /*
         * Primary keys are metadata and must never be
         * generated as ordinary form input fields.
         *
         * The primary key remains available through
         * the entity configuration for loading and saving.
         */
        if ($columnKey === 'PRI') {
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

        $relation = $this->detectForeignKeyRelation(
            $table,
            $name
        );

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
                static fn(string $value): array => [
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
         * FOREIGN-KEY COLUMNS USE ONE SELECT FIELD
         * ---------------------------------------------------------
         */
        if ($relation !== null) {
            $uiDefinition['type'] = 'select';
            $uiDefinition['options_source'] = [
                'table' => $relation['table'],
                'value_field' => $relation['value_field'],
                'label_field' => $this->detectLabelField(
                    $relation['table']
                ),
            ];
        }

        return [
            'name' => $name,
            'db' => $dbDefinition,
            'ui' => $uiDefinition,
            'label' => [
                'text' => $this->columnToLabel($name),
            ],
        ];
    }

    /**
     * Determine the frontend UI type from the SQL type.
     */
    private function determineUiType(
        string $name,
        string $dataType,
        string $columnType
    ): string {
        if (strtolower($name) === 'idx') {
            return 'number';
        }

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

    private function detectForeignKeyRelation(
        string $table,
        string $column
    ): ?array {
        $sql = "
            SELECT REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
              AND REFERENCED_TABLE_NAME IS NOT NULL
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'FOREIGN KEY DETECTOR PREPARE ERROR: ' . $this->db->error
            );
        }

        $stmt->bind_param('ss', $table, $column);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'FOREIGN KEY DETECTOR EXECUTE ERROR: ' . $error
            );
        }

        $result = $stmt->get_result();
        $row = $result->fetch_assoc() ?: null;
        $result->free();
        $stmt->close();

        if ($row === null) {
            return null;
        }

        return [
            'table' => $row['REFERENCED_TABLE_NAME'],
            'value_field' => $row['REFERENCED_COLUMN_NAME'],
        ];
    }

    private function detectPrimaryKey(string $table): array
    {
        $sql = "
            SELECT COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND CONSTRAINT_NAME = 'PRIMARY'
            ORDER BY ORDINAL_POSITION
        ";

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'PRIMARY KEY DETECTOR PREPARE ERROR: ' . $this->db->error
            );
        }

        $stmt->bind_param('s', $table);
        $stmt->execute();

        $result = $stmt->get_result();
        $keys = [];

        while ($row = $result->fetch_assoc()) {
            $keys[] = $row['COLUMN_NAME'];
        }

        $result->free();
        $stmt->close();

        return $keys;
    }

    private function detectLabelField(string $table): string
    {
        $sql = "SHOW COLUMNS FROM `{$table}`";
        $result = $this->db->query($sql);

        if (!$result) {
            throw new RuntimeException(
                'LABEL DETECTOR SQL ERROR: ' . $this->db->error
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

        return $this->detectPrimaryKey($table)[0] ?? 'id';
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
            !in_array(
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
        $entity = trim(
            (string) (
                $config['entity']
                ?? ''
            )
        );

        if ($entity !== '') {
            return $entity;
        }

        $table = trim(
            (string) (
                $config['table']
                ?? ''
            )
        );

        return $this->columnToLabel(
            $table
        );
    }


    /**
     * Synchronisiert die ausgewählten Buttons eines Formulars.
     */
    private function storeFormButtons(
        string $formId,
        array $buttons
    ): void {
        $selected = [];

        foreach ($buttons as $button) {
            if (!is_scalar($button)) {
                continue;
            }

            $buttonId = trim((string) $button);

            if ($buttonId !== '') {
                $selected[] = $buttonId;
            }
        }

        $selected = array_values(array_unique($selected));

        $sqlSelect = '
            SELECT button_id
            FROM form_button
            WHERE form_id = ?
        ';

        $stmtSelect = $this->db->prepare($sqlSelect);

        if (!$stmtSelect) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare SELECT form_button fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmtSelect->bind_param('s', $formId);

        if (!$stmtSelect->execute()) {
            $error = $stmtSelect->error;
            $stmtSelect->close();

            throw new RuntimeException(
                'JsonFormGenerator: SELECT form_button fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmtSelect->get_result();
        $existing = [];

        while ($row = $result->fetch_assoc()) {
            $existing[$row['button_id']] = true;
        }

        $stmtSelect->close();

        $sqlInsert = '
            INSERT INTO form_button
            (
                id,
                form_id,
                button_id,
                sort_order
            )
            VALUES (?, ?, ?, ?)
        ';

        $stmtInsert = $this->db->prepare($sqlInsert);

        if (!$stmtInsert) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare INSERT form_button fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $sqlUpdate = '
            UPDATE form_button
            SET sort_order = ?
            WHERE form_id = ?
              AND button_id = ?
        ';

        $stmtUpdate = $this->db->prepare($sqlUpdate);

        if (!$stmtUpdate) {
            $stmtInsert->close();

            throw new RuntimeException(
                'JsonFormGenerator: Prepare UPDATE form_button fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $sortOrder = 10;

        foreach ($selected as $buttonId) {
            if (isset($existing[$buttonId])) {
                $stmtUpdate->bind_param(
                    'iss',
                    $sortOrder,
                    $formId,
                    $buttonId
                );

                if (!$stmtUpdate->execute()) {
                    $error = $stmtUpdate->error;
                    $stmtUpdate->close();
                    $stmtInsert->close();

                    throw new RuntimeException(
                        'JsonFormGenerator: UPDATE form_button fehlgeschlagen: '
                            . $error
                    );
                }

                unset($existing[$buttonId]);
            } else {
                $id = $this->generateUuid();

                $stmtInsert->bind_param(
                    'sssi',
                    $id,
                    $formId,
                    $buttonId,
                    $sortOrder
                );

                if (!$stmtInsert->execute()) {
                    $error = $stmtInsert->error;
                    $stmtUpdate->close();
                    $stmtInsert->close();

                    throw new RuntimeException(
                        'JsonFormGenerator: INSERT form_button fehlgeschlagen: '
                            . $error
                    );
                }
            }

            $sortOrder += 10;
        }

        $stmtUpdate->close();
        $stmtInsert->close();

        $sqlDelete = '
            DELETE FROM form_button
            WHERE form_id = ?
              AND button_id = ?
        ';

        $stmtDelete = $this->db->prepare($sqlDelete);

        if (!$stmtDelete) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare DELETE form_button fehlgeschlagen: '
                    . $this->db->error
            );
        }

        foreach (array_keys($existing) as $buttonId) {
            $stmtDelete->bind_param(
                'ss',
                $formId,
                $buttonId
            );

            if (!$stmtDelete->execute()) {
                $error = $stmtDelete->error;
                $stmtDelete->close();

                throw new RuntimeException(
                    'JsonFormGenerator: DELETE form_button fehlgeschlagen: '
                        . $error
                );
            }
        }

        $stmtDelete->close();
    }

    /**
     * Store generated form in p_content_formular.
     */
    private function storeForm(
        string $headline,
        string $configJson
    ): string {
        /*
         * ---------------------------------------------------------
         * READ GENERATOR SCOPE
         * ---------------------------------------------------------
         */
        $decodedConfig = json_decode(
            $configJson,
            true
        );

        if (!is_array($decodedConfig)) {
            throw new RuntimeException(
                'JsonFormGenerator: Ungültiges config_json.'
            );
        }

        $scope = $decodedConfig['generator_scope'] ?? null;

        if (!is_array($scope)) {
            throw new RuntimeException(
                'JsonFormGenerator: generator_scope fehlt in config_json.'
            );
        }

        $table = trim((string) ($scope['table'] ?? ''));
        $context = trim((string) ($scope['context'] ?? ''));
        $authVisibility = trim(
            (string) ($scope['auth_visibility'] ?? '')
        );

        $requiredPermissionId =
            $scope['required_permission_id'] ?? null;

        if (
            $table === ''
            || $context === ''
            || $authVisibility === ''
        ) {
            throw new RuntimeException(
                'JsonFormGenerator: Unvollständiger generator_scope.'
            );
        }

        if (
            $requiredPermissionId !== null
            && !is_string($requiredPermissionId)
            && !is_numeric($requiredPermissionId)
        ) {
            throw new RuntimeException(
                'JsonFormGenerator: Ungültige required_permission_id.'
            );
        }

        if ($requiredPermissionId !== null) {
            $requiredPermissionId = (string) $requiredPermissionId;
        }

        /*
         * ---------------------------------------------------------
         * FIND EXISTING FORM BY GENERATOR SCOPE
         * ---------------------------------------------------------
         *
         * form_id is deliberately NOT used as database identity.
         *
         * The combination of:
         *   table
         *   context
         *   auth_visibility
         *   required_permission_id
         *
         * identifies the generated form.
         */
        $sqlExisting = "
            SELECT id
            FROM p_content_formular
            WHERE JSON_UNQUOTE(
                JSON_EXTRACT(
                    config_json,
                    '$.generator_scope.table'
                )
            ) = ?
            AND JSON_UNQUOTE(
                JSON_EXTRACT(
                    config_json,
                    '$.generator_scope.context'
                )
            ) = ?
            AND JSON_UNQUOTE(
                JSON_EXTRACT(
                    config_json,
                    '$.generator_scope.auth_visibility'
                )
            ) = ?
            AND (
                (
                    ? IS NULL
                    AND JSON_TYPE(
                        JSON_EXTRACT(
                            config_json,
                            '$.generator_scope.required_permission_id'
                        )
                    ) = 'NULL'
                )
                OR
                (
                    ? IS NOT NULL
                    AND JSON_UNQUOTE(
                        JSON_EXTRACT(
                            config_json,
                            '$.generator_scope.required_permission_id'
                        )
                    ) = ?
                )
            )
            LIMIT 2
        ";

        $stmtExisting = $this->db->prepare(
            $sqlExisting
        );

        if (!$stmtExisting) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare Suche bestehendes Formular fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $permissionCheck = $requiredPermissionId;
        $permissionCompare = $requiredPermissionId;
        $permissionValue = $requiredPermissionId;

        $stmtExisting->bind_param(
            'ssssss',
            $table,
            $context,
            $authVisibility,
            $permissionCheck,
            $permissionCompare,
            $permissionValue
        );

        if (!$stmtExisting->execute()) {
            $error = $stmtExisting->error;
            $stmtExisting->close();

            throw new RuntimeException(
                'JsonFormGenerator: Suche bestehendes Formular fehlgeschlagen: '
                    . $error
            );
        }

        $resultExisting = $stmtExisting->get_result();

        if (!$resultExisting) {
            $error = $stmtExisting->error;
            $stmtExisting->close();

            throw new RuntimeException(
                'JsonFormGenerator: Suchergebnis konnte nicht gelesen werden: '
                    . $error
            );
        }

        $existingRows = $resultExisting->fetch_all(MYSQLI_ASSOC);

        $resultExisting->free();
        $stmtExisting->close();

        /*
         * More than one matching form is ambiguous.
         * Never update an arbitrary record.
         */
        if (count($existingRows) > 1) {
            throw new RuntimeException(
                'JsonFormGenerator: Mehrere Formulare besitzen denselben generator_scope. '
                    . 'Es wurde kein Datensatz aktualisiert.'
            );
        }

        /*
         * ---------------------------------------------------------
         * UPDATE EXISTING FORM
         * ---------------------------------------------------------
         */
        if (count($existingRows) === 1) {
            $existingUuid = (string) $existingRows[0]['id'];

            $update = $this->db->prepare("
                UPDATE p_content_formular
                SET headline = ?, config_json = ?
                WHERE id = ?
            ");

            if (!$update) {
                throw new RuntimeException(
                    'JsonFormGenerator: UPDATE konnte nicht vorbereitet werden: '
                        . $this->db->error
                );
            }

            $update->bind_param(
                'sss',
                $headline,
                $configJson,
                $existingUuid
            );

            if (!$update->execute()) {
                $error = $update->error;
                $update->close();

                throw new RuntimeException(
                    'JsonFormGenerator: Formular konnte nicht aktualisiert werden: '
                        . $error
                );
            }

            $update->close();

            return $existingUuid;
        }

        /*
         * ---------------------------------------------------------
         * INSERT NEW FORM
         * ---------------------------------------------------------
         */
        $contentUuid = $this->generateUuid();

        $languageId = null;

        $sqlInsert = "
            INSERT INTO p_content_formular
            (
                id,
                headline,
                config_json,
                fk_language_id
            )
            VALUES (?, ?, ?, ?)
        ";

        $stmtInsert = $this->db->prepare(
            $sqlInsert
        );

        if (!$stmtInsert) {
            throw new RuntimeException(
                'JsonFormGenerator: Prepare INSERT p_content_formular fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmtInsert->bind_param(
            'ssss',
            $contentUuid,
            $headline,
            $configJson,
            $languageId
        );

        if (!$stmtInsert->execute()) {
            $error = $stmtInsert->error;
            $stmtInsert->close();

            throw new RuntimeException(
                'JsonFormGenerator: INSERT in p_content_formular fehlgeschlagen: '
                    . $error
            );
        }

        $stmtInsert->close();

        return $contentUuid;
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
