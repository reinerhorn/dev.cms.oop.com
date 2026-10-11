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
            $language = self::detectLanguageFromRequest($db) ?? CMSApp::getLanguage() ?? 'de';

            // 2) Page-Metadaten laden
            $stmt = $db->prepare("
                SELECT
                    page_uuid,
                    context,
                    enabled,
                    auth_visibility,
                    required_permission_id,
                    nav_id,
                    page_css_id,
                    meta_title,
                    meta_description,
                    meta_keywords
                    FROM page
                    WHERE page_uuid = ?
                LIMIT 1
            ");
            $stmt->bind_param('s', $pageId);
            $stmt->execute();
            $pageMeta = $stmt->get_result()?->fetch_assoc();
            $stmt->close();

            if (!$pageMeta || (int)$pageMeta['enabled'] !== 1) {
                throw new RuntimeException('Seite nicht gefunden oder deaktiviert');
            }

            // 3) Zugriffsprüfung
            $roleId = $_SESSION['role_id'] ?? 'guest-role-000';
            error_log('NAV DEBUG role_id: ' . $roleId);
            CMSApp::getAccessResolver()->assertPageAccess($pageMeta, $roleId);

            $pageContext = trim((string)($pageMeta['context'] ?? ''));
            if ($pageContext === '') {
                throw new RuntimeException('Page-Context fehlt');
            }


            $navId = trim((string)($pageMeta['nav_id'] ?? ''));

            if ($navId === '') {
                throw new RuntimeException('Navigation-ID fehlt');
            }

            $stmt = $db->prepare("
                SELECT context_id
                FROM navigation
                WHERE fk_page_uuid = ?
                AND enabled = 1
                 LIMIT 1
            ");

            $stmt->bind_param('s', $pageId);
            $stmt->execute();

            $navigationMeta = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $navigationContext = trim((string)($navigationMeta['context_id'] ?? ''));

            if ($navigationContext === '') {
                throw new RuntimeException('Navigation-Context fehlt');
            }

            // 4) Layout laden (Header, Navigation, Footer)
            $layoutController = new LayoutController(
                $language,
                $roleId,
                $navId,
                $navigationContext
            );
            $layout = $layoutController->getLayout();

            // 5) Content laden
            $contentController = new ContentController($db, $language);
            $pagePayload = $contentController->getPageContent($pageId);
            $contentData = $pagePayload['content_data'] ?? [];
            error_log('CONTENT DATA: ' . print_r($contentData, true));
            // 6) Content HTML bauen (modular, datengetrieben)
            $contentHtml = '';

            foreach ($contentData as $idx => $block) {

                if (!isset($block['plugin_key'])) {
                    error_log('Missing plugin_key at idx=' . $idx);
                    continue;
                }


                
                $pluginKey = strtolower(trim($block['plugin_key'] ?? ''));
                $ordnerType = strtolower(trim($block['ordner_type'] ?? ''));
                $module = ucfirst(strtolower(trim($block['module'] ?? '')));
                $class  = trim($block['handler_class'] ?? '');

                $className = "\\CMS\\{$ordnerType}\\{$module}\\{$class}";

                $template = $className . '/' . $pluginKey . '.twig';

                
                
                
                

                error_log('RENDER BLOCK: ' . $pluginKey);

                $contentHtml .= $twig->render($template, [
                    'block'       => $block,
                    'session'     => $_SESSION ?? [],
                    'form_result' => $_SESSION['form_result'] ?? null,
                    'form_values' => (
                        $_SESSION['generator_pending']['config']
                        ?? []
                    ),
                    'auth'        => [
                        'logged_in' => !empty($_SESSION['user_id']),
                        'user_id'   => $_SESSION['user_id'] ?? null,
                        'role_id'   => $_SESSION['role_id'] ?? 'guest-role-000',
                    ],
                ]);
            } // Ende foreach

            // Fallback nur für den Inhaltsbereich
            if (trim($contentHtml) === '') {
                $contentHtml = $twig->render('fallback.twig');
            }

            // 7) View-Daten zusammenstellen       

            // 7) View-Daten zusammenstellen
            error_log('SESSION FORM_RESULT BEFORE VIEW: ' . print_r($_SESSION['form_result'] ?? null, true));
            error_log('ASSET PAGE UUID: ' . var_export($pageMeta['page_uuid'] ?? null, true));
            $viewData = [
                'body_class'   => 'context-' . $pageContext,
                'page_context' => $pageContext,
                'role_id'      => $roleId,
                'language'     => $language,

                // Seitentitel und Meta-Angaben für base.twig

                'meta' => [
                    'title'       => $pageMeta['meta_title'] ?? 'Meine Seite',
                    'description' => $pageMeta['meta_description'] ?? 'Standardbeschreibung',
                    'keywords'    => $pageMeta['meta_keywords'] ?? 'CMS,OOP,PHP,Twig',
                ],

                'form_result'  => $_SESSION['form_result'] ?? null,
                'auth'         => [
                    'logged_in' => !empty($_SESSION['user_id']),
                    'user_id'   => $_SESSION['user_id'] ?? null,
                    'role_id'   => $roleId,
                ],
                'header'       => $layout['header'] ?? [],
                'navigation'   => $layout['navigation'] ?? [],
                'navId'        => $layout['navId'] ?? ($pageMeta['nav_id'] ?? 'generalNav'),
                'footer'       => $layout['footer'] ?? [],
                'content'      => $contentHtml,
                'page_css_id'  => $pageMeta['page_css_id'] ?? null,
                'asset_path'   => self::getAssetPath(),

                'css_files'    => self::getCssFiles($db, $pageMeta['page_uuid'] ?? null),
                'js_files'     => self::getJsFiles($pageMeta['page_css_id'] ?? null),
                'languages'    => self::loadLanguages($db),
                'js_vars'      => [],
            ];

            error_log('VIEW FORM_RESULT: ' . print_r($viewData['form_result'] ?? null, true));
            unset($_SESSION['form_result']);

            return $twig->render('layout/base.twig', $viewData);
        } catch (ForbiddenException $e) {
            http_response_code(403);
            return $twig->render('errors/403.twig');
        } catch (RuntimeException $e) {
            http_response_code(404);
            return $twig->render('errors/404.twig');
        }
    }

    public static function renderNavigationContent(
        Environment $twig,
        string $pageId
    ): string {
        try {
            $db = CMSApp::getDb();

            $language = self::detectLanguageFromRequest($db)
                ?? CMSApp::getLanguage()
                ?? 'de';

            try {
                $stmt = $db->prepare("
                    SELECT
                        page_uuid,
                        context,
                        enabled,
                        auth_visibility,
                        required_permission_id,
                        nav_id,
                        page_css_id
                    FROM page
                    WHERE page_uuid = ?
                    LIMIT 1
                ");

                if (!$stmt) {
                    throw new \RuntimeException(
                        'Page SELECT prepare fehlgeschlagen: ' . $db->error
                    );
                }

                if (!$stmt->bind_param('s', $pageId)) {
                    throw new \RuntimeException(
                        'Page SELECT bind_param fehlgeschlagen: ' . $stmt->error
                    );
                }

                if (!$stmt->execute()) {
                    throw new \RuntimeException(
                        'Page SELECT execute fehlgeschlagen: ' . $stmt->error
                    );
                }

                $pageMeta = $stmt->get_result()?->fetch_assoc();
                $stmt->close();

                if (!$pageMeta) {
                    throw new \RuntimeException(
                        'Keine Page gefunden für pageId=' . $pageId
                    );
                }
            } catch (\Throwable $e) {
                http_response_code(500);

                echo '<pre>';
                echo "PAGE-ABFRAGE FEHLER\n";
                echo 'pageId: ' . htmlspecialchars($pageId) . "\n";
                echo 'Fehler: ' . htmlspecialchars($e->getMessage()) . "\n";
                echo 'Datei: ' . htmlspecialchars($e->getFile()) . "\n";
                echo 'Zeile: ' . $e->getLine() . "\n";
                echo '</pre>';

                return '';
            }

            if (!$pageMeta || (int)$pageMeta['enabled'] !== 1) {
                throw new RuntimeException('Seite nicht gefunden oder deaktiviert');
            }

            $roleId = $_SESSION['role_id'] ?? 'guest-role-000';

            CMSApp::getAccessResolver()->assertPageAccess(
                $pageMeta,
                $roleId
            );

            $pageContext = trim((string)($pageMeta['context'] ?? ''));
            $navId = trim((string)($pageMeta['nav_id'] ?? ''));

            if ($pageContext === '' || $navId === '') {
                throw new RuntimeException('Seitenkontext oder Navigation-ID fehlt');
            }

            $stmt = $db->prepare("
                SELECT context_id
                FROM navigation
                WHERE fk_page_uuid = ?
                  AND enabled = 1
                LIMIT 1
            ");

            $stmt->bind_param('s', $pageId);
            $stmt->execute();

            $navigationMeta = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $navigationContext = trim(
                (string)($navigationMeta['context_id'] ?? '')
            );

            if ($navigationContext === '') {
                throw new RuntimeException('Navigation-Context fehlt');
            }

            $layoutController = new LayoutController(
                $language,
                $roleId,
                $navId,
                $navigationContext
            );

            $layout = $layoutController->getLayout();

            $contentController = new ContentController(
                $db,
                $language
            );

            $pagePayload = $contentController->getPageContent($pageId);
            $contentData = $pagePayload['content_data'] ?? [];

            $contentHtml = '';

            foreach ($contentData as $idx => $block) {

                if (!isset($block['plugin_key'])) {
                    error_log('Missing plugin_key at idx=' . $idx);
                    continue;
                }

                $pluginKey = strtolower(
                    trim($block['plugin_key'] ?? '')
                );

                $template = 'blocks/' . $pluginKey . '.twig';

                if (!$twig->getLoader()->exists($template)) {
                    error_log(
                        "Template not found for plugin_key '{$pluginKey}', fallback to plaintext"
                    );

                    $template = 'blocks/plaintext.twig';
                }

                $contentHtml .= $twig->render($template, [
                    'block'       => $block,
                    'session'     => $_SESSION ?? [],
                    'form_result' => $_SESSION['form_result'] ?? null,
                    'form_values' => (
                        $_SESSION['generator_pending']['config']
                        ?? []
                    ),
                    'auth'        => [
                        'logged_in' => !empty($_SESSION['user_id']),
                        'user_id'   => $_SESSION['user_id'] ?? null,
                        'role_id'   => $_SESSION['role_id'] ?? 'guest-role-000',
                    ],
                ]);
            }

            $navigationHtml = $twig->render(
                'partials/navigation.twig',
                [
                    'navigation'  => $layout['navigation'] ?? [],
                    'page_context' => $pageContext,
                    'navRole'     => $roleId,
                    'csrf'        => $_SESSION['_csrf'] ?? '',
                ]
            );

            return json_encode([
                'navigation' => $navigationHtml,
                'content'    => $contentHtml,
                'navId'      => $layout['navId'] ?? $navId,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (ForbiddenException $e) {
            http_response_code(403);

            return json_encode([
                'error' => '403'
            ]);
        } catch (RuntimeException $e) {
            http_response_code(404);

            return json_encode([
                'error' => '404'
            ]);
        }
    }

    private static function detectLanguageFromRequest(\mysqli $db): ?string
    {
        $parts = explode('/', trim($_SERVER['REQUEST_URI'] ?? '', '/'));
        $lang = $parts[0] ?? null;
        if (!$lang) return null;

        $stmt = $db->prepare("SELECT id FROM trans_language WHERE id = ? LIMIT 1");
        $stmt->bind_param('s', $lang);
        $stmt->execute();
        $ok = $stmt->get_result()?->num_rows > 0;
        $stmt->close();
        return $ok ? $lang : null;
    }

    private static function getAssetPath(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $proto = $https ? 'https' : 'http';
        $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $proto . '://' . $host;
    }

    private static function getCssFiles(\mysqli $db, ?string $pageUuid = null): array
    {
        $css = ['style.css', 'language_selector.css'];

        if (!$pageUuid) {
            return $css;
        }

        $stmt = $db->prepare("
            SELECT c.css_file
            FROM page_css_relation r
            JOIN page_css c ON c.page_css_uuid = r.page_css_uuid
            WHERE r.page_uuid = ?
              AND c.enabled = 1
            ORDER BY r.sort_order, c.sort_order, c.css_key
        ");

        if (!$stmt) {
            return $css;
        }

        $stmt->bind_param('s', $pageUuid);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $css[] = $row['css_file'];
        }

        $stmt->close();

        return $css;
    }

    private static function getJsFiles(?string $pageJsId = null): array
    {
        $js = [
            'language_selector.js',
            'page-navigation.js',
        ];

        if ($pageJsId) {
            $js[] = 'page-' . $pageJsId . '.js';

            if ($pageJsId === 'admin') {
                $js[] = 'navigation.js';
            }
        }

        return $js;
    }

    private static function loadLanguages(\mysqli $db): array
    {
        $out = [];
        $res = $db->query("SELECT id, label, flag_path FROM trans_language ORDER BY label");
        if ($res) while ($row = $res->fetch_assoc()) $out[] = $row;
        return $out;
    }
}
