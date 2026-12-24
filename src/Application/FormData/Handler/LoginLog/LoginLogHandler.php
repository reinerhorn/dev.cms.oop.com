<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\LoginLog;

use CMS\Application\Interface\CrudHandlerInterface;

final class LoginLogHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['login_log__id']
            ?? $postData['login_log_load_id']
            ?? ''
        ));

        $data = [
'user_id' => $postData['login_log__user_id'] ?? '' ,
            'email' => $postData['login_log__email'] ?? '' ,
            'event_type' => $postData['login_log__event_type'] ?? '' ,
            'reason' => $postData['login_log__reason'] ?? '' ,
            'ip_address' => $postData['login_log__ip_address'] ?? '' ,
            'user_agent' => $postData['login_log__user_agent'] ?? '' ,
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'LoginLog gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'LoginLog aktualisiert',
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'LoginLog gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `login_log` WHERE `id` = ?"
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

$user_id = $data['user_id'] ?? '';
$email = $data['email'] ?? '';
$event_type = $data['event_type'] ?? '';
$reason = $data['reason'] ?? '';
$ip_address = $data['ip_address'] ?? '';
$user_agent = $data['user_agent'] ?? '';

$stmt = $this->db->prepare("
    INSERT INTO login_log (
        id,
        user_id,
        email,
        event_type,
        reason,
        ip_address,
        user_agent
    )
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sssssss",
    $id,
    $user_id,
    $email,
    $event_type,
    $reason,
    $ip_address,
    $user_agent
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
$user_id = $data['user_id'] ?? '';
$email = $data['email'] ?? '';
$event_type = $data['event_type'] ?? '';
$reason = $data['reason'] ?? '';
$ip_address = $data['ip_address'] ?? '';
$user_agent = $data['user_agent'] ?? '';

$stmt = $this->db->prepare("
    UPDATE login_log
    SET
        user_id = ?,
        email = ?,
        event_type = ?,
        reason = ?,
        ip_address = ?,
        user_agent = ?
    WHERE id = ?
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sssssss",
    $user_id,
    $email,
    $event_type,
    $reason,
    $ip_address,
    $user_agent,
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
    DELETE FROM login_log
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
