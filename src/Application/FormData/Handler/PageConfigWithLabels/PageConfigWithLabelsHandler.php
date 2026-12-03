<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\PageConfigWithLabels;

use CMS\Application\Interface\CrudHandlerInterface;

final class PageConfigWithLabelsHandler implements CrudHandlerInterface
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
            ?? $postData['page_config_with_labels__id']
            ?? $postData['page_config_with_labels_load_id']
            ?? ''
        ));

        $data = [
            'page_config_uuid' => $postData['page_config_with_labels__page_config_uuid'] ?? '',
            'fk_page_uuid' => $postData['page_config_with_labels__fk_page_uuid'] ?? '',
            'page_label' => $postData['page_config_with_labels__page_label'] ?? '',
            'plugin_content_uuid' => $postData['page_config_with_labels__plugin_content_uuid'] ?? '',
            'plugin_content_display' => $postData['page_config_with_labels__plugin_content_display'] ?? '',
            'content_label' => $postData['page_config_with_labels__content_label'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PageConfigWithLabels gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'PageConfigWithLabels aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PageConfigWithLabels gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM page_config_with_labels WHERE id = ?"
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

        $page_config_uuid = $data['page_config_uuid'] ?? '';
        $fk_page_uuid = $data['fk_page_uuid'] ?? '';
        $page_label = $data['page_label'] ?? '';
        $plugin_content_uuid = $data['plugin_content_uuid'] ?? '';
        $plugin_content_display = $data['plugin_content_display'] ?? '';
        $content_label = $data['content_label'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO page_config_with_labels (
        page_config_uuid,
        fk_page_uuid,
        page_label,
        plugin_content_uuid,
        plugin_content_display,
        content_label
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
            $page_config_uuid,
            $fk_page_uuid,
            $page_label,
            $plugin_content_uuid,
            $plugin_content_display,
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
        $page_config_uuid = $data['page_config_uuid'] ?? '';
        $fk_page_uuid = $data['fk_page_uuid'] ?? '';
        $page_label = $data['page_label'] ?? '';
        $plugin_content_uuid = $data['plugin_content_uuid'] ?? '';
        $plugin_content_display = $data['plugin_content_display'] ?? '';
        $content_label = $data['content_label'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE page_config_with_labels
    SET
        page_config_uuid = ?,
        fk_page_uuid = ?,
        page_label = ?,
        plugin_content_uuid = ?,
        plugin_content_display = ?,
        content_label = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssss",
            $page_config_uuid,
            $fk_page_uuid,
            $page_label,
            $plugin_content_uuid,
            $plugin_content_display,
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

    public function delete(string $id, array $data = []): bool
    {


        $stmt = $this->db->prepare("
    DELETE FROM page_config_with_labels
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
