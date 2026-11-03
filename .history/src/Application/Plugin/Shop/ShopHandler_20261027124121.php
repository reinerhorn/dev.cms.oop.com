<?php

declare(strict_types=1);

namespace CMS\Application\Plugin\Shop;

use CMS\Application\Interface\HandlerInterface;
use mysqli;

class ShopHandler implements HandlerInterface
{
    public static function loadByUuid(
        mysqli $db,
        string $pluginContentUuid,
        string $language
    ): array {
        return [];
    }

    public static function handlePost(mysqli $db): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return [
                'success' => false,
                'message' => 'Ungültige Anfrage.',
            ];
        }

        if (($_POST['shop_action'] ?? '') !== 'add_to_cart') {
            return [
                'success' => false,
                'message' => 'Unbekannte Shop-Aktion.',
            ];
        }

        $productId = trim((string)($_POST['product_id'] ?? ''));

        if ($productId === '') {
            return [
                'success' => false,
                'message' => 'Keine Produkt-ID übergeben.',
            ];
        }

        $stmt = $db->prepare("
            SELECT stock
            FROM products
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new \RuntimeException(
                'ShopHandler: prepare failed: ' . $db->error
            );
        }

        $stmt->bind_param('s', $productId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException(
                'ShopHandler: query failed: ' . $error
            );
        }

        $product = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$product) {
            return [
                'success' => false,
                'message' => 'Produkt nicht gefunden.',
            ];
        }

        $stock = (int)$product['stock'];

        if ($stock <= 0) {
            return [
                'success' => false,
                'message' => 'Produkt ist nicht auf Lager.',
            ];
        }

        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }

        $currentQuantity = (int)($_SESSION['cart'][$productId] ?? 0);

        if ($currentQuantity >= $stock) {
            return [
                'success' => false,
                'message' => 'Die verfügbare Lagerbestandsmenge ist erreicht.',
            ];
        }

        $_SESSION['cart'][$productId] = $currentQuantity + 1;

        return [
            'success' => true,
            'message' => 'Produkt wurde zum Warenkorb hinzugefügt.',
            'cart_count' => array_sum($_SESSION['cart']),
        ];
    }
}
