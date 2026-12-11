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

        return [
            'headline' => $row['headline'] ?? '',
            'ui_config' => $uiConfig,
            'language_id' => $row['language_id'] ?? $language,
        ];
    }

    public static function loadByPage(
        mysqli $db,
        string $pageUuid,
        string $language
    ): array {
        return [];
    }
}
