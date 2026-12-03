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

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $fk_page_uuid = (string) ($data['fk_page_uuid'] ?? '');

        if ($fk_page_uuid !== '') {
            $checkStmt = $this->db->prepare(
                'SELECT nav_uuid
                 FROM navigation
                 WHERE fk_page_uuid = ?
                 LIMIT 1'
            );

            if (! $checkStmt) {
                throw new \RuntimeException(
                    'NavigationHandler: Prepare der Page-Prüfung fehlgeschlagen: '
                    .$this->db->error
                );
            }

            $checkStmt->bind_param('s', $fk_page_uuid);

            if (! $checkStmt->execute()) {
                $error = $checkStmt->error;
                $checkStmt->close();

                throw new \RuntimeException(
                    'NavigationHandler: Page-Prüfung fehlgeschlagen: '
                    .$error
                );
            }

            $checkResult = $checkStmt->get_result();
            $existingNavigation = $checkResult
                ? $checkResult->fetch_assoc()
                : null;

            $checkStmt->close();

            if ($existingNavigation !== null) {
                throw new \RuntimeException(
                    'Für diese Page existiert bereits ein Navigationseintrag '
                    .'(nav_uuid: '.$existingNavigation['nav_uuid'].').'
                );
            }
        }

        $id = $this->uuid();

        $parent_id = $data['parent_id'] ?? '';
        $position = $data['position'] ?? '';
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
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssssssssssss",
            $id,
            $parent_id,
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
            "ssssssssssss",
            $parent_id,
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

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM navigation WHERE nav_uuid = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
