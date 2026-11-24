<?php

declare(strict_types=1);

namespace CMS\Repository\Navigation;

use mysqli;
use CMS\Application\Service\RoleService;
use CMS\Application\Service\ButtonService;

class Navigation
{
    private mysqli $db;
    private string $language;
    private string $context;
    private RoleService $roleService;
    private string $roleId;

    public function __construct(
        mysqli $db,
        ?string $language,
        string $context,
        RoleService $roleService,
        string $roleId
    ) {
        $this->db       = $db;
        $this->language = $language ?: 'de';
        $this->context  = $context;
        $this->roleService = $roleService;
        $this->roleId      = $roleId;
    }


    /**
     * Ermittelt den Navigationskontext anhand von Seitenkontext und nav_id.
     */
    public static function resolveContext(
        mysqli $db,
        string $pageContext,
        string $navId
    ): string {
        $stmt = $db->prepare("
            SELECT navigation_context_id
            FROM navigation_context_mapping
            WHERE page_context = ?
              AND nav_id = ?
              AND is_active = 1
            LIMIT 1
        ");

        $stmt->bind_param('ss', $pageContext, $navId);
        $stmt->execute();

        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        $stmt->close();

        if (!$row) {
            throw new \RuntimeException(
                'Keine aktive Navigationszuordnung gefunden: '
                . $pageContext . ' / ' . $navId
            );
        }

        return (string) $row['navigation_context_id'];
    }

    /**
     * Liefert komplette Navigation (inkl. Subnavigation)
     */
    public function getItems(): array
    {
        $items = [];

        // ---------------------------------------------
        // 1) Top-Level Navigation laden (parent_id IS NULL)
        // ---------------------------------------------

        $stmt = $this->db->prepare("
            SELECT
                n.nav_uuid,
                n.is_container,
                n.translation_key,          
                n.fk_page_uuid,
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
              ON t_lang.fk_translation_holder = n.translation_key
             AND t_lang.fk_language_id = ?
            LEFT JOIN translation t_de
              ON t_de.fk_translation_holder = n.translation_key
             AND t_de.fk_language_id = 'de'
            WHERE n.context_id IN (?, 'global')
              AND n.enabled = 1
              AND n.position = 'main'
              AND n.parent_id IS NULL
            ORDER BY n.sort_order ASC
        ");

        error_log(
            'NAVIGATION DEBUG: language=' . $this->language .
                ', context=' . $this->context .
                ', roleId=' . $this->roleId
        );

        $stmt->bind_param('ss', $this->language, $this->context);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            if (!ButtonService::isVisible(
                $row['required_permission_id'] ?? null,
                $row['auth_visibility'] ?? 'public',
                $this->roleService,
                $this->roleId
            )) {
                continue;
            }

            $items[] = $this->mapItem($row);
        }

        $stmt->close();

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
                n.is_container,
                n.translation_key,             
                n.fk_page_uuid,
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
              ON t_lang.fk_translation_holder = n.translation_key
             AND t_lang.fk_language_id = ?
            LEFT JOIN translation t_de
              ON t_de.fk_translation_holder = n.translation_key
             AND t_de.fk_language_id = 'de'
            WHERE n.context_id IN (?, 'global')
              AND n.enabled = 1
              AND n.parent_id = ?
            ORDER BY n.sort_order ASC
        ");

        $stmt->bind_param('sss', $this->language, $this->context, $parentId);

        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            if (!ButtonService::isVisible(
                $row['required_permission_id'] ?? null,
                $row['auth_visibility'] ?? 'public',
                $this->roleService,
                $this->roleId
            )) {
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

        $button = null;
        if (!empty($row['translation_key'])) {
            $button = ButtonService::getByTranslationKey(
                $this->db,
                $row['translation_key']
            );
        }

        return [
            'nav_uuid' => $row['nav_uuid'],
            'is_container' => (bool) ($row['is_container'] ?? false),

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
            'is_logout' => (($button['action'] ?? '') === 'auth_logout'),
            'button' => $button,
        ];
    }
}
