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

    public function getContent(array $plugins): array
    {
        return [
            'content_data' => $this->loadPluginsForPage($plugins),
        ];
    }

    public function getPageContent(array $plugins): array
    {
        return $this->getContent($plugins);
    }

    /**
     * Plugin-Daten anhand der vom PageResolver gelieferten Daten laden.
     */
    private function loadPluginsForPage(array $plugins): array
    {
        $blocks = [];

        foreach ($plugins as $row) {
            $pluginKey = strtolower(trim($row['plugin_key'] ?? ''));
            $uuid = $row['plugin_content_uuid'] ?? null;
            $idx = (int) ($row['idx'] ?? 0);

            if ($pluginKey === '') {
                error_log('ContentController: Plugin-Key fehlt.');
                continue;
            }

            $tableName = trim((string) ($row['table_name'] ?? ''));

            if ($tableName !== '' && empty($uuid)) {
                error_log(
                    "ContentController: UUID fehlt für Plugin {$pluginKey}."
                );
                continue;
            }

            $tableName = trim((string) ($row['table_name'] ?? ''));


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

            if (! class_exists($className)) {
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

            if (! is_array($block) || $block === []) {
                error_log(
                    "ContentController: Keine Daten für Plugin {$pluginKey}."
                );
                continue;
            }

            /*
             * Metadaten für das Frontend ergänzen.
             */
            $pathTwig = trim($row['path_twig'] ?? '', '/');

            if ($pathTwig === '') {
                error_log(
                    "ContentController: Twig-Pfad fehlt für Plugin {$pluginKey}."
                );
                continue;
            }

            $block['plugin_key'] = $pluginKey;
            $block['template'] = $pathTwig.'/'.$pluginKey.'.twig';
            $block['idx'] = $block['idx'] ?? $idx;



            /*
             * Formular-Konfiguration anhand der geladenen Daten ergänzen.
             */
            if (
                isset($block['fields'])
                || isset($block['form_id'])
                || (isset($block['config']) && is_array($block['config']))
            ) {
                if (
                    ! isset($block['config'])
                    || ! is_array($block['config'])
                ) {
                    $block['config'] = [];
                }

                if (! isset($block['config']['fields'])) {
                    $block['config']['fields'] = $block['fields'] ?? [];
                }

                if (! isset($block['config']['form_id'])) {
                    $block['config']['form_id'] = $block['form_id'] ?? null;
                }

                if (! isset($block['config']['method'])) {
                    $block['config']['method'] = $block['method'] ?? 'POST';
                }
            }

            /*
             * Externe Buttons für forms und shop laden.
             */
            if (in_array($pluginKey, ['forms', 'shop'], true)) {
                $formId = $block['form_id']
                    ?? $block['config']['form_id']
                    ?? null;

                $block['buttons'] = $formId
                    ? ButtonService::getByFormId($this->db, $formId)
                    : [];
            }

            error_log(
                'CONTENT FORM CLASS: '
                .print_r(
                    $block['config']['ui']['form_class'] ?? 'NICHT VORHANDEN',
                    true
                )
            );

            $blocks[] = $block;
        }

        /*
         * Plugin-Blöcke in der Reihenfolge der Seite zurückgeben.
         */
        usort(
            $blocks,
            static fn (array $a, array $b): int => ((int) ($a['idx'] ?? 0))
                <=>
                ((int) ($b['idx'] ?? 0))
        );

        return $blocks;
    }
}
