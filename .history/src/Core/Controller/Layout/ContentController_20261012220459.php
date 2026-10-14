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

    /**
     * Seiteninhalt laden und an das Frontend übergeben.
     */
    public function getContent(?string $pageId): array
    {
        if (!$pageId) {
            return [
                'content_data' => [
                    [
                        'plugin_key' => 'plaintext',
                        'template' => 'plaintext.twig',
                        'idx' => 0,
                        'data' => [
                            'headline' => 'Fehler: Seite unbekannt',
                            'text' => '',
                            'lang' => $this->language,
                        ],
                    ],
                ],
            ];
        }

        return [
            'content_data' => $this->loadPluginsForPage($pageId),
        ];
    }

    /**
     * Kompatibilitätsmethode für bestehende Aufrufe.
     */
    public function getPageContent(?string $pageId): array
    {
        return $this->getContent($pageId);
    }

    /**
     * Plugin-Daten einer Seite aus der Datenbank laden.
     */
    private function loadPluginsForPage(string $pageId): array
    {
        $sql = "
            SELECT
                pc.idx,
                pc.plugin_content_uuid,
                p.plugin_key,
                p.handler_class,
                p.module,
                p.ordner_type,
                p.path_twig
            FROM page_config pc
            INNER JOIN plugin p
                ON pc.fk_plugin_uuid = p.plugin_uuid
            WHERE pc.fk_page_uuid = ?
              AND p.is_active = 1
            ORDER BY pc.idx ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bind_param('s', $pageId);
        $stmt->execute();

        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $stmt->close();

        $blocks = [];

        foreach ($rows as $row) {
            $pluginKey = strtolower(trim($row['plugin_key'] ?? ''));
            $uuid = $row['plugin_content_uuid'] ?? null;
            $idx = (int)($row['idx'] ?? 0);

            if ($pluginKey === '') {
                error_log('ContentController: Plugin-Key fehlt.');
                continue;
            }

            if (empty($uuid)) {
                error_log(
                    "ContentController: UUID fehlt für Plugin {$pluginKey}."
                );
                continue;
            }

            $module = trim($row['module'] ?? '');
            $class = trim($row['handler_class'] ?? '');
            $ordnerType = trim($row['ordner_type'] ?? '');

            if ($module === '' || $class === '' || $ordnerType === '') {
                error_log(
                    "ContentController: Plugin-Konfiguration unvollständig: {$pluginKey}"
                );
                continue;
            }

            $className = "\\CMS\\Application\\{$ordnerType}\\{$module}\\{$class}";

            if (!class_exists($className)) {
                error_log(
                    "ContentController: Plugin-Klasse nicht gefunden: {$className}"
                );
                continue;
            }

            /*
             * Plugin-Daten laden.
             */
            $block = null;

            if (method_exists($className, 'loadContentByLanguage')) {
                $block = $className::loadContentByLanguage(
                    $this->db,
                    $uuid,
                    $this->language
                );
            } elseif (method_exists($className, 'loadByUuid')) {
                $block = $className::loadByUuid(
                    $this->db,
                    $uuid,
                    $this->language
                );
            }

            if (!is_array($block) || $block === []) {
                error_log(
                    "ContentController: Keine Daten für Plugin {$pluginKey}."
                );
                continue;
            }

            /*
             * Metadaten für das Frontend ergänzen.
             */


            $block['plugin_key'] = $block['plugin_key'] ?? $pluginKey;

            $template = trim($row['path_twig'] ?? '');

            if ($template === '') {

                error_log("ContentController: Twig-Pfad fehlt für Plugin {$pluginKey}.");

                continue;
            }

            $block['template'] = $template;

            $block['idx'] = $block['idx'] ?? $idx;

            $block['plugin_key'] = $block['plugin_key'] ?? $pluginKey;


            $pathTwig = trim($row['path_twig'] ?? '', '/');

            $pluginKey = trim($row['plugin_key'] ?? '');

            if ($pathTwig === '' || $pluginKey === '') {

                error_log('ContentController: path_twig oder plugin_key fehlt.');

                continue;
            }

            $block['template'] = $pathTwig . '/' . $pluginKey . '.twig';




            $block['idx'] = $block['idx'] ?? $idx;



            /*
             * Formular-Kompatibilität und Buttons.
             */
            if ($pluginKey === 'forms') {
                if (
                    !isset($block['config'])
                    || !is_array($block['config'])
                ) {
                    $block['config'] = [
                        'fields' => $block['fields'] ?? [],
                        'form_id' => $block['form_id'] ?? null,
                        'method' => $block['method'] ?? 'POST',
                    ];
                }

                if (!isset($block['config']['fields'])) {
                    $block['config']['fields'] = $block['fields'] ?? [];
                }

                if (!isset($block['config']['form_id'])) {
                    $block['config']['form_id'] =
                        $block['form_id'] ?? null;
                }

                if (!isset($block['config']['method'])) {
                    $block['config']['method'] =
                        $block['method'] ?? 'POST';
                }

                $formId = $block['form_id']
                    ?? $block['config']['form_id']
                    ?? null;

                if ($formId) {
                    $block['buttons'] = ButtonService::getByFormId(
                        $this->db,
                        $formId
                    );
                } else {
                    $block['buttons'] = [];
                }
            }

            $blocks[] = $block;
        }

        /*
         * Plugin-Blöcke in der Reihenfolge der Seite zurückgeben.
         */
        usort(
            $blocks,
            static fn(array $a, array $b): int => ((int)($a['idx'] ?? 0))
                <=>
                ((int)($b['idx'] ?? 0))
        );

        return $blocks;
    }
}
