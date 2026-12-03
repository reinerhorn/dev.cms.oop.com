<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Header;

use CMS\Application\Interface\CrudHandlerInterface;

final class HeaderHandler implements CrudHandlerInterface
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
            ?? $postData['header__id']
            ?? $postData['header_load_id']
            ?? ''
        ));

        $data = [
            'css' => $postData['header__css'] ?? '',
            'context_id' => $postData['header__context_id'] ?? '',
            'position' => $postData['header__position'] ?? '',
            'sort_order' => $postData['header__sort_order'] ?? '',
            'enabled' => $postData['header__enabled'] ?? '',
            'translation_key' => $postData['header__translation_key'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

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
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Header gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `header` WHERE `id` = ?"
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

        $css = $data['css'] ?? '';
        $context_id = $data['context_id'] ?? '';
        $position = $data['position'] ?? '';
        $sort_order = $data['sort_order'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $translation_key = $data['translation_key'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO header (
        id,
        css,
        context_id,
        position,
        sort_order,
        enabled,
        translation_key
    )
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssss",
            $id,
            $css,
            $context_id,
            $position,
            $sort_order,
            $enabled,
            $translation_key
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
        $css = $data['css'] ?? '';
        $context_id = $data['context_id'] ?? '';
        $position = $data['position'] ?? '';
        $sort_order = $data['sort_order'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $translation_key = $data['translation_key'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE header
    SET
        css = ?,
        context_id = ?,
        position = ?,
        sort_order = ?,
        enabled = ?,
        translation_key = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssss",
            $css,
            $context_id,
            $position,
            $sort_order,
            $enabled,
            $translation_key,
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
    DELETE FROM header
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param(
            "s",
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException($stmt->error);
        }

        return true;
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
