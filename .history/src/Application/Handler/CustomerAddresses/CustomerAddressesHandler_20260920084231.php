<?php

declare(strict_types=1);
 

namespace CMS\Application\FormData\Handler\CustomerAddresses;

use CMS\Application\Interface\CrudHandlerInterface;

final class CustomerAddressesHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['customer_addresses__id']
            ?? $postData['customer_addresses_load_id']
            ?? ''
        ));

        $data = [
'user_id' => $postData['customer_addresses__user_id'] ?? '' ,
            'type' => $postData['customer_addresses__type'] ?? '' ,
            'street' => $postData['customer_addresses__street'] ?? '' ,
            'city' => $postData['customer_addresses__city'] ?? '' ,
            'postal_code' => $postData['customer_addresses__postal_code'] ?? '' ,
            'country' => $postData['customer_addresses__country'] ?? '' ,
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'CustomerAddresses gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'CustomerAddresses aktualisiert'
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'CustomerAddresses gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM customer_addresses WHERE id = ?"
        );

        $stmt->bind_param("s", $id);
        $stmt->execute();

        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function save(array $data): string
    {
        $id = $this->uuid();

$user_id = $data['user_id'] ?? '';
$type = $data['type'] ?? '';
$street = $data['street'] ?? '';
$city = $data['city'] ?? '';
$postal_code = $data['postal_code'] ?? '';
$country = $data['country'] ?? '';

$stmt = $this->db->prepare("
    INSERT INTO customer_addresses (
        id,
        user_id,
        type,
        street,
        city,
        postal_code,
        country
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
    $type,
    $street,
    $city,
    $postal_code,
    $country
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
$type = $data['type'] ?? '';
$street = $data['street'] ?? '';
$city = $data['city'] ?? '';
$postal_code = $data['postal_code'] ?? '';
$country = $data['country'] ?? '';

$stmt = $this->db->prepare("
    UPDATE customer_addresses
    SET
        user_id = ?,
        type = ?,
        street = ?,
        city = ?,
        postal_code = ?,
        country = ?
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
    $type,
    $street,
    $city,
    $postal_code,
    $country,
    $id
);

if (!$stmt->execute()) {
    throw new \RuntimeException(
        $stmt->error
    );
}

return true;
    }

    public function delete(string $id): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM customer_addresses WHERE id = ?"
        );

        $stmt->bind_param("s", $id);

        return $stmt->execute();
    }

    private function uuid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
