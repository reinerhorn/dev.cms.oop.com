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

        foreach ($config['fields'] as &$field) {
            if (($field['ui']['type'] ?? null) !== 'select') {
                continue;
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

                $sql = sprintf(
                    'SELECT `%s` AS value, `%s` AS label FROM `%s`',
                    $valueField,
                    $labelField,
                    $table
                );

                $options = self::queryOptions($db, $sql);
            }

            if ($options !== null) {
                $field['ui']['options'] = $options;
                $field['options'] = $options;
            }
        }

        unset($field);

        return $config;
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
