<?php
declare(strict_types=1);

namespace CMS\Application\Handler\Header;

use CMS\Application\Interface\CrudHandlerInterface;

final class HeaderHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['id']
            ?? $postData['header_load_id']
            ?? ''
        ));
error_log('HEADER POST DATA: ' . print_r($postData, true));
        $data = [         
            'headline' => trim((string)($postData['headline'] ?? '')),        
            'label'    => trim((string)($postData['label'] ?? '')),
            'position'  => trim((string)($postData['position'] ?? '')),
            'enabled'   => !empty($postData['enabled']) ? 1 : 0,
            'css'      => trim((string)($postData['css'] ?? '')),
            'context_id' => trim((string)($postData['context_id'] ?? '')),
            'sort_order' => trim((string)($postData['sort_order'] ?? 0)),
            'fk_translation_placeholder' =>
                trim((string)($postData['fk_translation_placeholder'] ?? '')),
        ];
// DEBUG: Tatsächlich empfangenen Context anzeigen

error_log('HEADER DEBUG context_id: ' . var_export($data['context_id'], true));


        if (str_contains($action, 'delete')) {

            if ($id !== '') {
                $this->delete($id);
            }

            return [
                'success' => true,
                'message' => 'Header gelöscht'
            ];
        }

        if ($id !== '') {

            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Header aktualisiert',
                'reset_form' => true,
                'form_id' => $postData['form_id'] ?? ''

];
            ];
        }
error_log('HEADER SAVE DATA: ' . print_r($data, true));
        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Header gespeichert',
            'id' => $newId,
            'reset_form' => true
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM header WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $stmt = $this->db->prepare("
            INSERT INTO header (
                id,
                headline,
                label,
                css,
                context_id,
                position,
                sort_order,
                enabled,
                fk_translation_placeholder
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
          "sssssssis",
            $id,
            $data['headline'],
            $data['label'],          
            $data['css'],
            $data['context_id'],
            $data['position'],
            $data['sort_order'],
            $data['enabled'],
            $data['fk_translation_placeholder']
        );

        $stmt->execute();

        if ($stmt->error) {
            throw new \RuntimeException($stmt->error);
        }

        return $id;
    }

    public function update(string $id, array $data): bool
    {
        $stmt = $this->db->prepare("
            UPDATE header
            SET headline = ?,
                label = ?,             
                css = ?,
                context_id = ?,
                position = ?,
                sort_order = ?,
                enabled = ?,
                fk_translation_placeholder = ?
            WHERE id = ?
        ");

        $stmt->bind_param(
            "sssssssis",
            $data['headline'],
            $data['label'],
            $data['css'],
            $data['context_id'],
            $data['position'],
            $data['sort_order'],
            $data['enabled'],
            $data['fk_translation_placeholder'],
            $id
        );

        $result = $stmt->execute();

        if ($stmt->error) {
            throw new \RuntimeException($stmt->error);
        }

        return $result;
    }

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM header WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}

