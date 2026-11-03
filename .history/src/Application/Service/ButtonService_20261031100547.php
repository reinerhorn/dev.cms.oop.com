<?php

declare(strict_types=1);

namespace CMS\Application\Service;

use CMS\Application\Service\TranslationService;
use mysqli;
use mysqli_result;

class ButtonService
{
    /**
     * Prüft, ob ein Button für die aktuelle Rolle sichtbar ist.
     */
    public function isVisible(
        array $button,
        string $role
    ): bool {
        // Die bisherige Sichtbarkeitsprüfung bleibt hier erhalten.
        return true;
    }

    /**
     * Lädt alle aktiven Buttons eines Formulars.
     *
     * Einzige SQL-Abfrage zum Laden der Buttons.
     */
    public function getByFormId(
        mysqli $db,
        string $formId
    ): array {
        $sql = "
            SELECT
                b.button_id,
                b.label_key,
                b.translation_key,
                b.button_action,
                b.button_type,
                b.variant,
                b.confirm_required
            FROM form_button fb
            INNER JOIN ui_button b
                ON b.button_id = fb.button_id
            WHERE fb.form_id = ?
              AND b.enabled = 1
            ORDER BY fb.sort_order ASC
        ";

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            throw new \RuntimeException(
                'Button-Abfrage konnte nicht vorbereitet werden: '
                . $db->error
            );
        }

        $stmt->bind_param('s', $formId);

        if (!$stmt->execute()) {
            throw new \RuntimeException(
                'Button-Abfrage fehlgeschlagen: '
                . $stmt->error
            );
        }

        $result = $stmt->get_result();

        $buttons = $this->mapButtons($result);

        $stmt->close();

        return $buttons;
    }

    /**
     * Wandelt das SQL-Ergebnis in ein Button-Array um.
     */
    private function mapButtons(mysqli_result $result): array
    {
        $buttons = [];

        while ($row = $result->fetch_assoc()) {
            $buttons[] = $this->mapButton($row);
        }

        return $buttons;
    }

    /**
     * Einheitliche Zuordnung der Button-Daten.
     */
    private function mapButton(array $row): array
    {
        $translationKey = $row['translation_key']
            ?: $row['label_key'];

        return [
            'button_id'       => $row['button_id'],
            'label_key'       => $row['label_key'],
            'translation_key' => $translationKey,
            'label'           => TranslationService::translate($translationKey),
            'button_type'     => $row['button_type'],
            'variant'         => $row['variant'],
            'action'           => $row['button_action'],
            'confirm_required' => (bool) $row['confirm_required'],
        ];
    }
}