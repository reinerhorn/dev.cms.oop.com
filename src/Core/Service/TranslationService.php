<?php

declare(strict_types=1);

namespace CMS\Core\Service;

use mysqli;
use CMS\Core\CMSApp;

final class TranslationService
{
    private static ?self $instance = null;

    private mysqli $db;
    private string $language;
    private string $fallbackLanguage = 'de';

    /**
     * Request-interner Cache
     * [
     *   'PAGE_START_LABEL|de' => 'Startseite'
     * ]
     */
    private array $cache = [];

    private function __construct(mysqli $db, string $language)
    {
        $this->db = $db;
        $this->language = $language;
    }

    /**
     * Singleton pro Request
     */
    public static function getInstance(?string $language = null): self
    {
        if (self::$instance === null) {
            $lang = $language
                ?? $_SESSION['language']
                ?? 'de';

            $_SESSION['language'] = $lang;

            self::$instance = new self(
                CMSApp::getDb(),
                $lang
            );
        }

        return self::$instance;
    }

    /**
     * Erzeugt einen einheitlichen Translation-Placeholder.
     *
     * Format: BEREICH-BEZEICHNUNG_TRANSLATION
     */
    public function buildPlaceholder(
        string $bereich,
        string $bezeichnung
    ): string {
        $normalize = static function (string $value): string {
            $value = trim($value);

            if ($value === '') {
                throw new \InvalidArgumentException(
                    'TranslationService: Bereich und Bezeichnung dürfen nicht leer sein.'
                );
            }

            $value = strtoupper($value);
            $value = preg_replace('/[^A-Z0-9]+/', '_', $value);
            $value = trim((string) $value, '_');

            if ($value === '') {
                throw new \InvalidArgumentException(
                    'TranslationService: Ungültiger Bestandteil des Translation-Placeholders.'
                );
            }

            return $value;
        };

        $bereich = $normalize($bereich);

        // Technischen Frontend-Präfix entfernen:
        // frontend-shop wird zum fachlichen Bereich SHOP.
        if (str_starts_with($bereich, 'FRONTEND_')) {
            $bereich = substr($bereich, strlen('FRONTEND_'));
        }

        return $bereich
            . '-'
            . $normalize($bezeichnung)
            . '_TRANSLATION';
    }

    /**
     * Registriert einen Translation-Placeholder, falls er noch fehlt.
     */
    public function ensurePlaceholder(
        string $placeholder,
        ?string $helpText = null
    ): void {
        $placeholder = trim($placeholder);

        if ($placeholder === '') {
            throw new \InvalidArgumentException(
                'TranslationService: Placeholder darf nicht leer sein.'
            );
        }

        $sql = '
            INSERT INTO translation_placeholder (
                id,
                help_text
            ) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE
                id = VALUES(id)
        ';

        $stmt = $this->db->prepare($sql);

        if (!$stmt) {
            throw new \RuntimeException(
                'TranslationService: Placeholder konnte nicht vorbereitet werden: '
                . $this->db->error
            );
        }

        $stmt->bind_param(
            'ss',
            $placeholder,
            $helpText
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException(
                'TranslationService: Placeholder konnte nicht angelegt werden: '
                . $error
            );
        }

        $stmt->close();
    }

    /**
     * Legt fehlende Übersetzungen für alle registrierten Sprachen an.
     *
     * Bereits vorhandene Übersetzungen werden nicht überschrieben.
     */
    public function ensureTranslations(
        string $placeholder,
        string $defaultLabel,
        ?string $helpText = null
    ): void {
        $placeholder = trim($placeholder);
        $defaultLabel = trim($defaultLabel);

        if ($placeholder === '' || $defaultLabel === '') {
            throw new \InvalidArgumentException(
                'TranslationService: Placeholder und Ausgangstext dürfen nicht leer sein.'
            );
        }

        $this->ensurePlaceholder($placeholder, $helpText);

        $languageStmt = $this->db->prepare(
            'SELECT id FROM trans_language ORDER BY id'
        );

        if (!$languageStmt) {
            throw new \RuntimeException(
                'TranslationService: Sprachabfrage konnte nicht vorbereitet werden: '
                . $this->db->error
            );
        }

        if (!$languageStmt->execute()) {
            $error = $languageStmt->error;
            $languageStmt->close();

            throw new \RuntimeException(
                'TranslationService: Sprachen konnten nicht geladen werden: '
                . $error
            );
        }

        $languages = $languageStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $languageStmt->close();

        $insertStmt = $this->db->prepare(
            'INSERT INTO translation (
                translation_uuid,
                fk_translation_holder,
                fk_language_id,
                label,
                help_text
            ) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                translation_uuid = translation_uuid'
        );

        if (!$insertStmt) {
            throw new \RuntimeException(
                'TranslationService: Übersetzung konnte nicht vorbereitet werden: '
                . $this->db->error
            );
        }

        foreach ($languages as $language) {
            $languageId = (string) $language['id'];
            $translationUuid = $this->uuidV4();

            $insertStmt->bind_param(
                'sssss',
                $translationUuid,
                $placeholder,
                $languageId,
                $defaultLabel,
                $helpText
            );

            if (!$insertStmt->execute()) {
                $error = $insertStmt->error;
                $insertStmt->close();

                throw new \RuntimeException(
                    'TranslationService: Übersetzung für Sprache '
                    . $languageId
                    . ' konnte nicht angelegt werden: '
                    . $error
                );
            }
        }

        $insertStmt->close();
    }

    /**
     * Erzeugt eine UUID v4.
     */
    private function uuidV4(): string
    {
        $data = random_bytes(16);

        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return sprintf(
            '%s-%s-%s-%s-%s',
            bin2hex(substr($data, 0, 4)),
            bin2hex(substr($data, 4, 2)),
            bin2hex(substr($data, 6, 2)),
            bin2hex(substr($data, 8, 2)),
            bin2hex(substr($data, 10, 6))
        );
    }

    /**
     * Zentrale Übersetzungsmethode
     */
    public function translate(string $placeholder): string
    {
        $cacheKey = $placeholder.'|'.$this->language;

        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        // 1️⃣ gewünschte Sprache
        $label = $this->fetch($placeholder, $this->language);

        // 2️⃣ Fallback-Sprache
        if ($label === null && $this->language !== $this->fallbackLanguage) {
            $label = $this->fetch($placeholder, $this->fallbackLanguage);
        }

        // 3️⃣ Letzter Fallback: Placeholder anzeigen
        if ($label === null) {
            $label = $placeholder;
        }

        $this->cache[$cacheKey] = $label;

        return $label;
    }

    /**
     * DB-Zugriff
     */
    private function fetch(string $placeholder, string $language): ?string
    {
        $stmt = $this->db->prepare(
            "SELECT label
             FROM translation
             WHERE fk_translation_holder = ?
               AND fk_language_id = ?
             LIMIT 1"
        );

        $stmt->bind_param('ss', $placeholder, $language);
        $stmt->execute();

        $result = $stmt->get_result()->fetch_assoc();

        return $result['label'] ?? null;
    }
}
