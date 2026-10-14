<?php

declare(strict_types=1);

namespace CMS\Core;

use RuntimeException;
use CMS\Security\Exception\ForbiddenException;
use Twig\Environment;
use CMS\Core\Controller\Layout\LayoutController;
use CMS\Core\Controller\Layout\ContentController;

final class CMSAppFrontend
{
    public static function render(Environment $twig, string $pageId): string
    {
        try {
            error_log('CMSAppFrontend::render CALLED FOR PAGE: ' . $pageId);

            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Pragma: no-cache');

            // 1. Datenbank laden
            $db = CMSApp::getDb();

            // 2. CSRF-Token an Twig übergeben
            $twig->addGlobal('csrf', $_SESSION['_csrf'] ?? '');

            // 3. Sprache bestimmen
            $language = self::detectLanguageFromRequest($db)
                ?? CMSApp::getLanguage()
                ?? 'de';

            // 4. Seiten-Metadaten laden
            $stmt = $db->prepare(
                "SELECT
                    page_uuid,
                    context,
                    enabled,
                    auth_visibility,
                    required_permission_id,
                    nav_id,
                    page_css_id
                 FROM page
                 WHERE page_uuid = ?
                 LIMIT 1"
            );

            $stmt->bind_param('s', $pageId);
            $stmt->execute();

            $pageMeta = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$pageMeta || (int) $pageMeta['enabled'] !== 1) {
                throw new RuntimeException(
                    'Seite nicht gefunden oder deaktiviert'
                );
            }

            // 5. Zugriffsprüfung
            $roleId = $_SESSION['role_id'] ?? 'guest-role-000';

            CMSApp::getAccessResolver()->assertPageAccess(
                $pageMeta,
                $roleId
            );

            // 6. Seitenkontext bestimmen
            $pageContext = trim(
                (string) ($pageMeta['context'] ?? '')
            );

            if ($pageContext === '') {
                throw new RuntimeException('Page-Context fehlt');
            }

            $navId = $pageContext === 'backend'
                ? 'adminNav'
                : ($pageMeta['nav_id'] ?? 'generalNav');

            // 7. Layout-Daten laden
            $layoutController = new LayoutController(
                $language,
                $roleId,
                $navId,
                $pageContext
            );

            $layout = $layoutController->getLayout();

            // 8. Inhaltsdaten laden
            $contentController = new ContentController(
                $db,
                $language
            );

            $pagePayload = $contentController->getPageContent(
                $pageId
            );

            $contentData = $pagePayload['content_data'] ?? [];

            $content = '';

            foreach ($contentData as $block) {

                $pluginKey = $block['plugin_key'] ?? '';

                if ($pluginKey === '') {

                    continue;
                }

                $template = $pluginKey . '.twig';

                if (!$twig->getLoader()->exists($template)) {

                    error_log('Plugin-Template nicht gefunden: ' . $template);

                    continue;
                }
                error_log('PLUGIN KEY: ' . $pluginKey);

                error_log('GESUCHTES TEMPLATE: ' . $template);

                error_log(

                    'TEMPLATE EXISTIERT: '

                        . ($twig->getLoader()->exists($template) ? 'JA' : 'NEIN')

                );

                $content .= $twig->render($template, [

                    'block' => $block,

                ]);
            }

            error_log(
                'CONTENT DATA: ' . print_r($contentData, true)
            );

            // 9. Daten für base.twig zusammenstellen
            $pageCssId = $pageMeta['page_css_id'] ?? null;

            $viewData = [
                'body_class' => 'context-' . $pageContext,

                'role_id' => $roleId,

                'language' => $language,

                'form_result' => $_SESSION['form_result'] ?? null,

                'auth' => [
                    'logged_in' => !empty($_SESSION['user_id']),
                    'user_id'   => $_SESSION['user_id'] ?? null,
                    'role_id'   => $roleId,
                ],

                'header' => $layout['header'] ?? [],

                'navigation' => $layout['navigation'] ?? [],

                'navId' => $layout['navId']
                    ?? ($pageMeta['nav_id'] ?? 'generalNav'),

                'footer' => $layout['footer'] ?? [],

                // Inhaltsdaten direkt an Twig übergeben
                'content_data' => $contentData,

                'page_css_id' => $pageCssId,

                'asset_path' => self::getAssetPath(),

                'css_files' => self::getCssFiles($pageCssId),

                'js_files' => self::getJsFiles($pageCssId),

                'languages' => self::loadLanguages($db),

                'js_vars' => [],
            ];

            error_log(
                'VIEW FORM_RESULT: '
                    . print_r($viewData['form_result'], true)
            );

            // 10. Einmaliges Ergebnis nach der Übergabe entfernen
            unset($_SESSION['form_result']);

            // 11. Alle Daten an das Haupttemplate übergeben
            return $twig->render(
                'layout/base.twig',
                $viewData
            );
        } catch (ForbiddenException $e) {
            http_response_code(403);

            return $twig->render('errors/403.twig');
        } catch (RuntimeException $e) {
            error_log(
                'CMSAppFrontend RuntimeException: '
                    . $e->getMessage()
            );

            http_response_code(404);

            return $twig->render('errors/404.twig');
        }
    }

    /**
     * Sprache anhand der URL bestimmen.
     */
    private static function detectLanguageFromRequest(
        \mysqli $db
    ): ?string {
        $parts = explode(
            '/',
            trim($_SERVER['REQUEST_URI'] ?? '', '/')
        );

        $language = $parts[0] ?? null;

        if (!$language) {
            return null;
        }

        $stmt = $db->prepare(
            "SELECT id
             FROM trans_language
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->bind_param('s', $language);
        $stmt->execute();

        $result = $stmt->get_result();

        $exists = $result && $result->num_rows > 0;

        $stmt->close();

        return $exists ? $language : null;
    }

    /**
     * Basis-URL für Assets bestimmen.
     */
    private static function getAssetPath(): string
    {
        $https = (
            !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off'
        );

        $protocol = $https ? 'https' : 'http';

        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return $protocol . '://' . $host;
    }

    /**
     * CSS-Dateien bestimmen.
     */
    private static function getCssFiles(
        ?string $pageCssId = null
    ): array {
        $css = [
            'style.css',
            'language_selector.css',
            'navi.css',
        ];

        if ($pageCssId) {
            $css[] = 'page-' . $pageCssId . '.css';
        }

        return $css;
    }

    /**
     * JavaScript-Dateien bestimmen.
     */
    private static function getJsFiles(
        ?string $pageJsId = null
    ): array {
        $js = [
            'language_selector.js',
            'navigation.js',
        ];

        if ($pageJsId) {
            $js[] = 'page-' . $pageJsId . '.js';
        }

        return $js;
    }

    /**
     * Verfügbare Sprachen laden.
     */
    private static function loadLanguages(
        \mysqli $db
    ): array {
        $languages = [];

        $result = $db->query(
            "SELECT id, label, flag_path
             FROM trans_language
             ORDER BY label"
        );

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $languages[] = $row;
            }
        }

        return $languages;
    }
}
