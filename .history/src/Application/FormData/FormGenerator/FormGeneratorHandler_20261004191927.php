<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Form_Generator; 

use mysqli;
use RuntimeException;

final class FormGeneratorHandler
{
    public function __construct(
        private readonly mysqli $db
    ) {
    }

    /**
     * Verarbeitet das Formular form_generator.
     *
     * @param array<string, mixed> $data
     */
    public function handle(array $data): array
    {
        $multiTable = !empty($data['multi_table']);
        $table      = trim((string)($data['table'] ?? ''));
        $formType   = trim((string)($data['form_type'] ?? ''));
        $saveKey    = trim((string)($data['save_key'] ?? ''));

        if ($table === '') {
            throw new RuntimeException('Es wurde keine Tabelle ausgewählt.');
        }

        if ($saveKey === '') {
            throw new RuntimeException('Der Form Key darf nicht leer sein.');
        }

        if (!in_array($formType, ['entry', 'simple'], true)) {
            throw new RuntimeException(
                'Ungültiger Formulartyp: ' . $formType
            );
        }

        /*
         * Bei multi_table wird die Tabellenangabe als Liste erwartet.
         * Die eigentliche Formularerzeugung bleibt davon getrennt.
         */
        $tables = $multiTable
            ? $this->normalizeTables($table)
            : [$table];

        return [
            'form_id'    => $saveKey,
            'form_type'  => $formType,
            'multi_table'=> $multiTable,
            'tables'     => $tables,
        ];
    }

    /**
     * Liefert die verfügbaren Datenbanktabellen.
     *
     * Diese Methode ist für options_source.type = "tables"
     * des Formular-Generators gedacht.
     *
     * @return array<int, array{value:string,label:string}>
     */
    public function getTableOptions(): array
    {
        $result = $this->db->query('SHOW TABLES');

        if ($result === false) {
            throw new RuntimeException(
                'Die Datenbanktabellen konnten nicht gelesen werden: '
                . $this->db->error
            );
        }

        $options = [];

        while ($row = $result->fetch_row()) {
            if (!isset($row[0])) {
                continue;
            }

            $table = (string)$row[0];

            $options[] = [
                'value' => $table,
                'label' => $table,
            ];
        }

        $result->free();

        return $options;
    }

    /**
     * @return list<string>
     */
    private function normalizeTables(string $table): array
    {
        $tables = array_filter(
            array_map(
                static fn(string $value): string => trim($value),
                explode(',', $table)
            ),
            static fn(string $value): bool => $value !== ''
        );

        if ($tables === []) {
            throw new RuntimeException(
                'Es wurde keine Tabelle ausgewählt.'
            );
        }

        return array_values(array_unique($tables));
    }
}