<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Header;

use CMS\Application\Interface\CrudHandlerInterface;
use mysqli;
use mysqli_stmt;
use RuntimeException;

final class HeaderHandler implements CrudHandlerInterface
{
    public function __construct(
        private mysqli $db
    ) {
    }

    /**
     * Zentrale Definition aller Header-Felder.
     *
     * type:
     * s = string
     * i = integer
     *
     * cast:
     * string = Textwert
     * int    = Ganzzahl
     * bool   = Checkbox
     */
    private const HEADER_FIELDS = [
        'headline' => [
            'type' => 's',
            'cast' => 'string',
            'default' => ''
        ],
        'label' => [
            'type' => 's',
            'cast' => 'string',
            'default' => ''
        ],
        'css' => [
            'type' => 's',
            'cast' => 'string',
            'default' => ''
        ],
        'context_id' => [
            'type' => 's',
            'cast' => 'string',
            'default' => ''
        ],
        'position' => [
            'type' => 's',
            'cast' => 'string',
            'default' => ''
        ],
        'sort_order' => [
            'type' => 'i',
            'cast' => 'int',
            'default' => 0
        ],
        'enabled' => [
            'type' => 'i',
            'cast' => 'bool',
            'default' => 0
        ],
        'fk_translation_placeholder' => [
            'type' => 's',
            'cast' => 'string',
            'default' => ''
        ],
    ];

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = (string) ($postData['action'] ?? '');

        $id = trim((string) (
            $postData['id']
            ?? $postData['header_load_id']
            ?? ''
        ));

        $data = $this->collectHeaderData($postData);

        if (str_contains($action, 'delete')) {

            if ($id !== '') {
                $this->delete($id);
            }

            return [
                'success' => true,
                'message' => 'Header gelöscht'
            ];
        }

        if ($id !== '') {

            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Header aktualisiert',
                'reset_form' => true,
                'form_id' => $postData['form_id'] ?? ''
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Header gespeichert',
            'id' => $newId,
            'reset_form' => true,
            'form_id' => $postData['form_id'] ?? ''
        ];
    }

    /**
     * POST-Daten anhand der zentralen Felddefinition aufbereiten.
     */
    private function collectHeaderData(array $postData): array
    {
        $data = [];

        foreach (self::HEADER_FIELDS as $field => $definition) {

            $value = $postData[$field] ?? $definition['default'];

            $data[$field] = match ($definition['cast']) {
                'int' => (int) $value,
                'bool' => ! empty($value) ? 1 : 0,
                default => trim((string) $value),
            };
        }

        return $data;
    }

    /**
     * Gemeinsame Parameterbindung für INSERT und UPDATE.
     */
    private function bindHeaderParameters(
        mysqli_stmt $stmt,
        array $data,
        string $id,
        bool $idFirst
    ): void {
        $types = '';
        $values = [];

        if ($idFirst) {
            $types .= 's';
            $values[] = $id;
        }

        foreach (self::HEADER_FIELDS as $field => $definition) {

            $types .= $definition['type'];
            $values[] = $data[$field];
        }

        if (! $idFirst) {
            $types .= 's';
            $values[] = $id;
        }

        $params = [$types];

        foreach ($values as &$value) {
            $params[] = &$value;
        }

        unset($value);

        if (! call_user_func_array([$stmt, 'bind_param'], $params)) {
            throw new RuntimeException('Header-Parameter konnten nicht gebunden werden.');
        }
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM header WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $fields = array_keys(self::HEADER_FIELDS);

        $columns = implode(', ', array_merge(['id'], $fields));

        $placeholders = implode(
            ', ',
            array_fill(0, count($fields) + 1, '?')
        );

        $stmt = $this->db->prepare("
            INSERT INTO header ($columns)
            VALUES ($placeholders)
        ");

        $this->bindHeaderParameters($stmt, $data, $id, true);

        if (! $stmt->execute()) {
            throw new RuntimeException($stmt->error);
        }

        return $id;
    }

    public function update(string $id, array $data): bool
    {
        $setParts = [];

        foreach (array_keys(self::HEADER_FIELDS) as $field) {
            $setParts[] = "$field = ?";
        }

        $setClause = implode(",\n", $setParts);

        $stmt = $this->db->prepare("
            UPDATE header
            SET $setClause
            WHERE id = ?
        ");

        $this->bindHeaderParameters($stmt, $data, $id, false);

        if (! $stmt->execute()) {
            throw new RuntimeException($stmt->error);
        }

        return true;
    }

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM header WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
