<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\PagePermissions;

use CMS\Application\Interface\CrudHandlerInterface;

final class PagePermissionsHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['page_permissions__id']
            ?? $postData['page_permissions_load_id']
            ?? ''
        ));

        $data = [
'fk_page_uuid' => $postData['page_permissions__fk_page_uuid'] ?? '' ,
            'permission_id' => $postData['page_permissions__permission_id'] ?? '' ,
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PagePermissions gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'PagePermissions aktualisiert',
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PagePermissions gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `page_permissions` WHERE `page_permission_id` = ?"
        );

        if ($stmt === false) {
            throw new \RuntimeException(
                'Load-Abfrage konnte nicht vorbereitet werden.'
            );
        }

        $stmt->bind_param("s", $id);
        $stmt->execute();

        $result = $stmt->get_result();
        $data = $result->fetch_assoc() ?? [];

        $stmt->close();

        return $data;
    }

    public function save(array $data): string
    {
$id = $this->uuid();

$fk_page_uuid = $data['fk_page_uuid'] ?? '';
$permission_id = $data['permission_id'] ?? '';

$stmt = $this->db->prepare("
    INSERT INTO page_permissions (
        page_permission_id,
        fk_page_uuid,
        permission_id
    )
    VALUES (?, ?, ?)
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sss",
    $id,
    $fk_page_uuid,
    $permission_id
);

if (!$stmt->execute()) {
    throw new \RuntimeException(
        $stmt->error
    );
}

        return $id;
    }

    public function update(string $id, array $data): bool
    {
$fk_page_uuid = $data['fk_page_uuid'] ?? '';
$permission_id = $data['permission_id'] ?? '';

$stmt = $this->db->prepare("
    UPDATE page_permissions
    SET
        fk_page_uuid = ?,
        permission_id = ?
    WHERE page_permission_id = ?
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sss",
    $fk_page_uuid,
    $permission_id,
    $id
);

if (!$stmt->execute()) {
    throw new \RuntimeException(
        $stmt->error
    );
}

return true;
    }

    public function delete(string $id, array $data = []): bool
    {
$stmt = $this->db->prepare("
    DELETE FROM page_permissions
    WHERE page_permission_id = ?
");

if (!$stmt) {
    throw new \RuntimeException($this->db->error);
}

$stmt->bind_param(
    "s",
    $id
);

if (!$stmt->execute()) {
    throw new \RuntimeException($stmt->error);
}

return true;
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
