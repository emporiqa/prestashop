<?php
/**
 * Locks in what a bulk edit costs when it is flushed after the response:
 *
 * - the queued products go out in requests of about FLUSH_BATCH_SIZE events,
 *   not one request per product, and a product's parent and variations are
 *   never split across two requests;
 * - delete still wins over an update, and a stock-only event is dropped for a
 *   product that also got a full sync;
 * - a failing automatic send stamps EMPORIQA_LAST_AUTO_FAIL once per request,
 *   not once per send;
 * - a saved product shown in no synced shop (visibility "Nowhere", which the
 *   formatter answers with no item) is deleted with its variations, not left
 *   in Emporiqa;
 * - what is switched off or deleted in ONE of several shops stays in the chat
 *   of the others: a product, one of its combinations, a page. Deleted in
 *   its last shop, it goes;
 * - a changed stock is sent again for the packs that hold the product, and a
 *   sold pack's for the products in it, once each and found with one query;
 *   a shop without packs asks nothing;
 * - a request that only reports an order does not wait for a running Sync All.
 *
 * Self-contained (no PHPUnit, no PrestaShop): PrestaShop classes are stubbed,
 * the real Emporiqa module class is loaded, and the webhook client and
 * product formatter are fakes.
 *
 * Run: php tests/HookDispatchTest.php
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
define('_DB_NAME_', 'shop');
define('_PS_VERSION_', '8.1.0');
define('_DB_PREFIX_', 'ps_');

class Module
{
    public static function getModuleIdByName($name)
    {
        return 1;
    }
}

class Context
{
    public $shop;
    public $employee;
}

class Shop
{
    /** @var bool several shops */
    public static $several = false;

    public static function isFeatureActive()
    {
        return self::$several;
    }
}

class DbQuery
{
    /** @var string the table asked */
    public $table;

    public function __call($name, $args)
    {
        if ($name === 'from') {
            $this->table = $args[0];
        }
    }
}

class Db
{
    public const INSERT_IGNORE = 2;

    /** @var array<string, int[]> table => the shops it lists */
    public static $shops = [];

    public static function getInstance()
    {
        return new self();
    }

    /** @var array<int, int[]> pack => the products in it */
    public static $packs = [];

    /** @var int */
    public static $packQueries = 0;

    public function executeS($sql)
    {
        if (is_string($sql) && strpos($sql, 'module_shop') !== false) {
            return [];
        }
        if (is_string($sql)) {
            // The one query on packs; it repeats the ids asked for.
            ++self::$packQueries;
            preg_match('/IN \(([\d,]+)\)/', $sql, $m);
            $asked = array_map('intval', explode(',', $m[1]));
            $inside = array_merge([], ...array_values(array_intersect_key(self::$packs, array_flip($asked))));
            $found = $inside;
            foreach (self::$packs as $pack => $items) {
                if (array_intersect($items, array_merge($asked, $inside))) {
                    $found[] = $pack;
                }
            }

            return array_map(function ($id) {
                return ['id_product' => (string) $id];
            }, array_values(array_unique($found)));
        }

        return array_map(function ($shopId) {
            return ['id_shop' => (string) $shopId];
        }, self::$shops[$sql->table] ?? []);
    }

    public function insert($table, array $rows)
    {
        return true;
    }

    /** @var int times the lock of a running Sync All batch was waited for */
    public static $waits = 0;

    public function getValue($sql)
    {
        self::$waits += (int) (strpos((string) $sql, 'GET_LOCK') !== false);

        return 1;
    }
}

class Pack
{
    public static function isFeatureActive()
    {
        return (bool) Db::$packs;
    }
}

class Order
{
    public $id;
}

class CMS
{
    public $id;

    public $active = true;

    public function __construct($id)
    {
        $this->id = $id;
    }
}

class Tools
{
    public static function isPHPCLI()
    {
        return true;
    }
}

class Hook
{
    public static function exec($name, array $params = [])
    {
    }
}

class Validate
{
    public static function isLoadedObject($object)
    {
        return !$object instanceof Order;
    }
}

class PrestaShopLogger
{
    /** @var string[] */
    public static $logged = [];

    public static function addLog($message)
    {
        self::$logged[] = $message;
    }
}

class Configuration
{
    public static $values = [];

    public static $writes = [];

    public static function get($key)
    {
        return self::$values[$key] ?? false;
    }

    public static function updateGlobalValue($key, $value)
    {
        self::$writes[] = $key;
        self::$values[$key] = $value;

        return true;
    }
}

class Product
{
    /** @var array<int, int> productId => number of variations */
    public static $variations = [];

    public $id;

    public $active = true;

    // As PrestaShop: with several shops, a product loaded in one that does
    // not show it is switched off. Shop 1 is the one chosen.
    public function __construct($id, $full = false, $langId = null, $shopId = null)
    {
        $this->id = $id;
        $this->active = !Shop::$several || in_array($shopId ?: 1, Db::$shops['product_shop'], true);
    }

    public static function getProductAttributesIds($id)
    {
        $ids = [];
        for ($i = 1; $i <= (self::$variations[$id] ?? 0); ++$i) {
            $ids[] = ['id_product_attribute' => $id * 1000 + $i];
        }

        return $ids;
    }
}

require __DIR__ . '/../emporiqa.php';

class FakeFormatter extends EmporiqaProductFormatter
{
    /** @var int[] products shown in no synced shop */
    public static $nowhere = [];

    /** @var int[] combinations sold in no shop that shows their product */
    public static $unsold = [];

    public function __construct()
    {
    }

    public function format(Product $product, $syncSessionId = null)
    {
        if (in_array($product->id, self::$nowhere, true)) {
            return [];
        }
        $items = [['identification_number' => 'product-' . $product->id]];
        for ($i = 1; $i <= (Product::$variations[$product->id] ?? 0); ++$i) {
            if (in_array($product->id * 1000 + $i, self::$unsold, true)) {
                continue;
            }
            $items[] = ['identification_number' => 'variation-' . ($product->id * 1000 + $i)];
        }

        return $items;
    }

    public function formatAvailability(Product $product)
    {
        return [['identification_number' => 'product-' . $product->id]];
    }
}

class FakePageFormatter extends EmporiqaPageFormatter
{
    public function __construct()
    {
    }

    public function format(CMS $cms, $syncSessionId = null)
    {
        return Db::$shops['cms_shop'] ? ['identification_number' => 'page-' . $cms->id] : [];
    }
}

class RecordingClient extends EmporiqaWebhookClient
{
    /** @var array<int, array> one entry per request */
    public $requests = [];

    /** @var bool what every send answers */
    public static $accepts = true;

    public function __construct()
    {
    }

    public function dispatchEvents(array $events)
    {
        $this->requests[] = $events;

        return self::$accepts;
    }

    public function dispatchEvent($type, array $data)
    {
        return $this->dispatchEvents([['type' => $type, 'data' => $data]]);
    }
}

class FailingClient extends EmporiqaWebhookClient
{
    public function __construct()
    {
    }

    public function sendBatchEvents(array $events, $timeout = 10)
    {
        return false;
    }
}

$failures = 0;
function check($label, $ok)
{
    global $failures;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$ok) {
        ++$failures;
    }
}

function setPrivate($object, $name, $value)
{
    $property = new ReflectionProperty($object, $name);
    $property->setAccessible(true);
    $property->setValue($object, $value);
}

/**
 * Flush $pending, and what $hooks (name => their object, or name => a list
 * of their params) queue, through a fresh module and return the requests it
 * sent.
 */
function flushQueued(array $pending, array $hooks = [])
{
    $module = (new ReflectionClass('Emporiqa'))->newInstanceWithoutConstructor();
    $client = new RecordingClient();
    setPrivate($module, 'webhookClient', $client);
    setPrivate($module, 'productFormatter', new FakeFormatter());
    setPrivate($module, 'pageFormatter', new FakePageFormatter());
    $resolver = new EmporiqaChannelResolver(new Context());
    setPrivate($module, 'channelResolver', $resolver);
    setPrivate($resolver, 'mapping', [1 => 'shop-1', 2 => 'shop-2']);
    setPrivate($module, 'pending', $pending + [
        'orders' => [],
        'product_syncs' => [],
        'product_deletes' => [],
        'combination_deletes' => [],
        'stock' => [],
        'restocked' => [],
        'page_syncs' => [],
        'page_deletes' => [],
        'price_window' => [],
    ]);
    foreach ($hooks as $hook => $object) {
        foreach (isset($object[0]) ? $object : [['object' => (object) $object]] as $params) {
            $module->{'hook' . $hook}($params);
        }
    }
    $module->flushPendingProductSyncs();

    return $client->requests;
}

function ids(array $requests)
{
    $ids = [];
    foreach ($requests as $events) {
        foreach ($events as $event) {
            $ids[] = $event['type'] . ' ' . $event['data']['identification_number'];
        }
    }

    return $ids;
}

echo "Scenario 1: a bulk edit of 120 simple products is 3 requests, not 120\n";
Product::$variations = [];
$syncs = [];
for ($id = 1; $id <= 120; ++$id) {
    $syncs[$id] = 'product.updated';
}
$requests = flushQueued(['product_syncs' => $syncs]);
check('3 requests', count($requests) === 3);
check('none over the batch size', max(array_map('count', $requests)) <= EmporiqaWebhookClient::FLUSH_BATCH_SIZE);
check('every product sent once', count(ids($requests)) === 120 && count(array_unique(ids($requests))) === 120);

echo "Scenario 2: a product's parent and variations stay in one request\n";
Product::$variations = [1 => 30, 2 => 30, 3 => 70];
$requests = flushQueued(['product_syncs' => [1 => 'product.updated', 2 => 'product.updated', 3 => 'product.updated']]);
check('30 + 30 cannot share a 50-event request, so 3 requests', count($requests) === 3);
check('the 71-event product goes alone and whole', count($requests[2]) === 71);
$split = false;
foreach ($requests as $events) {
    $parents = array_filter($events, function ($event) {
        return strpos($event['data']['identification_number'], 'product-') === 0;
    });
    $split = $split || count($parents) !== 1;
}
check('each request holds exactly one parent here', !$split);

echo "Scenario 3: delete wins, and stock is dropped for a fully synced product\n";
Product::$variations = [7 => 2];
$requests = flushQueued([
    'product_syncs' => [5 => 'product.updated', 7 => 'product.updated'],
    'product_deletes' => [7 => true],
    'stock' => [5 => true, 9 => true],
]);
check('one request', count($requests) === 1);
check('sync 5, delete 7 with its variations, stock 9', ids($requests) === [
    'product.updated product-5',
    'product.deleted product-7',
    'product.deleted variation-7001',
    'product.deleted variation-7002',
    'product.availability product-9',
]);

echo "Scenario 4: nothing queued sends nothing\n";
check('no request', flushQueued([]) === []);

echo "Scenario 5: a failing automatic send stamps the failure once per request\n";
Configuration::$values = [
    'EMPORIQA_WEBHOOK_URL' => 'https://emporiqa.test/webhooks/sync/',
    'EMPORIQA_WEBHOOK_SECRET' => 'secret',
    'EMPORIQA_STORE_ID' => 'store',
];
Configuration::$writes = [];
$client = new FailingClient();
for ($i = 0; $i < 5; ++$i) {
    $client->dispatchEvents([['type' => 'product.updated', 'data' => []]]);
}
check('five failed sends, one config write',
    array_count_values(Configuration::$writes)[EmporiqaWebhookClient::LAST_AUTO_FAIL_KEY] === 1);

echo "Scenario 6: the dated-price check is marked sent only when its products were\n";
Product::$variations = [];
foreach ([true, false] as $accepts) {
    RecordingClient::$accepts = $accepts;
    Configuration::$values = ['EMPORIQA_PRICE_WINDOW_SENT_UNTIL' => 100];
    flushQueued([
        'product_syncs' => [4 => 'product.updated'],
        'price_window' => ['sent_until' => 500, 'more' => false],
    ]);
    check($accepts ? 'accepted: moved' : 'refused: kept for the next check',
        Configuration::$values['EMPORIQA_PRICE_WINDOW_SENT_UNTIL'] === ($accepts ? 500 : 100));
}
RecordingClient::$accepts = true;

echo "Scenario 7: a saved product shown nowhere is deleted with its variations\n";
Product::$variations = [8 => 2];
FakeFormatter::$nowhere = [8];
$requests = flushQueued(['product_syncs' => [8 => 'product.updated', 6 => 'product.updated']]);
FakeFormatter::$nowhere = [];
check('8 and its variations deleted, 6 still sent', ids($requests) === [
    'product.deleted product-8',
    'product.deleted variation-8001',
    'product.deleted variation-8002',
    'product.updated product-6',
]);

echo "Scenario 8: a deleted combination\n";
Configuration::$values = [
    'EMPORIQA_WEBHOOK_URL' => 'https://emporiqa.test/webhooks/sync/',
    'EMPORIQA_WEBHOOK_SECRET' => 'secret',
    'EMPORIQA_STORE_ID' => 'store',
    'EMPORIQA_SYNC_PRODUCTS' => 1,
    'EMPORIQA_SYNC_PAGES' => 1,
];
$combination = ['ActionObjectCombinationDeleteAfter' => ['id' => 3003, 'id_product' => 3]];
Product::$variations = [3 => 2];
check('goes, and its product is sent again, in one request', array_map('ids', array_map(function ($request) {
    return [$request];
}, flushQueued([], $combination))) === [[
    'product.updated product-3',
    'product.updated variation-3001',
    'product.updated variation-3002',
    'product.deleted variation-3003',
]]);

$connected = Configuration::$values;
Configuration::$values = ['EMPORIQA_SYNC_PRODUCTS' => 1];
check('not connected: nothing is sent', flushQueued([], $combination) === []);
Configuration::$values = $connected;

echo "Scenario 9: several shops, a change made in the chosen shop 1\n";
Shop::$several = true;
Db::$shops = ['product_shop' => [2], 'cms_shop' => [2]];
Product::$variations = [3 => 3];
check('a combination still sold in shop 2 stays', !in_array('product.deleted variation-3003', ids(flushQueued([], $combination)), true));
FakeFormatter::$unsold = [3001];
check('one sold only where its product is no longer shown goes', ids(flushQueued(['product_syncs' => [3 => 'product.updated']])) === [
    'product.updated product-3',
    'product.updated variation-3002',
    'product.updated variation-3003',
    'product.deleted variation-3001',
]);
FakeFormatter::$unsold = [];
Product::$variations = [];
check('a product shown in shop 2 only is updated, not deleted', ids(flushQueued(['product_syncs' => [5 => 'product.updated']])) === ['product.updated product-5']);
check('its stock too', ids(flushQueued(['stock' => [5 => true]])) === ['product.availability product-5']);
check('a dated price of it is sent', ids(flushQueued([], ['ActionObjectSpecificPriceAddAfter' => ['id_product' => 5]])) === ['product.updated product-5']);
$deleted = ['ActionObjectProductDeleteAfter' => ['id' => 5]];
check('deleted in shop 1, sent again for shop 2', ids(flushQueued([], $deleted)) === ['product.updated product-5']);
check('deleted in every shop, deleted', ids(flushQueued(['product_deletes' => [5 => true]], $deleted)) === ['product.deleted product-5']);
$page = ['ActionObjectCmsDeleteAfter' => ['id' => 4]];
check('a page deleted in shop 1, sent again for shop 2', ids(flushQueued([], $page)) === ['page.updated page-4']);
Db::$shops['cms_shop'] = [];
check('deleted in its last shop, deleted', ids(flushQueued([], $page)) === ['page.deleted page-4']);
check('taken out of its last shop by an edit, deleted', ids(flushQueued(['page_syncs' => [4 => 'page.updated']])) === ['page.deleted page-4']);
Shop::$several = false;
check('one shop: the new hook sends nothing', ids(flushQueued([], $deleted)) === []);

echo "Scenario 10: packs\n";
$sold = function (...$ids) {
    return ['ActionUpdateQuantity' => array_map(function ($id) {
        return ['id_product' => $id, 'id_product_attribute' => 0];
    }, $ids)];
};
check('no packs in the shop: the product alone, and nothing asked', ids(flushQueued([], $sold(1))) === ['product.availability product-1']
    && Db::$packQueries === 0);
Db::$packs = [20 => [1, 2], 21 => [2, 3], 22 => [4]];
check('two products of one pack: it goes once, with one query', ids(flushQueued([], $sold(1, 2, 1))) === [
    'product.availability product-1',
    'product.availability product-2',
    'product.availability product-20',
    'product.availability product-21',
] && Db::$packQueries === 1);
$sent = ids(flushQueued([], $sold(20)));
sort($sent);
check('a sold pack: the products in it and the other pack that holds one', $sent === [
    'product.availability product-1',
    'product.availability product-2',
    'product.availability product-20',
    'product.availability product-21',
]);
check('stock changed while the product is saved: its pack goes too', ids(flushQueued(['product_syncs' => [4 => 'product.updated']], $sold(4))) === [
    'product.updated product-4',
    'product.availability product-22',
]);
check('a saved product whose stock did not change: no pack', ids(flushQueued(['product_syncs' => [4 => 'product.updated']])) === ['product.updated product-4']);
check('a pack saved in the same request goes in full only', ids(flushQueued(['product_syncs' => [22 => 'product.updated']], $sold(4))) === [
    'product.updated product-22',
    'product.availability product-4',
]);
Db::$packQueries = 0;
check('a deleted product: the pack that held it', ids(flushQueued([], ['ActionProductDelete' => [['id_product' => 4]]])) === [
    'product.deleted product-4',
    'product.availability product-22',
]);
Product::$variations = [];
$combinations = array_map(function ($id) {
    return ['object' => (object) ['id' => $id, 'id_product' => 4]];
}, range(4001, 4005));
Db::$packQueries = 0;
$sent = ids(flushQueued([], ['ActionObjectCombinationDeleteAfter' => $combinations]));
check('five deleted combinations: their pack once, not asked for each', count(array_keys($sent, 'product.availability product-22', true)) === 1
    && Db::$packQueries === 2);
Shop::$several = true;
Db::$shops['product_shop'] = [2];
check('deleted in one shop only: its pack too', ids(flushQueued([], ['ActionObjectProductDeleteAfter' => ['id' => 4]])) === [
    'product.updated product-4',
    'product.availability product-22',
]);

echo "Scenario 11: a running Sync All is waited for only when something follows it\n";
Db::$waits = 0;
flushQueued(['orders' => [5 => '']]);
check('an order alone does not wait', Db::$waits === 0);
flushQueued(['orders' => [5 => ''], 'product_syncs' => [4 => 'product.updated']]);
check('a saved product does', Db::$waits === 1);

echo "Scenario 12: who sees which price changes for the whole catalog\n";
Shop::$several = false;
foreach (['ObjectGroupUpdateAfter', 'AdminGroupsControllerChange_show_prices_valBefore', 'ProductPreferencesPageGeneralSave'] as $hook) {
    PrestaShopLogger::$logged = [];
    check($hook . ': nothing is sent, the log asks for a manual sync', ids(flushQueued([], ['Action' . $hook => [[]]])) === []
        && count(PrestaShopLogger::$logged) === 1 && strpos(PrestaShopLogger::$logged[0], 'Run a manual sync') !== false);
}

echo "Scenario 13: a shop that updates gets the hooks of a new install\n";
$installed = file_get_contents(__DIR__ . '/../emporiqa.php');
require __DIR__ . '/../upgrade/upgrade-1.6.1.php';
$updated = new class {
    /** @var string[] */
    public $hooks = [];

    public function registerHook($hook)
    {
        $this->hooks[] = $hook;
        // As PrestaShop in debug mode.
        if (count($this->hooks) === 2) {
            throw new Exception('has not been defined in the Module class');
        }

        return true;
    }
};
PrestaShopLogger::$logged = [];
check('one that fails is logged and stops neither the others nor the update', upgrade_module_1_6_1($updated) === true
    && count($updated->hooks) === 4 && count(PrestaShopLogger::$logged) === 1);
foreach ($updated->hooks as $hook) {
    check($hook, method_exists('Emporiqa', 'hook' . ucfirst($hook)) && strpos($installed, "registerHook('" . $hook . "')") !== false);
}

if ($failures > 0) {
    echo "\n{$failures} assertion(s) FAILED\n";
    exit(1);
}
echo "\nAll assertions passed\n";
exit(0);
