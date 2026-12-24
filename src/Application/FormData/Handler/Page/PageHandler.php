<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Page;

use CMS\Application\Interface\CrudHandlerInterface;
use CMS\Core\Resolver\PageNavigationIdResolver;

final class PageHandler implements CrudHandlerInterface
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
            ?? $postData['page__id']
            ?? $postData['page_load_id']
            ?? ''
        ));

        $data = [
            'slug' => $postData['page__slug'] ?? '',
            'name' => $postData['page__name'] ?? '',
            'required_permission_id' => $postData['page__required_permission_id'] ?? '',
            'page_css_id' => $postData['page__page_css_id'] ?? '',
            'translation_key' => $postData['page__translation_key'] ?? '',
            'meta_title' => $postData['page__meta_title'] ?? '',
            'meta_description' => $postData['page__meta_description'] ?? '',
            'enabled' => $postData['page__enabled'] ?? '',
            'sort_order' => $postData['page__sort_order'] ?? '',
            'context' => $postData['page__context'] ?? '',
            'nav_id' => $postData['page__nav_id'] ?? '',
            'auth_visibility' => $postData['page__auth_visibility'] ?? '',
        ];

        $data['nav_id'] = PageNavigationIdResolver::resolve(
            (string) $data['context'],
            (string) $data['page_css_id'],
            (string) $data['nav_id']
        );

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'Page gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Page aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Page gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM page WHERE page_uuid = ?"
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

        $slug = $data['slug'] ?? '';
        $name = $data['name'] ?? '';
        $required_permission_id = $data['required_permission_id'] ?? '';
        $page_css_id = $data['page_css_id'] ?? '';
        $translation_key = $data['translation_key'] ?? '';
        $meta_title = $data['meta_title'] ?? '';
        $meta_description = $data['meta_description'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $sort_order = $data['sort_order'] ?? '';
        $context = $data['context'] ?? '';
        $nav_id = $data['nav_id'] ?? '';
        $auth_visibility = $data['auth_visibility'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO page (
        page_uuid,
        slug,
        name,
        required_permission_id,
        page_css_id,
        translation_key,
        meta_title,
        meta_description,
        enabled,
        sort_order,
        context,
        nav_id,
        auth_visibility
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssssssssss",
            $id,
            $slug,
            $name,
            $required_permission_id,
            $page_css_id,
            $translation_key,
            $meta_title,
            $meta_description,
            $enabled,
            $sort_order,
            $context,
            $nav_id,
            $auth_visibility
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
        $slug = $data['slug'] ?? '';
        $name = $data['name'] ?? '';
        $required_permission_id = $data['required_permission_id'] ?? '';
        $page_css_id = $data['page_css_id'] ?? '';
        $translation_key = $data['translation_key'] ?? '';
        $meta_title = $data['meta_title'] ?? '';
        $meta_description = $data['meta_description'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $sort_order = $data['sort_order'] ?? '';
        $context = $data['context'] ?? '';
        $nav_id = $data['nav_id'] ?? '';
        $auth_visibility = $data['auth_visibility'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE page
    SET
        slug = ?,
        name = ?,
        required_permission_id = ?,
        page_css_id = ?,
        translation_key = ?,
        meta_title = ?,
        meta_description = ?,
        enabled = ?,
        sort_order = ?,
        context = ?,
        nav_id = ?,
        auth_visibility = ?
    WHERE page_uuid = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssssssssss",
            $slug,
            $name,
            $required_permission_id,
            $page_css_id,
            $translation_key,
            $meta_title,
            $meta_description,
            $enabled,
            $sort_order,
            $context,
            $nav_id,
            $auth_visibility,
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
    DELETE FROM page
    WHERE page_uuid = ?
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
