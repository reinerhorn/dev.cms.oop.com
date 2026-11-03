<?php

declare(strict_types=1);

namespace CMS\Application\Plugin\Shop;

use CMS\Application\Interface\HandlerInterface;
use CMS\Application\Service\ButtonService;
use CMS\Plugin\Admin\PluginFormular;
use mysqli;

class ShopGetHandler implements HandlerInterface
{
    public static function loadByUuid(
        mysqli $db,
        string $pluginContentUuid,
        string $language
    ): array {
        return self::loadShop($db, $pluginContentUuid, $language);
    }

    public static function loadByPage(
        mysqli $db,
        string $pageUuid,
        string $language
    ): array {
        return self::loadShop($db, '', $language);
    }

    private static function loadShop(
        mysqli $db,
        string $pluginContentUuid,
        string $language
    ): array
    {
        $form = [];

        if ($pluginContentUuid !== '') {
            $form = PluginFormular::loadByUuid(
                $db,
                $pluginContentUuid,
                $language
            );
        }

        $formId = trim(
            (string)($form['config']['form_id'] ?? '')
        );

        $buttons = [];

        if ($formId !== '') {
            $buttons = ButtonService::getByFormId(
                $db,
                $formId
            );
        }

        if (isset($_GET['cart']) && $_GET['cart'] === 'reset') {
            unset($_SESSION['cart']);
            $_SESSION['cart'] = [];
        }

        $cart = $_SESSION['cart'] ?? [];

        if (isset($_GET['cart']) && $_GET['cart'] === '1') {
            return self::loadCart($db, $cart, $buttons);
        }

        $productId = trim((string)($_GET['product'] ?? ''));

        if ($productId !== '') {
            return self::loadProduct($db, $productId, $form, $buttons);
        }

        $categoryId = trim((string)($_GET['category'] ?? ''));

        if ($categoryId !== '') {
            return self::loadProductsByCategory(
                $db,
                $categoryId,
                $form,
                $buttons
            );
        }

        return self::loadCategories($db, $buttons);
    }

    private static function loadCategories(
        mysqli $db,
        array $buttons = []
    ): array
    {
        $sql = "
            SELECT
                id,
                parent_id,
                name,
                description
            FROM categories
            WHERE parent_id IS NULL
            ORDER BY name ASC
        ";

        $result = $db->query($sql);

        if (!$result) {
            throw new \RuntimeException(
                'ShopGetHandler: categories query failed: ' . $db->error
            );
        }

        $categories = $result->fetch_all(MYSQLI_ASSOC);

        foreach ($categories as &$category) {
            $category['buttons'] = $buttons;
        }

        unset($category);

        return $categories;
    }

    private static function loadCart(
        mysqli $db,
        array $cart,
        array $buttons = []
    ): array
    {
        if (!$cart) {
            return [
                '_shop_mode' => 'cart',
                'items' => [],
                'buttons' => $buttons,
            ];
        }

        $items = [];

        foreach ($cart as $productId => $quantity) {
            $stmt = $db->prepare("
                SELECT
                    products.id,
                    products.name,
                    products.description,
                    products.price,
                    products.stock,
                    vat.rate AS vat_rate
                FROM products
                LEFT JOIN vat
                    ON vat.vat_uuid = products.vat_uuid
                WHERE products.id = ?
                LIMIT 1
            ");

            if (!$stmt) {
                throw new \RuntimeException(
                    'ShopGetHandler: cart query prepare failed: ' . $db->error
                );
            }

            $stmt->bind_param('s', $productId);

            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();

                throw new \RuntimeException(
                    'ShopGetHandler: cart query failed: ' . $error
                );
            }

            $product = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$product) {
                continue;
            }

            $product['quantity'] = (int)$quantity;

            $netPrice = (float)$product['price'];
            $vatRate = (float)($product['vat_rate'] ?? 0);

            $netTotal = $netPrice * $product['quantity'];
            $vatTotal = $netTotal * ($vatRate / 100);
            $grossTotal = $netTotal + $vatTotal;

            $product['net_total'] = $netTotal;
            $product['vat_total'] = $vatTotal;
            $product['gross_total'] = $grossTotal;

            $items[] = $product;
        }

        return [
            '_shop_mode' => 'cart',
            'items' => $items,
            'buttons' => $buttons,
        ];
    }

    private static function loadProducts(
        mysqli $db,
        array $form = [],
        array $buttons = []
    ): array
    {
        $sql = "
            SELECT
                products.id,
                products.name,
                products.description,
                products.price,
                products.stock,
                products.category_id,
                categories.name AS category_name,
                categories.parent_id AS category_parent_id,
                products.created_at
            FROM products
            LEFT JOIN categories
                ON categories.id = products.category_id
            ORDER BY products.name ASC
        ";

        $result = $db->query($sql);

        if (!$result) {
            throw new \RuntimeException(
                'ShopGetHandler: products query failed: ' . $db->error
            );
        }

        $products = $result->fetch_all(MYSQLI_ASSOC);

        $cart = $_SESSION['cart'] ?? [];
        $cartCount = array_sum($cart);

        foreach ($products as &$product) {
            $product['cart_count'] = $cartCount;
            $product['description_short'] =
                mb_strimwidth(
                    (string)$product['description'],
                    0,
                    100,
                    '...',
                    'UTF-8'
                );

            $product['form'] = $form;
            $product['buttons'] = $buttons;
        }

        unset($product);

        return $products;
    }

    private static function loadProduct(
        mysqli $db,
        string $productId,
        array $form = [],
        array $buttons = []
    ): array
    {
        $stmt = $db->prepare("
            SELECT
                id,
                name,
                description,
                price,
                stock,
                category_id,
                created_at
            FROM products
            WHERE id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new \RuntimeException(
                'ShopGetHandler: product query prepare failed: ' . $db->error
            );
        }

        $stmt->bind_param('s', $productId);

        if (!$stmt->execute()) {
            throw new \RuntimeException(
                'ShopGetHandler: product query failed: ' . $stmt->error
            );
        }

        $result = $stmt->get_result();
        $product = $result->fetch_assoc();

        $stmt->close();

        if (!$product) {
            return [];
        }

        $product['form'] = $form;
        $product['buttons'] = $buttons;

        return [$product];
    }
}
