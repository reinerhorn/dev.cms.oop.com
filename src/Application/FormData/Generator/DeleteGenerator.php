<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;

final class DeleteGenerator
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
                'Keine Tabelle für DeleteGenerator angegeben.'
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

        while ($row = $result->fetch_assoc()) {
            if (($row['Key'] ?? '') === 'PRI') {
                $primaryKeys[] = $row['Field'];
            }
        }

        if ($primaryKeys === []) {
            $primaryKeys[] = 'id';
        }

        $isComposite = count($primaryKeys) > 1;

        $whereConditions = [];
        $variables = [];
        $parameters = [];
        $types = '';

        foreach ($primaryKeys as $field) {
            $whereConditions[] = "{$field} = ?";

            if ($isComposite) {
                $variable = '$' . $this->fieldToVariable($field);

                $variables[] =
                    $variable .
                    " = \$data['{$field}'] ?? '';";

                $parameters[] = $variable;
            } else {
                $parameters[] = '$id';
            }

            $types .= 's';
        }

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
    DELETE FROM {$table}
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
