<?php

declare(strict_types=1);


namespace CMS\Application\Handler\PageConfig;

use CMS\Application\Interface\CrudHandlerInterface;

final class PageConfigHandler implements CrudHandlerInterface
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
            ?? $postData['page_config__id']
            ?? $postData['page_config_load_id']
            ?? ''
        ));

        $data = [
            'idx' => $postData['page_config__idx'] ?? '',
            'fk_page_uuid' => $postData['page_config__fk_page_uuid'] ?? '',
            'fk_page_slug' => $postData['page_config__fk_page_slug'] ?? '',
            'fk_plugin_uuid' => $postData['page_config__fk_plugin_uuid'] ?? '',
            'plugin_content_uuid' => $postData['page_config__plugin_content_uuid'] ?? '',
            'content_label' => $postData['page_config__content_label'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PageConfig gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'PageConfig aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PageConfig gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM page_config WHERE page_config_uuid = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $idx = $data['idx'] ?? '';
        $fk_page_uuid = $data['fk_page_uuid'] ?? '';
        $fk_page_slug = $data['fk_page_slug'] ?? '';
        $fk_plugin_uuid = $data['fk_plugin_uuid'] ?? '';
        $plugin_content_uuid = $data['plugin_content_uuid'] ?? '';
        $content_label = $data['content_label'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO page_config (
        page_config_uuid,
        idx,
        fk_page_uuid,
        fk_page_slug,
        fk_plugin_uuid,
        plugin_content_uuid,
        content_label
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
            $idx,
            $fk_page_uuid,
            $fk_page_slug,
            $fk_plugin_uuid,
            $plugin_content_uuid,
            $content_label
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
        $idx = $data['idx'] ?? '';
        $fk_page_uuid = $data['fk_page_uuid'] ?? '';
        $fk_page_slug = $data['fk_page_slug'] ?? '';
        $fk_plugin_uuid = $data['fk_plugin_uuid'] ?? '';
        $plugin_content_uuid = $data['plugin_content_uuid'] ?? '';
        $content_label = $data['content_label'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE page_config
    SET
        idx = ?,
        fk_page_uuid = ?,
        fk_page_slug = ?,
        fk_plugin_uuid = ?,
        plugin_content_uuid = ?,
        content_label = ?
    WHERE page_config_uuid = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssss",
            $idx,
            $fk_page_uuid,
            $fk_page_slug,
            $fk_plugin_uuid,
            $plugin_content_uuid,
            $content_label,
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
            "DELETE FROM page_config WHERE page_config_uuid = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
