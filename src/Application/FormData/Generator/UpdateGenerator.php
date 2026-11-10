<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;

final class UpdateGenerator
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
                'Keine Tabelle für UpdateGenerator angegeben.'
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

        $rows = [];
        $primaryKeys = [];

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

        $assignments = [];
        $variables = [];
        $parameters = [];
        $types = '';

        foreach ($rows as $row) {
            $field = trim((string) ($row['Field'] ?? ''));

            if ($field === '') {
                continue;
            }

            if (in_array($field, $primaryKeys, true)) {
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

            $variable = '$' . $this->fieldToVariable($field);

            $assignments[] = "{$field} = ?";

            $variables[] =
                $variable .
                " = \$data['{$field}'] ?? '';";

            $parameters[] = $variable;
            $types .= 's';
        }

        /*
         * Bei Tabellen ohne aktualisierbare Felder,
         * beispielsweise einer reinen Zuordnungstabelle,
         * ist kein UPDATE erforderlich.
         */
        if ($assignments === []) {
            return 'return false;';
        }

        $whereConditions = [];

        if ($isComposite) {
            foreach ($primaryKeys as $field) {
                $variable = '$' . $this->fieldToVariable($field);

                $variables[] =
                    $variable .
                    " = \$data['{$field}'] ?? '';";

                $whereConditions[] = "{$field} = ?";
                $parameters[] = $variable;
                $types .= 's';
            }
        } else {
            $whereConditions[] = "{$primaryKeys[0]} = ?";
            $parameters[] = '$id';
            $types .= 's';
        }

        $setSql = implode(
            ",\n        ",
            $assignments
        );

        $whereSql = implode(
            ' AND ',
            $whereConditions
        );

        $variableSql = implode(
            PHP_EOL,
            $variables
        );

        $parameterSql = implode(
            ",\n    ",
            $parameters
        );

        return <<<PHP
{$variableSql}

\$stmt = \$this->db->prepare("
    UPDATE {$table}
    SET
        {$setSql}
    WHERE {$whereSql}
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

return true;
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
