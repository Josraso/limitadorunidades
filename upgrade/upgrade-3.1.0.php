<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * No usa métodos nuevos del módulo: al actualizar desde el gestor, PrestaShop puede tener
 * todavía cargada en memoria la clase de la versión anterior.
 */
function upgrade_module_3_1_0($module)
{
    // Los límites ya configurados no se tocan. El mensaje pasa a tener un texto por idioma.
    $message = trim(stripslashes((string) Configuration::get('LIMITADOR_UNIDADES_MESSAGE')));
    if ($message !== '') {
        $values = array();
        foreach (Language::getLanguages(false) as $lang) {
            $values[(int) $lang['id_lang']] = $message;
        }
        if (!Configuration::updateValue('LIMITADOR_UNIDADES_MSG', $values)) {
            return false;
        }
        Configuration::deleteByName('LIMITADOR_UNIDADES_MESSAGE');
    }

    foreach (array('displayHeader', 'displayBeforeBodyClosingTag') as $hook) {
        if ($module->isRegisteredInHook($hook)) {
            $module->unregisterHook($hook);
        }
    }

    $hooks = array(
        'displayProductAdditionalInfo',
        'actionFrontControllerSetMedia',
        version_compare(_PS_VERSION_, '1.7.7.0', '>=') ? 'actionFrontControllerInitAfter' : 'actionFrontControllerAfterInit',
        'actionCartUpdateQuantityBefore',
        'actionCartSave',
        'actionAdminControllerSetMedia',
    );
    if (version_compare(_PS_VERSION_, '8.1.0', '>=')) {
        $hooks[] = 'actionListModules';
    }
    foreach ($hooks as $hook) {
        if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
            return false;
        }
    }

    // Archivos de la 3.0.0 que ya no se usan (la actualización no borra los que sobran)
    $dir = _PS_MODULE_DIR_ . 'limitadorunidades/';
    foreach (array(
        'views/templates/hook/cart.tpl',
        'views/templates/hook/global_control.tpl',
        'views/templates/hook/header.tpl',
        'translations/es.php',
    ) as $file) {
        if (is_file($dir . $file)) {
            @unlink($dir . $file);
        }
    }

    return true;
}
