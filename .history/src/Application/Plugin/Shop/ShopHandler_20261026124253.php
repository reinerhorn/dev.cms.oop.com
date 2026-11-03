<?php

declare(strict_types=1);

namespace CMS\Application\Plugin\Shop;

use CMS\Application\FormAction\FormConfigProcessor;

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
        $stmt = $db->prepare("
            SELECT pc.plugin_content_uuid
            FROM page_config pc
            INNER JOIN plugin p
                ON p.plugin_uuid = pc.fk_plugin_uuid
            WHERE pc.fk_page_uuid = ?
              AND p.handler_class = 'ShopGetHandler'
              AND p.is_active = 1
            ORDER BY pc.idx ASC
           
        ");

        if (!$stmt) {
            throw new \RuntimeException(
                'ShopGetHandler: page config prepare failed: ' . $db->error
            );
        }

        $stmt->bind_param('s', $pageUuid);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException(
                'ShopGetHandler: page config query failed: ' . $error
            );
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || empty($row['plugin_content_uuid'])) {
            return [];
        }

        return self::loadShop(
            $db,
            (string)$row['plugin_content_uuid'],
            $language
        );
    }

    private static function loadShop(
        mysqli $db,
        string $pluginContentUuid,
        string $language
    ): array
    {
        $form = [];
        $buttons = [];
        $config = [];

        // Konfiguration anhand der bereits übergebenen UUID laden
        if ($pluginContentUuid !== '') {
            $stmt = $db->prepare("
                SELECT
                    id,
                    config_json,
                    headline,
                    text,
                    fk_language_id
                FROM p_content_formular
                WHERE id = ?
                LIMIT 1
            ");

            if (!$stmt) {
                throw new \RuntimeException(
                    'ShopGetHandler: config prepare failed: ' . $db->error
                );
            }

            $stmt->bind_param('s', $pluginContentUuid);

            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();

                throw new \RuntimeException(
                    'ShopGetHandler: config query failed: ' . $error
                );
            }

            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $config = FormConfigProcessor::fromJson(
                    $row['config_json'] ?? null
                );

                $config = FormConfigProcessor::resolveOptions(
                    $db,
                    $config
                );

                $config['id'] = $row['id'];
                $config['headline'] = $row['headline'];
                $config['text'] = $row['text'];
                $config['fk_language_id'] = $row['fk_language_id'];
            }
        }

        // Buttons zentral anhand der DB-Formularzuordnung laden
        $formId = (string)($config['form_id'] ?? 'shop_catalog_form');
        $buttons = ButtonService::getByFormId($db, $formId);

        if (isset($_GET['cart']) && $_GET['cart'] === 'reset') {
            unset($_SESSION['cart']);
            $_SESSION['cart'] = [];
        }

        // Produkt zum Warenkorb hinzufügen
        if (
            ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            && ($_POST['shop_action'] ?? '') === 'add_to_cart'
        ) {
            $productId = trim((string)($_POST['product_id'] ?? ''));

            if ($productId !== '') {
                $stmt = $db->prepare("
                    SELECT stock
                    FROM products
                    WHERE id = ?
                    LIMIT 1
                ");

                if (!$stmt) {
                    throw new \RuntimeException(
                        'ShopGetHandler: add-to-cart prepare failed: '
                        . $db->error
                    );
                }

                $stmt->bind_param('s', $productId);

                if (!$stmt->execute()) {
                    $error = $stmt->error;
                    $stmt->close();

                    throw new \RuntimeException(
                        'ShopGetHandler: add-to-cart query failed: '
                        . $error
                    );
                }

                $product = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($product && (int)$product['stock'] > 0) {
                    $cart = $_SESSION['cart'] ?? [];
                    $currentQuantity = (int)($cart[$productId] ?? 0);
                    $stock = (int)$product['stock'];

                    if ($currentQuantity < $stock) {
                        $cart[$productId] = $currentQuantity + 1;
                    }

                    $_SESSION['cart'] = $cart;
                }
            }
        }

        $cart = $_SESSION['cart'] ?? [];

        if (isset($_GET['cart']) && $_GET['cart'] === '1') {
            $result = self::loadCart($db, $cart, $buttons);
        } else {
            $productId = trim((string)($_GET['product'] ?? ''));

            if ($productId !== '') {
                $result = self::loadProduct(
                    $db,
                    $productId,
                    $form,
                    $buttons
                );
            } else {
                $result = self::loadCatalog(
                    $db,
                    $form,
                    $buttons
                );
            }
        }

        $result['config'] = $config;

        return $result;
    }

    private static function loadCatalog(
        mysqli $db,
        array $form = [],
        array $buttons = []
    ): array
    {
        $search = trim((string)($_GET['Q'] ?? $_GET['q'] ?? ''));
        $categoryId = trim((string)($_GET['category'] ?? ''));
        $availableOnly = (($_GET['available'] ?? '') === '1');
        $sort = (string)($_GET['sort'] ?? 'name');

        switch ($sort) {
            case 'price_asc':
                $orderBy = 'products.price ASC, products.name ASC';
                break;
            case 'price_desc':
                $orderBy = 'products.price DESC, products.name ASC';
                break;
            case 'newest':
                $orderBy = 'products.created_at DESC, products.name ASC';
                break;
            default:
                $sort = 'name';
                $orderBy = 'products.name ASC';
                break;
        }

        $categories = self::loadCategories($db, $buttons);

        $sql = "
            SELECT
                products.id,
                products.name,
                products.description,
                products.price,
                products.stock,
                products.category_id,
                categories.name AS category_name,
                products.created_at
            FROM products
            LEFT JOIN categories
                ON categories.id = products.category_id
            WHERE (? = '' OR products.category_id = ?)
              AND (
                    ? = ''
                    OR products.name LIKE ?
                    OR products.description LIKE ?
              )
              AND (? = 0 OR products.stock > 0)
            ORDER BY {$orderBy}
        ";

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            throw new \RuntimeException(
                'ShopGetHandler: catalog prepare failed: ' . $db->error
            );
        }

        $like = '%' . $search . '%';
        $availableValue = $availableOnly ? 1 : 0;

        $stmt->bind_param(
            'sssssi',
            $categoryId,
            $categoryId,
            $search,
            $like,
            $like,
            $availableValue
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();

            throw new \RuntimeException(
                'ShopGetHandler: catalog query failed: ' . $error
            );
        }

        $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($products as &$product) {
            $product['description_short'] = mb_strimwidth(
                (string)($product['description'] ?? ''),
                0,
                140,
                '...',
                'UTF-8'
            );
            $product['is_available'] = (int)$product['stock'] > 0;
            $product['form'] = $form;
            $product['buttons'] = $buttons;
        }

        unset($product);

        return [
            '_shop_mode' => 'catalog',
            'categories' => $categories,
            'products' => $products,
            'search' => $search,
            'selected_category' => $categoryId,
            'available_only' => $availableOnly,
            'sort' => $sort,
            'cart_count' => array_sum($_SESSION['cart'] ?? []),
            'buttons' => $buttons,
        ];
    }

    private static function loadCategories(
        mysqli $db,
        array $buttons = []
    ): array
    {
        $sql = "
            SELECT
                id,
                name,
                description
            FROM categories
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

    private static function loadProductsByCategory(
        mysqli $db,
        string $categoryId,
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
                products.created_at
            FROM products
            LEFT JOIN categories
                ON categories.id = products.category_id
            WHERE products.category_id = ?
            ORDER BY products.name ASC
        ";

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            throw new \RuntimeException(
                'ShopGetHandler: category products prepare failed: ' . $db->error
            );
        }

        $stmt->bind_param('s', $categoryId);

        if (!$stmt->execute()) {
            throw new \RuntimeException(
                'ShopGetHandler: category products query failed: ' . $stmt->error
            );
        }

        $result = $stmt->get_result();
        $products = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $cart = $_SESSION['cart'] ?? [];
        $cartCount = array_sum($cart);

        foreach ($products as &$product) {
            $product['cart_count'] = $cartCount;
            $product['description_short'] = mb_strimwidth(
                (string) ($product['description'] ?? ''),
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

        return [
            '_shop_mode' => 'product',
            'product' => $product,
            'buttons' => $buttons,
        ];
    }
}
