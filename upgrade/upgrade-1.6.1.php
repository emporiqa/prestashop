<?php
/**
 * Upgrade script: → 1.6.1 (several shops, who sees prices).
 *
 * Registers the hooks added in 1.6.1: a product deleted in one of its shops
 * only, a customer group saved or its "Show prices" switched in the list, and
 * the product settings with catalog mode. Install registers them too; this
 * brings existing shops level. No table or setting changes. A failure is
 * logged and never stops the update: everything else works without them.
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

require_once dirname(__FILE__) . '/../classes/EmporiqaModuleShops.php';

/**
 * @param Emporiqa $module
 *
 * @return bool
 */
function upgrade_module_1_6_1($module)
{
    EmporiqaModuleShops::keep(function () use ($module) {
        foreach ([
            'actionObjectProductDeleteAfter',
            'actionObjectGroupUpdateAfter',
            'actionAdminGroupsControllerChange_show_prices_valBefore',
            'actionProductPreferencesPageGeneralSave',
        ] as $hook) {
            // In debug mode PrestaShop throws when this request still holds the
            // class of the version being replaced, which has no method for the hook.
            try {
                $ok = $module->registerHook($hook);
            } catch (Throwable $e) {
                $ok = false;
            }
            if (!$ok) {
                PrestaShopLogger::addLog('[Emporiqa] The hook ' . $hook . ' could not be registered. The module works without it; write to Emporiqa support to have it added.', 2, null, 'Emporiqa');
            }
        }
    });

    return true;
}
