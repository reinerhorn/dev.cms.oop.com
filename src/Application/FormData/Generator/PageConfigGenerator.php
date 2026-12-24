<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Generator;

use mysqli;
use RuntimeException;
use Throwable;

final class PageConfigGenerator
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Erstellt einen page_config-Eintrag.
     *
     * Neue Page:
     *   idx = 0
     *
     * Bestehende Page:
     *   idx = MAX(idx) + 1
     *
     * @param array<string,mixed> $config
     *
     * @return array<string,mixed>
     */
    public function generate(array $config): array
    {
        $pageUuid = $this->stringValue(
            $config['page_uuid'] ?? ''
        );

        $pluginUuid = $this->stringValue(
            $config['plugin_uuid'] ?? ''
        );

        $pluginContentUuid = $this->stringValue(
            $config['plugin_content_uuid'] ?? ''
        );

        $contentLabel = $this->stringValue(
            $config['content_label'] ?? ''
        );
        $inputOutputList = $this->boolValue(
            $config['input_output_list'] ?? false
        );

        if ($pageUuid === '') {
            throw new RuntimeException(
                'PageConfigGenerator: page_uuid fehlt.'
            );
        }

        if ($pluginUuid === '') {
            throw new RuntimeException(
                'PageConfigGenerator: plugin_uuid fehlt.'
            );
        }

        if ($pluginContentUuid === '') {
            throw new RuntimeException(
                'PageConfigGenerator: plugin_content_uuid fehlt.'
            );
        }

        if ($contentLabel === '') {
            throw new RuntimeException(
                'PageConfigGenerator: content_label fehlt.'
            );
        }

        /*
         * Page laden.
         *
         * Dadurch ermitteln wir den tatsächlich gültigen Slug.
         */
        $page = $this->loadPage(
            $pageUuid
        );

        /*
         * Ein content_label darf pro Seite nur einmal vorkommen.
         * Bei identischem Formularmodus wird der bestehende Eintrag
         * synchronisiert; zwischen Liste und Einzelformular wird nicht
         * stillschweigend umgeschaltet.
         */
        $existingByLabel = $this->loadPageConfigByLabel(
            $pageUuid,
            $contentLabel
        );

        if ($existingByLabel !== null) {
            $existingIsList = $this->isListContent(
                (string) $existingByLabel['plugin_content_uuid']
            );

            if ($existingIsList === null) {
                throw new RuntimeException(
                    sprintf(
                        'PageConfigGenerator: content_label "%s" ist auf dieser Seite bereits durch anderen Inhalt belegt.',
                        $contentLabel
                    )
                );
            }

            if ($existingIsList !== $inputOutputList) {
                throw new RuntimeException(
                    sprintf(
                        'PageConfigGenerator: content_label "%s" ist bereits als %s belegt; ein %s kann dort nicht zusätzlich angelegt werden.',
                        $contentLabel,
                        $existingIsList ? 'Liste' : 'Einzelformular',
                        $inputOutputList ? 'Liste' : 'Einzelformular'
                    )
                );
            }

            $expected = [
                'fk_page_uuid' => $page['page_uuid'],
                'fk_page_slug' => $page['slug'],
                'fk_plugin_uuid' => $pluginUuid,
                'plugin_content_uuid' => $pluginContentUuid,
                'content_label' => $contentLabel,
            ];
            $updates = [];

            foreach ($expected as $field => $expectedValue) {
                if ((string) ($existingByLabel[$field] ?? '') !== (string) $expectedValue) {
                    $updates[$field] = (string) $expectedValue;
                }
            }

            if ($updates !== []) {
                $this->updatePageConfigRow(
                    (string) $existingByLabel['page_config_uuid'],
                    (string) $page['page_uuid'],
                    (string) $page['slug'],
                    $pluginUuid,
                    $pluginContentUuid,
                    $contentLabel
                );
            }

            return [
                'success' => true,
                'existing' => true,
                'updated' => $updates,
                'content_mode' => $inputOutputList ? 'list' : 'form',
                'message' => $updates === []
                    ? 'Page-Config ist bereits vorhanden.'
                    : 'Bestehender Page-Config wurde aktualisiert.',
                'page_config_uuid' => $existingByLabel['page_config_uuid'],
                'idx' => $existingByLabel['idx'],
                'fk_page_uuid' => $page['page_uuid'],
                'fk_page_slug' => $page['slug'],
                'fk_plugin_uuid' => $pluginUuid,
                'plugin_content_uuid' => $pluginContentUuid,
                'content_label' => $contentLabel,
            ];
        }

        /*
         * Prüfen, ob für diese Page bereits
         * eine Zuordnung für diesen
         * plugin_content_uuid vorhanden ist.
         *
         * Wenn ja, wird diese Zuordnung aktualisiert.
         * Für einen neuen Content wird später ein
         * weiterer page_config-Eintrag angelegt.
         */
        $existingPageConfig =
            $this->loadPageConfig(
                $pageUuid,
                $pluginContentUuid
            );

        if ($existingPageConfig !== null) {
            /*
             * Bestehenden page_config mit der
             * aktuellen Generator-Konfiguration
             * synchronisieren.
             *
             * Nur diese vier fachlich relevanten
             * Felder werden geprüft:
             *
             * fk_page_uuid
             * fk_page_slug
             * fk_plugin_uuid
             * plugin_content_uuid
             *
             * page_config_uuid, idx und content_label
             * werden dabei nicht verändert.
             */
            $expected = [
                'fk_page_uuid' =>
                    $page['page_uuid'],

                'fk_page_slug' =>
                    $page['slug'],

                'fk_plugin_uuid' =>
                    $pluginUuid,

                'plugin_content_uuid' =>
                    $pluginContentUuid,
            ];

            $updates = [];

            foreach ($expected as $field => $expectedValue) {
                $currentValue =
                    (string) 
                    ($existingPageConfig[$field] ?? '');

                if ($currentValue !== (string) $expectedValue) {
                    $updates[$field] =
                        (string) $expectedValue;
                }
            }

            if ($updates !== []) {
                $this->db->begin_transaction();

                try {
                    foreach ($updates as $field => $value) {
                        $sql = "
                            UPDATE page_config
                            SET {$field} = ?
                            WHERE page_config_uuid = ?
                        ";

                        $stmt =
                            $this->db->prepare($sql);

                        if (! $stmt) {
                            throw new RuntimeException(
                                'PageConfigGenerator: Prepare UPDATE fehlgeschlagen: '
                                .$this->db->error
                            );
                        }

                        $stmt->bind_param(
                            'ss',
                            $value,
                            $existingPageConfig['page_config_uuid']
                        );

                        if (! $stmt->execute()) {
                            $error = $stmt->error;
                            $stmt->close();

                            throw new RuntimeException(
                                'PageConfigGenerator: UPDATE für '
                                .$field
                                .' fehlgeschlagen: '
                                .$error
                            );
                        }

                        $stmt->close();
                    }

                    $this->db->commit();
                } catch (Throwable $e) {
                    $this->db->rollback();

                    throw $e;
                }
            }

            return [
                'success' => true,

                'existing' => true,

                'updated' => $updates,

                'message' =>
                    $updates === []
                    ? 'Page-Config ist bereits synchron.'
                    : 'Page-Config wurde synchronisiert.',

                'page_config_uuid' =>
                    $existingPageConfig['page_config_uuid'],

                'fk_page_uuid' =>
                    $expected['fk_page_uuid'],

                'fk_page_slug' =>
                    $expected['fk_page_slug'],

                'fk_plugin_uuid' =>
                    $expected['fk_plugin_uuid'],

                'plugin_content_uuid' =>
                    $expected['plugin_content_uuid'],
            ];
        }

        /*
         * Noch keine page_config-Zuordnung
         * für diesen plugin_content_uuid vorhanden.
         *
         * Der neue Content erhält den nächsten idx.
         */
        $idx = $this->nextIndex(
            $pageUuid
        );

        $pageConfigUuid = $this->uuidV4();

        $this->db->begin_transaction();

        try {
            $this->insert(
                pageConfigUuid: $pageConfigUuid,
                idx: $idx,
                pageUuid: $page['page_uuid'],
                pageSlug: $page['slug'],
                pluginUuid: $pluginUuid,
                pluginContentUuid: $pluginContentUuid,
                contentLabel: $contentLabel
            );

            $this->db->commit();

            return [
                'success' => true,

                'page_config_uuid' =>
                    $pageConfigUuid,

                'idx' =>
                    $idx,

                'fk_page_uuid' =>
                    $page['page_uuid'],

                'fk_page_slug' =>
                    $page['slug'],

                'fk_plugin_uuid' =>
                    $pluginUuid,

                'plugin_content_uuid' =>
                    $pluginContentUuid,

                'content_label' =>
                    $contentLabel,
            ];
        } catch (Throwable $e) {
            $this->db->rollback();

            throw $e;
        }
    }

    /**
     * Page laden.
     *
     * @return array<string,string>
     */
    private function loadPage(
        string $pageUuid
    ): array {
        $sql = '
            SELECT
                page_uuid,
                slug
            FROM page
            WHERE page_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'PageConfigGenerator: Prepare Page-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $pageUuid
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'PageConfigGenerator: Page-Abfrage fehlgeschlagen: '
                .$error
            );
        }

        $result = $stmt->get_result();

        if (
            $result === false
            || $result->num_rows === 0
        ) {
            $stmt->close();

            throw new RuntimeException(
                sprintf(
                    'PageConfigGenerator: Page "%s" wurde nicht gefunden.',
                    $pageUuid
                )
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        return [
            'page_uuid' =>
                (string) $row['page_uuid'],

            'slug' =>
                (string) $row['slug'],
        ];
    }

    /**
     * Lädt die bestehende page_config-Zuordnung
     * für Page und plugin_content_uuid.
     *
     * @return array<string,mixed>|null
     */
    private function loadPageConfig(
        string $pageUuid,
        string $pluginContentUuid
    ): ?array {
        $sql = '
            SELECT
                page_config_uuid,
                idx,
                fk_page_uuid,
                fk_page_slug,
                fk_plugin_uuid,
                plugin_content_uuid,
                content_label
            FROM page_config
            WHERE fk_page_uuid = ?
              AND plugin_content_uuid = ?
            LIMIT 1
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'PageConfigGenerator: Prepare Page-Config-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $pageUuid,
            $pluginContentUuid
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'PageConfigGenerator: Page-Config-Abfrage fehlgeschlagen: '
                .$error
            );
        }

        $result = $stmt->get_result();

        if ($result === false) {
            $stmt->close();

            throw new RuntimeException(
                'PageConfigGenerator: Page-Config-Ergebnis konnte nicht gelesen werden.'
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        if ($row === null) {
            return null;
        }

        return [
            'page_config_uuid' =>
                (string) $row['page_config_uuid'],

            'idx' =>
                (int) $row['idx'],

            'fk_page_uuid' =>
                (string) $row['fk_page_uuid'],

            'fk_page_slug' =>
                (string) $row['fk_page_slug'],

            'fk_plugin_uuid' =>
                (string) ($row['fk_plugin_uuid'] ?? ''),

            'plugin_content_uuid' =>
                (string) ($row['plugin_content_uuid'] ?? ''),

            'content_label' =>
                (string) ($row['content_label'] ?? ''),
        ];
    }

    /**
     * Lädt den einzigen erwarteten Page-Config-Eintrag für ein Label.
     *
     * @return array<string,mixed>|null
     */
    private function loadPageConfigByLabel(
        string $pageUuid,
        string $contentLabel
    ): ?array {
        $stmt = $this->db->prepare('
            SELECT
                page_config_uuid,
                idx,
                fk_page_uuid,
                fk_page_slug,
                fk_plugin_uuid,
                plugin_content_uuid,
                content_label
            FROM page_config
            WHERE fk_page_uuid = ?
              AND content_label = ?
            LIMIT 1
        ');

        if (! $stmt) {
            throw new RuntimeException(
                'PageConfigGenerator: Prepare Label-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param('ss', $pageUuid, $contentLabel);

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'PageConfigGenerator: Label-Abfrage fehlgeschlagen: '.$error
            );
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Gibt true für eine Listen-Konfiguration, false für ein Formular
     * und null für Inhalte zurück, die keine generierten Formulare sind.
     */
    private function isListContent(string $pluginContentUuid): ?bool
    {
        $stmt = $this->db->prepare('
            SELECT JSON_UNQUOTE(
                JSON_EXTRACT(config_json, \'$.ui.record_list.enabled\')
            ) AS list_enabled
            FROM p_content_formular
            WHERE id = ?
            LIMIT 1
        ');

        if (! $stmt) {
            throw new RuntimeException(
                'PageConfigGenerator: Prepare Formularmodus-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param('s', $pluginContentUuid);

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'PageConfigGenerator: Formularmodus-Abfrage fehlgeschlagen: '.$error
            );
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row === null) {
            return null;
        }

        return in_array(
            strtolower((string) ($row['list_enabled'] ?? '')),
            ['1', 'true'],
            true
        );
    }

    private function updatePageConfigRow(
        string $pageConfigUuid,
        string $pageUuid,
        string $pageSlug,
        string $pluginUuid,
        string $pluginContentUuid,
        string $contentLabel
    ): void {
        $stmt = $this->db->prepare('
            UPDATE page_config
            SET
                fk_page_uuid = ?,
                fk_page_slug = ?,
                fk_plugin_uuid = ?,
                plugin_content_uuid = ?,
                content_label = ?
            WHERE page_config_uuid = ?
        ');

        if (! $stmt) {
            throw new RuntimeException(
                'PageConfigGenerator: Prepare Config-Update fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'ssssss',
            $pageUuid,
            $pageSlug,
            $pluginUuid,
            $pluginContentUuid,
            $contentLabel,
            $pageConfigUuid
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'PageConfigGenerator: Config-Update fehlgeschlagen: '.$error
            );
        }

        $stmt->close();
    }

    /**
     * Ermittelt den nächsten idx für die Page.
     */
    private function nextIndex(
        string $pageUuid
    ): int {
        $sql = '
            SELECT
                COALESCE(MAX(idx), -1) + 1 AS next_idx
            FROM page_config
            WHERE fk_page_uuid = ?
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'PageConfigGenerator: Prepare Index-Abfrage fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $pageUuid
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'PageConfigGenerator: Index-Abfrage fehlgeschlagen: '
                .$error
            );
        }

        $result = $stmt->get_result();

        if ($result === false) {
            $stmt->close();

            throw new RuntimeException(
                'PageConfigGenerator: Index-Ergebnis konnte nicht gelesen werden.'
            );
        }

        $row = $result->fetch_assoc();

        $stmt->close();

        return (int) (
            $row['next_idx'] ?? 0
        );
    }

    /**
     * Insert page_config.
     */
    private function insert(
        string $pageConfigUuid,
        int $idx,
        string $pageUuid,
        string $pageSlug,
        string $pluginUuid,
        string $pluginContentUuid,
        string $contentLabel
    ): void {
        $sql = '
            INSERT INTO page_config (
                page_config_uuid,
                idx,
                fk_page_uuid,
                fk_page_slug,
                fk_plugin_uuid,
                plugin_content_uuid,
                content_label
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ';

        $stmt = $this->db->prepare($sql);

        if (! $stmt) {
            throw new RuntimeException(
                'PageConfigGenerator: Prepare Insert fehlgeschlagen: '
                .$this->db->error
            );
        }

        $stmt->bind_param(
            'sisssss',
            $pageConfigUuid,
            $idx,
            $pageUuid,
            $pageSlug,
            $pluginUuid,
            $pluginContentUuid,
            $contentLabel
        );

        if (! $stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'PageConfigGenerator: page_config konnte nicht angelegt werden: '
                .$error
            );
        }

        $stmt->close();
    }

    /**
     * String normalisieren.
     */
    private function stringValue(
        mixed $value
    ): string {
        if ($value === null) {
            return '';
        }

        if (is_scalar($value)) {
            return trim(
                (string) $value
            );
        }

        return '';
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        return in_array(
            strtolower(trim((string) $value)),
            ['1', 'true', 'yes', 'on'],
            true
        );
    }

    /**
     * UUID v4.
     */
    private function uuidV4(): string
    {
        $data = random_bytes(16);

        $data[6] = chr(
            (ord($data[6]) & 0x0f) | 0x40
        );

        $data[8] = chr(
            (ord($data[8]) & 0x3f) | 0x80
        );

        return sprintf(
            '%s-%s-%s-%s-%s',
            bin2hex(substr($data, 0, 4)),
            bin2hex(substr($data, 4, 2)),
            bin2hex(substr($data, 6, 2)),
            bin2hex(substr($data, 8, 2)),
            bin2hex(substr($data, 10, 6))
        );
    }
}
