<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\SlugPlaceholder;

use CMS\Application\Interface\CrudHandlerInterface;

final class SlugPlaceholderHandler implements CrudHandlerInterface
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
            ?? $postData['slug_placeholder__id']
            ?? $postData['slug_placeholder_load_id']
            ?? ''
        ));

        $data = [

        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'SlugPlaceholder gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'SlugPlaceholder aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'SlugPlaceholder gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM slug_placeholder WHERE id = ?"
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



        $stmt = $this->db->prepare("
    INSERT INTO slug_placeholder (
        id
    )
    VALUES (?)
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

        return $id;
    }

    public function update(string $id, array $data): bool
    {
        return false;
    }

    public function delete(string $id, array $data = []): bool
    {


        $stmt = $this->db->prepare("
    DELETE FROM slug_placeholder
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
