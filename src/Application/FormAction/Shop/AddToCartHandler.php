<?php

declare(strict_types=1);

namespace CMS\Application\FormAction\Shop;

use mysqli;
use CMS\Repository\Shop\StockManager;
use RuntimeException;

final class AddToCartHandler
{
    public function __construct(
        private mysqli $db
    ) {
    }

    public function handle(
        array $postData,
        array $pageMeta = []
    ): array {
        $stockManager = new StockManager($this->db);

        $productId = trim(
            (string)($postData['product_id'] ?? '')
        );

        $quantity = (int)(
            $postData['quantity'] ?? 1
        );

        if ($productId === '') {
            throw new RuntimeException(
                'Keine Produkt-ID übergeben.'
            );
        }

        $availableStock = $stockManager->getStock($productId);

        if ($availableStock === null) {
            throw new RuntimeException(
                'Produkt nicht gefunden.'
            );
        }

        if ($quantity > $availableStock) {
            throw new RuntimeException(
                'Nicht genügend Bestand. Verfügbar: '
                . $availableStock
                . ', benötigt: '
                . $quantity
                . '.'
            );
        }

        if ($quantity < 1) {
            $quantity = 1;
        }

        $stmt = $this->db->prepare("
            SELECT id
            FROM products
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException(
                'Produktprüfung fehlgeschlagen: '
                . $this->db->error
            );
        }

        $stmt->bind_param(
            's',
            $productId
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'Produktprüfung fehlgeschlagen: '
                . $error
            );
        }

        $product = $stmt
            ->get_result()
            ->fetch_assoc();

        $stmt->close();

        if (!$product) {
            throw new RuntimeException(
                'Produkt nicht gefunden.'
            );
        }

        if (!$stockManager->decreaseStock($productId, $quantity)) {
            throw new RuntimeException(
                'Bestand konnte nicht aktualisiert werden.'
            );
        }

        if (!isset($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }

        if (!isset($_SESSION['cart'][$productId])) {
            $_SESSION['cart'][$productId] = 0;
        }

        $_SESSION['cart'][$productId] += $quantity;

        $cartCount = array_sum(
            $_SESSION['cart']
        );

        return [
            'success'    => true,
            'message'    => 'Produkt wurde in den Warenkorb gelegt.',
            'cart_count' => $cartCount,
            'redirect'   => '/de/shop?product=' . rawurlencode($productId),
        ];
    }
}
