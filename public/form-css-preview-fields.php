<?php

declare(strict_types=1);

use CMS\Application\FormData\Generator\JsonFormGenerator;
use CMS\Application\FormData\Generator\FormCssGenerator;
use CMS\Core\CMSApp;
use CMS\Core\Environment;

require_once dirname(__DIR__).'/vendor/autoload.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=UTF-8');

function formCssPreviewResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

try {
    Environment::init();
    CMSApp::init();

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        formCssPreviewResponse(405, [
            'success' => false,
            'message' => 'Ungültige Anfrage.',
        ]);
    }

    $roleId = CMSApp::getRoleId();

    if (
        empty($_SESSION['user_id'])
        || ! str_starts_with($roleId, 'admin-')
    ) {
        formCssPreviewResponse(403, [
            'success' => false,
            'message' => 'Keine Berechtigung für die Generator-Vorschau.',
        ]);
    }

    $table = trim((string) ($_GET['table'] ?? ''));

    if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)) {
        formCssPreviewResponse(400, [
            'success' => false,
            'message' => 'Ungültiger Tabellenname.',
        ]);
    }

    $inputOutputList = filter_var(
        $_GET['input_output_list'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    );
    $formHandler = trim((string) ($_GET['form_handler'] ?? 'entry'));

    $parts = preg_split('/[^a-zA-Z0-9]+/', $table) ?: [];
    $className = '';

    foreach ($parts as $part) {
        if ($part !== '') {
            $className .= ucfirst(strtolower($part));
        }
    }

    $generator = new JsonFormGenerator(CMSApp::getDb());
    $previewConfig = $generator->previewConfig([
        'table' => $table,
        'form_type' => 'entry',
        'form_handler' => $formHandler,
        'save_key' => $table,
        'input_output_list' => $inputOutputList,
        'handler' => [
            'ordner_type' => 'FormData',
            'module' => 'Handler\\'.$className,
            'handler_class' => $className.'Handler',
        ],
    ]);

    $cssConfig = [
        'table' => $table,
        'input_output_list' => $inputOutputList,
        'css_input_transparent' => filter_var(
            $_GET['css_input_transparent'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        ),
        'css_input_background' => (string) ($_GET['css_input_background'] ?? '#ffffff'),
        'css_input_text_color' => (string) ($_GET['css_input_text_color'] ?? '#1f2937'),
        'css_input_border_color' => (string) ($_GET['css_input_border_color'] ?? '#6b7280'),
        'css_input_radius' => $_GET['css_input_radius'] ?? 6,
        'css_select_background' => (string) ($_GET['css_select_background'] ?? '#ffffff'),
        'css_select_text_color' => (string) ($_GET['css_select_text_color'] ?? '#1f2937'),
        'css_select_border_color' => (string) ($_GET['css_select_border_color'] ?? '#6b7280'),
        'css_select_radius' => $_GET['css_select_radius'] ?? 6,
        'css_button_background' => (string) ($_GET['css_button_background'] ?? '#2563eb'),
        'css_button_text_color' => (string) ($_GET['css_button_text_color'] ?? '#ffffff'),
        'css_button_radius' => $_GET['css_button_radius'] ?? 6,
        'css_list_border_color' => (string) ($_GET['css_list_border_color'] ?? '#d1d5db'),
        'css_list_header_background' => (string) ($_GET['css_list_header_background'] ?? '#f3f4f6'),
        'css_list_header_text_color' => (string) ($_GET['css_list_header_text_color'] ?? '#1f2937'),
    ];
    $generatedCss = (new FormCssGenerator(CMSApp::getDb()))->previewCss($cssConfig);

    $fields = array_map(
        static function (array $field): array {
            $label = $field['label']['text']
                ?? $field['label']
                ?? $field['name'];
            $ui = $field['ui'] ?? [];

            return [
                'name' => (string) $field['name'],
                'label' => is_string($label) ? $label : (string) $field['name'],
                'ui' => [
                    'type' => (string) ($ui['type'] ?? 'text'),
                    'placeholder' => (string) ($ui['placeholder'] ?? ''),
                    'options' => is_array($ui['options'] ?? null)
                        ? $ui['options']
                        : [],
                ],
            ];
        },
        $previewConfig['fields']
    );

    formCssPreviewResponse(200, [
        'success' => true,
        'table' => $table,
        'input_output_list' => $inputOutputList,
        'fields' => $fields,
        'columns' => $previewConfig['ui']['record_list']['columns'] ?? [],
        'config' => $previewConfig,
        'css' => $generatedCss,
    ]);
} catch (Throwable $error) {
    error_log(
        'Form CSS preview failed: '.$error->getMessage()
    );

    formCssPreviewResponse(500, [
        'success' => false,
        'message' => 'Die Felder konnten nicht geladen werden.',
    ]);
}
