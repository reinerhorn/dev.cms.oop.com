<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Roles;

use CMS\Application\Interface\CrudHandlerInterface;

final class RolesHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {
    }

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string) (
            $postData['id']
            ?? $postData['roles__id']
            ?? $postData['roles_load_id']
            ?? ''
        ));

        $data = [
            'name' => $postData['roles__name'] ?? '',
            'default_page_id' => $postData['roles__default_page_id'] ?? '',
            'member_fallback_page_id' => $postData['roles__member_fallback_page_id'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'Roles gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Roles aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Roles gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM roles WHERE id = ?"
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

        $name = $data['name'] ?? '';
        $default_page_id = $data['default_page_id'] ?? '';
        $member_fallback_page_id = $data['member_fallback_page_id'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO roles (
        id,
        name,
        default_page_id,
        member_fallback_page_id
    )
    VALUES (?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssss",
            $id,
            $name,
            $default_page_id,
            $member_fallback_page_id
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
        $name = $data['name'] ?? '';
        $default_page_id = $data['default_page_id'] ?? '';
        $member_fallback_page_id = $data['member_fallback_page_id'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE roles
    SET
        name = ?,
        default_page_id = ?,
        member_fallback_page_id = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssss",
            $name,
            $default_page_id,
            $member_fallback_page_id,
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
    DELETE FROM roles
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
