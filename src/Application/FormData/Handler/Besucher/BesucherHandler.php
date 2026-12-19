<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Besucher;

use CMS\Application\Interface\CrudHandlerInterface;

final class BesucherHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['besucher__id']
            ?? $postData['besucher_load_id']
            ?? ''
        ));

        $data = [
'ip_address' => $postData['besucher__ip_address'] ?? '' ,
            'besucherdatum' => $postData['besucher__besucherdatum'] ?? '' ,
            'browser' => $postData['besucher__browser'] ?? '' ,
            'betriebssystem' => $postData['besucher__betriebssystem'] ?? '' ,
            'user_agent' => $postData['besucher__user_agent'] ?? '' ,
            'seite' => $postData['besucher__seite'] ?? '' ,
            'referer' => $postData['besucher__referer'] ?? '' ,
            'besuchertyp' => $postData['besucher__besuchertyp'] ?? '' ,
            'is_bot' => $postData['besucher__is_bot'] ?? '' ,
            'bot_name' => $postData['besucher__bot_name'] ?? '' ,
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'Besucher gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Besucher aktualisiert',
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Besucher gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `besucher` WHERE `id` = ?"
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

$ip_address = $data['ip_address'] ?? '';
$besucherdatum = $data['besucherdatum'] ?? '';
$browser = $data['browser'] ?? '';
$betriebssystem = $data['betriebssystem'] ?? '';
$user_agent = $data['user_agent'] ?? '';
$seite = $data['seite'] ?? '';
$referer = $data['referer'] ?? '';
$besuchertyp = $data['besuchertyp'] ?? '';
$is_bot = $data['is_bot'] ?? '';
$bot_name = $data['bot_name'] ?? '';

$stmt = $this->db->prepare("
    INSERT INTO besucher (
        id,
        ip_address,
        besucherdatum,
        browser,
        betriebssystem,
        user_agent,
        seite,
        referer,
        besuchertyp,
        is_bot,
        bot_name
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sssssssssss",
    $id,
    $ip_address,
    $besucherdatum,
    $browser,
    $betriebssystem,
    $user_agent,
    $seite,
    $referer,
    $besuchertyp,
    $is_bot,
    $bot_name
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
$ip_address = $data['ip_address'] ?? '';
$besucherdatum = $data['besucherdatum'] ?? '';
$browser = $data['browser'] ?? '';
$betriebssystem = $data['betriebssystem'] ?? '';
$user_agent = $data['user_agent'] ?? '';
$seite = $data['seite'] ?? '';
$referer = $data['referer'] ?? '';
$besuchertyp = $data['besuchertyp'] ?? '';
$is_bot = $data['is_bot'] ?? '';
$bot_name = $data['bot_name'] ?? '';

$stmt = $this->db->prepare("
    UPDATE besucher
    SET
        ip_address = ?,
        besucherdatum = ?,
        browser = ?,
        betriebssystem = ?,
        user_agent = ?,
        seite = ?,
        referer = ?,
        besuchertyp = ?,
        is_bot = ?,
        bot_name = ?
    WHERE id = ?
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sssssssssss",
    $ip_address,
    $besucherdatum,
    $browser,
    $betriebssystem,
    $user_agent,
    $seite,
    $referer,
    $besuchertyp,
    $is_bot,
    $bot_name,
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
    DELETE FROM besucher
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
