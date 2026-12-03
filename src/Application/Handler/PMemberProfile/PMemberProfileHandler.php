<?php

declare(strict_types=1);


namespace CMS\Application\Handler\PMemberProfile;

use CMS\Application\Interface\CrudHandlerInterface;

final class PMemberProfileHandler implements CrudHandlerInterface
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
            ?? $postData['p_member_profile__id']
            ?? $postData['p_member_profile_load_id']
            ?? ''
        ));

        $data = [
            'headline' => $postData['p_member_profile__headline'] ?? '',
            'folder' => $postData['p_member_profile__folder'] ?? '',
            'enabled' => $postData['p_member_profile__enabled'] ?? '',
            'idx' => $postData['p_member_profile__idx'] ?? '',
            'label' => $postData['p_member_profile__label'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PMemberProfile gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'PMemberProfile aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PMemberProfile gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM p_member_profile WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $headline = $data['headline'] ?? '';
        $folder = $data['folder'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $idx = $data['idx'] ?? '';
        $label = $data['label'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO p_member_profile (
        id,
        headline,
        folder,
        enabled,
        idx,
        label
    )
    VALUES (?, ?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssssss",
            $id,
            $headline,
            $folder,
            $enabled,
            $idx,
            $label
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
        $headline = $data['headline'] ?? '';
        $folder = $data['folder'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $idx = $data['idx'] ?? '';
        $label = $data['label'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE p_member_profile
    SET
        headline = ?,
        folder = ?,
        enabled = ?,
        idx = ?,
        label = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssssss",
            $headline,
            $folder,
            $enabled,
            $idx,
            $label,
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM p_member_profile WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
