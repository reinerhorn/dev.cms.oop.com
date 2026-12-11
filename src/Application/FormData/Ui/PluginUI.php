<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Ui;

use CMS\Application\Interface\HandlerInterface;
use mysqli;
use JsonException;

class PluginUI implements HandlerInterface
{
    public static function loadByUuid(
        mysqli $db,
        string $pluginContentUuid,
        string $language
    ): array {
        $stmt = $db->prepare("
            SELECT headline, config_json, language_id
            FROM content_ui
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            error_log('PluginUI: SELECT konnte nicht vorbereitet werden: '.$db->error);
            return [];
        }

        $stmt->bind_param('s', $pluginContentUuid);

        if (!$stmt->execute()) {
            error_log('PluginUI: SELECT fehlgeschlagen: '.$stmt->error);
            $stmt->close();
            return [];
        }

        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if (!$row) {
            error_log('PluginUI: Datensatz nicht gefunden: '.$pluginContentUuid);
            return [];
        }

        if (($row['language_id'] ?? '') !== $language) {
            error_log(
                'PluginUI: Sprache stimmt nicht überein. Erwartet: '.$language
            );
            return [];
        }

        try {
            $uiConfig = json_decode(
                (string) $row['config_json'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            error_log('PluginUI: Ungültiges JSON: '.$e->getMessage());
            return [];
        }

        if (!is_array($uiConfig)) {
            error_log('PluginUI: UI-Konfiguration ist kein Array.');
            return [];
        }

        self::injectCssFileContent($db, $uiConfig);

        return [
            'headline' => $row['headline'] ?? '',
            'ui_config' => $uiConfig,
            'language_id' => $row['language_id'] ?? $language,
        ];
    }

    /**
     * Befüllt die CSS-Dateiauswahl und lädt die ausgewählte Datei.
     */
    private static function injectCssFileContent(
        mysqli $db,
        array &$uiConfig
    ): void {
        try {
            // Ausschließlich physische CSS-Dateien auflisten.
            $files = self::listCssFiles();

            $options = [];

            foreach ($files as $file) {
                $options[] = [
                    'value' => $file,
                    'label' => $file,
                ];
            }

            // Das Select bleibt vollständig dateibasiert.
            self::setElementOptions(
                $uiConfig,
                'filename',
                $options
            );

            // Separate Datenbankzuordnung für die Vorschau.
            $uiConfig['css_preview_pages'] = self::loadCssPreviewPages(
                $db,
                $files
            );

            $filename = self::findElementValue(
                $uiConfig,
                'filename'
            );

            if ($filename === null || trim($filename) === '') {
                return;
            }

            if (!in_array($filename, $files, true)) {
                error_log(
                    'PluginUI: Ausgewählte CSS-Datei ist nicht verfügbar: '
                    . $filename
                );
                return;
            }

            // Physische CSS-Datei lesen.
            $cssContent = self::readCssFile($filename);

            self::setElementValue(
                $uiConfig,
                'css_content',
                $cssContent
            );

        } catch (\Throwable $e) {
            error_log(
                'PluginUI: CSS-Dateien konnten nicht geladen werden: '
                . $e->getMessage()
            );
        }
    }

    /**
     * Ermittelt die Vorschauseiten über die tatsächliche
     * Datenbankbeziehung zwischen CSS-Datei und Seite.
     *
     * page_css.css_file
     *   -> page_css.page_css_uuid
     *   -> page_css_relation.page_css_uuid
     *   -> page_css_relation.page_uuid
     *   -> page.page_uuid
     *   -> page.slug
     */
    private static function loadCssPreviewPages(
        mysqli $db,
        array $files
    ): array {
        if (empty($files)) {
            return [];
        }

        $placeholders = implode(
            ',',
            array_fill(0, count($files), '?')
        );

        $sql = "
            SELECT
                pc.css_file,
                p.page_uuid,
                COALESCE(
                    NULLIF(p.name, ''),
                    NULLIF(p.slug, ''),
                    p.page_uuid
                ) AS page_label
            FROM page_css AS pc
            INNER JOIN page_css_relation AS pcr
                ON pcr.page_css_uuid COLLATE utf8mb4_unicode_ci
                 = pc.page_css_uuid COLLATE utf8mb4_unicode_ci
            INNER JOIN page AS p
                ON p.page_uuid COLLATE utf8mb4_unicode_ci
                 = pcr.page_uuid COLLATE utf8mb4_unicode_ci
            WHERE pc.css_file IN ($placeholders)
              AND pc.enabled = 1
              AND p.enabled = 1
            ORDER BY
                pc.css_file,
                pcr.sort_order,
                p.sort_order,
                p.name,
                p.page_uuid
        ";

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            throw new \RuntimeException(
                'CSS-Seitenzuordnung konnte nicht vorbereitet werden: '
                . $db->error
            );
        }

        $types = str_repeat('s', count($files));
        $params = [$types];

        foreach ($files as $index => $file) {
            $params[] = &$files[$index];
        }

        call_user_func_array(
            [$stmt, 'bind_param'],
            $params
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException(
                'CSS-Seitenzuordnung fehlgeschlagen: ' . $error
            );
        }

        $result = $stmt->get_result();
        $previewPages = [];

        while ($row = $result->fetch_assoc()) {
            $filename = (string) $row['css_file'];
            $pageUuid = (string) $row['page_uuid'];

            if ($filename === '' || $pageUuid === '') {
                continue;
            }

            if (!isset($previewPages[$filename])) {
                $previewPages[$filename] = [];
            }

            // Dieselbe Seite pro CSS-Datei nur einmal übernehmen.
            $alreadyAdded = false;

            foreach ($previewPages[$filename] as $existingPage) {
                if ($existingPage['page_uuid'] === $pageUuid) {
                    $alreadyAdded = true;
                    break;
                }
            }

            if ($alreadyAdded) {
                continue;
            }

            $previewPages[$filename][] = [
                'page_uuid' => $pageUuid,
                'label' => (string) $row['page_label']
            ];
        }

        $stmt->close();

        return $previewPages;
    }

    private static function listCssFiles(): array
    {
        $projectRoot = dirname(__DIR__, 4);
        $cssDirectory = realpath($projectRoot.'/public/assets/css');

        if ($cssDirectory === false) {
            throw new \RuntimeException('CSS-Verzeichnis nicht gefunden.');
        }

        $files = [];

        foreach (glob($cssDirectory.DIRECTORY_SEPARATOR.'*.css') ?: [] as $file) {
            if (is_link($file) || !is_file($file) || !is_readable($file)) {
                continue;
            }

            $files[] = basename($file);
        }

        sort($files, SORT_NATURAL | SORT_FLAG_CASE);

        return $files;
    }

    /**
     * Übergibt die Optionen an ein UI-Element.
     */
    private static function setElementOptions(
        array &$elements,
        string $name,
        array $options
    ): bool {
        foreach ($elements as &$element) {
            if (!is_array($element)) {
                continue;
            }

            if (($element['name'] ?? null) === $name) {
                $element['options'] = $options;
                unset($element);
                return true;
            }

            if (self::setElementOptions($element, $name, $options)) {
                unset($element);
                return true;
            }
        }

        unset($element);
        return false;
    }

    /**
     * Sucht ein UI-Element anhand seines name-Feldes.
     */
    private static function findElementValue(
        array $elements,
        string $name
    ): ?string {
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }

            if (($element['name'] ?? null) === $name) {
                return isset($element['value'])
                    ? (string) $element['value']
                    : null;
            }

            $value = self::findElementValue($element, $name);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Setzt den value eines UI-Elements anhand seines name-Feldes.
     */
    private static function setElementValue(
        array &$elements,
        string $name,
        string $value
    ): bool {
        foreach ($elements as &$element) {
            if (!is_array($element)) {
                continue;
            }

            if (($element['name'] ?? null) === $name) {
                $element['value'] = $value;
                unset($element);
                return true;
            }

            if (self::setElementValue($element, $name, $value)) {
                unset($element);
                return true;
            }
        }

        unset($element);
        return false;
    }

    /**
     * Liest ausschließlich CSS-Dateien aus public/assets/css.
     */
     
    public static function readCssFile(string $filename): string
    {
        $filename = trim($filename);

        if (
            $filename === ''
            || basename($filename) !== $filename
            || !preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9._-]*\.css$/', $filename)
        ) {
            throw new \RuntimeException('Ungültiger CSS-Dateiname: '.$filename);
        }

        $projectRoot = dirname(__DIR__, 4);
        $cssDirectory = realpath($projectRoot.'/public/assets/css');

        if ($cssDirectory === false) {
            throw new \RuntimeException('CSS-Verzeichnis nicht gefunden.');
        }

        $file = $cssDirectory.DIRECTORY_SEPARATOR.$filename;

        if (is_link($file)) {
            throw new \RuntimeException('Symbolische Links sind nicht erlaubt.');
        }

        $realFile = realpath($file);

        if (
            $realFile === false
            || dirname($realFile) !== $cssDirectory
            || !is_file($realFile)
            || !is_readable($realFile)
        ) {
            throw new \RuntimeException('CSS-Datei nicht gefunden oder nicht lesbar: '.$filename);
        }

        $content = file_get_contents($realFile);

        if ($content === false) {
            throw new \RuntimeException('CSS-Datei konnte nicht gelesen werden.');
        }

        return $content;
    }

    public static function loadByPage(
        mysqli $db,
        string $pageUuid,
        string $language
    ): array {
        return [];
    }
}
