<?php
/**
 * Upgrade script: → 1.6.0 (chat sales on orders a payment provider confirms).
 *
 * Creates the emporiqa_cart_session table, which keeps the chat's ID with
 * the cart it added a product to. PrestaShop's own cart table is not
 * touched, so the size of the shop does not matter, and running this twice
 * changes nothing. A failure is logged and never stops the update: the
 * module works without the table, and PrestaShop would switch it off.
 *
 * @author    Emporiqa
 * @copyright Emporiqa
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

@ini_set('display_errors', '0');
@ini_set('display_startup_errors', '0');

/**
 * @param Emporiqa $module
 *
 * @return bool
 */
function upgrade_module_1_6_0($module)
{
    // Not EmporiqaSchema::ensure(): this request may still hold the class of
    // the version being replaced, which does not know the table.
    try {
        $ok = Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'emporiqa_cart_session` ('
            . '`id_cart` INT(10) UNSIGNED NOT NULL, `emporiqa_sid` VARCHAR(128) NOT NULL, `date_add` DATETIME NOT NULL, '
            . 'PRIMARY KEY (`id_cart`), KEY `idx_date_add` (`date_add`)) ENGINE='
            . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        $ok = false;
    }
    if (!$ok) {
        PrestaShopLogger::addLog('[Emporiqa] Table emporiqa_cart_session could not be created. The module works without it.', 2, null, 'Emporiqa');
    }

    return true;
}
