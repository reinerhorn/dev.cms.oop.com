<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Address;

use CMS\Application\Interface\CrudHandlerInterface;

final class AddressHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['address__id']
            ?? $postData['address_load_id']
            ?? ''
        ));

        $data = [
'name' => $postData['address__name'] ?? '' ,
            'street' => $postData['address__street'] ?? '' ,
            'postal_code' => $postData['address__postal_code'] ?? '' ,
            'city' => $postData['address__city'] ?? '' ,
            'country' => $postData['address__country'] ?? '' ,
            'phone' => $postData['address__phone'] ?? '' ,
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'Address gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Address aktualisiert',
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Address gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `address` WHERE `id` = ?"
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

$name = $data['name'] ?? '';
$street = $data['street'] ?? '';
$postal_code = $data['postal_code'] ?? '';
$city = $data['city'] ?? '';
$country = $data['country'] ?? '';
$phone = $data['phone'] ?? '';

$stmt = $this->db->prepare("
    INSERT INTO address (
        id,
        name,
        street,
        postal_code,
        city,
        country,
        phone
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
    $name,
    $street,
    $postal_code,
    $city,
    $country,
    $phone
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
$name = $data['name'] ?? '';
$street = $data['street'] ?? '';
$postal_code = $data['postal_code'] ?? '';
$city = $data['city'] ?? '';
$country = $data['country'] ?? '';
$phone = $data['phone'] ?? '';

$stmt = $this->db->prepare("
    UPDATE address
    SET
        name = ?,
        street = ?,
        postal_code = ?,
        city = ?,
        country = ?,
        phone = ?
    WHERE id = ?
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "sssssss",
    $name,
    $street,
    $postal_code,
    $city,
    $country,
    $phone,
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
    DELETE FROM address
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
