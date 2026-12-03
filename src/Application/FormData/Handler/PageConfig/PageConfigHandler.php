<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\PageConfig;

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
            'fk_page_uuid' => trim((string) (
                $postData['page_config__fk_page_uuid'] ?? ''
            )),
            'fk_page_slug' => $postData['page_config__fk_page_slug'] ?? '',
            'fk_plugin_uuid' => $postData['page_config__fk_plugin_uuid'] ?? '',
            'plugin_content_uuid' => $postData['page_config__plugin_content_uuid'] ?? '',
            'content_label' => trim((string) (
                $postData['page_config__content_label'] ?? ''
            )),
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PageConfig gelöscht'
            ];
        }

        // Speichern immer anhand von fk_page_uuid und content_label.
        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PageConfig gespeichert oder aktualisiert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM page_config WHERE page_config_uuid = ?"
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
        $pageUuid = trim((string) ($data['fk_page_uuid'] ?? ''));
        $contentLabel = trim((string) ($data['content_label'] ?? ''));

        $this->validateIdentity($pageUuid, $contentLabel);

        // Existiert das Label bereits auf dieser Seite?
        $existingId = $this->findByPageAndLabel(
            $pageUuid,
            $contentLabel
        );

        if ($existingId !== null) {
            $this->update($existingId, $data);

            return $existingId;
        }

        $id = $this->uuid();

        $idx = $data['idx'] ?? '';
        $fk_page_slug = $data['fk_page_slug'] ?? '';
        $fk_plugin_uuid = $data['fk_plugin_uuid'] ?? '';
        $plugin_content_uuid = $data['plugin_content_uuid'] ?? '';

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
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param(
            "sssssss",
            $id,
            $idx,
            $pageUuid,
            $fk_page_slug,
            $fk_plugin_uuid,
            $plugin_content_uuid,
            $contentLabel
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException($error);
        }

        $stmt->close();

        return $id;
    }

    public function update(string $id, array $data): bool
    {
        $pageUuid = trim((string) ($data['fk_page_uuid'] ?? ''));
        $contentLabel = trim((string) ($data['content_label'] ?? ''));

        $this->validateIdentity($pageUuid, $contentLabel);

        // Ein anderes Element derselben Seite darf das Label nicht verwenden.
        $this->assertLabelAvailable(
            $pageUuid,
            $contentLabel,
            $id
        );

        $idx = $data['idx'] ?? '';
        $fk_page_slug = $data['fk_page_slug'] ?? '';
        $fk_plugin_uuid = $data['fk_plugin_uuid'] ?? '';
        $plugin_content_uuid = $data['plugin_content_uuid'] ?? '';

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
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param(
            "sssssss",
            $idx,
            $pageUuid,
            $fk_page_slug,
            $fk_plugin_uuid,
            $plugin_content_uuid,
            $contentLabel,
            $id
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException($error);
        }

        $stmt->close();

        return true;
    }

    public function delete(string $id, array $data = []): bool
    {


        $stmt = $this->db->prepare("
    DELETE FROM page_config
    WHERE page_config_uuid = ?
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

    /**
     * Prüft die Identität eines PageConfig-Eintrags.
     */
    private function validateIdentity(
        string $pageUuid,
        string $contentLabel
    ): void {
        if ($pageUuid === '') {
            throw new \RuntimeException(
                'PageConfig: fk_page_uuid fehlt.'
            );
        }

        if ($contentLabel === '') {
            throw new \RuntimeException(
                'PageConfig: content_label fehlt.'
            );
        }
    }

    /**
     * Sucht einen Eintrag anhand von Seite und content_label.
     */
    private function findByPageAndLabel(
        string $pageUuid,
        string $contentLabel
    ): ?string {
        $stmt = $this->db->prepare("
            SELECT page_config_uuid
            FROM page_config
            WHERE fk_page_uuid = ?
              AND content_label = ?
            LIMIT 1
        ");

        if (! $stmt) {
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param("ss", $pageUuid, $contentLabel);

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException($error);
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row === null
            ? null
            : (string) $row['page_config_uuid'];
    }

    /**
     * Verhindert doppelte Labels innerhalb derselben Seite.
     */
    private function assertLabelAvailable(
        string $pageUuid,
        string $contentLabel,
        string $currentId
    ): void {
        $stmt = $this->db->prepare("
            SELECT page_config_uuid
            FROM page_config
            WHERE fk_page_uuid = ?
              AND content_label = ?
              AND page_config_uuid <> ?
            LIMIT 1
        ");

        if (! $stmt) {
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param(
            "sss",
            $pageUuid,
            $contentLabel,
            $currentId
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException($error);
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row !== null) {
            throw new \RuntimeException(
                sprintf(
                    'Das content_label "%s" existiert bereits auf dieser Seite.',
                    $contentLabel
                )
            );
        }
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
