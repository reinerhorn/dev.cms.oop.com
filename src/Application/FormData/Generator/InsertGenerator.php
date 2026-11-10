<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;

final class InsertGenerator
{
    public function __construct(
        private mysqli $db
    ) {
    }

    public function generate(string $table): string
    {
        $table = trim($table);

        if ($table === '') {
            throw new RuntimeException(
                'Keine Tabelle für InsertGenerator angegeben.'
            );
        }

        $result = $this->db->query(
            "SHOW COLUMNS FROM `{$table}`"
        );

        if (!$result) {
            throw new RuntimeException(
                'Spalten von Tabelle "' . $table .
                '" konnten nicht gelesen werden: ' .
                $this->db->error
            );
        }

        $primaryKeys = [];
        $rows = [];

        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;

            if (($row['Key'] ?? '') === 'PRI') {
                $primaryKeys[] = $row['Field'];
            }
        }

        if ($primaryKeys === []) {
            $primaryKeys[] = 'id';
        }

        $isComposite = count($primaryKeys) > 1;

        $columns = [];
        $placeholders = [];
        $variables = [];
        $parameters = [];
        $types = '';

        foreach ($rows as $row) {
            $field = trim((string) ($row['Field'] ?? ''));

            if ($field === '') {
                continue;
            }

            if (
                in_array(
                    $field,
                    ['created_at', 'updated_at'],
                    true
                )
            ) {
                continue;
            }

            $variableName = $this->fieldToVariable($field);
            $variable = '$' . $variableName;

            $columns[] = $field;
            $placeholders[] = '?';
            $types .= 's';

            if ($isComposite && in_array($field, $primaryKeys, true)) {
                $variables[] =
                    $variable .
                    " = \$data['{$field}'] ?? '';";

                $parameters[] = $variable;
                continue;
            }

            if (!$isComposite && $field === $primaryKeys[0]) {
                $parameters[] = '$id';
                continue;
            }

            $variables[] =
                $variable .
                " = \$data['{$field}'] ?? '';";

            $parameters[] = $variable;
        }

        if ($columns === []) {
            throw new RuntimeException(
                'Keine INSERT-Felder für Tabelle "' .
                $table . '" gefunden.'
            );
        }

        $columnSql = implode(
            ",\n        ",
            $columns
        );

        $placeholderSql = implode(
            ', ',
            $placeholders
        );

        $variableSql = implode(
            PHP_EOL,
            $variables
        );

        $parameterSql = implode(
            ",\n    ",
            $parameters
        );

        $duplicateSql = '';

        if ($isComposite) {
            $firstKey = $primaryKeys[0];

            $duplicateSql =
                "\nON DUPLICATE KEY UPDATE {$firstKey} = {$firstKey}";
        }

        return <<<PHP
{$variableSql}

\$stmt = \$this->db->prepare("
    INSERT INTO {$table} (
        {$columnSql}
    )
    VALUES ({$placeholderSql}){$duplicateSql}
");

if (!\$stmt) {
    throw new \\RuntimeException(
        \$this->db->error
    );
}

\$stmt->bind_param(
    "{$types}",
    {$parameterSql}
);

if (!\$stmt->execute()) {
    throw new \\RuntimeException(
        \$stmt->error
    );
}
PHP;
    }

    private function fieldToVariable(string $field): string
    {
        $variable = preg_replace(
            '/[^a-zA-Z0-9_]/',
            '_',
            $field
        );

        $variable = trim((string) $variable, '_');

        if ($variable === '') {
            throw new RuntimeException(
                'Ungültiger Feldname für PHP-Variable: ' . $field
            );
        }

        if (ctype_digit($variable[0])) {
            $variable = 'field_' . $variable;
        }

        return $variable;
    }
}
