<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Footer;

use CMS\Application\Interface\CrudHandlerInterface;

final class FooterHandler implements CrudHandlerInterface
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
            ?? $postData['footer__id']
            ?? $postData['footer_load_id']
            ?? ''
        ));

        $data = [
            'link' => $postData['footer__link'] ?? '',
            'label' => $postData['footer__label'] ?? '',
            'version' => $postData['footer__version'] ?? '',
            'css' => $postData['footer__css'] ?? '',
            'context_id' => $postData['footer__context_id'] ?? '',
            'translation_key' => $postData['footer__translation_key'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'Footer gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Footer aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Footer gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM footer WHERE id = ?"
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

        $link = $data['link'] ?? '';
        $label = $data['label'] ?? '';
        $version = $data['version'] ?? '';
        $css = $data['css'] ?? '';
        $context_id = $data['context_id'] ?? '';
        $translation_key = $data['translation_key'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO footer (
        id,
        link,
        label,
        version,
        css,
        context_id,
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
            $link,
            $label,
            $version,
            $css,
            $context_id,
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
        $link = $data['link'] ?? '';
        $label = $data['label'] ?? '';
        $version = $data['version'] ?? '';
        $css = $data['css'] ?? '';
        $context_id = $data['context_id'] ?? '';
        $translation_key = $data['translation_key'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE footer
    SET
        link = ?,
        label = ?,
        version = ?,
        css = ?,
        context_id = ?,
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
            $link,
            $label,
            $version,
            $css,
            $context_id,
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
    DELETE FROM footer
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
