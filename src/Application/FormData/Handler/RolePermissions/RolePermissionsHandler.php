<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\RolePermissions;

use CMS\Application\Interface\CrudHandlerInterface;

final class RolePermissionsHandler implements CrudHandlerInterface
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
            ?? $postData['role_permissions__id']
            ?? $postData['role_permissions_load_id']
            ?? ''
        ));

        $data = [
            'role_id' => $postData['role_permissions__role_id'] ?? '',
            'permission_id' => $postData['role_permissions__permission_id'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete('', $data);

            return [
                'success' => true,
                'message' => 'RolePermissions gelöscht'
            ];
        }

        if (str_contains($action, 'update')) {
            $this->update('', $data);

            return [
                'success' => true,
                'message' => 'RolePermissions aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'RolePermissions gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        return [];
    }

    public function save(array $data): string
    {
        $id = '';

        $role_id = $data['role_id'] ?? '';
        $permission_id = $data['permission_id'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO role_permissions (
        role_id,
        permission_id
    )
    VALUES (?, ?)
ON DUPLICATE KEY UPDATE role_id = role_id
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ss",
            $role_id,
            $permission_id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return '';
    }

    public function update(string $id, array $data): bool
    {
        return false;
    }

    public function delete(string $id, array $data = []): bool
    {
        $role_id = $data['role_id'] ?? '';
        $permission_id = $data['permission_id'] ?? '';

        $stmt = $this->db->prepare("
    DELETE FROM role_permissions
    WHERE role_id = ? AND permission_id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ss",
            $role_id,
            $permission_id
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
