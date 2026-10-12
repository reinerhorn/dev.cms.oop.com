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

            $db = CMSApp::getDb();

            $twig->addGlobal('csrf', $_SESSION['_csrf'] ?? '');

            // 1) Sprache bestimmen
            $language = self::detectLanguageFromRequest($db)
                ?? CMSApp::getLanguage();

            // 2) Page-Metadaten laden
            $stmt = $db->prepare(
                "SELECT
                    p.page_uuid,
                    p.fk_context_placeholder,
                    p.enabled,
                    p.auth_visibility,
                    p.nav_id,
                    p.page_css_id,
                    n.context_id
                FROM page p
                LEFT JOIN navigation n
                    ON n.fk_page_uuid = p.page_uuid
                WHERE p.page_uuid = ?
                LIMIT 1"
            );

            $stmt->bind_param('s', $pageId);
            $stmt->execute();
            $pageMeta = $stmt->get_result()?->fetch_assoc();
            $stmt->close();

            if (!$pageMeta || (int) $pageMeta['enabled'] !== 1) {
                throw new RuntimeException(
                    'Seite nicht gefunden oder deaktiviert'
                );
            }

            // 3) Zugriffsprüfung
            $roleId = $_SESSION['role_id'] ?? 'guest-role-000';

            CMSApp::getAccessResolver()->assertPageAccess(
                $pageMeta,
                $roleId
            );

            $pageContext = trim((string) ($pageMeta['fk_context_placeholder'] ?? ''));

            if ($pageContext === '') {
                throw new RuntimeException('Page-Context fehlt');
            }

            $pageContext = trim((string) ($pageMeta['fk_context_placeholder'] ?? ''));
            $navId       = trim((string) ($pageMeta['nav_id'] ?? ''));

            if ($pageContext === '' || $navId === '') {
                throw new \RuntimeException(
                    'Seitenkontext oder nav_id fehlt in den Seitendaten.'
                );
            }

            // 4) Navigationskontext aus dem Seitenkontext ableiten
            $navigationContext = match ($pageContext) {
                'backend'       => 'admin',
                'frontend'      => 'frontend',
                'frontend-auth' => 'frontend',
                'frontend-shop' => 'frontend-shop',
                default         => $pageContext,
            };

            // 5) Layout laden
            $layoutController = new LayoutController(
                $language,
                $roleId,
                $navId,
                $navigationContext
            );


            $layout = $layoutController->getLayout();

            // 5) Content laden und rendern
            $contentController = new ContentController($db, $language);
            $pagePayload = $contentController->getPageContent($pageId);

            $contentData = $pagePayload['content_data'] ?? [];

            $contentRenderer = new \CMS\Core\Controller\Layout\ContentRenderer(
                $twig
            );

            $contentHtml = $contentRenderer->render(
                $contentData,
                [
                    'language'    => $language,
                    'form_result' => $_SESSION['form_result'] ?? null,
                    'csrf'        => $_SESSION['_csrf'] ?? '',
                    'form_values' => $_SESSION['form_values'] ?? [],
                ]
            );

            // 6) View-Daten zusammenstellen
            $viewData = [
                'body_class'  => 'context-' . $pageContext,
                'role_id'     => $roleId,
                'language'    => $language,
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

                'content' => $contentHtml,

                'page_css_id' => $pageMeta['page_css_id'] ?? null,
                'asset_path' => self::getAssetPath(),
                'css_files' => self::getCssFiles(
                    $db,
                    (string) $pageMeta['page_uuid']
                ),
                'js_files' => self::getJsFiles(
                    $pageMeta['page_css_id'] ?? null
                ),
                'languages' => self::loadLanguages($db),
                'js_vars' => [],
            ];

            unset($_SESSION['form_result']);

            return $twig->render('layout/base.twig', $viewData);
        } catch (ForbiddenException $e) {
            http_response_code(403);
            return $twig->render('errors/403.twig');
        } catch (RuntimeException $e) {
            http_response_code(404);
            error_log('CMSAppFrontend: ' . $e->getMessage());
            return $twig->render('errors/404.twig');
        }
    }

    private static function detectLanguageFromRequest(
        \mysqli $db
    ): ?string {
        $parts = explode(
            '/',
            trim($_SERVER['REQUEST_URI'] ?? '', '/')
        );

        $lang = $parts[0] ?? null;

        if (!$lang) {
            return null;
        }

        $stmt = $db->prepare("
            SELECT id
            FROM trans_language
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->bind_param('s', $lang);
        $stmt->execute();

        $ok = $stmt->get_result()?->num_rows > 0;

        $stmt->close();

        return $ok ? $lang : null;
    }

    private static function getAssetPath(): string
    {
        $https = (
            !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off'
        );

        $proto = $https ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

        return $proto . '://' . $host;
    }

    private static function getCssFiles(
        \mysqli $db,
        string $pageUuid
    ): array {
        $css = [
            'style.css',
            'language_selector.css',
        ];

        $stmt = $db->prepare("
            SELECT c.css_file
            FROM page_css_relation r
            JOIN page_css c
                ON c.page_css_uuid COLLATE utf8mb4_general_ci
                 = r.page_css_uuid COLLATE utf8mb4_general_ci
            WHERE r.page_uuid COLLATE utf8mb4_general_ci
                = ? COLLATE utf8mb4_general_ci
              AND c.enabled = 1
            ORDER BY r.sort_order, c.sort_order
        ");

        $stmt->bind_param('s', $pageUuid);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $file = trim((string) ($row['css_file'] ?? ''));

            if ($file !== '' && !in_array($file, $css, true)) {
                $css[] = $file;
            }
        }

        $stmt->close();

        return $css;
    }

    private static function getJsFiles(
        ?string $pageJsId = null
    ): array {
        $js = [
            'language_selector.js',
        ];

        if ($pageJsId) {
            $js[] = 'page-' . $pageJsId . '.js';
        }

        return $js;
    }

    private static function loadLanguages(\mysqli $db): array
    {
        $out = [];

        $res = $db->query("
            SELECT id, label, flag_path
            FROM trans_language
            ORDER BY label
        ");

        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $out[] = $row;
            }
        }

        return $out;
    }
}
