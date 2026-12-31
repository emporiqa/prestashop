<?php
/**
 * Locks in which chat an order is reported with.
 *
 * What must never regress: the shopper's cookie names the chat, as it always
 * did (Emporiqa itself counts a sale only after an add from that chat). An
 * order without the cookie, placed by a payment provider's notification,
 * carries the ID of the chat that added a product to its cart in the last
 * hour, as long as the cookie lives, or none. A missing table breaks neither
 * the update, the add nor the order.
 *
 * Self-contained (no PHPUnit, no PrestaShop): PrestaShop classes are stubbed
 * and the real Emporiqa module class is loaded.
 *
 * Run: php tests/CartChatSessionTest.php
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
define('_PS_VERSION_', '8.1.0');
define('_DB_PREFIX_', 'ps_');
define('_MYSQL_ENGINE_', 'InnoDB');

function pSQL($string)
{
    return addslashes($string);
}

class Module
{
}

class Context
{
}

class PrestaShopLogger
{
    /** @var string[] */
    public static $messages = [];

    public static function addLog($message)
    {
        self::$messages[] = $message;
    }
}

// Not connected: the order is still linked to its chat, nothing is sent.
class Configuration
{
    public static function get($key)
    {
        return false;
    }
}

class Db
{
    public const ON_DUPLICATE_KEY = 4;

    /** @var array<int, array> emporiqa_cart_session by cart */
    public static $carts = [];

    /** @var array<int, string> emporiqa_order_session: order => chat */
    public static $orders = [];

    /** @var string '' when the table exists, else how the shop reports a failed query: 'quiet' or 'debug' */
    public static $missing = '';

    public static function getInstance()
    {
        return new self();
    }

    public function insert($table, $row)
    {
        if ($table === 'emporiqa_order_session') {
            self::$orders[$row['id_order']] = $row['emporiqa_sid'];

            return true;
        }
        if ($this->fails()) {
            return false;
        }
        self::$carts[$row['id_cart']] = $row;

        return true;
    }

    public function execute($sql)
    {
        return !$this->fails();
    }

    public function delete($table, $where)
    {
        if ($this->fails()) {
            return false;
        }
        preg_match("/^date_add < '(.+)'$/", $where, $match);
        self::$carts = array_filter(self::$carts, function ($row) use ($match) {
            return $row['date_add'] >= $match[1];
        });

        return true;
    }

    public function getValue($sql)
    {
        if ($this->fails()) {
            return false;
        }
        preg_match("/`id_cart` = (\d+) AND `date_add` >= '(.+)'/", $sql, $match);
        $row = self::$carts[(int) $match[1]] ?? null;

        return $row && $row['date_add'] >= $match[2] ? $row['emporiqa_sid'] : false;
    }

    private function fails()
    {
        if (self::$missing === 'debug') {
            throw new Exception('Query refused');
        }

        return self::$missing !== '';
    }
}

require __DIR__ . '/../emporiqa.php';
require __DIR__ . '/../upgrade/upgrade-1.6.0.php';

class TestModule extends Emporiqa
{
    public function __construct()
    {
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

function order($id, $cartId, $cookie = null)
{
    $_COOKIE = $cookie === null ? [] : ['emporiqa_sid' => $cookie];
    (new TestModule())->hookActionValidateOrder(['order' => (object) ['id' => $id, 'id_cart' => $cartId]]);

    return Db::$orders[$id] ?? '';
}

$_COOKIE = ['emporiqa_sid' => 'chat-a'];
(new TestModule())->rememberCartChat(21);

echo "Scenario 1: no cookie, the payment provider places the order\n";
check('table only: the chat that added to the cart', order(1, 21) === 'chat-a');
check('neither: no chat', order(2, 22) === '');

echo "Scenario 2: the shopper places the order, with the cookie\n";
check('cookie only (an add before the update, a cart copied after a failed payment)', order(3, 22, 'chat-b') === 'chat-b');
check('both: the cookie, as before', order(4, 21, 'chat-b') === 'chat-b');

echo "Scenario 3: what is kept, and for how long\n";
$_COOKIE = [];
(new TestModule())->rememberCartChat(23);
$_COOKIE = ['emporiqa_sid' => "x'; DROP TABLE"];
(new TestModule())->rememberCartChat(23);
check('no chat ID, or one the chat never makes, keeps nothing', !isset(Db::$carts[23]));
Db::$carts[21]['date_add'] = date('Y-m-d H:i:s', time() - 3500);
check('an add within the hour counts', order(5, 21) === 'chat-a');
Db::$carts[21]['date_add'] = date('Y-m-d H:i:s', time() - 3700);
check('an older one does not', order(8, 21) === '');
$_COOKIE = ['emporiqa_sid' => 'chat-c'];
(new TestModule())->rememberCartChat(24);
check('and is deleted with the next add', array_keys(Db::$carts) === [24]);

echo "Scenario 4: the table is missing\n";
check('the update succeeds and logs nothing when it can be created', upgrade_module_1_6_0(new TestModule()) === true && PrestaShopLogger::$messages === []);
foreach (['quiet', 'debug'] as $mode) {
    Db::$missing = $mode;
    PrestaShopLogger::$messages = [];
    check("$mode: the update still succeeds, with a log line", upgrade_module_1_6_0(new TestModule()) === true && count(PrestaShopLogger::$messages) === 1);
    $_COOKIE = ['emporiqa_sid' => 'chat-d'];
    (new TestModule())->rememberCartChat(25);
    check("$mode: the add and the order go on", order(6, 25) === '' && order(7, 25, 'chat-d') === 'chat-d');
}

if ($failures > 0) {
    echo "\n{$failures} assertion(s) FAILED\n";
    exit(1);
}
echo "\nAll assertions passed\n";
