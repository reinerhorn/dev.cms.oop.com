<?php

declare(strict_types=1);

namespace CMS\Application\Service;

use mysqli;
use mysqli_result;
use CMS\Core\Service\TranslationService;

final class ButtonService
{
    /**
     * Zentrale Sichtbarkeitsprüfung für Buttons und Navigation.
     */
    public static function isVisible(
        ?string $requiredPermissionId,
        string $authVisibility,
        RoleService $roleService,
        string $roleId
    ): bool {
        $isGuest = $roleId === ''
            || $roleId === 'guest-role-000';

        $authVisible = match ($authVisibility) {
            'public'    => true,
            'guest'     => $isGuest,
            'logged_in' => !$isGuest,
            default     => false,
        };

        if (!$authVisible) {
            return false;
        }

        if (
            $requiredPermissionId === null
            || $requiredPermissionId === ''
            || $requiredPermissionId === 'perm-view-guest'
        ) {
            return true;
        }

        if ($isGuest) {
            return false;
        }

        return $roleService->roleHasPermission(
            $roleId,
            $requiredPermissionId
        );
    }

    /**
     * Alle aktiven Buttons aus ui_button laden.
     */
    public static function getAll(mysqli $db): array
    {
        $stmt = $db->prepare("
            SELECT
                button_id,
                label_key,
                translation_key,
                button_action,
                button_type,
                variant,
                confirm_required
            FROM ui_button
            WHERE enabled = 1
            ORDER BY button_id ASC
        ");

        if (!$stmt) {
            return [];
        }

        $stmt->execute();
        $result = $stmt->get_result();

        $buttons = self::mapButtons($result);

        $stmt->close();

        return $buttons;
    }

    /**
     * Einen aktiven Button anhand seiner ID laden.
     */
    public static function getById(
        mysqli $db,
        string $buttonId
    ): ?array {
        $stmt = $db->prepare("
            SELECT
                button_id,
                label_key,
                translation_key,
                button_action,
                button_type,
                variant,
                confirm_required
            FROM ui_button
            WHERE button_id = ?
              AND enabled = 1
            LIMIT 1
        ");

        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('s', $buttonId);
        $stmt->execute();

        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        $stmt->close();

        if (!$row) {
            return null;
        }

        $translations = TranslationService::getInstance();

        return [
            'button_id'        => $row['button_id'],
            'label_key'        => $row['label_key'],
            'translation_key'  => $row['translation_key'],
            'label'            => $translations->translate($row['translation_key']),
            'button_type'      => $row['button_type'],
            'variant'          => $row['variant'],
            'action'           => $row['button_action'],
            'confirm_required' => (bool) $row['confirm_required'],
        ];
    }

    /**
     * Buttons eines Formulars laden.
     */

    public static function getByFormId(
        mysqli $db,
        string $formId
    ): array {
        $stmt = $db->prepare("
        SELECT
            b.button_id,
            b.label_key,
            b.translation_key,
            b.button_action,
            b.button_type,
            b.variant,
            b.confirm_required,

            r.relation_uuid,
            r.plugin_uuid,

            p.ordner_type,
            p.module,
            p.handler_class,
            p.plugin_key

        FROM form_button fb

        INNER JOIN ui_button b
            ON b.button_id = fb.button_id

        LEFT JOIN button_handler_relation r
            ON r.form_id COLLATE utf8mb4_unicode_ci
             = fb.form_id COLLATE utf8mb4_unicode_ci
           AND r.trigger_key COLLATE utf8mb4_unicode_ci
             = b.button_action COLLATE utf8mb4_unicode_ci
           AND r.trigger_type = 'button'

        LEFT JOIN plugin p
            ON p.plugin_uuid COLLATE utf8mb4_unicode_ci
             = r.plugin_uuid COLLATE utf8mb4_unicode_ci

        WHERE fb.form_id = ?
          AND b.enabled = 1

        ORDER BY fb.sort_order ASC
    ");

        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('s', $formId);
        $stmt->execute();

        $result = $stmt->get_result();
        $buttons = self::mapButtons($result);

        $stmt->close();

        return $buttons;
    }


    /**
     * Einheitliches Datenformat für alle Buttons.
     */
    private static function mapButtons(
        mysqli_result $result
    ): array {
        $buttons = [];
        $translations = TranslationService::getInstance();

        while ($row = $result->fetch_assoc()) {
            $buttons[] = [
                'button_id'        => $row['button_id'],
                'label_key'        => $row['label_key'],
                'translation_key'  => $row['translation_key'],
                'label'            => $translations->translate($row['translation_key']),
                'button_type'      => $row['button_type'],
                'variant'          => $row['variant'],
                'action'           => $row['button_action'],
                'confirm_required' => (bool) $row['confirm_required'],
            ];
        }

        return $buttons;
    }
}
