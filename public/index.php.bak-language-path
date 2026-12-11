<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/vendor/autoload.php';

use CMS\Core\CMSApp;
use CMS\Core\Environment;
use CMS\Controller\PageController;
use CMS\Routing\Router;
use CMS\Routing\PageResolver;
use CMS\Application\FormAction\FormActionDispatcher;
use Twig\Loader\FilesystemLoader;
use Twig\Environment as TwigEnvironment;
use Twig\Extension\DebugExtension;


// ---------------------------------------------------------
// 1. Fehlerbehandlung
// ---------------------------------------------------------

$appEnv = $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'development';
$isDebug = $appEnv !== 'production';

ini_set('display_errors', $isDebug ? '1' : '0');
ini_set('display_startup_errors', $isDebug ? '1' : '0');
error_reporting($isDebug ? E_ALL : 0);


// ---------------------------------------------------------
// 2. Environment und CMS initialisieren
// ---------------------------------------------------------

Environment::init();

CMSApp::init();


// ---------------------------------------------------------
// 3. Router
// ---------------------------------------------------------

Router::dispatch();

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$requestUri = parse_url(
    $_SERVER['REQUEST_URI'] ?? '/',
    PHP_URL_PATH
) ?: '/';

if (str_starts_with($requestUri, '/ajax/')) {
    exit;
}


// ---------------------------------------------------------
// 4. URL analysieren
// ---------------------------------------------------------

// Sprache ausschließlich intern aus der Session übernehmen.
$language = CMSApp::getLanguage();

// Sprachpräfix aus der URL entfernen.
// Die tatsächliche Sprache kommt weiterhin aus der Session.
$pageSlug = trim($requestUri, '/');

$pageSlug = preg_replace(
    '#^(de|en|fr)(/|$)#i',
    '',
    $pageSlug
);

$pageSlug = trim($pageSlug, '/');

if ($pageSlug === '') {
    $pageSlug = 'startseite';
}

$pageSlug = strtolower($pageSlug);


// ---------------------------------------------------------
// 5. Zentrale POST-Verarbeitung
// ---------------------------------------------------------

if (
    $requestMethod === 'POST'
    && $requestUri !== '/auth/logout'
) {
    error_log('POST REQUEST DETECTED');
    error_log('POST DATA: '.print_r($_POST, true));

    try {

        // Seite und ihre Plugin-Metadaten auflösen
        $resolved = PageResolver::resolve(
            CMSApp::getDb(),
            $requestUri
        );

        // Vollständige aufgelöste Daten übergeben
        $dispatcher = new FormActionDispatcher(
            CMSApp::getDb(),
            CMSApp::getAccessResolver()
        );
        error_log('RESOLVED DATA: '.print_r($resolved, true));
        $result = $dispatcher->dispatch($_POST, $resolved);

        // AJAX / JSON-Antwort ausgeben
        $isAjax =
            strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''))
            === 'xmlhttprequest'
            || str_contains(
                (string) ($_SERVER['HTTP_ACCEPT'] ?? ''),
                'application/json'
            );

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');

            echo json_encode(
                $result,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            exit;
        }

        exit;

    } catch (\Throwable $e) {

        error_log(
            'POST DISPATCH ERROR: '.$e->getMessage()
        );

        $_SESSION['form_result'] = [
            'success' => false,
            'message' => $e->getMessage(),
        ];

        header(
            'Location: '.($_SERVER['HTTP_REFERER'] ?? '/')
        );

        exit;
    }
}


// ---------------------------------------------------------
// 6. Twig einrichten
// ---------------------------------------------------------

$loader = new FilesystemLoader(
    dirname(__DIR__).'/src/Templates'
);

$twig = new TwigEnvironment($loader, [
    'cache' => $isDebug
        ? false
        : dirname(__DIR__).'/cache/twig',

    'debug' => $isDebug,
    'auto_reload' => true,
]);

if ($isDebug) {
    $twig->addExtension(new DebugExtension());
}


// ---------------------------------------------------------
// 7. Seite rendern
// ---------------------------------------------------------

$pageController = new PageController(
    $twig,
    CMSApp::getDb()
);

$pageController->handle(
    $language,
    $pageSlug
);
