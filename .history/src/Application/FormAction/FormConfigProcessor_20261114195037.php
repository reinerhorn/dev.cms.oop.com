<?php

declare(strict_types=1);

namespace CMS\Application\FormAction;

use mysqli;

final class FormConfigProcessor
{
    public static function fromJson(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        $config = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log('FORM CONFIG JSON ERROR: ' . json_last_error_msg());
            return [];
        }

        if (!is_array($config)) {
            return [];
        }

        return self::normalize($config);
    }

    public static function normalize(array $config): array
    {
        if (!isset($config['fields']) || !is_array($config['fields'])) {
            $config['fields'] = [];
        }

        $fields = [];

        foreach ($config['fields'] as $field) {
            if (!is_array($field)) {
                continue;
            }

            if (
                !isset($field['name'])
                || !is_string($field['name'])
                || trim($field['name']) === ''
            ) {
                continue;
            }

            $field['ui'] = is_array($field['ui'] ?? null)
                ? $field['ui']
                : [];

            $field['db'] = is_array($field['db'] ?? null)
                ? $field['db']
                : [];

            $field['label'] = is_array($field['label'] ?? null)
                ? $field['label']
                : ['text' => ucfirst($field['name'])];

            $field['value'] = $field['value'] ?? null;

            $field['ui']['options'] =
                is_array($field['ui']['options'] ?? null)
                ? $field['ui']['options']
                : [];

            $fields[] = $field;
        }

        $config['fields'] = $fields;

        return $config;
    }

    public static function resolveOptions(mysqli $db, array $config): array
    {
        $config = self::normalize($config);

        $selectedContext = null;
        $selectedPageUuid = null;

        foreach ($config['fields'] as $candidateField) {
            $fieldName = $candidateField['name'] ?? null;
            $value = $candidateField['value'] ?? null;

            if (
                $fieldName === 'context'
                && is_string($value)
                && trim($value) !== ''
            ) {
                $selectedContext = trim($value);
            }

            if (
                $fieldName === 'page'
                && is_string($value)
                && trim($value) !== ''
            ) {
                $selectedPageUuid = trim($value);
            }
        }

        foreach ($config['fields'] as &$field) {
            if (($field['ui']['type'] ?? null) !== 'select') {
                continue;
            }
            $currentNavigationUuid = null;

            if (
                $selectedPageUuid !== null
                && $selectedContext !== null
            ) {
                $stmt = $db->prepare(
                    'SELECT nav_uuid
         FROM navigation
         WHERE fk_page_uuid = ?
           AND context_id = ?
         LIMIT 1'
                );

                if ($stmt) {
                    $stmt->bind_param(
                        'ss',
                        $selectedPageUuid,
                        $selectedContext
                    );

                    if ($stmt->execute()) {
                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();

                        if ($row) {
                            $currentNavigationUuid = (string) $row['nav_uuid'];
                        }

                        $result->free();
                    }

                    $stmt->close();
                }
            }

            $source = $field['ui']['options_source'] ?? null;

            if (!is_array($source)) {
                continue;
            }

            $type = $source['type'] ?? null;
            $options = null;

            if ($type === 'tables') {
                $options = self::loadTableNames($db);
            } elseif ($type === 'permissions') {
                $options = self::queryOptions(
                    $db,
                    'SELECT id AS value, name AS label
                     FROM permissions
                     ORDER BY name'
                );
            } elseif ($type === 'pages') {
                $options = self::queryOptions(
                    $db,
                    'SELECT page_uuid AS value, name AS label
                     FROM page
                     ORDER BY slug'
                );
            } elseif ($type === 'slugs') {
                $options = self::queryOptions(
                    $db,
                    "SELECT slug AS value, slug AS label
                     FROM page
                     WHERE slug IS NOT NULL
                       AND slug <> ''
                     ORDER BY slug"
                );
            } elseif ($type === 'slug_placeholders') {
                $options = self::queryOptions(
                    $db,
                    'SELECT id AS value, id AS label
                     FROM slug_placeholder
                     ORDER BY id'
                );
            } else {
                $table = $source['table'] ?? null;
                $valueField = $source['value_field'] ?? 'id';
                $labelField = $source['label_field'] ?? 'label';

                if (
                    !self::validIdentifier($table)
                    || !self::validIdentifier($valueField)
                    || !self::validIdentifier($labelField)
                ) {
                    continue;
                }

                if (isset($source['label_table'])) {
                    $labelTable = $source['label_table'];
                    $lookupField = $source['label_lookup_field'] ?? null;
                    $labelValueField = $source['label_value_field'] ?? 'label';
                    $languageField = $source['label_language_field'] ?? null;
                    $languageValue = $source['label_language_value'] ?? null;

                    if (
                        !self::validIdentifier($labelTable)
                        || !self::validIdentifier($lookupField)
                        || !self::validIdentifier($labelValueField)
                        || !self::validIdentifier($languageField)
                        || !is_string($languageValue)
                    ) {
                        continue;
                    }

                    /*
                     * Spezieller Fall:
                     * Verschachtelte Navigationscontainer laden.
                     */
                    $filter = $source['filter'] ?? [];

                    if (
                        $table === 'navigation'
                        && $valueField === 'nav_uuid'
                        && $labelField === 'translation_key'
                        && $labelTable === 'translation'
                        && is_array($filter)
                        && array_key_exists('seo_slug', $filter)
                        && $filter['seo_slug'] === null
                    ) {
                        $options = self::loadNavigationContainers(
                            $db,
                            $languageValue,
                            $selectedContext,
                            $currentNavigationUuid
                        );
                    } else {
                        /*
                         * Allgemeine Übersetzungsauflösung
                         */
                        $sql = sprintf(
                            'SELECT n.`%s` AS value, t.`%s` AS label
                             FROM `%s` n
                             INNER JOIN `%s` t
                                 ON t.`%s` = n.`%s`',
                            $valueField,
                            $labelValueField,
                            $table,
                            $labelTable,
                            $lookupField,
                            $labelField
                        );

                        $where = [];

                        foreach ($filter as $column => $filterValue) {
                            if (!self::validIdentifier($column)) {
                                continue;
                            }

                            if ($filterValue === null) {
                                $where[] = "n.`{$column}` IS NULL";
                            }
                        }

                        $where[] = sprintf(
                            't.`%s` = ?',
                            $languageField
                        );

                        $sql .= ' WHERE ' . implode(' AND ', $where);
                        $sql .= ' ORDER BY label';

                        $stmt = $db->prepare($sql);

                        if (!$stmt) {
                            error_log(
                                'FORM CONFIG OPTIONS PREPARE ERROR: ' . $db->error
                            );
                            continue;
                        }

                        $stmt->bind_param('s', $languageValue);

                        if (!$stmt->execute()) {
                            error_log(
                                'FORM CONFIG OPTIONS EXECUTE ERROR: ' . $stmt->error
                            );
                            $stmt->close();
                            continue;
                        }

                        $result = $stmt->get_result();
                        $options = [];

                        while ($row = $result->fetch_assoc()) {
                            $options[] = [
                                'value' => $row['value'] ?? '',
                                'label' => $row['label'] ?? '',
                            ];
                        }

                        $result->free();
                        $stmt->close();
                    }
                } else {
                    $sql = sprintf(
                        'SELECT `%s` AS value, `%s` AS label FROM `%s`',
                        $valueField,
                        $labelField,
                        $table
                    );

                    $options = self::queryOptions($db, $sql);
                }
            }


            if ($options !== null) {
                $field['ui']['options'] = $options;
                $field['options'] = $options;
            }
        }

        unset($field);

        return $config;
    }

    public static function loadNavigationContainers(
        mysqli $db,
        string $language,
        ?string $contextId = null,
        ?string $currentNavigationUuid = null
    ): array {
        $sql = "
            WITH RECURSIVE container_tree AS (
                SELECT
                    nav_uuid,
                    parent_id,
                    translation_key,
                    sort_order,
                    0 AS depth,
                    CAST(
                        CONCAT(
                            LPAD(sort_order, 10, '0'),
                            '-',
                            nav_uuid
                        )
                        AS CHAR(2000)
                    ) AS sort_path
                FROM navigation
                WHERE parent_id IS NULL
                  AND nav_uuid <> ?
                  AND (? IS NULL OR context_id = ?)

                UNION ALL

                SELECT
                    child.nav_uuid,
                    child.parent_id,
                    child.translation_key,
                    child.sort_order,
                    parent.depth + 1,
                    CAST(
                        CONCAT(
                            parent.sort_path,
                            '/',
                            LPAD(child.sort_order, 10, '0'),
                            '-',
                            child.nav_uuid
                        )
                        AS CHAR(2000)
                    ) AS sort_path
                FROM navigation child
                INNER JOIN container_tree parent
                    ON child.parent_id = parent.nav_uuid
                WHERE child.nav_uuid <> ?
                  AND (? IS NULL OR child.context_id = ?)
                  AND parent.depth < 20
            )

            SELECT
                c.nav_uuid AS value,
                CONCAT(
                    REPEAT('      ', c.depth),
                    IF(c.depth > 0, '└─ ', ''),
                    COALESCE(t.label, c.translation_key)
                ) AS label
            FROM container_tree c
            LEFT JOIN translation t
                ON t.fk_translation_holder = c.translation_key
               AND t.fk_language_id = ?
            ORDER BY c.sort_path
        ";

        $logoutContainerUuid = '86a92e98-8df7-11f0-b8ad-c26cf33f6ee6';

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            error_log(
                'NAVIGATION CONTAINER PREPARE ERROR: ' . $db->error
            );
            return [];
        }

        $stmt->bind_param(
            'sssssss',
            $logoutContainerUuid,
            $contextId,
            $contextId,
            $logoutContainerUuid,
            $contextId,
            $contextId,
            $language
        );

        if (!$stmt->execute()) {
            error_log(
                'NAVIGATION CONTAINER EXECUTE ERROR: ' . $stmt->error
            );
            $stmt->close();
            return [];
        }

        $result = $stmt->get_result();
        $options = [];

        while ($row = $result->fetch_assoc()) {
            $options[] = [
                'value' => $row['value'] ?? '',
                'label' => $row['label'] ?? '',
            ];
        }

        $result->free();
        $stmt->close();

        return $options;
    }

    private static function loadTableNames(mysqli $db): array
    {
        $options = [];
        $result = $db->query('SHOW TABLES');

        if (!$result) {
            error_log('FORM CONFIG SHOW TABLES ERROR: ' . $db->error);
            return $options;
        }

        while ($row = $result->fetch_array(MYSQLI_NUM)) {
            $name = (string)($row[0] ?? '');

            if ($name !== '') {
                $options[] = [
                    'value' => $name,
                    'label' => $name,
                ];
            }
        }

        $result->free();

        return $options;
    }

    private static function queryOptions(mysqli $db, string $sql): array
    {
        $options = [];
        $result = $db->query($sql);

        if (!$result) {
            error_log('FORM CONFIG OPTIONS QUERY ERROR: ' . $db->error);
            return $options;
        }

        while ($row = $result->fetch_assoc()) {
            $options[] = [
                'value' => $row['value'] ?? '',
                'label' => $row['label'] ?? '',
            ];
        }

        $result->free();

        return $options;
    }

    private static function validIdentifier(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[a-zA-Z0-9_]+$/', $value) === 1;
    }
}
