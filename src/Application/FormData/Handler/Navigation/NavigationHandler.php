<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Navigation;

use CMS\Application\Interface\CrudHandlerInterface;

final class NavigationHandler implements CrudHandlerInterface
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
            ?? $postData['navigation__id']
            ?? $postData['navigation_load_id']
            ?? ''
        ));

        $data = [
            'parent_id' => $postData['navigation__parent_id'] ?? '',
            'is_container' => $postData['navigation__is_container'] ?? '',
            'position' => $postData['navigation__position'] ?? '',
            'fk_page_uuid' => $postData['navigation__fk_page_uuid'] ?? '',
            'seo_slug' => $postData['navigation__seo_slug'] ?? '',
            'translation_key' => $postData['navigation__translation_key'] ?? '',
            'sort_order' => $postData['navigation__sort_order'] ?? '',
            'enabled' => $postData['navigation__enabled'] ?? '',
            'nav_align' => $postData['navigation__nav_align'] ?? '',
            'context_id' => $postData['navigation__context_id'] ?? '',
            'required_permission_id' => $postData['navigation__required_permission_id'] ?? '',
            'auth_visibility' => $postData['navigation__auth_visibility'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'Navigation gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Navigation aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Navigation gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM navigation WHERE nav_uuid = ?"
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

        $parent_id = $data['parent_id'] ?? '';
        $is_container = $data['is_container'] ?? '';
        $position = $data['position'] ?? '';
        $fk_page_uuid = $data['fk_page_uuid'] ?? '';
        $seo_slug = $data['seo_slug'] ?? '';
        $translation_key = $data['translation_key'] ?? '';
        $sort_order = $data['sort_order'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $nav_align = $data['nav_align'] ?? '';
        $context_id = $data['context_id'] ?? '';
        $required_permission_id = $data['required_permission_id'] ?? '';
        $auth_visibility = $data['auth_visibility'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO navigation (
        nav_uuid,
        parent_id,
        is_container,
        position,
        fk_page_uuid,
        seo_slug,
        translation_key,
        sort_order,
        enabled,
        nav_align,
        context_id,
        required_permission_id,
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
            $parent_id,
            $is_container,
            $position,
            $fk_page_uuid,
            $seo_slug,
            $translation_key,
            $sort_order,
            $enabled,
            $nav_align,
            $context_id,
            $required_permission_id,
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
        $parent_id = $data['parent_id'] ?? '';
        $is_container = $data['is_container'] ?? '';
        $position = $data['position'] ?? '';
        $fk_page_uuid = $data['fk_page_uuid'] ?? '';
        $seo_slug = $data['seo_slug'] ?? '';
        $translation_key = $data['translation_key'] ?? '';
        $sort_order = $data['sort_order'] ?? '';
        $enabled = $data['enabled'] ?? '';
        $nav_align = $data['nav_align'] ?? '';
        $context_id = $data['context_id'] ?? '';
        $required_permission_id = $data['required_permission_id'] ?? '';
        $auth_visibility = $data['auth_visibility'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE navigation
    SET
        parent_id = ?,
        is_container = ?,
        position = ?,
        fk_page_uuid = ?,
        seo_slug = ?,
        translation_key = ?,
        sort_order = ?,
        enabled = ?,
        nav_align = ?,
        context_id = ?,
        required_permission_id = ?,
        auth_visibility = ?
    WHERE nav_uuid = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssssssssssss",
            $parent_id,
            $is_container,
            $position,
            $fk_page_uuid,
            $seo_slug,
            $translation_key,
            $sort_order,
            $enabled,
            $nav_align,
            $context_id,
            $required_permission_id,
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
    DELETE FROM navigation
    WHERE nav_uuid = ?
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
