<?php

declare(strict_types=1);


namespace CMS\Application\FormData\Handler\UiButton;

use CMS\Application\Interface\CrudHandlerInterface;

final class UiButtonHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {
    }

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string) (
            $postData['id']
            ?? $postData['ui_button__id']
            ?? $postData['ui_button_load_id']
            ?? ''
        ));

        $data = [
            'label_key' => $postData['ui_button__label_key'] ?? '',
            'translation_key' => $postData['ui_button__translation_key'] ?? '',
            'button_action' => $postData['ui_button__button_action'] ?? '',
            'button_type' => $postData['ui_button__button_type'] ?? '',
            'variant' => $postData['ui_button__variant'] ?? '',
            'confirm_required' => $postData['ui_button__confirm_required'] ?? '',
            'enabled' => $postData['ui_button__enabled'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'UiButton gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'UiButton aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'UiButton gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM ui_button WHERE button_id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $label_key = $data['label_key'] ?? '';
        $translation_key = $data['translation_key'] ?? '';
        $button_action = $data['button_action'] ?? '';
        $button_type = $data['button_type'] ?? '';
        $variant = $data['variant'] ?? '';
        $confirm_required = $data['confirm_required'] ?? '';
        $enabled = $data['enabled'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO ui_button (
        button_id,
        label_key,
        translation_key,
        button_action,
        button_type,
        variant,
        confirm_required,
        enabled
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssssssss",
            $id,
            $label_key,
            $translation_key,
            $button_action,
            $button_type,
            $variant,
            $confirm_required,
            $enabled
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return $id;
    }

    public function update(string $id, array $data): bool
    {
        $label_key = $data['label_key'] ?? '';
        $translation_key = $data['translation_key'] ?? '';
        $button_action = $data['button_action'] ?? '';
        $button_type = $data['button_type'] ?? '';
        $variant = $data['variant'] ?? '';
        $confirm_required = $data['confirm_required'] ?? '';
        $enabled = $data['enabled'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE ui_button
    SET
        label_key = ?,
        translation_key = ?,
        button_action = ?,
        button_type = ?,
        variant = ?,
        confirm_required = ?,
        enabled = ?
    WHERE button_id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssssssss",
            $label_key,
            $translation_key,
            $button_action,
            $button_type,
            $variant,
            $confirm_required,
            $enabled,
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM ui_button WHERE button_id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
