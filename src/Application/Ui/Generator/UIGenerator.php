<?php

declare(strict_types=1);

namespace CMS\Application\Ui\Generator;

use InvalidArgumentException;
use mysqli;
use RuntimeException;

final class UIGenerator
{
    public function __construct(
        private mysqli $db
    ) {
    }

    /**
     * Erzeugt eine allgemeine UI-Konfiguration
     * und speichert sie in content_ui.
     *
     * Erwartete Eingaben:
     *
     * [
     *     'headline' => 'CSS Editor',
     *     'language_id' => 'de',
     *     'ui' => [
     *         'type' => 'interface',
     *         'sections' => []
     *     ]
     * ]
     */
    public function generate(array $config): array
    {
        $headline = trim(
            (string) ($config['headline'] ?? '')
        );

        if ($headline === '') {
            throw new InvalidArgumentException(
                'UIGenerator: Keine Überschrift angegeben.'
            );
        }

        if (mb_strlen($headline) > 255) {
            throw new InvalidArgumentException(
                'UIGenerator: Überschrift ist zu lang.'
            );
        }

        $languageId = trim(
            (string) ($config['language_id'] ?? 'de')
        );

        if (! preg_match('/^[a-zA-Z]{2}$/', $languageId)) {
            throw new InvalidArgumentException(
                'UIGenerator: Ungültige Sprachkennung.'
            );
        }

        $uiConfig = $config['ui'] ?? null;

        if (! is_array($uiConfig) || $uiConfig === []) {
            throw new InvalidArgumentException(
                'UIGenerator: Keine gültige UI-Konfiguration angegeben.'
            );
        }

        $configJson = json_encode(
            $uiConfig,
            JSON_PRETTY_PRINT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR
        );

        $contentUuid = $this->generateUuid();

        $stmt = $this->db->prepare(
            "
            INSERT INTO content_ui (
                id,
                headline,
                config_json,
                language_id
            )
            VALUES (?, ?, ?, ?)
            "
        );

        if (! $stmt) {
            throw new RuntimeException(
                'UIGenerator: INSERT konnte nicht vorbereitet werden: '.
                $this->db->error
            );
        }

        $stmt->bind_param(
            'ssss',
            $contentUuid,
            $headline,
            $configJson,
            $languageId
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'UIGenerator: UI konnte nicht gespeichert werden: '.
                $error
            );
        }

        $stmt->close();

        return [
            'success' => true,
            'content_uuid' => $contentUuid,
            'plugin_content_uuid' => $contentUuid,
            'headline' => $headline,
            'language_id' => $languageId,
            'config_json' => $configJson,
        ];
    }

    /**
     * Erzeugt eine UUID im RFC-4122-Format.
     */
    private function generateUuid(): string
    {
        $data = random_bytes(16);

        $data[6] = chr(
            (ord($data[6]) & 0x0f) | 0x40
        );

        $data[8] = chr(
            (ord($data[8]) & 0x3f) | 0x80
        );

        return vsprintf(
            '%s%s-%s-%s-%s-%s%s%s',
            str_split(bin2hex($data), 4)
        );
    }
}
