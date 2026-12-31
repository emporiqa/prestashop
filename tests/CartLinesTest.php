<?php
/**
 * Locks in how the chat changes a cart that holds customised products (a
 * mug with a text), and what its cart shows.
 *
 * What must never regress:
 * - a customised line is changed, removed or cleared by its own
 *   id_customization. Without it PrestaShop works on the plain line of the
 *   same product: "+" adds a second mug without the text, "remove" removes
 *   the wrong one or nothing and still answers yes;
 * - when a product is in the cart with several texts, the chat cannot say
 *   which it means, so nothing changes;
 * - a plain line reaches PrestaShop with the same arguments as before;
 * - a quantity below the product's minimum is refused: PrestaShop's cart
 *   takes it and then refuses the whole cart at checkout;
 * - so is one above the stock: for a pack PrestaShop's cart takes it;
 * - the chat's cart names the options and shows prices with or without tax
 *   as the cart page does for this customer.
 *
 * Self-contained (no PHPUnit, no PrestaShop): PrestaShop classes are stubbed
 * and the real EmporiqaCartHandler is loaded.
 *
 * Run: php tests/CartLinesTest.php
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
define('_PS_VERSION_', '8.1.0');

class TaxConfiguration
{
    public static $includeTaxes = true;

    public function includeTaxes()
    {
        return self::$includeTaxes;
    }
}

class Validate
{
    public static function isLoadedObject($object)
    {
        return is_object($object) && !empty($object->id);
    }
}

class Currency
{
    public $id = 1;
    public $iso_code = 'EUR';
}

class Link
{
    public function getPageLink($page)
    {
        return 'https://shop.test/' . $page;
    }

    public function getProductLink($id)
    {
        return 'https://shop.test/' . $id;
    }
}

class Product
{
    /** @var int */
    public static $stock = 50;

    public static function getQuantity($id)
    {
        return self::$stock;
    }

    public static function isAvailableWhenOutOfStock($outOfStock)
    {
        return $outOfStock === 1;
    }
}

class ProductAttribute
{
    public static function checkAttributeQty($id, $quantity)
    {
        return Product::$stock >= $quantity;
    }
}

class StockAvailable
{
    /** @var int */
    public static $outOfStock = 0;

    public static function outOfStock($id)
    {
        return self::$outOfStock;
    }
}

class Cart
{
    public $id = 9;
    public $id_currency = 1;

    /** @var array[] getProducts() rows */
    public $rows = [];

    /** @var array[] calls that change the cart */
    public $calls = [];

    public function getProducts($refresh = false)
    {
        return $this->rows;
    }

    public function getProductQuantity($id, $variationId = 0)
    {
        return ['quantity' => array_sum(array_column($this->rows, 'cart_quantity'))];
    }

    public function updateQty(...$args)
    {
        $this->calls[] = array_merge(['updateQty'], $args);

        return true;
    }

    public function deleteProduct(...$args)
    {
        $this->calls[] = array_merge(['deleteProduct'], $args);

        return true;
    }

    public function getOrderTotal($withTaxes = true)
    {
        return $withTaxes ? 24.0 : 20.0;
    }
}

class Context
{
    public $cart;
    public $link;
}

require __DIR__ . '/../classes/EmporiqaCartHandler.php';

$failures = 0;
function check($label, $ok)
{
    global $failures;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$ok) {
        ++$failures;
    }
}

function line($customization, $quantity, array $more = [])
{
    return $more + [
        'id_product' => '5', 'id_product_attribute' => '0', 'id_customization' => $customization,
        'cart_quantity' => (string) $quantity, 'minimal_quantity' => '1', 'name' => 'Mug', 'price' => 10.0, 'price_wt' => 12.0,
    ];
}

function act(array $rows, $method, ...$args)
{
    $context = new Context();
    $context->cart = new Cart();
    $context->cart->rows = $rows;
    $context->link = new Link();

    return [(new EmporiqaCartHandler($context))->$method(...$args), $context->cart->calls];
}

echo "Scenario 1: a plain line reaches PrestaShop as before\n";
$plain = [line(null, 2)];
check('more', act($plain, 'update', 'product-5', '', 3)[1] === [['updateQty', 1, 5, null, false, 'up']]);
check('fewer', act($plain, 'update', 'product-5', '', 1)[1] === [['updateQty', 1, 5, null, false, 'down']]);
$minimum = [line(null, 4, ['minimal_quantity' => '3'])];
[$answer, $calls] = act($minimum, 'update', 'product-5', '', 2);
check('below the minimum of 3: refused, as when it is added', $calls === [] && $answer['success'] === false
    && $answer['error'] === 'Minimum quantity not reached.');
check('down to the minimum', act($minimum, 'update', 'product-5', '', 3)[1] === [['updateQty', 1, 5, null, false, 'down']]);
Product::$stock = 3;
check('up to the stock of 3', act($plain, 'update', 'product-5', '', 3)[1] === [['updateQty', 1, 5, null, false, 'up']]);
[$answer, $calls] = act($plain, 'update', 'product-5', '', 4);
check('above it: refused', $calls === [] && $answer['success'] === false && $answer['error'] === 'Not enough stock.');
check('fewer than now, still above it: done', act([line(null, 9)], 'update', 'product-5', '', 5)[1] === [['updateQty', 4, 5, null, false, 'down']]);
StockAvailable::$outOfStock = 1;
check('above it with orders allowed out of stock', act($plain, 'update', 'product-5', '', 4)[1] === [['updateQty', 2, 5, null, false, 'up']]);
Product::$stock = 50;
StockAvailable::$outOfStock = 0;
check('remove', act($plain, 'remove', 'product-5')[1] === [['deleteProduct', 5, 0, 0]]);
check('clear', act($plain, 'clear')[1] === [['deleteProduct', 5, 0, 0]]);
check('a combination', act([line(null, 1, ['id_product_attribute' => '11'])], 'update', 'product-5', 'variation-11', 2)[1] === [['updateQty', 1, 5, 11, false, 'up']]);

echo "Scenario 2: the only line has a text\n";
$anna = [line('31', 2)];
check('more', act($anna, 'update', 'product-5', '', 3)[1] === [['updateQty', 1, 5, null, 31, 'up']]);
check('fewer', act($anna, 'update', 'product-5', '', 1)[1] === [['updateQty', 1, 5, null, 31, 'down']]);
check('remove', act($anna, 'remove', 'product-5')[1] === [['deleteProduct', 5, 0, 31]]);

echo "Scenario 3: two lines the chat cannot tell apart\n";
$two = [line(null, 1), line('31', 1)];
[$answer, $calls] = act($two, 'update', 'product-5', '', 2);
check('a change is refused and says where to do it', $calls === [] && $answer['success'] === false && strpos($answer['error'], 'cart page') !== false);
[$answer, $calls] = act($two, 'remove', 'product-5');
check('a removal too', $calls === [] && $answer['success'] === false);
check('clear removes both', act($two, 'clear')[1] === [['deleteProduct', 5, 0, 0], ['deleteProduct', 5, 0, 31]]);

echo "Scenario 4: what the chat's cart shows\n";
$sizes = [line(null, 1, ['id_product_attribute' => '11', 'attributes_small' => 'S - White']), line(null, 1, ['attributes_small' => '0']), line(null, 1, ['attributes_small' => ''])];
$cart = act($sizes, 'get')[0]['cart'];
check('the options after the name, the size 0 too, a product without options as before', array_column($cart['items'], 'name') === ['Mug - S - White', 'Mug - 0', 'Mug']);
check('prices with tax', $cart['items'][0]['unit_price'] === 12.0 && $cart['total'] === 24.0);
TaxConfiguration::$includeTaxes = false;
$cart = act($sizes, 'get')[0]['cart'];
check('prices without tax for a group that sees them so', $cart['items'][0]['unit_price'] === 10.0 && $cart['total'] === 20.0);

if ($failures > 0) {
    echo "\n{$failures} assertion(s) FAILED\n";
    exit(1);
}
echo "\nAll assertions passed\n";
