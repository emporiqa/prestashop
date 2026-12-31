<?php
/**
 * Locks in when the shop page tells the chat to offer no cart.
 *
 * PrestaShop refuses every cart change in catalog mode, with or without
 * prices, and to a visitor whose customer group has "Show prices" off. The
 * page then defines EmporiqaCartDisabled as true, which hides the cart
 * buttons of the chat. For everyone else, a trade customer of a group that
 * shows prices included, the page defines nothing of the kind.
 *
 * Self-contained (no PHPUnit, no PrestaShop): the PrestaShop classes are
 * stubbed, the hook is the module's own.
 *
 * Run: php tests/CartDisabledTest.php
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
define('_PS_VERSION_', '8.1.0');

class Module
{
    public $context;

    public function display($file, $template)
    {
        return 'the chat';
    }
}

class Context
{
    public $shop;
    public $language;
    public $currency;
    public $link;
    public $smarty;
    public $controller;
}

class Link
{
    public function getModuleLink($module, $controller)
    {
        return 'https://shop.test/' . $controller;
    }

    public function getPageLink($page)
    {
        return 'https://shop.test/' . $page;
    }
}

class SmartyStub
{
    public function assign(array $values)
    {
    }
}

class Hook
{
    public static function exec($name, array $params = [])
    {
    }
}

class PrestaShopLogger
{
    public static function addLog($message)
    {
    }
}

class Media
{
    /** @var array<string, mixed> */
    public static $defined = [];

    public static function addJsDef($definitions)
    {
        self::$defined = array_merge(self::$defined, $definitions);
    }
}

class Configuration
{
    /** @var array<string, string> */
    public static $values = [];

    /** @var bool the visitor's customer group shows prices */
    public static $showPrices = true;

    public static function get($key)
    {
        return self::$values[$key] ?? false;
    }

    /** As PrestaShop 8.1 to 9.2, without the blocked countries. */
    public static function isCatalogMode()
    {
        return self::get('PS_CATALOG_MODE') || !self::$showPrices;
    }
}

require __DIR__ . '/../emporiqa.php';

class OneShop extends EmporiqaChannelResolver
{
    public function isShopEnabled($shopId)
    {
        return true;
    }

    public function getCurrentChannelKey()
    {
        return 'shop';
    }
}

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo '  ' . ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    $failures += (int) !$ok;
}

/**
 * @return array<string, mixed> what the page defines for the scripts
 */
function page(array $settings, bool $showPrices): array
{
    Configuration::$values = $settings + ['EMPORIQA_STORE_ID' => 'store', 'EMPORIQA_ENABLED_LANGUAGES' => '["en-US"]'];
    Configuration::$showPrices = $showPrices;
    Media::$defined = [];

    $context = new Context();
    $context->shop = (object) ['id' => 1];
    $context->language = (object) ['id' => 1, 'iso_code' => 'en', 'locale' => 'en-US'];
    $context->currency = (object) ['iso_code' => 'EUR'];
    $context->link = new Link();
    $context->smarty = new SmartyStub();

    $module = (new ReflectionClass('Emporiqa'))->newInstanceWithoutConstructor();
    $module->context = $context;
    (function () use ($context) {
        $this->channelResolver = new OneShop($context);
    })->call($module);

    check('the chat is on the page', $module->hookDisplayHeader([]) === 'the chat' && isset(Media::$defined['emporiqa_cart_config']));

    return Media::$defined;
}

echo "PrestaShop refuses the cart: the page says so\n";
check('a group without "Show prices"', (page([], false)['EmporiqaCartDisabled'] ?? null) === true);
check('catalog mode', (page(['PS_CATALOG_MODE' => '1'], true)['EmporiqaCartDisabled'] ?? null) === true);
check('catalog mode with prices', (page(['PS_CATALOG_MODE' => '1', 'PS_CATALOG_MODE_WITH_PRICES' => '1'], true)['EmporiqaCartDisabled'] ?? null) === true);

echo "The cart works: the page says nothing\n";
check('a visitor or trade customer whose group shows prices', !array_key_exists('EmporiqaCartDisabled', page([], true)));
check('"with prices" without catalog mode', !array_key_exists('EmporiqaCartDisabled', page(['PS_CATALOG_MODE_WITH_PRICES' => '1'], true)));

if ($failures > 0) {
    echo "\n{$failures} assertion(s) FAILED\n";
    exit(1);
}
echo "\nAll assertions passed\n";
exit(0);
