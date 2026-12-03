<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\PluginBesucher;

use CMS\Application\Interface\CrudHandlerInterface;

final class PluginBesucherHandler implements CrudHandlerInterface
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
            ?? $postData['plugin_besucher__id']
            ?? $postData['plugin_besucher_load_id']
            ?? ''
        ));

        $data = [
            'ip_address' => $postData['plugin_besucher__ip_address'] ?? '',
            'besucherdatum' => $postData['plugin_besucher__besucherdatum'] ?? '',
            'browser' => $postData['plugin_besucher__browser'] ?? '',
            'betriebssystem' => $postData['plugin_besucher__betriebssystem'] ?? '',
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'PluginBesucher gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'PluginBesucher aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'PluginBesucher gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM plugin_besucher WHERE id = ?"
        );

        if (! $stmt) {
            throw new \RuntimeException($this->db->error);
        }

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

        $ip_address = $data['ip_address'] ?? '';
        $besucherdatum = $data['besucherdatum'] ?? '';
        $browser = $data['browser'] ?? '';
        $betriebssystem = $data['betriebssystem'] ?? '';

        $stmt = $this->db->prepare("
    INSERT INTO plugin_besucher (
        id,
        ip_address,
        besucherdatum,
        browser,
        betriebssystem
    )
    VALUES (?, ?, ?, ?, ?)
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssss",
            $id,
            $ip_address,
            $besucherdatum,
            $browser,
            $betriebssystem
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
        $ip_address = $data['ip_address'] ?? '';
        $besucherdatum = $data['besucherdatum'] ?? '';
        $browser = $data['browser'] ?? '';
        $betriebssystem = $data['betriebssystem'] ?? '';

        $stmt = $this->db->prepare("
    UPDATE plugin_besucher
    SET
        ip_address = ?,
        besucherdatum = ?,
        browser = ?,
        betriebssystem = ?
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "sssss",
            $ip_address,
            $besucherdatum,
            $browser,
            $betriebssystem,
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    public function delete(string $id, array $data = []): bool
    {


        $stmt = $this->db->prepare("
    DELETE FROM plugin_besucher
    WHERE id = ?
");

        if (! $stmt) {
            throw new \RuntimeException(
                $this->db->error
            );
        }

        $stmt->bind_param(
            "s",
            $id
        );

        if (! $stmt->execute()) {
            throw new \RuntimeException(
                $stmt->error
            );
        }

        return true;
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
