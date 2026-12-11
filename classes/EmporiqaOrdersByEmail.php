<?php
/**
 * The `orders_by_email` action: the orders placed with one email address.
 *
 * Read-only. For a store's team in Emporiqa: given a customer's email
 * address, the newest orders placed with it (number, date, status, total),
 * so the team sees a customer's orders without asking for a number.
 * Exactly the orders Order status opens with that email: the order's
 * customer email equal to it, case aside, never a pattern; guest and
 * account orders alike (a guest is a customer record too); only the shops
 * synced to Emporiqa. Each order is answered as customer_info lists it.
 * Nothing else: no name, address, customer or order id, or the email.
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class EmporiqaOrdersByEmail
{
    public const MAX_ORDERS = 10;

    /**
     * Rows read for at most MAX_ORDERS answers: a split checkout is several
     * rows, and a row the collation calls equal but Order status refuses (an
     * accent, a trailing space) must not push a real order out.
     */
    public const MAX_ROWS = 50;

    public const MAX_EMAIL_LENGTH = 254;

    /** Counted apart from Order status: 10 per email and 300 per shop in 10 minutes. */
    public const RATE_PER_EMAIL = 10;

    public const RATE_PER_SHOP = 300;

    /** @var Context */
    private $context;

    public function __construct(Context $context)
    {
        $this->context = $context;
    }

    /**
     * Count this call against its email and the shop (10-minute window,
     * fails closed, as for order_status).
     *
     * @param array $payload decoded, signature-verified request body
     * @param int $shopId
     *
     * @return array{scope: string, retry_after: int}|null
     */
    public static function rateLimitHit(array $payload, $shopId)
    {
        $shopBucket = 'orders_shop:' . (int) $shopId;
        $buckets = [$shopBucket => self::RATE_PER_SHOP];
        $email = Tools::strtolower(self::email($payload));
        if ($email !== '') {
            $buckets['orders_email:' . (int) $shopId . ':' . $email] = self::RATE_PER_EMAIL;
        }

        return EmporiqaOrderStatus::countHits($buckets, $shopBucket);
    }

    /**
     * @param array $payload decoded, signature-verified request body
     * @param int|null $now Unix time, for tests
     *
     * @return array response envelope
     */
    public function handle(array $payload, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $rawEmail = isset($payload['email']) ? $payload['email'] : null;
        $rawDate = isset($payload['placed_after']) ? $payload['placed_after'] : null;
        if (self::isBlank($rawEmail) || self::isBlank($rawDate)) {
            return ['status' => 'rejected', 'message_code' => 'missing_field'];
        }
        $email = self::email($payload);
        $after = is_string($rawDate) ? trim($rawDate) : '';
        $limit = self::limit(isset($payload['limit']) ? $payload['limit'] : null);
        if (!is_string($rawEmail)
            || Tools::strlen($email) > self::MAX_EMAIL_LENGTH
            || !Validate::isEmail($email)
            || !self::isDate($after)
            || $limit === null
        ) {
            return ['status' => 'rejected', 'message_code' => 'invalid_field'];
        }

        // At most two years back, whatever was sent; a date after today
        // (UTC) has no orders yet.
        $after = max($after, self::oldest($now));
        if ($after > gmdate('Y-m-d', $now)) {
            return ['status' => 'not_found'];
        }

        $shopIds = array_map('intval', array_keys((new EmporiqaChannelResolver($this->context))->getMapping()));
        if (empty($shopIds)) {
            return ['status' => 'not_found'];
        }

        $orders = EmporiqaCustomerInfo::purchases($this->rows($email, $shopIds, $after), $limit);
        if (empty($orders)) {
            return ['status' => 'not_found'];
        }

        return ['status' => 'found', 'data' => ['orders' => $orders]];
    }

    /**
     * The request's email, trimmed; '' when absent or not a string.
     *
     * @param array $payload
     *
     * @return string
     */
    public static function email(array $payload)
    {
        $value = isset($payload['email']) ? $payload['email'] : null;

        return is_string($value) ? trim($value) : '';
    }

    /**
     * The order rows placed with this email in the synced shops since $after,
     * newest first.
     *
     * An equality on ps_customer.email, so the customer_email index finds
     * the customers and ps_orders.id_customer their orders; `%` and `_` are
     * characters, never wildcards. The collation also makes some different
     * addresses equal (case, and accents or trailing spaces depending on the
     * collation), so each row is checked again as Order status checks it.
     *
     * @param string $email
     * @param int[] $shopIds
     * @param string $after YYYY-MM-DD
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows($email, array $shopIds, $after)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT o.`id_order`, o.`reference`, c.`email` FROM `' . _DB_PREFIX_ . 'orders` o'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = o.`id_customer`'
            . ' WHERE c.`email` = \'' . pSQL($email) . '\''
            . ' AND o.`id_shop` IN (' . implode(',', array_map('intval', $shopIds)) . ')'
            . ' AND o.`date_add` >= \'' . pSQL($after) . ' 00:00:00\''
            . ' ORDER BY o.`date_add` DESC, o.`id_order` DESC LIMIT ' . self::MAX_ROWS,
        );

        $matching = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (EmporiqaOrderStatus::emailMatches((string) $row['email'], $email)) {
                $matching[] = $row;
            }
        }

        return $matching;
    }

    /**
     * Today two years ago in UTC (29 February falls back to the 28th, as
     * Emporiqa counts it).
     *
     * @param int $now
     *
     * @return string YYYY-MM-DD
     */
    private static function oldest($now)
    {
        $monthDay = gmdate('m-d', $now);

        return ((int) gmdate('Y', $now) - 2) . '-' . ($monthDay === '02-29' ? '02-28' : $monthDay);
    }

    /**
     * 1 to MAX_ORDERS, MAX_ORDERS when absent; null when not a whole number.
     *
     * @param mixed $value
     *
     * @return int|null
     */
    private static function limit($value)
    {
        if ($value === null) {
            return self::MAX_ORDERS;
        }
        $limit = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);
        if (!is_int($limit)) {
            return null;
        }

        return max(1, min(self::MAX_ORDERS, $limit));
    }

    /**
     * Whether $value is a real calendar date written YYYY-MM-DD.
     *
     * @param string $value
     *
     * @return bool
     */
    private static function isDate($value)
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Absent, or a string with nothing in it.
     *
     * @param mixed $value
     *
     * @return bool
     */
    private static function isBlank($value)
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
