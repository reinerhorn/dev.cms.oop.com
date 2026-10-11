<?php

declare(strict_types=1);

namespace CMS\Core\Controller\Layout;

use mysqli;
use CMS\Application\Service\ButtonService;

class ContentController
{
    private mysqli $db;
    private string $language;

    public function __construct(mysqli $db, string $language)
    {
        $this->db = $db;
        $this->language = strtolower(substr($language, 0, 2));
    }

    public function getContent(?string $pageId): array
    {
        if (!$pageId) {
            return [
                'content_data' => [[
                    'plugin_key' => 'plaintext',
                    'idx' => 0,
                    'data' => [
                        'headline' => 'Fehler: Seite unbekannt',
                        'text' => '',
                        'lang' => $this->language,
                    ]
                ]]
            ];
        }

        return [
            'content_data' => $this->loadPluginsForPage($pageId)
        ];
    }

    public function getPageContent(?string $pageId): array
    {
        return $this->getContent($pageId);
    }

    private function loadPluginsForPage(string $pageId): array
    {
        $stmt = $this->db->prepare("
            SELECT 
                pc.idx,
                pc.plugin_content_uuid,
                p.plugin_key,
                p.handler_class,
                p.module,
                p.ordner_type
            FROM page_config pc
            JOIN plugin p 
                ON pc.fk_plugin_uuid = p.plugin_uuid
            WHERE pc.fk_page_uuid = ?
              AND p.is_active = 1
            ORDER BY pc.idx ASC
        ");

        $stmt->bind_param('s', $pageId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $blocks = [];

        foreach ($rows as $row) {

            $pluginKey = strtolower(trim($row['plugin_key'] ?? ''));
            $uuid      = $row['plugin_content_uuid'] ?? null;
            $idx       = (int)($row['idx'] ?? 0);

            $ordnerType = trim($row['ordner_type'] ?? '');
            $module     = trim($row['module'] ?? '');
            $class      = trim($row['handler_class'] ?? '');

            if ($pluginKey === '' || $ordnerType === '' || $module === '' || $class === '') {
                error_log("Incomplete plugin metadata for plugin_key: {$pluginKey}");
                continue;
            }

   if (

            $pluginKey === '' ||

            $ordnerType === '' ||

            $module === '' ||

            $class === ''

        ) {

            error_log(

                "Incomplete plugin metadata: " . print_r([

                    'plugin_key'  => $pluginKey,

                    'ordner_type' => $ordnerType,

                    'module'      => $module,

                    'handler_class' => $class,

                ], true)

            );

            continue;

        }


            $className = "\\CMS\\{$ordnerType}\\{$module}\\{$class}";

            if (!class_exists($className)) {
                error_log("Missing plugin class for {$pluginKey}: {$className}");
                continue;
            }


            if (!$class || !class_exists($className)) {
                error_log("Missing plugin class: {$className}");
                continue;
            }

            $block = null;

            if ($uuid && method_exists($className, 'loadContentByLanguage')) {
                $block = $className::loadContentByLanguage(
                    $this->db,
                    $uuid,
                    $this->language
                );
            } elseif ($uuid && method_exists($className, 'loadByUuid')) {
                $block = $className::loadByUuid(
                    $this->db,
                    $uuid,
                    $this->language
                );
            } elseif (!$uuid && method_exists($className, 'loadByPage')) {
                $block = $className::loadByPage(
                    $this->db,
                    $pageId,
                    $this->language
                );
            }

            if (!$block) {
                error_log("Plugin returned empty block: {$pluginKey}");
                continue;
            }

            // ✔ nur Meta-Daten setzen

            // Plugin-Metadaten verbindlich aus der Datenbank übernehmen
            $block['plugin_key'] = $pluginKey;
            $block['ordner_type'] = trim($row['ordner_type'] ?? '');
            $block['module'] = $module;
            $block['handler_class'] = $class;
            $block['idx'] = $idx;



            // ---------------------------------
            // FORM COMPATIBILITY + BUTTON RESOLVER
            // ---------------------------------
            if ($pluginKey === 'forms') {

                // ---------------------------------
                // BACKWARD COMPATIBILITY
                // alte Twig/API Struktur wiederherstellen
                // ---------------------------------
                if (!isset($block['config']) || !is_array($block['config'])) {

                    $block['config'] = [
                        'fields' => $block['fields'] ?? [],
                        'form_id' => $block['form_id'] ?? null,
                        'method' => $block['method'] ?? 'POST',
                    ];
                }

                // Falls fields fehlen → aus flat Struktur übernehmen
                if (!isset($block['config']['fields'])) {
                    $block['config']['fields'] = $block['fields'] ?? [];
                }

                // Falls form_id fehlt
                if (!isset($block['config']['form_id'])) {
                    $block['config']['form_id'] = $block['form_id'] ?? null;
                }

                // Falls method fehlt
                if (!isset($block['config']['method'])) {
                    $block['config']['method'] = $block['method'] ?? 'POST';
                }

                $formId = $block['form_id']
                    ?? $block['config']['form_id']
                    ?? null;

                error_log('FORM BUTTON RESOLVER FORM_ID: ' . ($formId ?? 'NULL'));

                if ($formId) {

                    $buttons = ButtonService::getByFormId(
                        $this->db,
                        $formId
                    );

                    error_log('FORM BUTTONS FOUND: ' . count($buttons));

                    $block['buttons'] = $buttons;
                }
            }

            if ($pluginKey === 'forms') {
                error_log('CONTENT CONTROLLER FORMS: ' . print_r([
                    'ordner_type' => $block['ordner_type'] ?? null,
                    'module' => $block['module'] ?? null,
                    'handler_class' => $block['handler_class'] ?? null,
                    'plugin_key' => $block['plugin_key'] ?? null,
                    'plugin_content_uuid' => $uuid,
                    'form_id' => $block['form_id'] ?? ($block['config']['form_id'] ?? null),
                ], true));
            }

            $blocks[] = $block;
        }

        usort($blocks, fn($a, $b) => ($a['idx'] ?? 0) <=> ($b['idx'] ?? 0));

        return $blocks;
    }
}
