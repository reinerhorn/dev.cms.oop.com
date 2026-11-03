<?php

declare(strict_types=1);

namespace CMS\Application\Repository\Shop; 

use mysqli;
use InvalidArgumentException;

final class ProductManager
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Sucht Produkte anhand der JSON-Formularkonfiguration.
     *
     * Erwartete Suchdefinition:
     * fields[].name = Q
     * fields[].search.columns = name, description
     *
     * @return array{
     *     success: bool,
     *     products: array,
     *     form_values: array,
     *     count: int
     * }
     */
    public function search(
        array $config,
        string $searchTerm,
        string $categoryId = ''
    ): array {
        $entity = $config['entity'] ?? [];

        if (($entity['table'] ?? '') !== 'products') {
            throw new InvalidArgumentException(
                'ProductManager unterstützt nur die Tabelle products.'
            );
        }

        // Suchdefinition aus der vorhandenen JSON-Konfiguration lesen.
        $searchColumns = [];

        foreach (($config['fields'] ?? []) as $field) {
            if (($field['name'] ?? '') !== 'Q1') {
                continue;
            }

            if (($field['enabled'] ?? true) !== true) {
                break;
            }

            $searchDefinition = $field['search'] ?? [];

            if (strtoupper(
                (string) ($searchDefinition['operator'] ?? '')
            ) !== 'LIKE') {
                throw new InvalidArgumentException(
                    'Die Produktsuche erwartet den Operator LIKE.'
                );
            }

            $allowedColumns = ['name', 'description'];

            foreach (($searchDefinition['columns'] ?? []) as $column) {
                if (!in_array($column, $allowedColumns, true)) {
                    throw new InvalidArgumentException(
                        'Ungültige Suchspalte: ' . $column
                    );
                }

                $searchColumns[] = $column;
            }

            break;
        }

        $searchColumns = array_values(array_unique($searchColumns));

        if ($searchColumns === []) {
            throw new InvalidArgumentException(
                'Keine gültigen Suchspalten für Q konfiguriert.'
            );
        }

        $searchTerm = trim($searchTerm);

        // Ohne Suchbegriff keine Treffer zurückgeben.
        if ($searchTerm === '') {
            return [
                'success' => true,
                'products' => [],
                'form_values' => [],
                'count' => 0,
            ];
        }

        // Suchbedingungen aus den erlaubten Spalten aufbauen.
        $conditions = [];

        foreach ($searchColumns as $column) {
            $conditions[] = "`{$column}` LIKE ?";
        }

        $sql = '
            SELECT
                id,
                name,
                description,
                price,
                stock,
                category_id
            FROM products
            WHERE (' . implode(' OR ', $conditions) . ')
        ';

        if ($categoryId !== '') {
            $sql .= ' AND category_id = ?';
        }

        $sql .= ' ORDER BY name ASC LIMIT 50';

        $stmt = $this->db->prepare($sql);

        $likeTerm = '%' . $searchTerm . '%';
        $parameters = array_fill(
            0,
            count($searchColumns),
            $likeTerm
        );

        $types = str_repeat('s', count($searchColumns));

        if ($categoryId !== '') {
            $types .= 's';
            $parameters[] = $categoryId;
        }

        $stmt->bind_param($types, ...$parameters);
        $stmt->execute();

        $result = $stmt->get_result();
        $products = [];

        while ($row = $result->fetch_assoc()) {
            $products[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'description' => $row['description'],
                'price' => $row['price'],
                'stock' => $row['stock'],
                'category_id' => $row['category_id'],
            ];
        }

        $stmt->close();

        // Die Felder des vorhandenen JSON-Formulars befüllen.
        $formValues = [];

        if (isset($products[0])) {
            $product = $products[0];

            $formValues = [
                'products__name' => $product['name'],
                'products__description' => $product['description'],
                'products__price' => $product['price'],
                'products__stock' => $product['stock'],
                'products__category_id' => $product['category_id'],
            ];
        }

        return [
            'success' => true,
            'products' => $products,
            'form_values' => $formValues,
            'count' => count($products),
        ];
    }
}
