<?php

declare(strict_types=1);

namespace CMS\Application\Service;

use mysqli;
use mysqli_result;
use RuntimeException;

class ButtonService
{
    /**
     * Prüft, ob ein Button für die aktuelle Rolle sichtbar ist.
     *
     * Die bisherige Berechtigungslogik muss hier eingesetzt werden.
     */
    public static function isVisible(
        ?string $permissionId,
        string $authVisibility,
        RoleService $roleService,
        string $roleId
    ): bool {

        $isGuest = ($roleId === 'guest-role-000');

        // Sichtbarkeit anhand der Authentifizierung prüfen
        switch ($authVisibility) {
            case 'public':
                break;

            case 'guest':
                if (!$isGuest) {
                    return false;
                }
                break;

            case 'logged_in':
                if ($isGuest) {
                    return false;
                }
                break;

            default:
                return false;
        }

        // Ohne zusätzliche Berechtigung ist der Eintrag sichtbar
        if ($permissionId === null || trim($permissionId) === '') {
            return true;
        }

        // Zusätzliche Berechtigung der Rolle prüfen
        return $roleService->roleHasPermission(
            $roleId,
            $permissionId
        );
    }

    /**
     * Lädt alle aktiven Buttons eines Formulars.
     */
    public static function getByFormId(
        mysqli $db,
        string $formId
    ): array {

        $roleService = new RoleService($db);
        $roleId = $roleService->getCurrentRoleId();

        $sql = "
            SELECT
                b.button_id,
                b.label_key,
                b.translation_key,
                b.button_action,
                b.button_type,
                b.variant,
                b.confirm_required,
                bp.permission_id,
                bp.role_id AS permission_role_id,
                fb.sort_order
            FROM form_button fb
            INNER JOIN ui_button b
                ON b.button_id = fb.button_id
            LEFT JOIN button_permission bp
                ON bp.button_id = b.button_id
               AND bp.role_id = ?
            WHERE fb.form_id = ?
              AND b.enabled = 1
            ORDER BY fb.sort_order ASC
        ";

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'Button-Abfrage konnte nicht vorbereitet werden: '
                . $db->error
            );
        }

        $stmt->bind_param('ss', $roleId, $formId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'Button-Abfrage fehlgeschlagen: ' . $error
            );
        }

        $result = $stmt->get_result();

        $buttons = [];
        $seen = [];

        while ($row = $result->fetch_assoc()) {

            $buttonId = (string) $row['button_id'];
            $permissionId = $row['permission_id'];

            /*
             * Ohne explizite Rollenberechtigung
             * ist der Formular-Button sichtbar.
             */
            if (
                $row['permission_role_id'] !== null
                && $permissionId !== null
                && !$roleService->roleHasPermission(
                    $roleId,
                    $permissionId
                )
            ) {
                continue;
            }

            if (isset($seen[$buttonId])) {
                continue;
            }

            $seen[$buttonId] = true;
            $buttons[] = self::mapButton($row);
        }

        $stmt->close();

        return $buttons;
    }

    /**
     * Lädt einen einzelnen aktiven Button.
     */
    public static function getById(
        mysqli $db,
        string $buttonId
    ): ?array {
        $buttons = self::fetchButtons($db, null, $buttonId);

        return $buttons[0] ?? null;
    }

    /**
     * Lädt einen aktiven Button anhand seines Translation-Keys.
     */
    public static function getByTranslationKey(
        mysqli $db,
        string $translationKey
    ): ?array {
        $buttons = self::fetchButtons(
            $db,
            null,
            null,
            $translationKey
        );

        return $buttons[0] ?? null;
    }

    /**
     * Zentrale SQL-Abfrage für beide Methoden.
     */
    private static function fetchButtons(
        mysqli $db,
        ?string $formId,
        ?string $buttonId,
        ?string $translationKey = null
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
            FROM ui_button b
        ";

        if ($formId !== null) {

            $sql .= "
                INNER JOIN form_button fb
                    ON fb.button_id = b.button_id
                WHERE fb.form_id = ?
                  AND b.enabled = 1
                ORDER BY fb.sort_order ASC
            ";

            $value = $formId;

        } elseif ($buttonId !== null) {

            $sql .= "
                WHERE b.button_id = ?
                  AND b.enabled = 1
                LIMIT 1
            ";

            $value = $buttonId;

                  } elseif ($translationKey !== null) {

            $sql .= "

                WHERE b.translation_key = ?

                  AND b.enabled = 1

                LIMIT 1

            ";

            $value = $translationKey;

        } else {

            throw new RuntimeException(

                'Keine Suchbedingung für Buttons angegeben.'

            );

        } 

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException(
                'Button-Abfrage konnte nicht vorbereitet werden: '
                . $db->error
            );
        }

        $stmt->bind_param('s', $value);

        if (!$stmt->execute()) {
            throw new RuntimeException(
                'Button-Abfrage fehlgeschlagen: '
                . $stmt->error
            );
        }

        $result = $stmt->get_result();

        $buttons = self::mapButtons($result);

        $stmt->close();

        return $buttons;
    }

    /**
     * Wandelt das SQL-Ergebnis in ein Button-Array um.
     */
    private static function mapButtons(
        mysqli_result $result
    ): array {

        $buttons = [];

        while ($row = $result->fetch_assoc()) {
            $buttons[] = self::mapButton($row);
        }

        return $buttons;
    }

    /**
     * Einheitliche Zuordnung der Button-Daten.
     */
    private static function mapButton(array $row): array
    {
        $translationKey = $row['translation_key']
            ?: $row['label_key'];

        return [
            'button_id'        => $row['button_id'],
            'label_key'        => $row['label_key'],
            'translation_key'  => $translationKey,
            'button_type'      => $row['button_type'],
            'variant'          => $row['variant'],
            'action'           => $row['button_action'],
            'confirm_required' => (bool) $row['confirm_required'],
        ];
    }
}