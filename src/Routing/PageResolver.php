<?php

declare(strict_types=1);

namespace CMS\Routing;

use mysqli;
use CMS\Core\CMSApp;
use RuntimeException;

final class PageResolver
{
    public static function resolve(mysqli $db, string $uri): array
    {
        // Sprache ausschließlich intern aus der Session übernehmen.
        $language = CMSApp::getLanguage();

        // Sprachpräfix aus der URL entfernen.
        // Die tatsächliche Sprache kommt weiterhin aus der Session.
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $slug = trim($path, '/');

        $slug = preg_replace(
            '#^(de|en|fr)(/|$)#i',
            '',
            $slug
        );

        $slug = trim($slug, '/');

        if ($slug === '') {
            $slug = 'startseite';
        }

        // Seite und Plugin-Metadaten gemeinsam laden
        $sql = "
            SELECT
                p.page_uuid,
                p.name,
                p.context,
                p.enabled,
                p.auth_visibility,
                p.required_permission_id,
                p.nav_id,
                p.page_css_id,
                pc.idx,
                pc.fk_page_uuid,
                pc.plugin_content_uuid,
                pl.plugin_uuid AS resolved_plugin_uuid,
                pl.plugin_key,
                pl.handler_class,
                pl.module,
                pl.ordner_type,
                pl.path_twig,
                pl.table_name
            FROM page p
            LEFT JOIN page_config pc
                ON pc.fk_page_uuid = p.page_uuid
            LEFT JOIN plugin pl
                ON pl.plugin_uuid = pc.fk_plugin_uuid
                AND pl.is_active = 1
            WHERE p.slug = ?
              AND p.enabled = 1
            ORDER BY pc.idx ASC
        ";

        $stmt = $db->prepare($sql);
        $stmt->bind_param('s', $slug);
        $stmt->execute();

        $result = $stmt->get_result();

        $pageMeta = null;
        $plugins = [];

        while ($row = $result->fetch_assoc()) {

            if ($pageMeta === null) {
                $pageMeta = [
                    'page_uuid' => $row['page_uuid'],
                    'name' => $row['name'],
                    'context' => $row['context'],
                    'enabled' => $row['enabled'],
                    'auth_visibility' => $row['auth_visibility'],
                    'required_permission_id' => $row['required_permission_id'],
                    'nav_id' => $row['nav_id'],
                    'page_css_id' => $row['page_css_id'],
                ];
            }

            if ($row['resolved_plugin_uuid'] !== null) {
                $plugins[] = [
                    'idx' => (int) $row['idx'],
                    'fk_page_uuid' => $row['fk_page_uuid'],
                    'plugin_content_uuid' => $row['plugin_content_uuid'],
                    'plugin_uuid' => $row['resolved_plugin_uuid'],
                    'plugin_key' => $row['plugin_key'],
                    'handler_class' => $row['handler_class'],
                    'module' => $row['module'],
                    'ordner_type' => $row['ordner_type'],
                    'path_twig' => $row['path_twig'],
                    'table_name' => $row['table_name'],
                ];
            }
        }

        $stmt->close();

        if ($pageMeta === null) {
            throw new RuntimeException('Seite nicht gefunden');
        }

        return [
            'page_uuid' => $pageMeta['page_uuid'],
            'meta' => $pageMeta,
            'plugins' => $plugins,
            'language' => $language,
        ];
    }
}
