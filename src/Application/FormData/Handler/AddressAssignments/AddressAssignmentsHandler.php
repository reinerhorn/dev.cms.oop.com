<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\AddressAssignments;

use CMS\Application\Interface\CrudHandlerInterface;

final class AddressAssignmentsHandler implements CrudHandlerInterface
{
    /**
     * Automatisch erkannte Fremdschlüssel-Beziehungen.
     */
    private array $relationMetadata = array(
    );

    public function getRelationMetadata(): array
    {
        return $this->relationMetadata;
    }

    public function __construct(
        private \mysqli $db
    ) {
    }

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string) (
            $postData['id']
            ?? $postData['address_assignments__id']
            ?? $postData['address_assignments_load_id']
            ?? ''
        ));

        $data = [
            'address_id' => $postData['address_assignments__address_id'] ?? '',
            'owner_type' => $postData['address_assignments__owner_type'] ?? '',
            'owner_id' => $postData['address_assignments__owner_id'] ?? '',
            'type' => $postData['address_assignments__type'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'AddressAssignments gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'AddressAssignments aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'AddressAssignments gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM address_assignments WHERE id = ?"
        );

        if (! $stmt) {
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $address_id = $data['address_id'] ?? '';
        $owner_type = $data['owner_type'] ?? '';
        $owner_id = $data['owner_id'] ?? '';
        $type = $data['type'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO address_assignments (
        id,
        address_id,
        owner_type,
        owner_id,
        type
    )
    VALUES (?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssss",
            $id,
            $address_id,
            $owner_type,
            $owner_id,
            $type
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return $id;
    }

    public function update(string $id, array $data): bool
    {
        $address_id = $data['address_id'] ?? '';
        $owner_type = $data['owner_type'] ?? '';
        $owner_id = $data['owner_id'] ?? '';
        $type = $data['type'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE address_assignments
    SET
        address_id = ?,
        owner_type = ?,
        owner_id = ?,
        type = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssss",
            $address_id,
            $owner_type,
            $owner_id,
            $type,
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    public function delete(string $id, array $data = []): bool
    {


        $stmt = $this->db->prepare("
    DELETE FROM address_assignments
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "s",
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
