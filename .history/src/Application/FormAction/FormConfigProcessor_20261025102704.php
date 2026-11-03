<?php
declare(strict_types=1);

namespace CMS\Application\FormAction;

final class FormConfigProcessor
{
    /**
     * Liest JSON und liefert eine normalisierte Konfiguration.
     */
    public static function fromJson(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        $config = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log(
                'FORM CONFIG JSON ERROR: ' . json_last_error_msg()
            );

            return [];
        }

        if (!is_array($config)) {
            return [];
        }

        return self::normalize($config);
    }

    /**
     * Vereinheitlicht die Konfigurationsstruktur.
     */
    public static function normalize(array $config): array
    {
        if (
            !isset($config['fields'])
            || !is_array($config['fields'])
        ) {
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
                : [
                    'text' => ucfirst($field['name'])
                ];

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
}
