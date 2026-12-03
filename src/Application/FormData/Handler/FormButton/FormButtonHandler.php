<?php

declare(strict_types=1);


namespace CMS\Application\FormData\Handler\FormButton;

use CMS\Application\Interface\CrudHandlerInterface;

final class FormButtonHandler implements CrudHandlerInterface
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
            ?? $postData['form_button__id']
            ?? $postData['form_button_load_id']
            ?? ''
        ));

        $data = [
            'form_id' => $postData['form_button__form_id'] ?? '',
            'button_id' => $postData['form_button__button_id'] ?? '',
            'sort_order' => $postData['form_button__sort_order'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'FormButton gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'FormButton aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'FormButton gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM form_button WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $form_id = $data['form_id'] ?? '';
        $button_id = $data['button_id'] ?? '';
        $sort_order = $data['sort_order'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO form_button (
        id,
        form_id,
        button_id,
        sort_order
    )
    VALUES (?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssss",
            $id,
            $form_id,
            $button_id,
            $sort_order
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
        $form_id = $data['form_id'] ?? '';
        $button_id = $data['button_id'] ?? '';
        $sort_order = $data['sort_order'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE form_button
    SET
        form_id = ?,
        button_id = ?,
        sort_order = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "ssss",
            $form_id,
            $button_id,
            $sort_order,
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
            "DELETE FROM form_button WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
