<?php
/**
 * Locks in that an update leaves the module switched on where it was.
 *
 * PrestaShop's Hook::registerHook() deletes the module_shop row of every shop
 * that is inactive or that the signed-in employee may not manage, so an
 * update that registers a hook took the chat out of those shops. For every
 * upgrade script that registers hooks:
 *
 * - each shop that had the module has it again, with its own devices;
 * - a shop where the merchant had switched it off stays off;
 * - the same when registering a hook throws;
 * - a database error in that step is logged and does not stop the update.
 *
 * Self-contained (no PHPUnit, no PrestaShop): the PrestaShop classes are
 * stubbed, the upgrade scripts are the real ones.
 *
 * Run: php tests/ModuleShopsTest.php
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
define('_PS_VERSION_', '8.1.0');
define('_DB_PREFIX_', 'ps_');
define('_MYSQL_ENGINE_', 'InnoDB');

class Module
{
    public static function getModuleIdByName($name)
    {
        return $name === 'emporiqa' ? 7 : 0;
    }
}

class Media
{
    public static function clearCache()
    {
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

class Db
{
    public const INSERT_IGNORE = 2;

    /** @var array<string, string> "module-shop" => devices, the module_shop table */
    public static $table = [];

    /** @var bool */
    public static $throws = false;

    /** @var bool */
    public static $fails = false;

    public static function getInstance()
    {
        return new self();
    }

    public function execute($sql)
    {
        return true;
    }

    public function executeS($sql, $array = true, $useCache = true)
    {
        if (self::$throws) {
            throw new Exception('the database is gone');
        }
        if (self::$fails) {
            return false;
        }
        preg_match('/FROM `ps_module_shop` WHERE `id_module` = (\d+)$/', $sql, $m);
        $rows = [];
        foreach (self::$table as $key => $devices) {
            list($module, $shop) = explode('-', $key);
            if ($module === $m[1]) {
                $rows[] = ['id_module' => $module, 'id_shop' => $shop, 'enable_device' => $devices];
            }
        }

        return $rows;
    }

    public function insert($table, array $rows, $nullValues, $useCache, $type)
    {
        if ($table !== 'module_shop' || $type !== self::INSERT_IGNORE) {
            return false;
        }
        foreach ($rows as $row) {
            self::$table += [$row['id_module'] . '-' . $row['id_shop'] => $row['enable_device']];
        }

        return true;
    }
}

class UpdatedModule
{
    /** @var string[] */
    public $hooks = [];

    /** @var bool */
    public $throws = false;

    public function installTabs()
    {
        return true;
    }

    /** As PrestaShop: shop 1 is the only one that is active and the employee's. */
    public function registerHook($hooks)
    {
        foreach ((array) $hooks as $hook) {
            $this->hooks[] = $hook;
            foreach (['7-2', '7-3', '7-4'] as $key) {
                unset(Db::$table[$key]);
            }
            if ($this->throws) {
                throw new Exception('has not been defined in the Module class');
            }
        }

        return true;
    }
}

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo '  ' . ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    $failures += (int) !$ok;
}

// Shop 3 shows the chat on phones only, shop 4 had the module switched off.
$before = ['7-1' => '7', '7-2' => '7', '7-3' => '4', '9-2' => '1'];
$same = function () use ($before) {
    ksort(Db::$table);

    return Db::$table === $before;
};

$registering = 0;
foreach (glob(__DIR__ . '/../upgrade/upgrade-*.php') as $file) {
    if (strpos(file_get_contents($file), '->registerHook(') === false) {
        continue;
    }
    ++$registering;
    require $file;
    $version = str_replace(['upgrade-', '.php'], '', basename($file));
    $upgrade = 'upgrade_module_' . str_replace('.', '_', $version);

    echo "Update to {$version}\n";
    Db::$table = $before;
    PrestaShopLogger::$logged = [];
    $module = new UpdatedModule();
    check('the hooks are registered', $upgrade($module) === true && $module->hooks !== []);
    check('every shop keeps the module and its devices, one that was off stays off', $same());
    check('nothing in the log', PrestaShopLogger::$logged === []);

    Db::$table = $before;
    $module = new UpdatedModule();
    $module->throws = true;
    try {
        $upgrade($module);
    } catch (Exception $e) {
        // The older scripts let PrestaShop report it.
    }
    check('also when registering throws', $module->hooks !== [] && $same());

    foreach (['throws', 'fails'] as $how) {
        Db::$$how = true;
        PrestaShopLogger::$logged = [];
        check('a database error (' . $how . ') is logged once and stops nothing', $upgrade(new UpdatedModule()) === true
            && count(PrestaShopLogger::$logged) === 1 && strpos(PrestaShopLogger::$logged[0], 'Module Manager') !== false);
        Db::$$how = false;
    }
}
check('the scripts that register hooks were found', $registering === 3);

if ($failures > 0) {
    echo "\n{$failures} assertion(s) FAILED\n";
    exit(1);
}
echo "\nAll assertions passed\n";
exit(0);
