<?php

declare(strict_types=1);


namespace CMS\Application\FormData\Handler\LegalDocuments;

use CMS\Application\Interface\CrudHandlerInterface;

final class LegalDocumentsHandler implements CrudHandlerInterface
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
            ?? $postData['legal_documents__id']
            ?? $postData['legal_documents_load_id']
            ?? ''
        ));

        $data = [
            'type' => $postData['legal_documents__type'] ?? '',
            'version' => $postData['legal_documents__version'] ?? '',
            'title' => $postData['legal_documents__title'] ?? '',
            'page_id' => $postData['legal_documents__page_id'] ?? '',
            'is_active' => $postData['legal_documents__is_active'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'LegalDocuments gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'LegalDocuments aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'LegalDocuments gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM legal_documents WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $type = $data['type'] ?? '';
        $version = $data['version'] ?? '';
        $title = $data['title'] ?? '';
        $page_id = $data['page_id'] ?? '';
        $is_active = $data['is_active'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO legal_documents (
        id,
        type,
        version,
        title,
        page_id,
        is_active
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
            $type,
            $version,
            $title,
            $page_id,
            $is_active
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
        $type = $data['type'] ?? '';
        $version = $data['version'] ?? '';
        $title = $data['title'] ?? '';
        $page_id = $data['page_id'] ?? '';
        $is_active = $data['is_active'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE legal_documents
    SET
        type = ?,
        version = ?,
        title = ?,
        page_id = ?,
        is_active = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssssss",
            $type,
            $version,
            $title,
            $page_id,
            $is_active,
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
            "DELETE FROM legal_documents WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
