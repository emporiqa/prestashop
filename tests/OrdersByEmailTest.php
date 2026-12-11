<?php
/**
 * Locks in the `orders_by_email` action and how the endpoint guards it:
 *
 * - only a request signed with this shop's secret for emporiqa-to-plugin,
 *   within 5 minutes, reaches it; those refusals are unsigned 401s and run
 *   nothing; a request_id already answered gets the same bytes back,
 *   signed, without a lookup or a count;
 * - the listed orders are exactly those Order status opens with the email:
 *   the order's customer email equal to it, case aside (guest and account
 *   orders alike), never another customer's, never what only the database
 *   collation calls equal (a trailing space, an accent), never a pattern
 *   (`a%@x.com` matches nothing), only in the synced shops;
 * - newest first, a split checkout once, each entry only order_number,
 *   placed_at, status_code, status_label, total and currency: never a
 *   name, address, id or the email;
 * - `limit` is clamped to 1..10 (10 when absent, a non-integer refused);
 *   `placed_after` is never earlier than today two years ago (UTC; 29
 *   February counts from the 28th) and a future date is not_found;
 *   missing fields are missing_field, malformed ones invalid_field;
 * - limits: 10 calls per email and 300 per shop in 10 minutes, apart from
 *   Order status, failing closed;
 * - every signed answer carries X-Emporiqa-Plugin-Version, equal to the
 *   version in emporiqa.php and config.xml; the unsigned ones do not;
 * - a failure is a signed 500 and the shop log keeps the error's class,
 *   code, file and line, never its message (a database error quotes the
 *   email).
 *
 * Self-contained (no PHPUnit, no PrestaShop): PrestaShop classes and the
 * database are stubbed; the real endpoint, signature helper, Order status
 * (dedupe, limits, email check), customer_info (order entries) and
 * orders_by_email classes are loaded.
 *
 * Run: php tests/OrdersByEmailTest.php
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
define('_PS_VERSION_', '8.1.0');
define('_DB_PREFIX_', 'ps_');

preg_match("/public const VERSION = '([^']+)'/", (string) file_get_contents(__DIR__ . '/../emporiqa.php'), $constant);
preg_match("/\\\$this->version = '([^']+)'/", (string) file_get_contents(__DIR__ . '/../emporiqa.php'), $literal);
preg_match('/<version><!\[CDATA\[([^\]]+)\]\]><\/version>/', (string) file_get_contents(__DIR__ . '/../config.xml'), $xml);
define('MODULE_VERSION', $constant[1]);

class Emporiqa
{
    public const VERSION = MODULE_VERSION;
}

class Sent extends Exception
{
}

class EmporiqaJsonResponse
{
    /** @var array{0: int, 1: mixed, 2: string[]}|null */
    public static $sent;

    public static function send($httpCode, $data, array $headers = [])
    {
        if (self::$sent === null) {
            self::$sent = [(int) $httpCode, $data, $headers];
        }
        throw new Sent();
    }

    public static function encode($data, $flags = 0)
    {
        return json_encode($data, $flags);
    }
}

class Context
{
    public $shop;
}

class Configuration
{
    public static $values = [
        'EMPORIQA_WEBHOOK_SECRET' => 'shop-secret',
        'EMPORIQA_STORE_ID' => 'store-123',
        'PS_OS_SHIPPING' => 4,
        'PS_OS_DELIVERED' => 5,
        'PS_OS_BANKWIRE' => 10,
    ];

    public static function get($key)
    {
        return self::$values[$key] ?? false;
    }
}

class Tools
{
    public static $key = 'orders_by_email';

    public static function getValue($name)
    {
        return $name === 'key' ? self::$key : false;
    }

    public static function strlen($value)
    {
        return mb_strlen($value);
    }

    public static function strtolower($value)
    {
        return mb_strtolower($value);
    }

    public static function strtoupper($value)
    {
        return mb_strtoupper($value);
    }
}

class Validate
{
    public static function isLoadedObject($object)
    {
        return is_object($object) && !empty($object->id);
    }

    public static function isEmail($email)
    {
        return (bool) preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/D', $email);
    }
}

class PrestaShopLogger
{
    public static $lines = [];

    public static function addLog($message)
    {
        self::$lines[] = $message;
    }
}

class PrestaShopDatabaseException extends Exception
{
}

class EmporiqaChannelResolver
{
    /** @var array<int, string> Shops 1 and 2 are synced, shop 3 is not. */
    public static $mapping = [1 => 'prestashop', 2 => 'french-shop'];

    public function __construct($context)
    {
    }

    public function getMapping()
    {
        return self::$mapping;
    }
}

class Customer
{
    /** @var array<int, string> id => email, as ps_customer (guests are rows too) */
    public static $emails = [];
}

class Order
{
    /** @var array<int, array<string, mixed>> id => row, as ps_orders */
    public static $rows = [];
    public $id;
    public $reference;
    public $id_customer;
    public $id_shop;
    public $id_lang = 1;
    public $id_currency = 1;
    public $date_add;
    public $total_paid_tax_incl;
    public $state = 4;

    public function __construct($id)
    {
        if (isset(self::$rows[$id])) {
            $this->id = $id;
            foreach (self::$rows[$id] as $k => $v) {
                $this->$k = $v;
            }
        }
    }

    public function getCurrentState()
    {
        return $this->state;
    }
}

class OrderState
{
    public $id;
    public $name;
    public $shipped = 0;

    public function __construct($id, $langId)
    {
        $names = [4 => 'Shipped', 5 => 'Delivered', 10 => 'Awaiting bank wire payment'];
        if (isset($names[$id])) {
            $this->id = $id;
            $this->name = [$langId => $names[$id]];
        }
    }
}

class Currency
{
    public $id;
    public $iso_code = 'eur';
    public $precision = 2;

    public function __construct($id)
    {
        $this->id = $id;
    }
}

/**
 * The orders query answered as MySQL would under a PAD SPACE,
 * accent- and case-insensitive collation; the rate and request tables.
 */
class Db
{
    /** @var string[] orders queries only */
    public static $queries = [];
    /** @var array<string, int> */
    public static $hits = [];
    /** @var array<string, array<string, mixed>> */
    public static $answers = [];
    public static $failWrites = false;
    public static $throw = false;

    public static function getInstance()
    {
        return new self();
    }

    public static function collate($value)
    {
        return rtrim(strtr(mb_strtolower($value), ['à' => 'a', 'ä' => 'a', 'é' => 'e']), ' ');
    }

    public function executeS($sql)
    {
        self::$queries[] = $sql;
        if (self::$throw) {
            throw new PrestaShopDatabaseException('Unknown column in where clause: SELECT ... WHERE c.`email` = \'ana@example.test\'');
        }
        preg_match("/c\\.`email` = '((?:[^'\\\\]|\\\\.)*)'/", $sql, $e);
        preg_match('/o\.`id_shop` IN \(([\d,]+)\)/', $sql, $s);
        preg_match("/o\\.`date_add` >= '([\\d-]+ [\\d:]+)'/", $sql, $d);
        preg_match('/LIMIT (\d+)$/', $sql, $l);
        $email = self::collate(stripslashes($e[1]));
        $shops = array_map('intval', explode(',', $s[1]));
        $rows = [];
        foreach (Order::$rows as $id => $row) {
            $customerEmail = Customer::$emails[$row['id_customer']] ?? null;
            if ($customerEmail !== null && self::collate($customerEmail) === $email
                && in_array($row['id_shop'], $shops, true) && $row['date_add'] >= $d[1]
            ) {
                $rows[] = ['id_order' => (string) $id, 'reference' => $row['reference'], 'email' => $customerEmail, 'date_add' => $row['date_add']];
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($b['date_add'], $a['date_add']) ?: (int) $b['id_order'] - (int) $a['id_order'];
        });

        return array_slice($rows, 0, (int) $l[1]);
    }

    public function execute($sql)
    {
        if (strpos($sql, 'INSERT') === 0) {
            if (self::$failWrites) {
                return false;
            }
            preg_match('/VALUES \("([0-9a-f]+)"/', $sql, $m);
            self::$hits[$m[1]] = (self::$hits[$m[1]] ?? 0) + 1;
        }

        return true;
    }

    public function getValue($sql, $useCache = true)
    {
        preg_match('/`bucket_hash` = "([0-9a-f]+)"/', $sql, $m);

        return self::$hits[$m[1]] ?? 0;
    }

    public function getRow($sql)
    {
        preg_match('/`request_hash` = "([0-9a-f]+)"/', $sql, $m);

        return self::$answers[$m[1]] ?? false;
    }

    public function insert($table, array $data, $nullValues = false, $useCache = true, $type = 1)
    {
        self::$answers[$data['request_hash']] = ['http_code' => $data['http_code'], 'response' => stripslashes($data['response'])];

        return true;
    }

    public const REPLACE = 3;
}

function pSQL($value, $html = false)
{
    return addslashes((string) $value);
}

require __DIR__ . '/../classes/EmporiqaSignatureHelper.php';
require __DIR__ . '/../classes/EmporiqaOrderStatus.php';
require __DIR__ . '/../classes/EmporiqaCustomerInfo.php';
require __DIR__ . '/../classes/EmporiqaOrdersByEmail.php';
require __DIR__ . '/../classes/EmporiqaActionEndpoint.php';

class TestEndpoint extends EmporiqaActionEndpoint
{
    public static $body = '';

    protected function requestBody()
    {
        return self::$body;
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

function context()
{
    $context = new Context();
    $context->shop = (object) ['id' => 1];

    return $context;
}

function ask(array $fields, $now = null)
{
    return (new EmporiqaOrdersByEmail(context()))->handle(['rule' => 'orders_by_email', 'request_id' => 'r'] + $fields, $now);
}

function numbers(array $answer)
{
    return isset($answer['data']['orders']) ? array_column($answer['data']['orders'], 'order_number') : [];
}

function post(array $payload, $secret = 'shop-secret', $label = EmporiqaSignatureHelper::LABEL_OUTBOUND, $timestamp = null)
{
    $body = json_encode($payload);
    $key = EmporiqaSignatureHelper::deriveKey($secret, $label, 'store-123');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_X_EMPORIQA_ACTION_SIGNATURE'] = EmporiqaSignatureHelper::buildHeader($key, $body, $timestamp);
    TestEndpoint::$body = $body;
    EmporiqaJsonResponse::$sent = null;
    try {
        (new TestEndpoint(context()))->run();
    } catch (Sent $e) {
    }

    return EmporiqaJsonResponse::$sent;
}

function header_of(array $sent, $name)
{
    foreach ($sent[2] as $header) {
        if (stripos($header, $name . ': ') === 0) {
            return substr($header, strlen($name) + 2);
        }
    }

    return null;
}

function signedOk(array $sent, $requestId)
{
    $signature = header_of($sent, 'X-Emporiqa-Response-Signature');

    return $signature !== null && EmporiqaSignatureHelper::verifyHeader(
        $signature,
        $requestId . '.' . (is_array($sent[1]) ? json_encode($sent[1]) : $sent[1]),
        'shop-secret',
        'store-123',
        EmporiqaSignatureHelper::LABEL_RESPONSE,
    ) === 'ok';
}

$now = time();
$today = gmdate('Y-m-d', $now);
function daysAgo($days)
{
    global $now;

    return gmdate('Y-m-d H:i:s', $now - $days * 86400);
}

Customer::$emails = [
    5 => 'ana@example.test',      // account
    7 => 'Ana@Example.TEST',      // a guest checkout with the same email
    6 => 'bo@example.test',       // another customer
    8 => 'ana@example.test ',     // equal to MySQL (PAD SPACE), not to Order status
    9 => 'àna@example.test',      // equal to an accent-insensitive collation only
    20 => 'ab@x.com',
    21 => 'a@x.com',
    22 => 'many@example.test',
];

function order($customer, $shop, $reference, $date, $total = 10.0, $state = 4)
{
    return ['id_customer' => $customer, 'id_shop' => $shop, 'reference' => $reference, 'date_add' => $date,
        'total_paid_tax_incl' => $total, 'state' => $state];
}

Order::$rows = [
    1 => order(5, 1, 'ACCOUNT01', daysAgo(200), 12.5, 5),
    2 => order(7, 1, 'GUEST0001', daysAgo(150), 20.0, 10),
    3 => order(6, 1, 'OTHER0001', daysAgo(100)),
    4 => order(5, 3, 'UNSYNCED1', daysAgo(90)),
    5 => order(8, 1, 'TRAILING1', daysAgo(80)),
    6 => order(9, 1, 'ACCENT001', daysAgo(70)),
    7 => order(5, 2, 'SPLIT0001', daysAgo(60), 5.0),
    8 => order(7, 2, 'SPLIT0001', daysAgo(60), 7.5),
    9 => order(5, 1, 'OLD000001', daysAgo(3 * 365)),
    10 => order(20, 1, 'PATTERN01', daysAgo(10)),
    11 => order(21, 1, 'PATTERN02', daysAgo(10)),
];
for ($i = 0; $i < 12; ++$i) {
    Order::$rows[100 + $i] = order(22, 1, 'MANY' . (100 + $i), daysAgo(30 - $i));
}

echo "Scenario 1: exactly the orders Order status opens with the email\n";
$answer = ask(['email' => 'ana@example.test', 'placed_after' => '2000-01-01']);
$sql = end(Db::$queries);
check('found', $answer['status'] === 'found');
check('account and guest orders, newest first, a split checkout once',
    numbers($answer) === ['SPLIT0001', 'GUEST0001', 'ACCOUNT01']);
check("never another customer's, an unsynced shop's or an older-than-two-years order",
    !array_intersect(numbers($answer), ['OTHER0001', 'UNSYNCED1', 'OLD000001']));
check('never what only the collation calls equal (trailing space, accent)',
    !array_intersect(numbers($answer), ['TRAILING1', 'ACCENT001']));
check('another case of the address finds the same orders',
    numbers(ask(['email' => 'ANA@example.TEST', 'placed_after' => '2000-01-01'])) === numbers($answer));
check('an equality on the customer email, never LIKE', strpos($sql, "c.`email` = 'ana@example.test'") !== false
    && stripos($sql, 'LIKE') === false);
check('joined on the customer id, bounded', strpos($sql, 'ON c.`id_customer` = o.`id_customer`') !== false
    && preg_match('/LIMIT 50$/', $sql));
check('each Order status check runs on what the database matched', EmporiqaOrderStatus::emailMatches('Ana@Example.TEST', 'ana@example.test')
    && !EmporiqaOrderStatus::emailMatches('ana@example.test ', 'ana@example.test')
    && !EmporiqaOrderStatus::emailMatches('', ''));

$split = $answer['data']['orders'][0];
check('an entry has only the six keys, the split checkout summed', $split === [
    'order_number' => 'SPLIT0001',
    'placed_at' => date('c', strtotime(daysAgo(60))),
    'status_code' => 'shipped',
    'status_label' => 'Shipped',
    'total' => 12.5,
    'currency' => 'EUR',
]);
check('status codes as Order status maps them', $answer['data']['orders'][1]['status_code'] === 'pending_payment'
    && $answer['data']['orders'][2]['status_code'] === 'delivered');
$json = json_encode($answer);
check('no email, name or id in the answer', stripos($json, 'example.test') === false && strpos($json, 'id_') === false
    && array_keys($answer['data']) === ['orders']);

echo "Scenario 2: a pattern is never a pattern\n";
check('a%@x.com matches nothing', ask(['email' => 'a%@x.com', 'placed_after' => '2000-01-01']) === ['status' => 'not_found']);
check('nor a_@x.com', ask(['email' => 'a_@x.com', 'placed_after' => '2000-01-01']) === ['status' => 'not_found']);
check('a quote is escaped', strpos(end(Db::$queries), "c.`email` = 'a_@x.com'") !== false
    && ask(["email" => "o'brien@x.com", 'placed_after' => '2000-01-01']) === ['status' => 'not_found']
    && strpos(end(Db::$queries), "c.`email` = 'o\\'brien@x.com'") !== false);
check('an address with no orders is not_found', ask(['email' => 'nobody@example.test', 'placed_after' => '2000-01-01']) === ['status' => 'not_found']);

echo "Scenario 3: the shops synced to Emporiqa\n";
$queries = count(Db::$queries);
check('asked of the synced shops only', strpos(end(Db::$queries), 'o.`id_shop` IN (1,2)') !== false);
EmporiqaChannelResolver::$mapping = [2 => 'french-shop'];
check('only shop 2 synced: its split checkout only', numbers(ask(['email' => 'ana@example.test', 'placed_after' => '2000-01-01'])) === ['SPLIT0001']);
EmporiqaChannelResolver::$mapping = [];
$queries = count(Db::$queries);
check('no shop synced: not_found, no query', ask(['email' => 'ana@example.test', 'placed_after' => '2000-01-01']) === ['status' => 'not_found']
    && count(Db::$queries) === $queries);
EmporiqaChannelResolver::$mapping = [1 => 'prestashop', 2 => 'french-shop'];

echo "Scenario 4: the clamps\n";
$many = ['email' => 'many@example.test', 'placed_after' => '2000-01-01'];
check('limit absent: 10, the newest', numbers(ask($many)) === ['MANY111', 'MANY110', 'MANY109', 'MANY108', 'MANY107', 'MANY106', 'MANY105', 'MANY104', 'MANY103', 'MANY102']);
check('limit 99: 10', count(numbers(ask(['limit' => 99] + $many))) === 10);
check('limit 3: 3', numbers(ask(['limit' => 3] + $many)) === ['MANY111', 'MANY110', 'MANY109']);
check('limit "4": 4', count(numbers(ask(['limit' => '4'] + $many))) === 4);
check('limit 0 and -5: 1', count(numbers(ask(['limit' => 0] + $many))) === 1 && count(numbers(ask(['limit' => -5] + $many))) === 1);
foreach (['2.5' => 2.5, 'true' => true, '"ten"' => 'ten', 'a list' => [10]] as $label => $bad) {
    check('limit ' . $label . ': invalid_field', ask(['limit' => $bad] + $many) === ['status' => 'rejected', 'message_code' => 'invalid_field']);
}
$oldest = (gmdate('Y', $now) - 2) . gmdate('-m-d', $now);
if (gmdate('m-d', $now) === '02-29') {
    $oldest = (gmdate('Y', $now) - 2) . '-02-28';
}
ask(['email' => 'ana@example.test', 'placed_after' => '2000-01-01']);
check('placed_after older than two years reads from today two years ago', strpos(end(Db::$queries), "o.`date_add` >= '" . $oldest . " 00:00:00'") !== false);
$recent = gmdate('Y-m-d', $now - 120 * 86400);
check('a later placed_after is kept', numbers(ask(['email' => 'ana@example.test', 'placed_after' => $recent])) === ['SPLIT0001']
    && strpos(end(Db::$queries), "o.`date_add` >= '" . $recent . " 00:00:00'") !== false);
check('today is allowed', ask(['email' => 'ana@example.test', 'placed_after' => $today]) === ['status' => 'not_found']);
$queries = count(Db::$queries);
check('a future date is not_found, no query', ask(['email' => 'ana@example.test', 'placed_after' => gmdate('Y-m-d', $now + 86400)]) === ['status' => 'not_found']
    && count(Db::$queries) === $queries);
$leapDay = gmmktime(12, 0, 0, 2, 29, 2028);
ask(['email' => 'ana@example.test', 'placed_after' => '2000-01-01'], $leapDay);
check('on 29 February the window starts on the 28th two years back', strpos(end(Db::$queries), "'2026-02-28 00:00:00'") !== false);
$ny = gmmktime(23, 30, 0, 12, 31, 2026);
ask(['email' => 'ana@example.test', 'placed_after' => '2000-01-01'], $ny);
check('two years counted in UTC', strpos(end(Db::$queries), "'2024-12-31 00:00:00'") !== false);

echo "Scenario 5: fields checked before the lookup\n";
$queries = count(Db::$queries);
foreach ([
    'no email' => [['placed_after' => '2026-01-01'], 'missing_field'],
    'a blank email' => [['email' => '  ', 'placed_after' => '2026-01-01'], 'missing_field'],
    'no placed_after' => [['email' => 'ana@example.test'], 'missing_field'],
    'an email that is not one' => [['email' => 'not-an-email', 'placed_after' => '2026-01-01'], 'invalid_field'],
    'an email that is a list' => [['email' => ['ana@example.test'], 'placed_after' => '2026-01-01'], 'invalid_field'],
    'an email over 254 characters' => [['email' => str_repeat('a', 250) . '@x.com', 'placed_after' => '2026-01-01'], 'invalid_field'],
    'a date that does not exist' => [['email' => 'ana@example.test', 'placed_after' => '2026-02-30'], 'invalid_field'],
    'a date in another format' => [['email' => 'ana@example.test', 'placed_after' => '20260101'], 'invalid_field'],
    'a date with a time' => [['email' => 'ana@example.test', 'placed_after' => '2026-01-01 00:00:00'], 'invalid_field'],
] as $label => [$fields, $code]) {
    check($label . ': rejected ' . $code, ask($fields) === ['status' => 'rejected', 'message_code' => $code]);
}
check('none of them looked anything up', count(Db::$queries) === $queries);

echo "Scenario 6: limits, apart from Order status\n";
Db::$hits = [];
$hit = null;
for ($i = 1; $i <= 11; ++$i) {
    $hit = EmporiqaOrdersByEmail::rateLimitHit(['email' => $i % 2 ? 'ana@example.test' : ' ANA@example.test '], 1);
    if ($i === 10) {
        check('10 calls for one email pass (any case or spacing)', $hit === null);
    }
}
check('the 11th is limited for that email', $hit !== null && $hit['scope'] === 'value' && $hit['retry_after'] >= 1);
check('another email is not', EmporiqaOrdersByEmail::rateLimitHit(['email' => 'bo@example.test'], 1) === null);
check('the same email in another shop is not', EmporiqaOrdersByEmail::rateLimitHit(['email' => 'ana@example.test'], 2) === null);
check("Order status' own limit for that email is untouched", EmporiqaOrderStatus::rateLimitHit('', 'ana@example.test', 1) === null);
Db::$hits = [];
for ($i = 1; $i <= 300; ++$i) {
    EmporiqaOrdersByEmail::rateLimitHit(['email' => 'c' . $i . '@example.test'], 1);
}
$hit = EmporiqaOrdersByEmail::rateLimitHit(['email' => 'ana@example.test'], 1);
check('the 301st call in the shop is limited for every email', $hit !== null && $hit['scope'] === 'store');
Db::$hits = [];
Db::$failWrites = true;
$hit = EmporiqaOrdersByEmail::rateLimitHit(['email' => 'ana@example.test'], 1);
check('a counter that cannot be written refuses (fails closed)', $hit !== null && $hit['scope'] === 'store');
Db::$failWrites = false;

echo "Scenario 7: the endpoint's signatures and replay\n";
Db::$hits = [];
Db::$queries = [];
$request = ['rule' => 'orders_by_email', 'request_id' => 'obe-1', 'email' => 'ana@example.test', 'limit' => 10, 'placed_after' => '2000-01-01', 'channel' => 'prestashop'];
foreach ([
    'another secret' => ['other-secret', EmporiqaSignatureHelper::LABEL_OUTBOUND, null, 'signature'],
    'the response label' => ['shop-secret', EmporiqaSignatureHelper::LABEL_RESPONSE, null, 'signature'],
    'the webhook label' => ['shop-secret', 'emporiqa-to-webhook', null, 'signature'],
    'a 6-minute-old timestamp' => ['shop-secret', EmporiqaSignatureHelper::LABEL_OUTBOUND, time() - 360, 'expired'],
] as $label => [$secret, $purpose, $timestamp, $code]) {
    $sent = post($request, $secret, $purpose, $timestamp);
    check($label . ': an unsigned 401 ' . $code . ', no version header', $sent[0] === 401
        && json_decode($sent[1], true) === ['status' => 'error', 'message_code' => $code]
        && $sent[2] === []);
}
$_SERVER['REQUEST_METHOD'] = 'POST';
unset($_SERVER['HTTP_X_EMPORIQA_ACTION_SIGNATURE']);
TestEndpoint::$body = json_encode($request);
EmporiqaJsonResponse::$sent = null;
try {
    (new TestEndpoint(context()))->run();
} catch (Sent $e) {
}
check('no signature at all: a 401', EmporiqaJsonResponse::$sent[0] === 401 && EmporiqaJsonResponse::$sent[2] === []);
check('none of them looked anything up or counted', Db::$queries === [] && Db::$hits === []);
$sent = post(['rule' => 'customer_info'] + $request);
check('a rule other than the key: a signed 404 disabled', $sent[0] === 404 && json_decode($sent[1], true)['message_code'] === 'disabled'
    && signedOk($sent, 'obe-1'));

$sent = post($request);
check('a good call: 200 found, signed over request_id.body', $sent[0] === 200
    && numbers(json_decode($sent[1], true)) === ['SPLIT0001', 'GUEST0001', 'ACCOUNT01'] && signedOk($sent, 'obe-1'));
$first = $sent[1];
$lookups = count(Db::$queries);
$counted = Db::$hits;
$sent = post($request);
check('the same request_id again: the same bytes, signed', $sent[0] === 200 && $sent[1] === $first && signedOk($sent, 'obe-1'));
check('without a lookup or a count', count(Db::$queries) === $lookups && Db::$hits === $counted);

echo "Scenario 8: the per-email limit through the endpoint\n";
for ($i = 2; $i <= 10; ++$i) {
    $sent = post(['request_id' => 'obe-' . $i] + $request);
}
check('10 calls for one email are answered', $sent[0] === 200);
$sent = post(['request_id' => 'obe-11'] + $request);
$body = json_decode($sent[1], true);
check('the 11th: a signed 429 rate_limited, scope value, Retry-After', $sent[0] === 429
    && $body['message_code'] === 'rate_limited' && $body['data']['scope'] === 'value'
    && signedOk($sent, 'obe-11') && (int) header_of($sent, 'Retry-After') >= 1);
$sent = post(['request_id' => 'obe-12', 'email' => 'bo@example.test'] + $request);
check('another email is still answered', $sent[0] === 200 && numbers(json_decode($sent[1], true)) === ['OTHER0001']);

echo "Scenario 9: the version header\n";
check('emporiqa.php constant, its literal and config.xml agree', MODULE_VERSION === $literal[1] && MODULE_VERSION === $xml[1]);
$expected = 'prestashop/' . MODULE_VERSION;
check('on a found answer', header_of($sent, 'X-Emporiqa-Plugin-Version') === $expected);
$sent = post(['request_id' => 'obe-11'] + $request);
check('on a 429 (counted again: only a 200 is remembered)', $sent[0] === 429 && header_of($sent, 'X-Emporiqa-Plugin-Version') === $expected);
Tools::$key = 'verify';
$sent = post(['rule' => 'verify', 'request_id' => 'verify-1', 'challenge' => str_repeat('ab', 32)]);
check('on the signed verify challenge', $sent[0] === 200 && signedOk($sent, 'verify-1') && header_of($sent, 'X-Emporiqa-Plugin-Version') === $expected);
Tools::$key = 'orders_by_email';
Configuration::$values['EMPORIQA_WEBHOOK_SECRET'] = '';
$sent = post(['request_id' => 'obe-13'] + $request);
check('never on the unsigned 503 when not connected', $sent[0] === 503 && $sent[2] === []);
Configuration::$values['EMPORIQA_WEBHOOK_SECRET'] = 'shop-secret';

echo "Scenario 10: a failure logs no message\n";
Db::$throw = true;
PrestaShopLogger::$lines = [];
$sent = post(['request_id' => 'obe-14', 'email' => 'cy@example.test'] + $request);
Db::$throw = false;
check('a signed 500 internal, with the version header', $sent[0] === 500
    && $sent[1] === '{"status":"error","message_code":"internal"}' && signedOk($sent, 'obe-14')
    && header_of($sent, 'X-Emporiqa-Plugin-Version') === $expected);
$log = implode("\n", PrestaShopLogger::$lines);
check('the log names the class, file and line', count(PrestaShopLogger::$lines) === 1
    && strpos($log, 'orders_by_email failed: PrestaShopDatabaseException (code 0) at OrdersByEmailTest.php:') !== false);
check('never the message, the email or a path', strpos($log, 'example.test') === false && strpos($log, 'Unknown column') === false
    && strpos($log, '/') === false);

if ($failures > 0) {
    echo "\n{$failures} assertion(s) FAILED\n";
    exit(1);
}
echo "\nAll assertions passed\n";
exit(0);
