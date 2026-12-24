<?php

declare(strict_types=1);

use CMS\Core\CMSApp;
use CMS\Core\Environment;
use CMS\Core\Controller\Layout\LayoutController;
use CMS\Core\Controller\Layout\ContentController;
use Twig\Environment as TwigEnvironment;
use Twig\Loader\FilesystemLoader;

require_once dirname(__DIR__) . '/vendor/autoload.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

function previewError(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');

    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8">';
    echo '<title>Seitenvorschau</title></head><body>';
    echo '<p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
    echo '</body></html>';
    exit;
}

try {
    Environment::init();
    CMSApp::init();

    /*
     * Die Vorschau ist ausschließlich für angemeldete Administratoren.
     * Sie läuft unabhängig vom normalen Seiten-Routing.
     */
    $roleId = CMSApp::getRoleId();

    if (
        empty($_SESSION['user_id'])
        || !str_starts_with($roleId, 'admin-')
    ) {
        previewError(403, 'Keine Berechtigung für die Seitenvorschau.');
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        previewError(405, 'Ungültige Anfrage.');
    }

    $pageUuid = trim((string)($_GET['page_uuid'] ?? ''));

    if (
        $pageUuid === ''
        || !preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i',
            $pageUuid
        )
    ) {
        previewError(400, 'Ungültige Seiten-ID.');
    }

    $db = CMSApp::getDb();
    $language = CMSApp::getLanguage();

    /*
     * Seite ausschließlich über page_uuid laden.
     * Es wird weder ein Slug noch ein URL-Pfad ausgewertet.
     */
    $stmt = $db->prepare(
        "SELECT
            page_uuid,
            name,
            context,
            enabled,
            auth_visibility,
            required_permission_id,
            nav_id,
            page_css_id
         FROM page
         WHERE page_uuid = ?
           AND enabled = 1
         LIMIT 1"
    );

    $stmt->bind_param('s', $pageUuid);
    $stmt->execute();

    $pageResult = $stmt->get_result();
    $pageMeta = $pageResult ? $pageResult->fetch_assoc() : null;

    $stmt->close();

    if (!$pageMeta) {
        previewError(404, 'Die ausgewählte Seite wurde nicht gefunden oder ist deaktiviert.');
    }

    /*
     * Plugin-Zuordnungen wie beim PageResolver laden,
     * aber direkt über die page_uuid.
     */
    $pluginStmt = $db->prepare(
        "SELECT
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
         FROM page_config pc
         LEFT JOIN plugin pl
            ON pl.plugin_uuid = pc.fk_plugin_uuid
            AND pl.is_active = 1
         WHERE pc.fk_page_uuid = ?
         ORDER BY pc.idx ASC"
    );

    $pluginStmt->bind_param('s', $pageUuid);
    $pluginStmt->execute();

    $pluginResult = $pluginStmt->get_result();
    $plugins = [];

    while ($row = $pluginResult->fetch_assoc()) {
        if ($row['resolved_plugin_uuid'] === null) {
            continue;
        }

        $plugins[] = [
            'idx' => (int)$row['idx'],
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

    $pluginStmt->close();

    $pageContext = trim((string)($pageMeta['context'] ?? ''));

    if ($pageContext === '') {
        previewError(500, 'Der Seitenkontext fehlt.');
    }

    $navId = trim((string)($pageMeta['nav_id'] ?? ''));

    if ($navId === '') {
        previewError(
            500,
            'Für die ausgewählte Seite ist keine Navigation (nav_id) hinterlegt.'
        );
    }

    /*
     * Vorhandene Layout- und Content-Controller verwenden.
     */
    $layoutController = new LayoutController(
        $language,
        $roleId,
        $navId,
        $pageContext
    );

    $layout = $layoutController->getLayout();

    /*
     * CSS-Vorschau:
     * Header und Footer richten sich nach dem ausgewählten
     * Vorschaukontext, nicht nach der angemeldeten Admin-Rolle.
     *
     * Die Navigation aus LayoutController bleibt unverändert.
     */
    $previewLayoutContext = match ($navId) {
        'memberNav' => 'member',
        'adminNav', 'backendNav' => 'admin',
        default => 'frontend',
    };

    $previewHeader =
        \CMS\Core\Controller\Layout\HeaderController::getHeaderData(
            $language,
            $previewLayoutContext
        );

    $previewFooter =
        \CMS\Core\Controller\Layout\FooterController::getFooterData(
            $language,
            $previewLayoutContext
        );

    $contentController = new ContentController(
        $db,
        $language
    );

    $pagePayload = $contentController->getPageContent($plugins);
    $contentData = $pagePayload['content_data'] ?? [];

    /*
     * Formular-Handler wie beim normalen Frontend bereitstellen.
     * Die Session-Ergebnisse werden dabei nicht gelöscht.
     */
    foreach ($contentData as $content) {
        if (!is_array($content)) {
            continue;
        }

        $formId = trim((string)($content['form_id'] ?? ''));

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
    }

    /* CSS-Dateien direkt aus der Seiten-ID und Navigation bestimmen. */
    $cssFiles = [
        'style.css',
        'language_selector.css',
    ];

    $pageCssId = strtolower(trim((string)($pageMeta['page_css_id'] ?? '')));
    $cssDirectory = dirname(__DIR__) . '/public/assets/css/';

    if ($pageCssId !== '') {
        $pageCssCandidates = [];

        if (preg_match('/^[a-z0-9_-][a-z0-9._-]*\.css$/i', $pageCssId)) {
            $pageCssCandidates[] = $pageCssId;
        } elseif (preg_match('/^[a-z0-9_-]+$/', $pageCssId)) {
            $specialCssFiles = [
                'agb' => 'page-agb-style.css',
                'css-editor' => 'css-editor.css',
                'impressum' => 'page-impressum-style.css',
                'kontakt' => 'page-kontakt-style.css',
                'log' => 'log.css',
                'presse' => 'page-presse-style.css',
                'startseite' => 'page-startseite-style.css',
            ];

            if (isset($specialCssFiles[$pageCssId])) {
                $pageCssCandidates[] = $specialCssFiles[$pageCssId];
            }

            $pageCssCandidates[] = $pageCssId . '.css';
            $pageCssCandidates[] = 'page-' . $pageCssId . '.css';
        }

        foreach ($pageCssCandidates as $cssFile) {
            if (is_file($cssDirectory . $cssFile)) {
                $cssFiles[] = $cssFile;
                break;
            }
        }
    }

    $normalizedNavId = strtolower(
        preg_replace('/([a-z])([A-Z])/', '$1-$2', $navId)
    );

    $navCssFile = match ($normalizedNavId) {
        'general-nav', 'generalnav' => 'page-navi.css',
        default => preg_match('/^[a-z0-9_-]+$/', $normalizedNavId)
            ? 'page-' . preg_replace('/-?nav$/', '-navi', $normalizedNavId) . '.css'
            : null,
    };

    if ($navCssFile !== null && is_file($cssDirectory . $navCssFile)) {
        $cssFiles[] = $navCssFile;
    }

    $cssFiles = array_values(array_unique($cssFiles));

    /*
     * JavaScript-Dateien wie beim normalen Frontend laden.
     */
    $jsFiles = ['language_selector.js'];

    if ($pageCssId) {
        $jsFiles[] = 'page-' . $pageCssId . '.js';
    }

    $jsStmt = $db->prepare(
        "SELECT pj.js_file
         FROM page_js_relation pjr
         INNER JOIN page_js pj
            ON pj.page_js_uuid COLLATE utf8mb4_unicode_ci
             = pjr.page_js_uuid COLLATE utf8mb4_unicode_ci
         WHERE pjr.page_uuid COLLATE utf8mb4_unicode_ci
             = ? COLLATE utf8mb4_unicode_ci
           AND pj.enabled = 1
         ORDER BY pjr.sort_order, pj.sort_order"
    );

    $jsStmt->bind_param('s', $pageUuid);
    $jsStmt->execute();

    $jsResult = $jsStmt->get_result();

    while ($row = $jsResult->fetch_assoc()) {
        $jsFiles[] = $row['js_file'];
    }

    $jsStmt->close();
    $jsFiles = array_values(array_unique($jsFiles));

    /*
     * Verfügbare Sprachen laden.
     */
    $languages = [];
    $languageResult = $db->query(
        "SELECT id, label, flag_path
         FROM trans_language
         ORDER BY label"
    );

    if ($languageResult) {
        while ($row = $languageResult->fetch_assoc()) {
            $languages[] = $row;
        }
    }

    /*
     * CSS-Klasse aus dem Seitennamen bilden.
     */
    $pageName = trim((string)($pageMeta['name'] ?? ''));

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

    /*
     * Eigenständige Twig-Umgebung mit denselben Templates.
     * CMSAppFrontend und der normale Router werden nicht aufgerufen.
     */
    $loader = new FilesystemLoader(
        dirname(__DIR__) . '/src/Templates'
    );

    $twig = new TwigEnvironment(
        $loader,
        [
            'cache' => false,
            'autoescape' => 'html',
        ]
    );

    $twig->addGlobal('csrf', $_SESSION['_csrf'] ?? '');
    $twig->addGlobal('session', $_SESSION);

    $viewData = [
        'meta' => [
            'title' => $pageName !== '' ? $pageName : 'Seitenvorschau',
            'description' => '',
            'keywords' => '',
        ],

        'body_class' => 'context-' . $pageContext,
        'page_class' => $pageClass,

        'role_id' => $roleId,
        'language' => $language,

        'form_result' => $_SESSION['form_result'] ?? null,
        'form_values' => $_SESSION['form_result']['form_values'] ?? [],

        'auth' => [
            'logged_in' => !empty($_SESSION['user_id']),
            'user_id' => $_SESSION['user_id'] ?? null,
            'role_id' => $roleId,
        ],

        'header' => $previewHeader,
        'navigation' => $layout['navigation'] ?? [],
        'navId' => $layout['navId'] ?? $navId,
        'footer' => $previewFooter,

        'content_data' => $contentData,

        'page_css_id' => $pageCssId,

        // base.twig ergänzt selbst /assets/css und /assets/js.
        'asset_path' => '',

        'css_files' => $cssFiles,
        'js_files' => $jsFiles,
        'languages' => $languages,
        'js_vars' => [],

        'sidebar' => [],
    ];

    header('Content-Type: text/html; charset=UTF-8');

    echo $twig->render(
        'layout/base.twig',
        $viewData
    );
} catch (Throwable $e) {
    error_log(
        'CSS PREVIEW ERROR: ' . $e->getMessage()
            . PHP_EOL . $e->getTraceAsString()
    );

    previewError(
        500,
        'Die Seitenvorschau konnte nicht erstellt werden. Details stehen im PHP-Fehlerprotokoll.'
    );
}
