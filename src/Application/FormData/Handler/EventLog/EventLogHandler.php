<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\EventLog;

use CMS\Application\Interface\CrudHandlerInterface;

final class EventLogHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['event_log__id']
            ?? $postData['event_log_load_id']
            ?? ''
        ));

        $data = [
'event_name' => $postData['event_log__event_name'] ?? '' ,
            'run_time' => $postData['event_log__run_time'] ?? '' ,
            'status' => $postData['event_log__status'] ?? '' ,
            'message' => $postData['event_log__message'] ?? '' ,
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'EventLog gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'EventLog aktualisiert',
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'EventLog gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `event_log` WHERE `id` = ?"
        );

        if ($stmt === false) {
            throw new \RuntimeException(
                'Load-Abfrage konnte nicht vorbereitet werden.'
            );
        }

        $stmt->bind_param("s", $id);
        $stmt->execute();

        $result = $stmt->get_result();
        $data = $result->fetch_assoc() ?? [];

        $stmt->close();

        return $data;
    }

    public function save(array $data): string
    {
$id = $this->uuid();

$event_name = $data['event_name'] ?? '';
$run_time = $data['run_time'] ?? '';
$status = $data['status'] ?? '';
$message = $data['message'] ?? '';

$stmt = $this->db->prepare("
    INSERT INTO event_log (
        id,
        event_name,
        run_time,
        status,
        message
    )
    VALUES (?, ?, ?, ?, ?)
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sssss",
    $id,
    $event_name,
    $run_time,
    $status,
    $message
);

if (!$stmt->execute()) {
    throw new \RuntimeException(
        $stmt->error
    );
}

        return $id;
    }

    public function update(string $id, array $data): bool
    {
$event_name = $data['event_name'] ?? '';
$run_time = $data['run_time'] ?? '';
$status = $data['status'] ?? '';
$message = $data['message'] ?? '';

$stmt = $this->db->prepare("
    UPDATE event_log
    SET
        event_name = ?,
        run_time = ?,
        status = ?,
        message = ?
    WHERE id = ?
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sssss",
    $event_name,
    $run_time,
    $status,
    $message,
    $id
);

if (!$stmt->execute()) {
    throw new \RuntimeException(
        $stmt->error
    );
}

return true;
    }

    public function delete(string $id, array $data = []): bool
    {
$stmt = $this->db->prepare("
    DELETE FROM event_log
    WHERE id = ?
");

if (!$stmt) {
    throw new \RuntimeException($this->db->error);
}

$stmt->bind_param(
    "s",
    $id
);

if (!$stmt->execute()) {
    throw new \RuntimeException($stmt->error);
}

return true;
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
