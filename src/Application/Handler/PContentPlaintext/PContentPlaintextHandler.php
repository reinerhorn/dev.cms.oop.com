<?php

declare(strict_types=1);


namespace CMS\Application\Handler\PContentPlaintext;

use CMS\Application\Interface\CrudHandlerInterface;

final class PContentPlaintextHandler implements CrudHandlerInterface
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
            ?? $postData['p_content_plaintext__id']
            ?? $postData['p_content_plaintext_load_id']
            ?? ''
        ));

        $data = [
            'headline' => $postData['p_content_plaintext__headline'] ?? '',
            'text' => $postData['p_content_plaintext__text'] ?? '',
            'idx' => $postData['p_content_plaintext__idx'] ?? '',
            'label' => $postData['p_content_plaintext__label'] ?? '',
            'fk_language_id' => $postData['p_content_plaintext__fk_language_id'] ?? '',
            'image_path' => $postData['p_content_plaintext__image_path'] ?? '',
            'link' => $postData['p_content_plaintext__link'] ?? '',
            'image_description' => $postData['p_content_plaintext__image_description'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PContentPlaintext gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'PContentPlaintext aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PContentPlaintext gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM p_content_plaintext WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $headline = $data['headline'] ?? '';
        $text = $data['text'] ?? '';
        $idx = $data['idx'] ?? '';
        $label = $data['label'] ?? '';
        $fk_language_id = $data['fk_language_id'] ?? '';
        $image_path = $data['image_path'] ?? '';
        $link = $data['link'] ?? '';
        $image_description = $data['image_description'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO p_content_plaintext (
        id,
        headline,
        text,
        idx,
        label,
        fk_language_id,
        image_path,
        link,
        image_description
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssssss",
            $id,
            $headline,
            $text,
            $idx,
            $label,
            $fk_language_id,
            $image_path,
            $link,
            $image_description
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
        $text = $data['text'] ?? '';
        $idx = $data['idx'] ?? '';
        $label = $data['label'] ?? '';
        $fk_language_id = $data['fk_language_id'] ?? '';
        $image_path = $data['image_path'] ?? '';
        $link = $data['link'] ?? '';
        $image_description = $data['image_description'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE p_content_plaintext
    SET
        headline = ?,
        text = ?,
        idx = ?,
        label = ?,
        fk_language_id = ?,
        image_path = ?,
        link = ?,
        image_description = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssssss",
            $headline,
            $text,
            $idx,
            $label,
            $fk_language_id,
            $image_path,
            $link,
            $image_description,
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
            "DELETE FROM p_content_plaintext WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
