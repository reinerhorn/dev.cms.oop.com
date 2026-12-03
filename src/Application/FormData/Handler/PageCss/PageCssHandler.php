<?php

declare(strict_types=1);


namespace CMS\Application\FormData\Handler\PageCss;

use CMS\Application\Interface\CrudHandlerInterface;

final class PageCssHandler implements CrudHandlerInterface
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
            ?? $postData['page_css__id']
            ?? $postData['page_css_load_id']
            ?? ''
        ));

        $data = [
            'css_key' => $postData['page_css__css_key'] ?? '',
            'css_file' => $postData['page_css__css_file'] ?? '',
            'enabled' => $postData['page_css__enabled'] ?? '',
            'sort_order' => $postData['page_css__sort_order'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PageCss gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'PageCss aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PageCss gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM page_css WHERE page_css_uuid = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $css_key = $data['css_key'] ?? '';
        $css_file = $data['css_file'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $sort_order = $data['sort_order'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO page_css (
        page_css_uuid,
        css_key,
        css_file,
        enabled,
        sort_order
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
            $css_key,
            $css_file,
            $enabled,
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
        $css_key = $data['css_key'] ?? '';
        $css_file = $data['css_file'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $sort_order = $data['sort_order'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE page_css
    SET
        css_key = ?,
        css_file = ?,
        enabled = ?,
        sort_order = ?
    WHERE page_css_uuid = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssss",
            $css_key,
            $css_file,
            $enabled,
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

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM page_css WHERE page_css_uuid = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
