<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\HeaderImages;

use CMS\Application\Interface\CrudHandlerInterface;

final class HeaderImagesHandler implements CrudHandlerInterface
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
            ?? $postData['header_images__id']
            ?? $postData['header_images_load_id']
            ?? ''
        ));

        $data = [
            'header_id' => $postData['header_images__header_id'] ?? '',
            'image_url' => $postData['header_images__image_url'] ?? '',
            'link_url' => $postData['header_images__link_url'] ?? '',
            'alt_text' => $postData['header_images__alt_text'] ?? '',
            'sort_order' => $postData['header_images__sort_order'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'HeaderImages gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'HeaderImages aktualisiert',
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'HeaderImages gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `header_images` WHERE `id` = ?"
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

        $header_id = $data['header_id'] ?? '';
        $image_url = $data['image_url'] ?? '';
        $link_url = $data['link_url'] ?? '';
        $alt_text = $data['alt_text'] ?? '';
        $sort_order = $data['sort_order'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO header_images (
        id,
        header_id,
        image_url,
        link_url,
        alt_text,
        sort_order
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
            $header_id,
            $image_url,
            $link_url,
            $alt_text,
            $sort_order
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
        $header_id = $data['header_id'] ?? '';
        $image_url = $data['image_url'] ?? '';
        $link_url = $data['link_url'] ?? '';
        $alt_text = $data['alt_text'] ?? '';
        $sort_order = $data['sort_order'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE header_images
    SET
        header_id = ?,
        image_url = ?,
        link_url = ?,
        alt_text = ?,
        sort_order = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssssss",
            $header_id,
            $image_url,
            $link_url,
            $alt_text,
            $sort_order,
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
    DELETE FROM header_images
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
