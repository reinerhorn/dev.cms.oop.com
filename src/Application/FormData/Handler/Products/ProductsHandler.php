<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Handler\Products;

use CMS\Application\Interface\CrudHandlerInterface;

final class ProductsHandler implements CrudHandlerInterface
{
    public function __construct(
        private \mysqli $db
    ) {}

    public function handle(array $postData, array $pageMeta = []): array
    {
        $action = $postData['action'] ?? '';

        $id = trim((string)(
            $postData['id']
            ?? $postData['products__id']
            ?? $postData['products_load_id']
            ?? ''
        ));

        $data = [
'name' => $postData['products__name'] ?? '' ,
            'description' => $postData['products__description'] ?? '' ,
            'price' => $postData['products__price'] ?? '' ,
            'stock' => $postData['products__stock'] ?? '' ,
            'category_id' => $postData['products__category_id'] ?? '' ,
        ];

        if (str_contains($action, 'delete')) {
            $this->delete($id);

            return [
                'success' => true,
                'message' => 'Products gelöscht'
            ];
        }

        if ($id !== '') {
            $this->update($id, $data);

            return [
                'success' => true,
                'message' => 'Products aktualisiert',
                'id' => $id
            ];
        }

        $newId = $this->save($data);

        return [
            'success' => true,
            'message' => 'Products gespeichert',
            'id' => $newId
        ];
    }

    public function load(string $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM `products` WHERE `id` = ?"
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
$description = $data['description'] ?? '';
$price = $data['price'] ?? '';
$stock = $data['stock'] ?? '';
$category_id = $data['category_id'] ?? '';

$stmt = $this->db->prepare("
    INSERT INTO products (
        id,
        name,
        description,
        price,
        stock,
        category_id
    )
    VALUES (?, ?, ?, ?, ?, ?)
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "ssssss",
    $id,
    $name,
    $description,
    $price,
    $stock,
    $category_id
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
$description = $data['description'] ?? '';
$price = $data['price'] ?? '';
$stock = $data['stock'] ?? '';
$category_id = $data['category_id'] ?? '';

$stmt = $this->db->prepare("
    UPDATE products
    SET
        name = ?,
        description = ?,
        price = ?,
        stock = ?,
        category_id = ?
    WHERE id = ?
");

if (!$stmt) {
    throw new \RuntimeException(
        $this->db->error
    );
}

$stmt->bind_param(
    "ssssss",
    $name,
    $description,
    $price,
    $stock,
    $category_id,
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
    DELETE FROM products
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
