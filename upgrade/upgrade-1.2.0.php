<?php
/**
 * 1.2.0: actualizaciones desde el servidor de josra y aviso de menús deshechos.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module)
{
    Configuration::updateGlobalValue('JFAV_DRIFT', '');

    return $module->getUpdater()->registerHooks();
}
