<?php

declare(strict_types=1);


namespace CMS\Application\FormData\Handler\ContextPlaceholder;

use CMS\Application\Interface\CrudHandlerInterface;

final class ContextPlaceholderHandler implements CrudHandlerInterface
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
            ?? $postData['context_placeholder__id']
            ?? $postData['context_placeholder_load_id']
            ?? ''
        ));

        $data = [
            'description' => $postData['context_placeholder__description'] ?? '',
            'type' => $postData['context_placeholder__type'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'ContextPlaceholder gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'ContextPlaceholder aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'ContextPlaceholder gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM context_placeholder WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $description = $data['description'] ?? '';
        $type = $data['type'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO context_placeholder (
        id,
        description,
        type
    )
    VALUES (?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sss",
            $id,
            $description,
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
        $description = $data['description'] ?? '';
        $type = $data['type'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE context_placeholder
    SET
        description = ?,
        type = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sss",
            $description,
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

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM context_placeholder WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
