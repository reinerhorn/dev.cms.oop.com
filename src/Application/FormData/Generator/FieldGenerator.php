<?php
declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;

final class FieldGenerator
{
    public function __construct(private mysqli $db) {}

    public function getPrimaryKeys(string $table): array
    {
        $result = $this->db->query(
            "SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'"
        );

        if (!$result) {
            throw new RuntimeException($this->db->error);
        }

        $primaryKeys = [];

        while ($row = $result->fetch_assoc()) {
            $primaryKeys[] = $row['Column_name'];
        }

        return $primaryKeys;
    }

    public function getPrimaryKey(string $table): string
    {
        return $this->getPrimaryKeys($table)[0] ?? 'id';
    }

    public function getColumns(string $table): array
    {
        $result = $this->db->query("SHOW COLUMNS FROM `{$table}`");

        if (!$result) {
            throw new RuntimeException($this->db->error);
        }

        $columns = [];

        while ($column = $result->fetch_assoc()) {
            $columns[] = $column['Field'];
        }

        return $columns;
    }

    public function generateAssignments(string $table): string
    {
        $columns = $this->getColumns($table);
        $primaryKeys = $this->getPrimaryKeys($table);

        $lines = [];

        foreach ($columns as $field) {
            if (
                (
                    count($primaryKeys) === 1
                    && in_array($field, $primaryKeys, true)
                )
                || in_array($field, ['created_at', 'updated_at'], true)
            ) {
                continue;
            }

            $lines[] = "'{$field}' => \$postData['{$table}__{$field}'] ?? '',";
        }

        return implode(PHP_EOL . '            ', $lines);
    }
}
