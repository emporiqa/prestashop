<?php
/**
 * Locks in what a product sync sends for each shop of a multistore install:
 *
 * - a product link is built the way the shop's storefront builds it: from the
 *   product loaded in that language and shop (Link reads the rewrite of a
 *   product loaded in all languages in the context language) and with its
 *   default category's rewrite in that shop and language, which PrestaShop
 *   8's default product route puts in the path ({category:/}); no rewrite
 *   there means no category segment, as on the storefront, even though
 *   Product fills one from the context shop;
 * - a combination goes only to the channels of the shops that sell it (its
 *   product_attribute_shop rows), and a combination sold in no synced shop is
 *   not sent at all; the stock-only event follows the same rule;
 * - the parent's stock in a shop is the sum of the combinations sold there,
 *   it quotes a combination sold there, and in a shop that sells none of its
 *   combinations it is the simple product that shop sells;
 * - it is the same whichever shop is chosen in the back office, which is put
 *   back afterwards: PrestaShop lists only that shop's combinations, calls a
 *   product that shop does not sell not orderable and uses that shop's
 *   exchange rates and currencies for every shop;
 * - a pack's stock is PrestaShop's own count in each shop, in the full and in
 *   the stock-only event;
 * - a shop with stock management off sells everything, whatever its stock;
 * - a price the product page hides from a visitor is not sent, shop by shop,
 *   whoever is signed in when the sync runs; everything else still is;
 * - each shop's prices use its own exchange rate, and its own minimum
 *   quantity is sent;
 * - each shop's price is its own product page's, though PrestaShop keeps the
 *   first shop's visitor group, tax switch, tax address, rounding and ecotax
 *   rule for the whole request (the stubs below keep them the same way).
 *
 * Self-contained (no PHPUnit, no PrestaShop): PrestaShop classes are stubbed
 * and the real EmporiqaProductFormatter and EmporiqaChannelResolver are loaded.
 *
 * Run: php tests/MultistoreCatalogTest.php
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
define('_PS_VERSION_', '8.1.0');
define('_DB_PREFIX_', 'ps_');
define('PS_TAX_EXC', 1);

function pSQL($value)
{
    return addslashes((string) $value);
}

class Context
{
    public $customer;
    public $cart;
    public $country;
    public $currency;
    public $shop;
    public $employee;

    public function cloneContext()
    {
        return clone $this;
    }
}

class Customer
{
    public $id;
}

class Cart
{
    public $id;
}

class Country
{
    public $id;

    public function __construct($id = null)
    {
        $this->id = $id;
    }
}

class Shop
{
    public $id;

    public function __construct($id = 1)
    {
        $this->id = $id;
    }

    public const CONTEXT_SHOP = 1;
    public const CONTEXT_GROUP = 2;
    public const CONTEXT_ALL = 4;

    /** @var array{0: int, 1: int|null} */
    public static $context = [self::CONTEXT_ALL, null];

    public static function isFeatureActive()
    {
        return true;
    }

    public static function getContext()
    {
        return self::$context[0];
    }

    public static function setContext($type, $id = null)
    {
        self::$context = [$type, $id];
    }

    public static function getContextShopID()
    {
        return self::$context[0] === self::CONTEXT_SHOP ? self::$context[1] : null;
    }

    public static function getShops($active = true)
    {
        $shops = [];
        foreach ([1, 2, 3] as $id) {
            $shops[$id] = ['name' => 'Shop ' . $id, 'domain' => 'shop' . $id . '.test', 'domain_ssl' => 'shop' . $id . '.test'];
        }

        return $shops;
    }

    public function getBaseURL($ssl)
    {
        return 'https://shop' . $this->id . '.test/';
    }

    public static function getContextShopGroupID()
    {
        return self::$context[0] === self::CONTEXT_GROUP ? self::$context[1] : null;
    }
}

class Currency
{
    /** @var array<int, array<int, float>> shop => currency => rate; shop 1 has no dollars */
    public const RATES = [1 => [1 => 1.0], 2 => [1 => 1.0, 2 => 2.0], 3 => [1 => 1.0, 2 => 4.0]];

    /** @var array<int, float> as PrestaShop: the rate of the shop a currency was first read in */
    private static $rates = [];

    public $id;
    public $iso_code = 'EUR';

    public function __construct($id = null)
    {
        $this->id = $id;
    }

    public static function resetStaticCache()
    {
        self::$rates = [];
    }

    public static function rate($id)
    {
        return self::$rates[$id] = self::$rates[$id] ?? self::RATES[Shop::getContextShopID() ?: 1][$id] ?? 0.0;
    }

    public static function getCurrenciesByIdShop($shopId)
    {
        $rows = [];
        foreach (array_keys(self::RATES[$shopId]) as $id) {
            $rows[] = ['id_currency' => $id, 'iso_code' => [1 => 'EUR', 2 => 'USD'][$id], 'active' => 1, 'deleted' => 0, 'conversion_rate' => self::rate($id)];
        }

        return $rows;
    }
}

class Language
{
    public static function getLanguages($active, $shopId)
    {
        return [['id_lang' => 1, 'iso_code' => 'en'], ['id_lang' => 2, 'iso_code' => 'de']];
    }
}

class EmporiqaLanguageHelper
{
    public static function getEnabledLanguages()
    {
        return ['en', 'de'];
    }

    public static function getLangCode($language)
    {
        return $language['iso_code'];
    }
}

class Address
{
    public $id_country;
    public $id_state;
    public $postcode;

    // As PrestaShop: the shop's own address, kept by country only.
    public static function initialize($id = null, $geolocation = false)
    {
        $key = 'Address::initialize_' . md5((string) $GLOBALS['context']->country->id);
        if (!isset(Cache::$local[$key])) {
            $address = new self();
            $address->id_country = $GLOBALS['context']->country->id;
            $address->id_state = Configuration::get('PS_SHOP_STATE_ID');
            $address->postcode = Configuration::get('PS_SHOP_CODE');
            Cache::$local[$key] = $address;
        }

        return Cache::$local[$key];
    }
}

class Tax
{
    public $rate;

    public function __construct($id = null)
    {
        $this->rate = $id;
    }
}

class TaxCalculator
{
    public $taxes;

    public function __construct(array $taxes = [], $method = 1)
    {
        $this->taxes = $taxes;
    }

    public function factor()
    {
        return 1 + array_sum(array_column($this->taxes, 'rate')) / 100;
    }
}

class TaxRulesTaxManager
{
    /** @var string|null as PrestaShop: the tax switch of the first shop that asked */
    public static $enabled;
    public $tax_calculator;
    private $address;
    private $type;

    public function __construct(Address $address, $type)
    {
        $this->address = clone $address;
        $this->type = $type;
    }

    public function getTaxCalculator()
    {
        if (isset($this->tax_calculator)) {
            return $this->tax_calculator;
        }
        self::$enabled = self::$enabled ?? Configuration::get('PS_TAX');
        $rate = Db::TAX_RATES[$this->type . '-' . $this->address->id_state] ?? 0;

        return new TaxCalculator(self::$enabled && $rate ? [new Tax($rate)] : []);
    }
}

class TaxManagerFactory
{
    public static $managers = [];

    public static function getManager(Address $address, $type)
    {
        $key = $address->id_country . '-' . (int) $address->id_state . '-' . $address->postcode . '-' . $type;

        return self::$managers[$key] = self::$managers[$key] ?? new TaxRulesTaxManager($address, $type);
    }
}

class Tools
{
    /** @var string|null as PrestaShop: the rounding of the first shop that asked */
    public static $round_mode;

    public static function replaceAccentedChars($value)
    {
        return $value;
    }
}

class DbQuery
{
    public function __call($name, $args)
    {
    }
}

class Configuration
{
    /** @var int[] the shops with stock management off */
    public static $noStockManagement = [];

    /** @var array<string, int[]> setting => the shops where it is on */
    public static $on = [];

    /** @var array<string, array<int, int>> setting => shop => value */
    public static $values = [];

    /** @var bool the Visitor group's "Show prices"; a signed-in customer sees them */
    public static $visitorSeesPrices = true;

    public static function showPrices()
    {
        return (self::$visitorSeesPrices && Group::getCurrent()->id !== Group::SEES_NO_PRICES) || !empty($GLOBALS['context']->customer->id);
    }

    public static function get($key, $langId = null, $groupId = null, $shopId = null)
    {
        if (in_array(Shop::getContextShopID(), self::$on[$key] ?? [], true)) {
            return '1';
        }
        if (isset(self::$values[$key])) {
            return self::$values[$key][$shopId ?: Shop::getContextShopID() ?: 1] ?? 0;
        }
        if ($key === 'PS_STOCK_MANAGEMENT') {
            return in_array($shopId, self::$noStockManagement, true) ? 0 : 1;
        }

        return in_array($key, ['PS_LANG_DEFAULT', 'PS_CURRENCY_DEFAULT', 'PS_SSL_ENABLED'], true) ? 1 : 0;
    }

    public static function getGlobalValue($key)
    {
        return '[]';
    }
}

class SpecificPrice
{
    public static function isFeatureActive()
    {
        return false;
    }
}

class Group
{
    public const TEN_PERCENT_OFF = 2;
    public const SEES_NO_PRICES = 3;
    public const WITHOUT_TAX = 4;

    /** @var int|null as PrestaShop: the visitor group of the first shop that asked */
    private static $visitorGroup;
    public $id;

    public static function clearCachedValues()
    {
        self::$visitorGroup = null;
    }

    public static function getCurrent()
    {
        $group = new self();
        $group->id = self::$visitorGroup = self::$visitorGroup ?? Configuration::get('PS_UNIDENTIFIED_GROUP');

        return $group;
    }

    public static function getPriceDisplayMethod($id)
    {
        return $id === self::WITHOUT_TAX ? PS_TAX_EXC : 0;
    }
}

class Validate
{
    public static function isLoadedObject($object)
    {
        return true;
    }
}

class Link
{
    /** @var array<int, array> the arguments of every call */
    public static $calls = [];

    // As PrestaShop's: an empty $category means the product's own, and the
    // rewrite of a product loaded in all languages is the context language's (1).
    public function getProductLink($product, $alias = null, $category = null, $ean13 = null, $langId = null, $shopId = null, $paId = null)
    {
        self::$calls[] = ['alias' => $alias, 'category' => $category];
        $category = $category ?: $product->category;
        $rewrite = is_array($product->link_rewrite) ? $product->link_rewrite[1] : $product->link_rewrite;

        return 'https://shop' . $shopId . '.test/' . $langId . '/' . ($category ? $category . '/' : '') . $product->id . ($paId ? '-' . $paId : '') . '-' . $rewrite . '.html';
    }
}

class Image
{
    public static function getImages($langId, $productId, $paId = null)
    {
        return [];
    }
}

class ImageType
{
    public static function getFormattedName($type)
    {
        return $type . '_default';
    }
}

class StockAvailable
{
    /** @var array<string, int> "paId-shopId" => quantity */
    public static $quantities = [
        '7-1' => 3, '8-1' => 5, '9-1' => 40,
        '7-2' => 2, '8-2' => 100, '9-2' => 40,
        '0-3' => 9, '7-3' => 70, '8-3' => 70,
    ];

    public static function getQuantityAvailableByProduct($productId, $paId = null, $shopId = null)
    {
        return self::$quantities[(int) $paId . '-' . (int) $shopId] ?? 1;
    }
}

class Cache
{
    /** @var array<string, int> */
    public static $local = [];

    public static function clean($key)
    {
        foreach (array_keys(self::$local) as $stored) {
            if (fnmatch($key, $stored)) {
                unset(self::$local[$stored]);
            }
        }
    }
}

class Pack
{
    /** @var int[] shop => how many packs its settings and the products in it allow */
    public static $counted = [];

    public static function isPack($id)
    {
        return (bool) self::$counted;
    }
}

class Manufacturer
{
    public static function getNameById($id)
    {
        return 'Emporiqa test brand';
    }
}

class Db
{
    /** @var array<string, int> "tax rules group-state" => rate, which is also the id of the tax */
    public const TAX_RATES = ['1-0' => 20, '1-7' => 25, '2-0' => 10, '2-7' => 10, '3-0' => 50];

    /** @var array<string, string> "category-lang-shop" => link_rewrite in category_lang */
    public static $categoryRewrites = ['4-1-1' => 'tees', '4-2-1' => 't-shirts', '4-1-2' => 'tees-fr', '4-1-3' => 'tees'];

    /** @var array<int, int[]> product_attribute_shop: combination => shops */
    public static $combinationShops = [7 => [1, 2], 8 => [1], 9 => [4]];

    /** @var array<string, int> "combination-shop" => product_attribute_shop.minimal_quantity, 1 when not listed */
    public static $minimums = [];

    public static function getInstance()
    {
        return new self();
    }

    public function getValue($sql)
    {
        if (is_string($sql) && preg_match('/`id_category` = (\d+) AND `id_lang` = (\d+) AND `id_shop` = (\d+)/', $sql, $m)) {
            return self::$categoryRewrites[$m[1] . '-' . $m[2] . '-' . $m[3]] ?? false;
        }

        return false;
    }

    public function executeS($sql)
    {
        if ($sql instanceof DbQuery) {
            return array_map(function ($shopId) {
                return ['id_shop' => (string) $shopId];
            }, Product::$shops);
        }
        if (preg_match('/`id_tax_rules_group` = (\d+) .*`id_state` IN \(0, (\d+)\)/', $sql, $m)) {
            $rate = self::TAX_RATES[$m[1] . '-' . $m[2]] ?? 0;

            return $rate ? [['id_tax' => (string) $rate, 'behavior' => '0']] : [];
        }
        $rows = [];
        if (strpos($sql, 'product_attribute_shop') !== false && !Pack::$counted) {
            foreach (self::$combinationShops as $paId => $shops) {
                foreach ($shops as $shopId) {
                    $rows[] = [
                        'id_product_attribute' => (string) $paId,
                        'id_shop' => (string) $shopId,
                        'minimal_quantity' => (string) (self::$minimums[$paId . '-' . $shopId] ?? 1),
                    ];
                }
            }
        }

        return $rows;
    }
}

class Product
{
    /** @var int[] the shops that show the product */
    public static $shops = [1, 2, 3];

    /** @var array<int, array{int|false, int}> the combination and shop of each price computed */
    public static $priced = [];
    public $id;
    public $reference = 'TEE';
    public $name = [1 => 'Emporiqa test tee', 2 => 'Emporiqa Test-Shirt'];
    public $description_short = [1 => '', 2 => ''];
    public $description = [1 => 'Soft cotton.', 2 => 'Weiche Baumwolle.'];
    public $link_rewrite = [1 => 'emporiqa-test-tee', 2 => 'emporiqa-test-shirt'];
    public $minimal_quantity = 1;
    public $id_manufacturer = 3;
    public $available_for_order = true;
    /** @var string|null */
    public $show_price = '1';
    /** @var array<int, string|null> shop => its own show_price */
    public static $showPrice = [];
    public $condition = 'new';
    public $is_virtual = false;
    public $cache_default_attribute = 8;
    public $id_category_default = 4;
    public $category;

    // Loaded in one language, PrestaShop gives the language's values and sets
    // category from the CONTEXT shop's category_lang.
    public function __construct($id = null, $full = false, $langId = null, $shopId = null)
    {
        $this->id = $id;
        $shopId = $shopId ?: (Shop::getContextShopID() ?: 1);
        if (!in_array($shopId, self::$shops, true)) {
            // As PrestaShop: a shop without the product leaves its fields empty.
            $this->available_for_order = $this->condition = $this->minimal_quantity = null;
        } elseif ($shopId === 3) {
            $this->minimal_quantity = 6;
        }
        if (array_key_exists($shopId, self::$showPrice)) {
            $this->show_price = self::$showPrice[$shopId];
        }
        if ($langId) {
            $this->name = $this->name[$langId];
            $this->description = $this->description[$langId];
            $this->link_rewrite = $this->link_rewrite[$langId];
            $this->category = 'context-shop-category';
        }
    }

    // As PrestaShop answers: in the "all shops" context every combination, else those of the shop chosen.
    public function getAttributeCombinations($langId)
    {
        $rows = [];
        foreach (Pack::$counted ? [] : [7 => 'M', 8 => 'L', 9 => 'XL'] as $paId => $size) {
            if (Shop::$context[0] !== Shop::CONTEXT_ALL && !in_array(Shop::$context[1], Db::$combinationShops[$paId], true)) {
                continue;
            }
            $rows[] = [
                'id_product_attribute' => $paId,
                'group_name' => $langId === 2 ? 'Größe' : 'Size',
                'attribute_name' => $size,
                'reference' => 'TEE-' . $size,
                'minimal_quantity' => 1,
            ];
        }

        return $rows;
    }

    // As PrestaShop: counted for the current shop and kept without its id.
    public static function getQuantity($id, $paId = null)
    {
        $key = 'StockAvailable::getQuantityAvailableByProduct_' . $id . '-0-0';

        return Cache::$local[$key] = Cache::$local[$key] ?? Pack::$counted[Shop::getContextShopID()];
    }

    public function getFrontFeatures($langId)
    {
        return [];
    }

    public static function getProductCategories($productId)
    {
        return [];
    }

    public static function getIdTaxRulesGroupByIdProduct($id, $context = null)
    {
        return Configuration::get('TEST_PRODUCT_TAX_RULE');
    }

    /** @var int a discount in euros, entered with taxes */
    public static $discount = 0;

    /** @var int|null as PrestaShop: the ecotax rule of the first shop that asked */
    private static $ecotaxRule;

    public static function resetStaticCache()
    {
        self::$ecotaxRule = null;
    }

    // As PrestaShop: tax, ecotax, discount, group discount, rounding.
    public static function getPriceStatic($id, $usetax, $paId = null, $decimals = 6, ...$rest)
    {
        $context = $rest[11] ?? null;
        self::$priced[] = [$paId, $context ? (int) $context->shop->id : 0];

        $address = Address::initialize(null, true);
        $taxes = TaxManagerFactory::getManager($address, self::getIdTaxRulesGroupByIdProduct($id))->getTaxCalculator()->factor();
        $usetax = $usetax && Configuration::get('PS_TAX');
        $price = 10.0 * Currency::rate($context->currency->id) * ($usetax ? $taxes : 1);
        if ($ecotax = Configuration::get('TEST_ECOTAX')) {
            if ($usetax) {
                self::$ecotaxRule = self::$ecotaxRule ?? Configuration::get('PS_ECOTAX_TAX_RULES_GROUP_ID');
                $ecotax *= TaxManagerFactory::getManager($address, self::$ecotaxRule)->getTaxCalculator()->factor();
            }
            $price += $ecotax;
        }
        $price -= ($rest[2] ?? true) ? self::$discount / ($usetax ? 1 : $taxes) : 0;
        $price *= Group::getCurrent()->id === Group::TEN_PERCENT_OFF ? 0.9 : 1;
        Tools::$round_mode = Tools::$round_mode ?? Configuration::get('PS_PRICE_ROUND_MODE');

        return Tools::$round_mode ? floor($price) : round($price, 2);
    }
}

require __DIR__ . '/../classes/EmporiqaChannelResolver.php';
require __DIR__ . '/../classes/EmporiqaProductFormatter.php';

$failures = 0;
function check($label, $ok)
{
    global $failures;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$ok) {
        ++$failures;
    }
}

/** @var Context the request's, with the shop chosen in the back office */
$context = new Context();
$context->shop = new Shop(1);

/** A new request's resolver and formatter. */
function services()
{
    global $context;
    EmporiqaProductFormatter::clearBatchCaches();
    EmporiqaChannelResolver::reset();
    Currency::resetStaticCache();
    Group::clearCachedValues();
    Product::resetStaticCache();
    Cache::$local = TaxManagerFactory::$managers = [];
    TaxRulesTaxManager::$enabled = Tools::$round_mode = null;
    $resolver = new EmporiqaChannelResolver($context);

    return [$resolver, new EmporiqaProductFormatter($resolver, $context)];
}

function formatter()
{
    return services()[1];
}

/**
 * What a full sync sends for the product, with this shop or group chosen.
 * With $indexed another module asked for the product's price before it, as
 * PrestaShop's faceted search does whenever a product is saved.
 */
function synced(array $chosen, $indexed = false)
{
    global $context;
    Shop::$context = $chosen;
    $context->shop = new Shop($chosen[0] === Shop::CONTEXT_SHOP ? $chosen[1] : 1);
    [$resolver, $formatter] = services();
    if ($indexed) {
        page_price();
    }

    return $formatter->format($resolver->loadProduct(12));
}

/** The price a visitor's page shows in the current shop. */
function page_price()
{
    global $context;
    $page = clone $context;
    $page->country = $context->country = new Country(1);
    $page->currency = new Currency(1);

    return Configuration::showPrices()
        ? Product::getPriceStatic(12, Group::getPriceDisplayMethod(Group::getCurrent()->id) !== PS_TAX_EXC, 8, 2, null, false, true, 1, false, null, null, null, null, true, true, $page)
        : null;
}

$items = [];
foreach (formatter()->format(new Product(12)) as $item) {
    $items[$item['identification_number']] = $item;
}
$parent = $items['product-12'];

echo "Scenario 1: links are the storefront's own, per shop and language\n";
check("with the default category of that shop and language, and the language's rewrite", $parent['links']['shop-1'] === [
    'en' => 'https://shop1.test/1/tees/12-emporiqa-test-tee.html',
    'de' => 'https://shop1.test/2/t-shirts/12-emporiqa-test-shirt.html',
]);
check("another shop's own category rewrite", $parent['links']['shop-2']['en'] === 'https://shop2.test/1/tees-fr/12-emporiqa-test-tee.html');
check('no rewrite in that shop and language: no category segment, not the context shop\'s',
    $parent['links']['shop-2']['de'] === 'https://shop2.test/2/12-emporiqa-test-shirt.html');
check("a combination's link the same way", $items['variation-7']['links']['shop-1']['de'] === 'https://shop1.test/2/t-shirts/12-7-emporiqa-test-shirt.html');
check('no alias or category argument that could disagree with the product', array_unique(array_map('json_encode', Link::$calls)) === ['{"alias":null,"category":null}']);

echo "Scenario 2: a combination goes only to the shops that sell it\n";
check('sold in shops 1 and 2', $items['variation-7']['channels'] === ['shop-1', 'shop-2']);
check('sold in shop 1 only', $items['variation-8']['channels'] === ['shop-1']);
$v8 = $items['variation-8'];
$keys = [];
foreach (['names', 'links', 'attributes', 'prices', 'availability_statuses', 'stock_quantities', 'images', 'min_order_quantities', 'max_order_quantities'] as $field) {
    $keys[$field] = array_keys((array) $v8[$field]);
}
check('and carries no data for any other shop', array_values(array_unique(array_map('json_encode', $keys))) === [json_encode(['shop-1'])]);
check('sold only in a shop that is not synced: not sent', !isset($items['variation-9']));
check('a parent and two combinations', count($items) === 3);

echo "Scenario 3: the parent in each shop\n";
check('stock is what each shop sells', $parent['stock_quantities'] === ['shop-1' => 8, 'shop-2' => 2, 'shop-3' => 9]);
$parentPrices = [];
foreach (Product::$priced as [$paId, $shopId]) {
    $parentPrices[$shopId][] = $paId;
}
check('quotes the default combination where it is sold (shop 1)', ($parentPrices[1][0] ?? null) === 8);
check('else a combination sold there (shop 2)', in_array(7, $parentPrices[2] ?? [], true) && !in_array(8, $parentPrices[2] ?? [], true));
check('option names only where combinations are sold', $parent['variation_attributes']['shop-1']['de'] === ['Größe']
    && $parent['variation_attributes']['shop-3']['en'] === []);

echo "Scenario 4: the stock-only event follows the same rule\n";
$availability = [];
foreach (formatter()->formatAvailability(new Product(12)) as $item) {
    $availability[$item['identification_number']] = array_keys($item['stock_quantities']);
}
check('the product in each shop, variation-7 in shops 1 and 2, variation-8 in shop 1, no variation-9', $availability === [
    'product-12' => ['shop-1', 'shop-2', 'shop-3'],
    'variation-7' => ['shop-1', 'shop-2'],
    'variation-8' => ['shop-1'],
]);

$stock = formatter()->formatAvailability(new Product(12))[0];
check("the product's own entry is the full event's", $stock['stock_quantities'] === $parent['stock_quantities']
    && $stock['availability_statuses'] === $parent['availability_statuses']);

echo "Scenario 5: the shop chosen in the back office changes nothing\n";
$choices = [[Shop::CONTEXT_ALL, null], [Shop::CONTEXT_SHOP, 1], [Shop::CONTEXT_SHOP, 2], [Shop::CONTEXT_SHOP, 3], [Shop::CONTEXT_GROUP, 1]];
foreach ([[1, 2, 3], [2, 3]] as $shops) {
    Product::$shops = $shops;
    $first = null;
    foreach ($choices as $chosen) {
        $sent = json_encode(synced($chosen));
        $first = $first ?? $sent;
        check('shown in shops ' . implode(', ', $shops) . ', chosen ' . implode('-', $chosen) . ': the same is sent, and the choice is put back',
            $sent === $first && Shop::$context === $chosen && $context->shop->id === ($chosen[0] === Shop::CONTEXT_SHOP ? $chosen[1] : 1));
    }
}
$parent = synced([Shop::CONTEXT_ALL, null])[0];
check('a product the default shop does not sell is orderable, with its condition', $parent['channels'] === ['shop-2', 'shop-3']
    && $parent['available_for_order'] === true && $parent['condition'] === 'new');
Product::$shops = [1, 2, 3];

echo "Scenario 6: each shop's own currencies, exchange rate and minimum\n";
$parent = synced([Shop::CONTEXT_SHOP, 1])[0];
$prices = [];
foreach ($parent['prices'] as $channel => $entries) {
    $prices[$channel] = array_column($entries, 'current_price', 'currency');
}
check('prices', $prices === ['shop-1' => ['EUR' => 10.0], 'shop-2' => ['EUR' => 10.0, 'USD' => 20.0], 'shop-3' => ['EUR' => 10.0, 'USD' => 40.0]]);
check('minimum', $parent['min_order_quantities'] === ['shop-1' => 1, 'shop-2' => 1, 'shop-3' => 6]);
foreach ([[1, 6], [10, 1]] as [$first, $second]) {
    Db::$minimums = ['7-1' => $first, '7-2' => $second];
    foreach ([[Shop::CONTEXT_ALL, null], [Shop::CONTEXT_SHOP, 2], [Shop::CONTEXT_SHOP, 1]] as $chosen) {
        $size = array_column(synced($chosen), null, 'identification_number')['variation-7'];
        check("a combination's own: $first in shop 1, $second in shop 2", $size['min_order_quantities'] === ['shop-1' => $first, 'shop-2' => $second]);
    }
}
Db::$minimums = [];

echo "Scenario 7: the choice is put back when formatting dies\n";
Shop::$context = [Shop::CONTEXT_GROUP, 1];
[$resolver] = services();
try {
    foreach ($resolver->eachShop($resolver->getShopContexts()) as $key => $ctx) {
        check('in the shop itself', Shop::$context === [Shop::CONTEXT_SHOP, $ctx['shop_id']] && $context->shop->id === $ctx['shop_id']);
        throw new Exception('stub fatal');
    }
} catch (Exception $e) {
    check('put back', Shop::$context === [Shop::CONTEXT_GROUP, 1] && $context->shop->id === 1);
}

echo "Scenario 8: a pack\n";
Pack::$counted = [1 => 4, 2 => 0, 3 => 12];
Shop::$context = [Shop::CONTEXT_ALL, null];
[, $formatter] = services();
foreach (['format', 'formatAvailability'] as $method) {
    $pack = $formatter->$method(new Product(12))[0];
    check($method . ": each shop's own count and status", $pack['stock_quantities'] === ['shop-1' => 4, 'shop-2' => 0, 'shop-3' => 12]
        && $pack['availability_statuses'] === ['shop-1' => 'available', 'shop-2' => 'out_of_stock', 'shop-3' => 'available']);
}
check('the choice is put back', Shop::$context === [Shop::CONTEXT_ALL, null]);
Pack::$counted = [];

echo "Scenario 9: a shop with stock management off sells at 0 too\n";
StockAvailable::$quantities = array_fill_keys(['7-1', '8-1', '7-2', '0-3'], 0);
foreach (['format', 'formatAvailability'] as $method) {
    foreach ([[], [2], [1, 2, 3]] as Configuration::$noStockManagement) {
        $wanted = [];
        foreach (['shop-1', 'shop-2', 'shop-3'] as $i => $channel) {
            $wanted[$channel] = in_array($i + 1, Configuration::$noStockManagement, true) ? 'available' : 'out_of_stock';
        }
        $sent = array_column(formatter()->$method(new Product(12)), null, 'identification_number');
        check($method . ', off in ' . (implode(', ', Configuration::$noStockManagement) ?: 'none') . ': the product and its combinations',
            $sent['product-12']['availability_statuses'] === $wanted
            && $sent['variation-7']['availability_statuses'] === ['shop-1' => $wanted['shop-1'], 'shop-2' => $wanted['shop-2']]
            && $sent['product-12']['stock_quantities'] === ['shop-1' => 0, 'shop-2' => 0, 'shop-3' => 0]);
    }
}

echo "Scenario 10: a price the product page hides from visitors is not sent\n";
StockAvailable::$quantities = [];
Configuration::$noStockManagement = [];
$all = ['shop-1', 'shop-2', 'shop-3'];
$shown = synced([Shop::CONTEXT_ALL, null]);
$hidden = function ($label, array $hiddenIn, array $on = [], array $showPrice = [], $visitorSeesPrices = true) use ($shown) {
    Configuration::$on = $on;
    Product::$showPrice = $showPrice;
    Configuration::$visitorSeesPrices = $visitorSeesPrices;
    $wanted = $shown;
    foreach ($wanted as &$item) {
        foreach (array_intersect($hiddenIn, $item['channels']) as $channel) {
            $item['prices'][$channel] = [];
        }
    }
    unset($item);
    check($label, json_encode(synced([Shop::CONTEXT_ALL, null])) === json_encode($wanted));
    Configuration::$on = Product::$showPrice = [];
    Configuration::$visitorSeesPrices = true;
};
check('shown: every product and combination has a price in each of its shops', !array_filter($shown, function ($item) {
    return array_keys(array_filter($item['prices'])) !== $item['channels'];
}));
$hidden('catalog mode without prices in shop 2: only there', ['shop-2'], ['PS_CATALOG_MODE' => [2]]);
$hidden('catalog mode with prices in shop 2: shown', ['shop-3'], ['PS_CATALOG_MODE' => [2, 3], 'PS_CATALOG_MODE_WITH_PRICES' => [2]]);
$hidden('"with prices" without catalog mode: shown', [], ['PS_CATALOG_MODE_WITH_PRICES' => [1, 2, 3]]);
$hidden('"Show price" off in shop 1', ['shop-1'], [], [1 => '0']);
$hidden('"Show price" not readable: shown', [], [], [1 => null, 2 => null, 3 => null]);
$hidden('visitors see no prices', $all, [], [], false);
$signedIn = $context->customer;
$context->customer = new Customer();
$context->customer->id = 5;
$hidden('nor when a signed-in customer\'s request runs the sync', $all, [], [], false);
$context->customer = $signedIn;

echo "Scenario 11: each shop's price is its own product page's\n";
$settings = [
    'discount for shop 1\'s visitor group' => ['PS_UNIDENTIFIED_GROUP' => [1 => Group::TEN_PERCENT_OFF, 2 => 1, 3 => 1]],
    'discount for shop 2\'s visitor group' => ['PS_UNIDENTIFIED_GROUP' => [1 => 1, 2 => Group::TEN_PERCENT_OFF, 3 => 1]],
    'shop 1\'s visitor group sees no prices' => ['PS_UNIDENTIFIED_GROUP' => [1 => Group::SEES_NO_PRICES, 2 => 1, 3 => 1]],
    'shop 2\'s visitor group sees no prices' => ['PS_UNIDENTIFIED_GROUP' => [1 => 1, 2 => Group::SEES_NO_PRICES, 3 => 1]],
    'shop 1\'s visitor group sees prices without tax' => ['PS_UNIDENTIFIED_GROUP' => [1 => Group::WITHOUT_TAX, 2 => 1, 3 => 1]],
    'taxes off in shop 1' => ['PS_TAX' => [2 => 1, 3 => 1]],
    'taxes off in shop 2' => ['PS_TAX' => [1 => 1, 3 => 1]],
    'taxes off everywhere' => ['PS_TAX' => []],
    'another state in shop 2' => ['PS_SHOP_STATE_ID' => [2 => 7]],
    'another state and taxes off in shop 1' => ['PS_SHOP_STATE_ID' => [1 => 7], 'PS_TAX' => [2 => 1, 3 => 1]],
    'other rounding in shop 1' => ['PS_PRICE_ROUND_MODE' => [1 => 1], 'PS_SHOP_STATE_ID' => [1 => 7, 2 => 7, 3 => 7]],
    'another ecotax rule in shop 2' => ['PS_ECOTAX_TAX_RULES_GROUP_ID' => [1 => 2, 2 => 3, 3 => 2], 'TEST_ECOTAX' => [1 => 1, 2 => 1, 3 => 1]],
    'ecotax and taxes off in shop 1' => ['PS_ECOTAX_TAX_RULES_GROUP_ID' => [1 => 2, 2 => 3, 3 => 2], 'TEST_ECOTAX' => [1 => 1, 2 => 1, 3 => 1], 'PS_TAX' => [2 => 1, 3 => 1]],
];
$base = [
    'PS_UNIDENTIFIED_GROUP' => [1 => 1, 2 => 1, 3 => 1],
    'PS_TAX' => [1 => 1, 2 => 1, 3 => 1],
    'PS_ECOTAX_TAX_RULES_GROUP_ID' => [1 => 2, 2 => 2, 3 => 2],
    'TEST_PRODUCT_TAX_RULE' => [1 => 1, 2 => 1, 3 => 1],
];
foreach ($settings as $label => $own) {
    Configuration::$values = $own + $base;
    foreach ([0, 3] as Product::$discount) {
        $pages = [];
        foreach ([1, 2, 3] as $id) {
            Shop::$context = [Shop::CONTEXT_SHOP, $id];
            $context->shop = new Shop($id);
            services();
            $pages['shop-' . $id] = page_price();
        }
        $wrong = [];
        foreach ($choices as $chosen) {
            foreach ([false, true] as $indexed) {
                foreach (synced($chosen, $indexed)[0]['prices'] as $channel => $entries) {
                    $sent = array_column($entries, 'current_price', 'currency')['EUR'] ?? null;
                    if ($sent !== $pages[$channel]) {
                        $wrong[] = implode('-', $chosen) . ($indexed ? ' after another module' : '') . " $channel: " . json_encode($sent);
                    }
                }
            }
        }
        check($label . (Product::$discount ? ', fixed discount' : '') . ' ' . json_encode($pages) . ($wrong ? ' but ' . implode('; ', $wrong) : ''), !$wrong);
    }
}
Shop::$context = [Shop::CONTEXT_SHOP, 1];
$context->shop = new Shop(1);
Configuration::$values = ['PS_TAX' => [1 => 1], 'PS_SHOP_STATE_ID' => [2 => 7]] + $base;
Product::$discount = 0;
[$resolver, $formatter] = services();
$before = page_price();
$formatter->format($resolver->loadProduct(12));
check('the request that sent it keeps its own shop\'s prices', page_price() === $before
    && !array_filter(array_column(TaxManagerFactory::$managers, 'tax_calculator')));
Configuration::$values = [];

if ($failures > 0) {
    echo "\n{$failures} assertion(s) FAILED\n";
    exit(1);
}
echo "\nAll assertions passed\n";
exit(0);
