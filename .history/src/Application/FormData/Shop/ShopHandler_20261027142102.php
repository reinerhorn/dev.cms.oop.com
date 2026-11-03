<?php

declare(strict_types=1);

namespace CMS\Application\FormData\Shop;

use mysqli;
use RuntimeException;

final class ShopHandler
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Verarbeitet Shop-POST-Aktionen über den FormActionDispatcher.
     */
    public function handle(
        array $postData,
        array $pageMeta
    ): array {
        // Ausschließlich POST-Anfragen verarbeiten.
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return [
                'success' => false,
                'message' => 'Ungültige Anfrage.',
            ];
        }

        // Die Action stammt aus dem übergebenen POST-JSON/Formular.
        $action = trim((string) (
            $postData['action']
            ?? $postData['shop_action']
            ?? ''
        ));
        if ($action === '') {

            return [
                'success' => false,
                'message' => 'Keine Aktion übergeben.',
            ];
        }

        $productId = trim((string) (
            $postData['product_id'] ?? ''
        ));

        if ($productId === '') {
            return [
                'success' => false,
                'message' => 'Keine Produkt-ID übergeben.',
            ];
        }

        // Produkt und Lagerbestand prüfen.
        $stmt = $this->db->prepare(
            'SELECT stock
             FROM products
             WHERE id = ?
             LIMIT 1'
        );

        if (!$stmt) {
            throw new RuntimeException(
                'ShopHandler: Prepare fehlgeschlagen: '
                    . $this->db->error
            );
        }

        $stmt->bind_param('s', $productId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'ShopHandler: Abfrage fehlgeschlagen: '
                    . $error
            );
        }

        $result = $stmt->get_result();
        $product = $result->fetch_assoc();
        $stmt->close();

        if (!$product) {
            return [
                'success' => false,
                'message' => 'Produkt nicht gefunden.',
            ];
        }

        $stock = (int) $product['stock'];

        if ($stock <= 0) {
            return [
                'success' => false,
                'message' => 'Produkt ist nicht auf Lager.',
            ];
        }

        // Warenkorb initialisieren.
        if (
            !isset($_SESSION['cart'])
            || !is_array($_SESSION['cart'])
        ) {
            $_SESSION['cart'] = [];
        }

        $currentQuantity = (int) (
            $_SESSION['cart'][$productId] ?? 0
        );

        if ($currentQuantity >= $stock) {
            return [
                'success' => false,
                'message' =>
                'Die verfügbare Lagerbestandsmenge ist erreicht.',
            ];
        }

        // Produktmenge erhöhen.
        $_SESSION['cart'][$productId] = $currentQuantity + 1;

        return [
            'success' => true,
            'message' => 'Produkt wurde zum Warenkorb hinzugefügt.',
            'cart_count' => array_sum($_SESSION['cart']),
        ];
    }
}
