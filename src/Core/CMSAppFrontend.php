<?php

declare(strict_types=1);

namespace CMS\Core;

use RuntimeException;
use mysqli;
use Twig\Environment;
use CMS\Security\Exception\ForbiddenException;
use CMS\Core\Controller\Layout\LayoutController;
use CMS\Core\Controller\Layout\ContentController;

final class CMSAppFrontend
{
    public static function render(
        Environment $twig,
        array $resolved
    ): string {

        $pageId = $resolved['page_uuid'];
        $pageMeta = $resolved['meta'];
        $plugins = $resolved['plugins'];
        $language = $resolved['language'];
        error_log('RESOLVED PAGE: ' . print_r($resolved, true));
        try {
            error_log(
                'CMSAppFrontend::render CALLED FOR PAGE: '
                    . $resolved['meta']['page_uuid'] ?? 'unknown'
            );

            // HTTP-Cache verhindern.
            header(
                'Cache-Control: no-store, no-cache, must-revalidate'
            );
            header('Pragma: no-cache');

            // 1. Datenbank laden.
            $db = CMSApp::getDb();

            // 2. CSRF-Token für Twig bereitstellen.
            $twig->addGlobal(
                'csrf',
                $_SESSION['_csrf'] ?? ''
            );

            // 3. Sprache zentral bestimmen.
            $language = self::detectLanguageFromRequest($db)
                ?? CMSApp::getLanguage();

            CMSApp::setLanguage($language);

            error_log('CENTRAL LANGUAGE: ' . CMSApp::getLanguage());

            // 3. Sprache bestimmen.
            /*       $language = self::detectLanguageFromRequest($db)
                ?? CMSApp::getLanguage()
                ?? 'de';*/

            if (
                ! $pageMeta
                || (int) $pageMeta['enabled'] !== 1
            ) {
                throw new RuntimeException(
                    'Seite nicht gefunden oder deaktiviert'
                );
            }

            // 5. Zugriffsberechtigung prüfen.
            $roleId = $_SESSION['role_id']
                ?? 'guest-role-000';

            CMSApp::getAccessResolver()->assertPageAccess(
                $pageMeta,
                $roleId
            );

            // 6. Seitenkontext bestimmen.
            $pageContext = trim(
                (string) ($pageMeta['context'] ?? '')
            );

            if ($pageContext === '') {
                throw new RuntimeException(
                    'Page-Context fehlt'
                );
            }

            // -------------------------------------------------
            // Besucher erfassen (ohne Admin und Backend)
            // -------------------------------------------------

            if (
                strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
                && !in_array($pageContext, ['admin', 'backend'], true)
            ) {
                $besucherTracker = new \CMS\Application\Besucher\BesucherTracker($db);
                $besucherTracker->track();
            }


            // Navigation passend zum Seitenkontext bestimmen.
            $navId = $pageContext === 'admin'
                ? 'adminNav'
                : ($pageMeta['nav_id'] ?? 'generalNav');


            // 7. Layout-Daten laden.
            $layoutController = new LayoutController(
                $language,
                $roleId,
                $navId,
                $pageContext
            );

            $layout = $layoutController->getLayout();

            // 8. Plugin-Daten laden.
            $contentController = new ContentController(
                $db,
                $language
            );

            $pagePayload = $contentController->getPageContent(
                $plugins
            );


            $contentData = $pagePayload['content_data'] ?? [];

            // Fach-Handler der geladenen Formulare in der Session bereitstellen.
            foreach ($contentData as $content) {

                if (! is_array($content)) {
                    continue;
                }

                $formId = trim((string) ($content['form_id'] ?? ''));

                if ($formId === '') {
                    continue;
                }

                $handlerMeta =
                    $content['form']['config']['entity']['handler'] ?? [];

                if (
                    empty($handlerMeta['ordner_type'])
                    || empty($handlerMeta['module'])
                    || empty($handlerMeta['handler_class'])
                ) {
                    continue;
                }

                $_SESSION['form_handlers'][$formId] = [
                    'ordner_type' => $handlerMeta['ordner_type'],
                    'module' => $handlerMeta['module'],
                    'handler_class' => $handlerMeta['handler_class'],
                ];

                error_log(
                    'FORM HANDLER SESSION: '
                        . $formId . ' => '
                        . print_r($handlerMeta, true)
                );
            }


            // Kontrolle der geladenen Plugin-Daten.
            error_log(
                'CONTENT DATA AN BASE.TWIG: '
                    . print_r($contentData, true)
            );

            // 9. Daten für base.twig zusammenstellen.
            $pageCssId = $pageMeta['page_css_id'] ?? null;

            // Dynamische CSS-Klasse aus dem Seitennamen erzeugen.
            $pageName = trim((string) ($pageMeta['name'] ?? ''));

            if (function_exists('iconv')) {
                $transliterated = iconv(
                    'UTF-8',
                    'ASCII//TRANSLIT//IGNORE',
                    $pageName
                );

                if ($transliterated !== false) {
                    $pageName = $transliterated;
                }
            }

            $pageClass = strtolower($pageName);
            $pageClass = preg_replace('/[^a-z0-9]+/', '-', $pageClass);
            $pageClass = trim($pageClass, '-');

            $viewData = [
                'body_class' => 'context-' . $pageContext,
                'page_class' => $pageClass,

                'role_id' => $roleId,

                'language' => $language,

                'form_result' => $_SESSION['form_result'] ?? null,

                'form_values' => $_SESSION['form_result']['form_values'] ?? [],

                'auth' => [
                    'logged_in' => ! empty($_SESSION['user_id']),
                    'user_id' => $_SESSION['user_id'] ?? null,
                    'role_id' => $roleId,
                ],

                'header' => $layout['header'] ?? [],

                'navigation' => $layout['navigation'] ?? [],

                'navId' => $layout['navId']
                    ?? ($pageMeta['nav_id'] ?? 'generalNav'),

                'footer' => $layout['footer'] ?? [],

                // Plugin-Daten unverändert an base.twig übergeben.
                'content_data' => $contentData,

                'page_css_id' => $pageCssId,

                'asset_path' => self::getAssetPath(),

                'css_files' => self::getCssFiles(
                    $db,
                    $pageId,
                    $pageContext,
                    (string) ($pageMeta['page_css_id'] ?? '')
                ),

                'js_files' => self::getJsFiles($db, $pageId, $pageCssId),

                'languages' => self::loadLanguages($db),

                'js_vars' => [],
            ];

            error_log(
                'VIEW FORM_RESULT: '
                    . print_r($viewData['form_result'], true)
            );

            // 10. Einmaliges Formularergebnis entfernen.
            unset($_SESSION['form_result']);

            // 11. Alle Daten einmal an base.twig übergeben.
            return $twig->render(
                'layout/base.twig',
                $viewData
            );
        } catch (ForbiddenException $e) {
            // Zugriff verweigert.
            http_response_code(403);

            return $twig->render('errors/403.twig');
        } catch (RuntimeException $e) {
            // Seite nicht gefunden oder ungültiger Seitenkontext.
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
        mysqli $db
    ): ?string {
        $parts = explode(
            '/',
            trim($_SERVER['REQUEST_URI'] ?? '', '/')
        );

        $language = $parts[0] ?? null;

        if (! $language) {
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
            ! empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off'
        );

        $protocol = $https ? 'https' : 'http';

        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return $protocol . '://' . $host;
    }

    /**
     * CSS-Dateien über page_css_relation und page_css laden.
     */
    private static function getCssFiles(
        mysqli $db,
        string $pageId,
        string $pageContext,
        string $contentId
    ): array {
        $css = [
            'style.css',
            'language_selector.css',
        ];

        // Gemeinsame CSS-Dateien anhand der vorhandenen page_css_id laden.
        if ($contentId !== '') {
            $cssKeys = [
                $contentId,
                $contentId . '-navi',
            ];

            $placeholders = implode(',', array_fill(0, count($cssKeys), '?'));
            $types = str_repeat('s', count($cssKeys));

            $globalStmt = $db->prepare(
                "SELECT css_file
                 FROM page_css
                 WHERE css_key IN ($placeholders)
                   AND enabled = 1
                 ORDER BY sort_order"
            );

            $globalStmt->bind_param($types, ...$cssKeys);
            $globalStmt->execute();

            $globalResult = $globalStmt->get_result();

            while ($row = $globalResult->fetch_assoc()) {
                $css[] = $row['css_file'];
            }

            $globalStmt->close();
        }

        $stmt = $db->prepare(
            "SELECT pc.css_file
             FROM page_css_relation AS pcr
             INNER JOIN page_css AS pc
                ON pc.page_css_uuid = pcr.page_css_uuid
             WHERE pcr.page_uuid = ?
               AND pc.enabled = 1
             ORDER BY pcr.sort_order, pc.sort_order"
        );

        $stmt->bind_param('s', $pageId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $css[] = $row['css_file'];
        }

        $stmt->close();

        return array_values(array_unique($css));
    }

    /**
     * JavaScript-Dateien bestimmen.
     */
    private static function getJsFiles(
        mysqli $db,
        string $pageId,
        ?string $pageJsId = null
    ): array {
        $js = [
            'language_selector.js'
        ];

        // Bisherige seitenbezogene JavaScript-Datei beibehalten
        if ($pageJsId) {
            $js[] = 'page-' . $pageJsId . '.js';
        }

        // JavaScript-Dateien aus der Datenbank laden
        $stmt = $db->prepare(
            "SELECT pj.js_file
         FROM page_js_relation AS pjr
         INNER JOIN page_js AS pj
            ON pj.page_js_uuid COLLATE utf8mb4_unicode_ci
             = pjr.page_js_uuid COLLATE utf8mb4_unicode_ci
         WHERE pjr.page_uuid COLLATE utf8mb4_unicode_ci
             = ? COLLATE utf8mb4_unicode_ci
           AND pj.enabled = 1
         ORDER BY pjr.sort_order, pj.sort_order"
        );

        $stmt->bind_param('s', $pageId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $js[] = $row['js_file'];
        }

        $stmt->close();

        return array_values(array_unique($js));
    }

    /**
     * Verfügbare Sprachen laden.
     */
    private static function loadLanguages(
        mysqli $db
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
