<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// 🔥 Debug Settings
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
error_log('=== REQUEST START ===');
error_log('METHOD: ' . ($_SERVER['REQUEST_METHOD'] ?? 'NULL'));
error_log('POST: ' . print_r($_POST, true));
error_log('LOG TARGET: ' . ini_get('error_log'));
error_log('BOOTSTRAP OK');

use CMS\Core\CMSApp;
use CMS\Controller\PageController;
use CMS\Routing\Router;
use Twig\Loader\FilesystemLoader;
use Twig\Environment as TwigEnvironment;
use Twig\Extension\DebugExtension;
use CMS\Core\Environment;
use CMS\Application\FormAction\FormActionDispatcher;

// 🔥 ENV INIT DEBUG
error_log('AAA VOR ENV');
Environment::init();
error_log('BBB NACH ENV');

// 🔹 CMS init
CMSApp::init();

// 🚨 CENTRAL POST DISPATCH
if (
    ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) !== '/auth/logout'
    && !str_starts_with(
        parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '',
        '/ajax/'
    )
) {

    error_log('POST REQUEST DETECTED');
    error_log('RAW POST: ' . print_r($_POST, true));

    try {

        $dispatcher = new FormActionDispatcher(
            CMSApp::getDb(),
            CMSApp::getAccessResolver()
        );

        $result = $dispatcher->dispatch($_POST, []);

        if (
            !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
        ) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result);
            exit;
        }

        exit;

    } catch (\Throwable $e) {

        error_log('POST DISPATCH ERROR: ' . $e->getMessage());

        $_SESSION['form_result'] = [
            'success' => false,
            'message' => $e->getMessage(),
        ];

        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/'));
        exit;
    }
}

error_log('🔥 BEFORE ROUTER');
Router::dispatch();

if (str_starts_with($_SERVER['REQUEST_URI'], '/ajax/')) {
    exit;
}
error_log('🔥 AFTER ROUTER');

// 🔹 Debug Mode
$appEnv = $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'development';
$isDebug = $appEnv !== 'production';

ini_set('display_errors', $isDebug ? '1' : '0');
ini_set('display_startup_errors', $isDebug ? '1' : '0');
error_reporting($isDebug ? E_ALL : 0);

// 🔹 URL Analyse
$requestUri = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$parts = array_values(array_filter(explode('/', $requestUri)));

if (empty($parts)) {
    header('Location: /de/startseite');
    exit;
}

$language = $parts[0] ?? null;
$pageId   = $parts[1] ?? null;

if (!preg_match('/^[a-z]{2}$/', $language)) {
    $language = 'de';
}

if ($pageId !== null) {
    $pageId = strtolower($pageId);
}

CMSApp::setLanguage($language);

// 🔹 Twig Setup
$loader = new FilesystemLoader(dirname(__DIR__) . '/src/Templates');
$twig = new TwigEnvironment($loader, [
    'cache' => $isDebug ? false : dirname(__DIR__) . '/cache/twig',
    'debug' => $isDebug,
    'auto_reload' => true,
]);

if ($isDebug) {
    $twig->addExtension(new DebugExtension());
}

// 🔹 Render
$pageController = new PageController(
    $twig,
    CMSApp::getDb()
);

$pageController->handle($language, $pageId);