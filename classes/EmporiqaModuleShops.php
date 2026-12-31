<?php
/**
 * Keeps the module switched on in every shop while an upgrade script
 * registers hooks.
 *
 * PrestaShop's Hook::registerHook() switches the module off in each shop that
 * is inactive or that the signed-in employee may not manage: it adds the hook
 * there and deletes the shop's module_shop row.
 *
 * Loaded by upgrade scripts, so this file keeps to PHP 7.2 syntax and uses
 * only core classes: the request may still hold the module class of the
 * version being replaced.
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class EmporiqaModuleShops
{
    /**
     * Runs $register and puts back the module_shop rows it removed, also when
     * it throws. A row that was missing before stays missing.
     *
     * @param callable $register
     *
     * @return mixed what $register returns
     */
    public static function keep(callable $register)
    {
        $rows = self::rows();
        try {
            return $register();
        } finally {
            self::putBack($rows);
        }
    }

    /**
     * @return array<int, array<string, string>>|false false when they could not be read
     */
    private static function rows()
    {
        try {
            return Db::getInstance()->executeS(
                'SELECT `id_module`, `id_shop`, `enable_device` FROM `' . _DB_PREFIX_ . 'module_shop`'
                . ' WHERE `id_module` = ' . (int) Module::getModuleIdByName('emporiqa'),
                true,
                false
            );
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * @param array<int, array<string, string>>|false $rows
     *
     * @return void
     */
    private static function putBack($rows)
    {
        try {
            $ok = $rows !== false && Db::getInstance()->insert('module_shop', $rows, false, true, Db::INSERT_IGNORE);
        } catch (Throwable $e) {
            $ok = false;
        }
        if (!$ok) {
            PrestaShopLogger::addLog('[Emporiqa] Check in the Module Manager that Emporiqa is still enabled in each of your shops: the update could not check it.', 2, null, 'Emporiqa');
        }
    }
}
