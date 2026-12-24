<?php

declare(strict_types=1);

namespace CMS\Application\Handler\Page;

use CMS\Application\Interface\CrudHandlerInterface;
use CMS\Core\Resolver\PageNavigationIdResolver;
use RuntimeException;

final class PageHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {
    }

    public function handle(array $postData, array $pageMeta = []): array
    {
        error_log('PAGE POST: '.print_r($postData, true));
        error_log('PAGE META: '.print_r($pageMeta, true));
        $action = (string) ($postData['action'] ?? '');

        $id = trim((string) (
            $postData['page_load_id'] ?? $postData['id'] ?? $postData['page_uuid'] ?? ''
        ));

        $data = [
            'slug' => $postData['page__slug'] ?? '',
            'name' => $postData['page__name'] ?? '',
            'required_permission_id' => $postData['page__required_permission_id'] ?? null,
            'page_css_id' => $postData['page__page_css_id'] ?? null,
            'translation_key' => $postData['page__translation_key'] ?? null,
            'meta_title' => $postData['page__meta_title'] ?? '',
            'meta_description' => $postData['page__meta_description'] ?? '',
            'enabled' => ! empty($postData['page__enabled']) ? 1 : 0,
            'sort_order' => (int) ($postData['page__sort_order'] ?? 0),
            'context' => $postData['page__context'] ?? 'frontend',
            'nav_id' => $postData['page__nav_id'] ?? 'generalNav',
            'auth_visibility' => $postData['page__auth_visibility'] ?? 'public',
        ];

        if (str_contains($action, 'delete')) {
            if ($id !== '') {
                $this->delete($id);
            }

            return [
                'success' => true,
                'message' => 'Seite gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Seite aktualisiert',
                'reset_form' => true,
                'form_id' => $postData['form_id'] ?? ''
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Seite gespeichert',
            'id' => $newId,
            'reset_form' => true,
            'form_id' => $postData['form_id'] ?? ''
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare("
            SELECT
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
                created_at,
                updated_at,
                context,
                nav_id,
                auth_visibility
            FROM page
            WHERE page_uuid = ?
            LIMIT 1
        ");

        if (! $stmt) {
            throw new RuntimeException(
                'Page load prepare fehlgeschlagen: '.$this->db->error
            );
        }

        $stmt->bind_param('s', $id);
        $stmt->execute();

        $result = $stmt->get_result();
        $page = $result ? $result->fetch_assoc() : [];

        $stmt->close();

        return $page ?: [];
    }

    public function save(array $data): string
    {
        $pageUuid = $this->uuid();

        $slug = $this->requiredString($data, 'slug');
        $name = $this->requiredString($data, 'name');

        $requiredPermissionId = $this->nullableString($data['required_permission_id'] ?? null);
        $pageCssId = $this->nullableString($data['page_css_id'] ?? null);
        $translationKey = $this->nullableString(
            $data['translation_key'] ?? null
        );

        $metaTitle = $this->nullableString($data['meta_title'] ?? null);
        $metaDescription = $this->nullableString($data['meta_description'] ?? null);

        $enabled = ! empty($data['enabled']) ? 1 : 0;
        $sortOrder = (int) ($data['sort_order'] ?? 0);

        $context = $this->nullableString($data['context'] ?? null) ?? 'frontend';
        $navId = PageNavigationIdResolver::resolve(
            $context,
            $pageCssId,
            $this->nullableString($data['nav_id'] ?? null)
        );

        error_log('PAGE CONTEXT VALUE: '.var_export($context, true));
        $authVisibility = $this->authVisibility(
            $data['auth_visibility'] ?? 'public'
        );

        $this->assertSlugAvailable($slug);

        $stmt = $this->db->prepare("
            INSERT INTO page
            (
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
            throw new RuntimeException(
                'Page save prepare fehlgeschlagen: '.$this->db->error
            );
        }

        $stmt->bind_param(
            'ssssssssiisss',
            $pageUuid,
            $slug,
            $name,
            $requiredPermissionId,
            $pageCssId,
            $translationKey,
            $metaTitle,
            $metaDescription,
            $enabled,
            $sortOrder,
            $context,
            $navId,
            $authVisibility
        );

        if (! $stmt->execute()) {
            throw new RuntimeException(
                'Seite konnte nicht gespeichert werden: '.$stmt->error
            );
        }

        $stmt->close();

        return $pageUuid;
    }

    public function update(string $id, array $data): bool
    {
        $slug = $this->requiredString($data, 'slug');
        $name = $this->requiredString($data, 'name');

        $requiredPermissionId = $this->nullableString($data['required_permission_id'] ?? null);
        $pageCssId = $this->nullableString($data['page_css_id'] ?? null);
        $translationKey = $this->nullableString(
            $data['translation_key'] ?? null
        );

        $metaTitle = $this->nullableString($data['meta_title'] ?? null);
        $metaDescription = $this->nullableString($data['meta_description'] ?? null);

        $enabled = ! empty($data['enabled']) ? 1 : 0;
        $sortOrder = (int) ($data['sort_order'] ?? 0);

        $context = $this->nullableString($data['context'] ?? null) ?? 'frontend';
        $navId = PageNavigationIdResolver::resolve(
            $context,
            $pageCssId,
            $this->nullableString($data['nav_id'] ?? null)
        );

        $authVisibility = $this->authVisibility(
            $data['auth_visibility'] ?? 'public'
        );

        $this->assertSlugAvailable($slug, $id);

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
            throw new RuntimeException(
                'Page update prepare fehlgeschlagen: '.$this->db->error
            );
        }

        $stmt->bind_param(
            'sssssssiissss',
            $slug,
            $name,
            $requiredPermissionId,
            $pageCssId,
            $translationKey,
            $metaTitle,
            $metaDescription,
            $enabled,
            $sortOrder,
            $context,
            $navId,
            $authVisibility,
            $id
        );

        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM page
            WHERE page_uuid = ?
        ");

        if (! $stmt) {
            throw new RuntimeException(
                'Page delete prepare fehlgeschlagen: '.$this->db->error
            );
        }

        $stmt->bind_param('s', $id);

        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }

    private function requiredString(array $data, string $key): string
    {
        $value = trim((string) ($data[$key] ?? ''));

        if ($value === '') {
            throw new RuntimeException(
                'Pflichtfeld fehlt: '.$key
            );
        }

        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function authVisibility(mixed $value): string
    {
        $value = trim((string) $value);

        $allowed = [
            'public',
            'guest',
            'logged_in',
        ];

        if (! in_array($value, $allowed, true)) {
            throw new RuntimeException(
                'Ungültiger Wert für auth_visibility: '.$value
            );
        }

        return $value;
    }

    private function assertSlugAvailable(string $slug, ?string $currentPageUuid = null): void
    {
        if ($currentPageUuid === null) {
            $stmt = $this->db->prepare("
                SELECT page_uuid
                FROM page
                WHERE slug = ?
                LIMIT 1
            ");

            if (! $stmt) {
                throw new RuntimeException(
                    'Slug-Prüfung prepare fehlgeschlagen: '.$this->db->error
                );
            }

            $stmt->bind_param('s', $slug);
        } else {
            $stmt = $this->db->prepare("
                SELECT page_uuid
                FROM page
                WHERE slug = ?
                  AND page_uuid != ?
                LIMIT 1
            ");

            if (! $stmt) {
                throw new RuntimeException(
                    'Slug-Prüfung prepare fehlgeschlagen: '.$this->db->error
                );
            }

            $stmt->bind_param('ss', $slug, $currentPageUuid);
        }

        $stmt->execute();

        $result = $stmt->get_result();
        $exists = $result && $result->fetch_assoc();

        $stmt->close();

        if ($exists) {
            throw new RuntimeException(
                'Der Slug "'.$slug.'" wird bereits von einer anderen Seite verwendet.'
            );
        }
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
