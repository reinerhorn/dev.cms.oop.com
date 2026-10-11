<?php
declare(strict_types=1);

namespace CMS\Repository\Navigation;

use mysqli;
use CMS\Application\Service\RoleService;

class Navigation
{
    private mysqli $db;
    private string $language;
    private string $fk_context_placeholder;
    private RoleService $roleService;
    private string $roleId;
    private string $navId;

    public function __construct(
        mysqli $db,
        ?string $language,
        string $context,
        RoleService $roleService,
        string $roleId,
        string $navId
    ) {
        $this->db       = $db;
        $this->language = $language ?: 'de';
        
        $this->fk_context_placeholder = $context;
        $this->roleService = $roleService;
        $this->roleId      = $roleId;
        $this->navId       = $navId;
    }

    private function debug(string $event, array $data = []): void
    {
        error_log('[NAV_DEBUG] ' . json_encode(
            array_merge([
                'event' => $event,
                'fk_context_placeholder' => $this->fk_context_placeholder,
                'navId' => $this->navId,
                'roleId' => $this->roleId,
                'language' => $this->language,
            ], $data),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    /**
     * Liefert komplette Navigation (inkl. Subnavigation)
     */
    public function getItems(): array
    {
        $this->debug('getItems.start');

        $items = [];

        // ---------------------------------------------
        // 1) Top-Level Navigation laden (parent_id IS NULL)
        // ---------------------------------------------

        $stmt = $this->db->prepare("
            SELECT
                n.nav_uuid,
                n.parent_id,
                n.fk_page_uuid,
                n.position,
                n.seo_slug,
                n.nav_align,
                n.sort_order,
                n.required_permission_id,
                n.auth_visibility,
                COALESCE(t_lang.label, t_de.label) AS label
            FROM navigation n
            LEFT JOIN translation t_lang
              ON t_lang.fk_translation_holder = n.fk_translation_placeholder
             AND t_lang.fk_language_id = ?
            LEFT JOIN translation t_de
              ON t_de.fk_translation_holder = n.fk_translation_placeholder
             AND t_de.fk_language_id = 'de'
            WHERE n.context_id IN (?, 'global')
              AND n.enabled = 1
              AND n.position = 'main'
              AND n.parent_id IS NULL
            ORDER BY n.sort_order ASC
        ");

        $stmt->bind_param('ss', $this->language, $this->fk_context_placeholder);
        $stmt->execute();
        $result = $stmt->get_result();
        $this->debug('getItems.sql_result', ['rowCount' => $result->num_rows]);

        while ($row = $result->fetch_assoc()) {
            $this->debug('getItems.row', [
                'label' => $row['label'] ?? null,
                'slug' => $row['seo_slug'] ?? null,
                'permission' => $row['required_permission_id'] ?? null,
                'visibility' => $row['auth_visibility'] ?? null,
            ]);

            if (!$this->isAuthVisible($row['auth_visibility'] ?? 'public')) {
                $this->debug('getItems.skip_visibility', ['slug' => $row['seo_slug'] ?? null]);
                continue;
            }

            // ⛔ Logout NIE für Gäste ausliefern
            if (
                ($row['required_permission_id'] ?? '') === 'perm-can-logout'
                && ($this->roleId === '' || $this->roleId === 'guest-role-000')
            ) {
                $this->debug('getItems.skip_logout_guest', ['slug' => $row['seo_slug'] ?? null]);
                continue;
            }

            $allowed = $this->isAllowed($row['required_permission_id']);
            $this->debug('getItems.permission_result', [
                'slug' => $row['seo_slug'] ?? null,
                'permission' => $row['required_permission_id'] ?? null,
                'allowed' => $allowed,
            ]);

            if ($allowed) {
                $items[] = $this->mapItem($row);
            }
        }

        $stmt->close();
        $this->debug('getItems.final', [
            'count' => count($items),
            'slugs' => array_column($items, 'url'),
        ]);

        // ---------------------------------------------
        // 2) Subnavigation anhängen
        // ---------------------------------------------
        foreach ($items as &$item) {
            $item['children'] = $this->getChildren($item['nav_uuid']);
        }
        unset($item);

        return $items;
    }

    /**
     * Lädt Subnavigation für einen Parent
     */
    private function getChildren(string $parentId): array
    {
        $children = [];

        $stmt = $this->db->prepare("
            SELECT
                n.nav_uuid,
                n.parent_id,
                n.position,
                n.seo_slug,
                n.nav_align,
                n.sort_order,
                n.required_permission_id,
                n.auth_visibility,
                COALESCE(t_lang.label, t_de.label) AS label
            FROM navigation n
            LEFT JOIN translation t_lang
              ON t_lang.fk_translation_holder = n.fk_translation_placeholder
             AND t_lang.fk_language_id = ?
            LEFT JOIN translation t_de
              ON t_de.fk_translation_holder = n.fk_translation_placeholder
             AND t_de.fk_language_id = 'de'
            WHERE n.context_id IN (?, 'global')
              AND n.enabled = 1
              AND n.parent_id = ?
            ORDER BY n.sort_order ASC
        ");

        $stmt->bind_param('sss', $this->language, $this->fk_context_placeholder, $parentId);

        $stmt->execute();
        $result = $stmt->get_result();
        $this->debug('getChildren.sql_result', [
            'parentId' => $parentId,
            'rowCount' => $result->num_rows,
        ]);

        while ($row = $result->fetch_assoc()) {
            $this->debug('getChildren.row', [
                'parentId' => $parentId,
                'label' => $row['label'] ?? null,
                'slug' => $row['seo_slug'] ?? null,
                'permission' => $row['required_permission_id'] ?? null,
                'visibility' => $row['auth_visibility'] ?? null,
            ]);

            if (!$this->isAuthVisible($row['auth_visibility'])) {
                $this->debug('getChildren.skip_visibility', ['slug' => $row['seo_slug'] ?? null]);
                continue;
            }

            $allowed = $this->isAllowed($row['required_permission_id']);
            $this->debug('getChildren.permission_result', [
                'slug' => $row['seo_slug'] ?? null,
                'permission' => $row['required_permission_id'] ?? null,
                'allowed' => $allowed,
            ]);
            if (!$allowed) {
                continue;
            }

            $item = $this->mapItem($row);

            // Rekursiv weitere Unterebenen laden
            $item['children'] = $this->getChildren($row['nav_uuid']);

            $children[] = $item;
        }

        $stmt->close();

        return $children;

    }

    /**
     * Normalisiert einen Navigationseintrag für Twig
     * Twig erwartet: title, url, align, children
     */
    private function mapItem(array $row): array
    {
        $slug = $row['seo_slug'] ?? '';

        return [
            'nav_uuid' => $row['nav_uuid'],

            // Twig-kompatibel
            'title' => $row['label'] ?? '',

            // URL mit Sprachprefix
            'url' => $slug !== ''
                ? '/' . $this->language . '/' . $slug
                : null,

            'align'    => $row['nav_align'] ?? 'left',
            'position' => $row['position'] ?? 'main',

            // Active-State (optional, später erweiterbar)
            'active' => false,

            'children' => [],
            'is_logout' => ($row['required_permission_id'] === 'perm-can-logout'),
        ];
    }

    private function isAllowed(?string $requiredPermissionId): bool
    {
        // Keine Permission definiert → immer sichtbar
        if ($requiredPermissionId === null || $requiredPermissionId === '') {
            return true;
        }

        // Explizit für Gäste freigegeben
        if ($requiredPermissionId === 'perm-view-guest') {
            return true;
        }

        // Logout: nur für eingeloggte Rollen mit Permission
        if ($requiredPermissionId === 'perm-can-logout') {
            if ($this->roleId === '' || $this->roleId === 'guest-role-000') {
                return false;
            }

            return $this->roleService->roleHasPermission(
                $this->roleId,
                'perm-can-logout'
            );
        }

        // Alle anderen Permissions: Rolle MUSS existieren
        if ($this->roleId === '' || $this->roleId === 'guest-role-000') {
            return false;
        }

        return $this->roleService->roleHasPermission(
            $this->roleId,
            $requiredPermissionId
        );
    }

    private function isAuthVisible(string $visibility): bool
    {
        return match ($visibility) {
            'public'    => true,
            'guest'     => ($this->roleId === '' || $this->roleId === 'guest-role-000'),
            'logged_in' => ($this->roleId !== '' && $this->roleId !== 'guest-role-000'),
            default     => false,
        };
    }
}