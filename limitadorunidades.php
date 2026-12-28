<?php
/**
 * Módulo Limitador de Unidades para PrestaShop
 * Limita las unidades de cada producto que se pueden comprar en un mismo pedido.
 * Las unidades de todas las combinaciones de un producto se suman.
 *
 * @author josra
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/LimitadorunidadesUpdater.php';

class Limitadorunidades extends Module
{
    const CONF_ACTIVE = 'LIMITADOR_UNIDADES_ACTIVE';
    const CONF_MESSAGE = 'LIMITADOR_UNIDADES_MSG';
    /** Clave del mensaje hasta la 3.0.0 (un solo idioma) */
    const CONF_MESSAGE_OLD = 'LIMITADOR_UNIDADES_MESSAGE';
    const DEFAULT_MESSAGE = 'No se venden más de {limit} unidades. Si quieres más, debes hacer varios pedidos.';

    /** @var array|null línea del carrito que se está aumentando en esta petición */
    protected $increasing;

    /** @var bool evita comprobar dos veces la misma petición */
    protected $requestChecked = false;

    public function __construct()
    {
        $this->name = 'limitadorunidades';
        $this->tab = 'administration';
        $this->version = '3.1.0';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Limitador de Unidades');
        $this->description = $this->l('Limita las unidades de compra por producto en cada pedido individual');
        $this->confirmUninstall = $this->l('¿Seguro que quieres desinstalar este módulo? Se borrarán los límites configurados.');
    }

    public function getUpdater()
    {
        return new LimitadorunidadesUpdater($this);
    }

    /* ------------------------------------------------------------------ */
    /* Instalación                                                         */
    /* ------------------------------------------------------------------ */

    public function install()
    {
        if (Shop::isFeatureActive()) {
            Shop::setContext(Shop::CONTEXT_ALL);
        }

        return parent::install()
            && $this->createTables()
            && Configuration::updateValue(self::CONF_ACTIVE, 1)
            && $this->installMessage()
            && $this->registerModuleHooks()
            && $this->getUpdater()->registerHooks();
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        $keys = array(
            self::CONF_ACTIVE,
            self::CONF_MESSAGE,
            self::CONF_MESSAGE_OLD,
            'LIMITADORUNIDADES_UPD_TS',
            'LIMITADORUNIDADES_UPD_INFO',
            'LIMITADORUNIDADES_UPD_SU',
            'LIMITADORUNIDADES_UPD_LT',
        );
        foreach ($keys as $key) {
            Configuration::deleteByName($key);
        }

        return $this->deleteTables() && parent::uninstall();
    }

    /** Hooks propios del módulo en esta versión de PrestaShop */
    public function getModuleHooks()
    {
        return array(
            'displayProductAdditionalInfo',
            'actionFrontControllerSetMedia',
            // Se ejecuta antes de que el carrito procese la petición, también por AJAX
            version_compare(_PS_VERSION_, '1.7.7.0', '>=') ? 'actionFrontControllerInitAfter' : 'actionFrontControllerAfterInit',
            'actionCartUpdateQuantityBefore',
            'actionCartSave',
        );
    }

    public function registerModuleHooks()
    {
        $ok = true;
        foreach ($this->getModuleHooks() as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $ok = $this->registerHook($hook) && $ok;
            }
        }

        return $ok;
    }

    protected function createTables()
    {
        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'limitador_unidades` (
            `id_limitador` int(11) NOT NULL AUTO_INCREMENT,
            `id_product` int(11) NOT NULL,
            `max_units` int(11) NOT NULL DEFAULT 0,
            `active` tinyint(1) NOT NULL DEFAULT 1,
            `date_add` datetime NOT NULL,
            `date_upd` datetime NOT NULL,
            PRIMARY KEY (`id_limitador`),
            UNIQUE KEY `id_product` (`id_product`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8;');
    }

    protected function deleteTables()
    {
        return Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'limitador_unidades`');
    }

    /**
     * Crea el mensaje en todos los idiomas. Si la tienda viene de la 3.0.0, conserva el que tenía.
     */
    public function installMessage()
    {
        $message = trim(stripslashes((string) Configuration::get(self::CONF_MESSAGE_OLD)));
        if ($message === '') {
            $message = self::DEFAULT_MESSAGE;
        }
        $values = array();
        foreach (Language::getLanguages(false) as $lang) {
            $current = (string) Configuration::get(self::CONF_MESSAGE, (int) $lang['id_lang']);
            $values[(int) $lang['id_lang']] = $current !== '' ? $current : $message;
        }

        return Configuration::updateValue(self::CONF_MESSAGE, $values);
    }

    /* ------------------------------------------------------------------ */
    /* Límites y unidades del carrito                                      */
    /* ------------------------------------------------------------------ */

    protected function isLimitActive()
    {
        return (bool) Configuration::get(self::CONF_ACTIVE);
    }

    protected function getProductLimit($idProduct)
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `max_units` FROM `' . _DB_PREFIX_ . 'limitador_unidades`
            WHERE `id_product` = ' . (int) $idProduct . ' AND `active` = 1'
        );
    }

    /**
     * Unidades del producto en el carrito, sumando todas sus combinaciones y personalizaciones.
     * Los regalos de las reglas de carrito no cuentan: el cliente no los ha pedido.
     */
    protected function getCartUnits($idCart, $idProduct)
    {
        if (!(int) $idCart) {
            return 0;
        }
        $db = Db::getInstance();
        $units = (int) $db->getValue(
            'SELECT SUM(`quantity`) FROM `' . _DB_PREFIX_ . 'cart_product`
            WHERE `id_cart` = ' . (int) $idCart . ' AND `id_product` = ' . (int) $idProduct,
            false
        );
        $gifts = (int) $db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cart_cart_rule` ccr
            INNER JOIN `' . _DB_PREFIX_ . 'cart_rule` cr ON cr.`id_cart_rule` = ccr.`id_cart_rule`
            WHERE ccr.`id_cart` = ' . (int) $idCart . ' AND cr.`gift_product` = ' . (int) $idProduct,
            false
        );

        return max(0, $units - $gifts);
    }

    /**
     * Productos del carrito que pasan de su límite.
     *
     * @return array lista de array('id_product', 'limit', 'units')
     */
    protected function getExceededProducts($idCart)
    {
        $exceeded = array();
        if (!(int) $idCart) {
            return $exceeded;
        }
        $rows = Db::getInstance()->executeS(
            'SELECT DISTINCT l.`id_product`, l.`max_units`
            FROM `' . _DB_PREFIX_ . 'limitador_unidades` l
            INNER JOIN `' . _DB_PREFIX_ . 'cart_product` cp ON cp.`id_product` = l.`id_product`
            WHERE cp.`id_cart` = ' . (int) $idCart . ' AND l.`active` = 1 AND l.`max_units` > 0',
            true,
            false
        );
        foreach ($rows ? $rows : array() as $row) {
            $units = $this->getCartUnits($idCart, $row['id_product']);
            if ($units > (int) $row['max_units']) {
                $exceeded[] = array(
                    'id_product' => (int) $row['id_product'],
                    'limit' => (int) $row['max_units'],
                    'units' => $units,
                );
            }
        }

        return $exceeded;
    }

    /** Mensaje configurado, en el idioma del cliente y con el límite puesto */
    protected function getLimitMessage($limit)
    {
        $message = (string) Configuration::get(self::CONF_MESSAGE, (int) $this->context->language->id);
        if ($message === '') {
            $message = (string) Configuration::get(self::CONF_MESSAGE, (int) Configuration::get('PS_LANG_DEFAULT'));
        }
        if ($message === '') {
            $message = self::DEFAULT_MESSAGE;
        }

        return str_replace('{limit}', (int) $limit, $message);
    }

    /** Los temas pintan los errores del carrito sin escapar: se quita cualquier etiqueta */
    protected function plainText($text)
    {
        return str_replace(array('<', '>'), '', strip_tags((string) $text));
    }

    /* ------------------------------------------------------------------ */
    /* Tienda: control del carrito                                         */
    /* ------------------------------------------------------------------ */

    /** PrestaShop 1.7.7 o superior */
    public function hookActionFrontControllerInitAfter($params)
    {
        $this->checkCartRequest();
    }

    /** PrestaShop 1.7.5 y 1.7.6 */
    public function hookActionFrontControllerAfterInit($params)
    {
        $this->checkCartRequest();
    }

    public function hookActionFrontControllerSetMedia($params)
    {
        // En las versiones sin los hooks anteriores se comprueba aquí
        $this->checkCartRequest();

        if ($this->isLimitActive() && method_exists($this->context->controller, 'registerJavascript')) {
            $this->context->controller->registerJavascript(
                'modules-limitadorunidades',
                'modules/' . $this->name . '/views/js/front.js',
                array('position' => 'bottom', 'priority' => 150)
            );
        }
    }

    /**
     * Antes de que PrestaShop añada nada: si se pasa del límite, se le da el error al
     * controlador del carrito, que lo enseña como cualquier otro error suyo y no añade nada.
     */
    protected function checkCartRequest()
    {
        if ($this->requestChecked || !$this->isLimitActive()) {
            return;
        }
        $this->requestChecked = true;

        $controller = $this->context->controller;
        $page = isset($controller->php_self) ? $controller->php_self : '';
        if ($page === 'order') {
            $this->checkBeforePayment();
        } elseif ($page === 'cart') {
            $this->checkCartPage($controller);
        }
    }

    protected function checkCartPage($controller)
    {
        $idCart = $this->context->cart ? (int) $this->context->cart->id : 0;

        if (Tools::getIsset('add') || Tools::getIsset('update')) {
            $idProduct = (int) Tools::getValue('id_product');
            $quantity = abs((int) Tools::getValue('qty', 1));
            if (!$idProduct || !$quantity || Tools::getValue('op', 'up') === 'down') {
                return;
            }
            $limit = $this->getProductLimit($idProduct);
            if ($limit <= 0) {
                return;
            }
            $units = $this->getCartUnits($idCart, $idProduct);
            if ($units + $quantity <= $limit) {
                return;
            }
            $message = $this->getLimitMessage($limit);
            if ($units > 0) {
                $message .= ' ' . sprintf($this->l('Ya tienes %d en el carrito.'), $units);
            }
            if ($units > 0 && $units < $limit) {
                $message .= ' ' . sprintf($this->l('Puedes añadir %d más.'), $limit - $units);
            }
            $controller->errors[] = $this->plainText($message);

            return;
        }

        // Al ver el carrito se explica qué producto se pasa. En las demás acciones no se
        // añade el error, porque impediría quitar productos o poner un cupón.
        if (Tools::getValue('ajax') || Tools::getIsset('delete')
            || Tools::getIsset('addDiscount') || Tools::getIsset('deleteDiscount')) {
            return;
        }
        foreach ($this->getExceededProducts($idCart) as $row) {
            $controller->errors[] = $this->plainText(
                Product::getProductName($row['id_product'], null, (int) $this->context->language->id) . ': '
                . $this->getLimitMessage($row['limit']) . ' '
                . sprintf($this->l('Tienes %d en el carrito: quita unidades para poder continuar.'), $row['units'])
            );
        }
    }

    /** Un carrito que se pasa del límite no llega al pago: vuelve al carrito, donde se explica */
    protected function checkBeforePayment()
    {
        if (Tools::getValue('ajax') || Tools::isSubmit('submitReorder') || !$this->context->cart) {
            return;
        }
        if ($this->getExceededProducts((int) $this->context->cart->id)) {
            Tools::redirect($this->context->link->getPageLink('cart', null, null, array('action' => 'show')));
        }
    }

    /**
     * Otras vías de añadir (repetir un pedido, módulos de compra rápida…) no pasan por el
     * controlador del carrito. Se anota la línea que aumenta y, al guardarse, se recorta.
     */
    public function hookActionCartUpdateQuantityBefore($params)
    {
        $this->increasing = null;
        if (defined('_PS_ADMIN_DIR_') || empty($params['product']) || !isset($params['operator'])
            || $params['operator'] !== 'up' || (int) $params['quantity'] <= 0) {
            return;
        }
        $this->increasing = array(
            'id_product' => (int) $params['product']->id,
            'id_product_attribute' => (int) $params['id_product_attribute'],
            'id_customization' => (int) $params['id_customization'],
            'id_address_delivery' => isset($params['id_address_delivery']) ? (int) $params['id_address_delivery'] : 0,
            'quantity' => (int) $params['quantity'],
        );
    }

    public function hookActionCartSave($params)
    {
        if (!$this->increasing || empty($params['cart']) || !(int) $params['cart']->id) {
            return;
        }
        // Se vacía antes de tocar el carrito: al recortar, este hook se vuelve a ejecutar
        $line = $this->increasing;
        $this->increasing = null;

        if (!$this->isLimitActive()) {
            return;
        }
        $limit = $this->getProductLimit($line['id_product']);
        if ($limit <= 0) {
            return;
        }
        $excess = $this->getCartUnits($params['cart']->id, $line['id_product']) - $limit;
        if ($excess <= 0) {
            return;
        }
        // Nunca se quita más de lo que se acaba de añadir
        $params['cart']->updateQty(
            min($excess, $line['quantity']),
            $line['id_product'],
            $line['id_product_attribute'],
            $line['id_customization'],
            'down',
            $line['id_address_delivery']
        );
    }

    /* ------------------------------------------------------------------ */
    /* Tienda: aviso en la ficha                                           */
    /* ------------------------------------------------------------------ */

    public function hookDisplayProductAdditionalInfo($params)
    {
        if (!$this->isLimitActive() || empty($params['product'])) {
            return '';
        }
        $idProduct = (int) $params['product']['id_product'];
        $limit = $this->getProductLimit($idProduct);
        if ($limit <= 0) {
            return '';
        }
        $units = $this->getCartUnits($this->context->cart ? $this->context->cart->id : 0, $idProduct);

        $this->context->smarty->assign(array(
            'limitador_id_product' => $idProduct,
            'limitador_limit' => $limit,
            'limitador_units' => $units,
            'limitador_remaining' => max(0, $limit - $units),
            'limitador_message' => $this->getLimitMessage($limit),
        ));

        return $this->display(__FILE__, 'views/templates/hook/product.tpl');
    }

    /* ------------------------------------------------------------------ */
    /* Back-office: actualizaciones                                        */
    /* ------------------------------------------------------------------ */

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /* ------------------------------------------------------------------ */
    /* Back-office: configuración                                          */
    /* ------------------------------------------------------------------ */

    /** URL completa de la configuración: en PS 8/9 las relativas dan 404 y en 9 cambia la ruta */
    protected function getModuleUrl(array $extra = array())
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            return $this->context->link->getAdminLink('AdminModules', true, array(
                'route' => 'admin_module_configure_action',
                'module_name' => $this->name,
            ) + $extra);
        }
        $query = array(
            'controller' => 'AdminModules',
            'configure' => $this->name,
            'token' => Tools::getAdminTokenLite('AdminModules'),
        ) + $extra;

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_)
            . '/index.php?' . http_build_query($query, '', '&');
    }

    public function getContent()
    {
        if (Tools::getValue('limitador_search') !== false) {
            $this->ajaxSearch();
        }

        $updater = $this->getUpdater();
        $output = $updater->processRequest();
        // Por si los archivos se subieron por FTP sin reinstalar
        $this->registerModuleHooks();
        if ((string) Configuration::get(self::CONF_MESSAGE, (int) Configuration::get('PS_LANG_DEFAULT')) === '') {
            $this->installMessage();
        }

        if (Tools::isSubmit('submitLimitadorUnidadesConfig')) {
            $output .= $this->processConfig();
        } elseif (Tools::isSubmit('submitAddProductLimit')) {
            $output .= $this->processAddLimit();
        } elseif (Tools::isSubmit('submitDeleteProductLimit')) {
            $output .= $this->processDeleteLimit();
        }

        $forms = $this->renderConfigForm() . $this->renderLimits();
        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $forms
            : $output . $forms . $panel;
    }

    protected function processConfig()
    {
        $default = (int) Configuration::get('PS_LANG_DEFAULT');
        $defaultMessage = trim((string) Tools::getValue(self::CONF_MESSAGE . '_' . $default));
        if ($defaultMessage === '') {
            return $this->displayError($this->l('No se ha guardado: el mensaje está vacío en el idioma principal de la tienda.'));
        }
        $values = array();
        foreach (Language::getLanguages(false) as $lang) {
            $message = trim((string) Tools::getValue(self::CONF_MESSAGE . '_' . (int) $lang['id_lang']));
            $values[(int) $lang['id_lang']] = $message !== '' ? $message : $defaultMessage;
        }
        Configuration::updateValue(self::CONF_ACTIVE, (int) Tools::getValue(self::CONF_ACTIVE));
        Configuration::updateValue(self::CONF_MESSAGE, $values);

        return $this->displayConfirmation($this->l('Configuración guardada.'));
    }

    protected function processAddLimit()
    {
        $idProduct = (int) Tools::getValue('limitador_product');
        $units = (int) Tools::getValue('limitador_max');

        if (!$idProduct) {
            return $this->displayError($this->l('No se ha guardado: elige un producto de la lista del buscador.'));
        }
        if ($units <= 0) {
            return $this->displayError($this->l('No se ha guardado: el límite debe ser de 1 unidad o más.'));
        }
        if (!Validate::isLoadedObject(new Product($idProduct))) {
            return $this->displayError(sprintf($this->l('No se ha guardado: el producto %d ya no existe.'), $idProduct));
        }

        $now = date('Y-m-d H:i:s');
        $ok = Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'limitador_unidades` (`id_product`, `max_units`, `active`, `date_add`, `date_upd`)
            VALUES (' . $idProduct . ', ' . $units . ', 1, \'' . pSQL($now) . '\', \'' . pSQL($now) . '\')
            ON DUPLICATE KEY UPDATE `max_units` = ' . $units . ', `active` = 1, `date_upd` = \'' . pSQL($now) . '\''
        );
        if (!$ok) {
            return $this->displayError($this->l('No se ha guardado el límite. Error de la base de datos:') . ' ' . Tools::safeOutput(Db::getInstance()->getMsgError()));
        }

        return $this->displayConfirmation($this->l('Límite guardado.'));
    }

    protected function processDeleteLimit()
    {
        $id = (int) Tools::getValue('submitDeleteProductLimit');
        if (!$id || !Db::getInstance()->delete('limitador_unidades', '`id_limitador` = ' . $id)) {
            return $this->displayError($this->l('No se ha podido quitar el límite. Error de la base de datos:') . ' ' . Tools::safeOutput(Db::getInstance()->getMsgError()));
        }

        return $this->displayConfirmation($this->l('Límite quitado.'));
    }

    /** Buscador de productos de la configuración. Solo se llega aquí con sesión de empleado. */
    protected function ajaxSearch()
    {
        $query = trim((string) Tools::getValue('limitador_search'));
        $products = array();
        if (Tools::strlen($query) >= 2 || (int) $query > 0) {
            $like = '%' . pSQL($query) . '%';
            $rows = Db::getInstance()->executeS(
                'SELECT p.`id_product`, pl.`name`, p.`reference`
                FROM `' . _DB_PREFIX_ . 'product` p
                INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product`
                    AND pl.`id_lang` = ' . (int) $this->context->language->id . '
                    AND pl.`id_shop` = ' . (int) $this->context->shop->id . '
                WHERE pl.`name` LIKE \'' . $like . '\' OR p.`reference` LIKE \'' . $like . '\'
                    OR p.`id_product` = ' . (int) $query . '
                ORDER BY pl.`name` LIMIT 20'
            );
            foreach ($rows ? $rows : array() as $row) {
                $products[] = array(
                    'id' => (int) $row['id_product'],
                    'text' => $row['name'] . ($row['reference'] !== '' && $row['reference'] !== null ? ' (Ref: ' . $row['reference'] . ')' : '')
                        . ' [ID: ' . (int) $row['id_product'] . ']',
                );
            }
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode($products));
    }

    protected function renderConfigForm()
    {
        $values = array(self::CONF_ACTIVE => (int) Configuration::get(self::CONF_ACTIVE));
        foreach (Language::getLanguages(false) as $lang) {
            $values[self::CONF_MESSAGE][(int) $lang['id_lang']] = (string) Configuration::get(self::CONF_MESSAGE, (int) $lang['id_lang']);
        }

        $form = array('form' => array(
            'legend' => array('title' => $this->l('Configuración general'), 'icon' => 'icon-cogs'),
            'input' => array(
                array(
                    'type' => 'switch',
                    'label' => $this->l('Aplicar los límites'),
                    'name' => self::CONF_ACTIVE,
                    'is_bool' => true,
                    'values' => array(
                        array('id' => 'limitador_on', 'value' => 1, 'label' => $this->l('Sí')),
                        array('id' => 'limitador_off', 'value' => 0, 'label' => $this->l('No')),
                    ),
                ),
                array(
                    'type' => 'text',
                    'lang' => true,
                    'required' => true,
                    'col' => 9,
                    'label' => $this->l('Mensaje de límite'),
                    'name' => self::CONF_MESSAGE,
                    'desc' => $this->l('Escribe {limit} donde quieras que salga el número de unidades.'),
                ),
            ),
            'submit' => array('title' => $this->l('Guardar'), 'name' => 'submitLimitadorUnidadesConfig'),
        ));

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->show_toolbar = false;
        $helper->currentIndex = $this->getModuleUrl();
        // La URL ya lleva su token
        $helper->token = '';
        $helper->submit_action = 'submitLimitadorUnidadesConfig';
        $helper->default_form_language = (int) $this->context->language->id;
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->tpl_vars = array(
            'fields_value' => $values,
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => (int) $this->context->language->id,
        );

        return $helper->generateForm(array($form));
    }

    protected function renderLimits()
    {
        $limits = Db::getInstance()->executeS(
            'SELECT l.`id_limitador`, l.`id_product`, l.`max_units`, l.`active`, pl.`name`, p.`reference`
            FROM `' . _DB_PREFIX_ . 'limitador_unidades` l
            LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = l.`id_product`
            LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = l.`id_product`
                AND pl.`id_lang` = ' . (int) $this->context->language->id . '
                AND pl.`id_shop` = ' . (int) $this->context->shop->id . '
            ORDER BY l.`date_add` DESC, l.`id_limitador` DESC'
        );

        $this->context->smarty->assign(array(
            'limitador_url' => $this->getModuleUrl(),
            'limitador_js' => $this->_path . 'views/js/admin.js?v=' . $this->version,
            'limitador_limits' => $limits ? $limits : array(),
        ));

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }
}
