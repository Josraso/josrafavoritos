<?php
/**
 * Josra Favoritos
 *
 * - Favoritos por empleado inyectados arriba del todo en el menú lateral.
 * - Botones en la cabecera de cada página: añadir/quitar favorito y marcar como página de inicio.
 * - Extra: editor de los menús nativos (mover, renombrar, iconos, ocultar, añadir) con
 *   copia de seguridad, reaplicar tras actualizaciones y exportar/importar a otras tiendas.
 *
 * Compatible PrestaShop 1.7.x, 8.x y 9.x. Sin overrides. Sin entradas en el menú lateral propias
 * (solo un controlador AJAX oculto, necesario para que cualquier empleado guarde sus favoritos).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/JosraFavFavorites.php';
require_once dirname(__FILE__) . '/classes/JosraFavMenu.php';
require_once dirname(__FILE__) . '/classes/JosrafavoritosUpdater.php';

class JosraFavoritos extends Module
{
    const AJAX_TAB = 'AdminJosraFavoritosAjax';

    public function __construct()
    {
        $this->name = 'josrafavoritos';
        $this->tab = 'administration';
        $this->version = '1.3.2';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);

        parent::__construct();

        $this->displayName = $this->l('Favoritos del back-office y editor de menús');
        $this->description = $this->l('Cada empleado guarda sus páginas favoritas arriba del menú lateral, puede marcar su página de inicio y, como extra, reorganizar los menús nativos.');
        $this->confirmUninstall = $this->l('Se borrarán los favoritos de todos los empleados y se restaurarán los menús originales. ¿Continuar?');
    }

    /* ------------------------------------------------------------------ */
    /* Instalación                                                         */
    /* ------------------------------------------------------------------ */

    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        if (!$this->installDb() || !$this->installAjaxTab()) {
            return false;
        }

        $titles = array();
        foreach (Language::getLanguages(false) as $lang) {
            $titles[(int) $lang['id_lang']] = 'Favoritos';
        }
        Configuration::updateValue('JFAV_TITLE', $titles);
        Configuration::updateValue('JFAV_SIDEBAR', 1);
        Configuration::updateValue('JFAV_BUTTONS', 1);
        Configuration::updateValue('JFAV_HOME_BTN', 1);

        return $this->registerHook('displayBackOfficeHeader')
            && $this->registerHook('actionObjectProfileAddAfter')
            && $this->getUpdater()->registerHooks();
    }

    /* ------------------------------------------------------------------ */
    /* Actualizaciones                                                     */
    /* ------------------------------------------------------------------ */

    public function getUpdater()
    {
        return new JosrafavoritosUpdater($this);
    }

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

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        // Deja los menús como estaban y borra los creados con el editor
        try {
            JosraFavMenu::restoreOriginal();
        } catch (Exception $e) {
            // Si la instalación quedó a medias puede faltar alguna tabla: seguimos desinstalando
        }
        JosraFavMenu::deleteTabByClass(self::AJAX_TAB);

        $db = Db::getInstance();
        $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'josrafav_favorite`');
        $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'josrafav_menu`');
        $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'josrafav_backup`');

        foreach (array('JFAV_TITLE', 'JFAV_SIDEBAR', 'JFAV_BUTTONS', 'JFAV_HOME_BTN', 'JFAV_DRIFT',
            'JOSRAFAVORITOS_UPD_TS', 'JOSRAFAVORITOS_UPD_INFO', 'JOSRAFAVORITOS_UPD_SU', 'JOSRAFAVORITOS_UPD_LT') as $key) {
            Configuration::deleteByName($key);
        }
        // Páginas de inicio de cada empleado
        foreach ((array) $db->executeS(
            'SELECT `name` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` LIKE \'JFAV\_HOME\_%\''
        ) as $row) {
            if (preg_match('/^JFAV_HOME_\d+$/', $row['name'])) {
                Configuration::deleteByName($row['name']);
            }
        }

        return parent::uninstall();
    }

    private function installDb()
    {
        $engine = _MYSQL_ENGINE_;
        $p = _DB_PREFIX_;
        $sql = array();

        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . $p . 'josrafav_favorite` (
            `id_favorite` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_employee` INT UNSIGNED NOT NULL,
            `name` VARCHAR(255) NOT NULL DEFAULT \'\',
            `icon` VARCHAR(64) NOT NULL DEFAULT \'\',
            `url` TEXT NOT NULL,
            `position` INT UNSIGNED NOT NULL DEFAULT 0,
            `date_add` DATETIME NULL,
            PRIMARY KEY (`id_favorite`),
            KEY `id_employee` (`id_employee`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4';

        // Estado deseado de los menús (por class_name, portable entre tiendas)
        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . $p . 'josrafav_menu` (
            `class_name` VARCHAR(64) NOT NULL,
            `parent_class` VARCHAR(64) NULL DEFAULT NULL,
            `position` INT NULL DEFAULT NULL,
            `active` TINYINT(1) NULL DEFAULT NULL,
            `icon` VARCHAR(64) NULL DEFAULT NULL,
            `names` TEXT NULL,
            `custom` TINYINT(1) NOT NULL DEFAULT 0,
            `type` VARCHAR(16) NULL DEFAULT NULL,
            `target` VARCHAR(64) NULL DEFAULT NULL,
            `url` TEXT NULL,
            `date_upd` DATETIME NULL,
            PRIMARY KEY (`class_name`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4';

        // Copia del estado original de cada menú antes de tocarlo por primera vez
        $sql[] = 'CREATE TABLE IF NOT EXISTS `' . $p . 'josrafav_backup` (
            `class_name` VARCHAR(64) NOT NULL,
            `parent_class` VARCHAR(64) NULL DEFAULT NULL,
            `position` INT NOT NULL DEFAULT 0,
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `icon` VARCHAR(64) NULL DEFAULT NULL,
            `names` TEXT NULL,
            PRIMARY KEY (`class_name`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4';

        foreach ($sql as $query) {
            if (!Db::getInstance()->execute($query)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Pestaña OCULTA (id_parent = -1, active = 0) solo para el controlador AJAX.
     * No aparece en el menú lateral.
     */
    public function installAjaxTab()
    {
        $idTab = JosraFavMenu::getIdByClass(self::AJAX_TAB);

        if (!$idTab) {
            $names = array();
            foreach (Language::getLanguages(false) as $lang) {
                $names[(int) $lang['id_lang']] = 'Josra Favoritos';
            }
            $idTab = JosraFavMenu::createTab(self::AJAX_TAB, $this->name, -1, $names, '', 0);
        } else {
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'tab` SET `module` = \'' . pSQL($this->name) . '\', `id_parent` = -1, `active` = 0
                 WHERE `id_tab` = ' . (int) $idTab
            );
        }

        if (!$idTab) {
            return false;
        }

        JosraFavMenu::setEnabled($idTab);
        JosraFavMenu::grantAllProfiles(self::AJAX_TAB);

        return true;
    }

    public function hookActionObjectProfileAddAfter($params)
    {
        if (empty($params['object']) || empty($params['object']->id)) {
            return;
        }
        $idProfile = (int) $params['object']->id;
        JosraFavMenu::grantAllProfiles(self::AJAX_TAB, $idProfile);
        foreach (JosraFavMenu::getCustomClasses() as $class) {
            JosraFavMenu::grantAllProfiles($class, $idProfile);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Utilidades compartidas                                              */
    /* ------------------------------------------------------------------ */

    public function getAdminPath()
    {
        $dir = defined('_PS_ADMIN_DIR_') ? basename(_PS_ADMIN_DIR_) : 'admin';

        return __PS_BASE_URI__ . $dir . '/';
    }

    /** Convierte un enlace relativo de getAdminLink() en ruta absoluta (válida también en páginas Symfony). */
    public function absAdmin($link)
    {
        $link = (string) $link;
        if ($link === '' || preg_match('#^(https?:)?//#i', $link) || strpos($link, '/') === 0) {
            return $link;
        }

        return $this->getAdminPath() . $link;
    }

    /** URL completa de la configuración del módulo (con o sin token). */
    public function getConfigUrl($withToken = true)
    {
        $url = Tools::getShopDomainSsl(true) . $this->getAdminPath()
            . 'index.php?controller=AdminModules&configure=' . $this->name;

        return $withToken ? $url . '&token=' . Tools::getAdminTokenLite('AdminModules') : $url;
    }

    public function getAjaxUrl()
    {
        $link = $this->absAdmin($this->context->link->getAdminLink(self::AJAX_TAB));

        return $link . (strpos($link, '?') === false ? '?' : '&') . 'ajax=1';
    }

    public function getIconSuggestions()
    {
        return array(
            'star', 'favorite', 'bookmark', 'home', 'dashboard', 'trending_up', 'shopping_basket', 'shopping_cart',
            'receipt', 'receipt_long', 'local_shipping', 'store', 'storefront', 'inventory_2', 'category', 'label',
            'local_offer', 'percent', 'payments', 'credit_card', 'account_balance', 'euro_symbol', 'people', 'person',
            'groups', 'support_agent', 'mail', 'chat', 'campaign', 'analytics', 'bar_chart', 'insights', 'extension',
            'widgets', 'apps', 'settings', 'tune', 'build', 'security', 'language', 'public', 'translate', 'image',
            'photo_library', 'description', 'article', 'folder', 'link', 'bolt', 'schedule', 'event', 'search',
            'list', 'view_list', 'edit', 'code', 'cloud', 'help', 'flag', 'verified', 'redeem', 'local_atm',
        );
    }

    public function canConfigure($employee = null)
    {
        $employee = $employee ? $employee : $this->context->employee;
        if (!$employee || !$employee->id) {
            return false;
        }
        if ((int) $employee->id_profile === (int) _PS_ADMIN_PROFILE_) {
            return true;
        }
        if (method_exists($this, 'getPermission')) {
            return (bool) $this->getPermission('configure', $employee);
        }

        return false;
    }

    /** Lista de favoritos del empleado lista para el JS (con tokens regenerados). */
    public function getFavoritesForJs($idEmployee)
    {
        $out = array();
        foreach (JosraFavFavorites::getForEmployee($idEmployee) as $row) {
            $link = $this->buildHref($row['url']);
            $out[] = array(
                'id' => (int) $row['id_favorite'],
                'name' => $row['name'],
                'icon' => $row['icon'],
                'url' => $row['url'],
                'href' => $link['href'],
                'ext' => $link['ext'],
                'sf' => $link['sf'],
            );
        }

        return $out;
    }

    /**
     * Construye el enlace real de una URL guardada.
     * - Absoluta (http/https): enlace externo.
     * - index.php?controller=X...: se añade el token legacy del empleado actual.
     * - index.php/ruta/symfony: el JS añade el _token de la sesión.
     */
    public function buildHref($url)
    {
        $url = (string) $url;
        if (preg_match('#^https?://#i', $url)) {
            return array('href' => $url, 'ext' => 1, 'sf' => 0);
        }

        $pos = strpos($url, '?');
        $path = $pos === false ? $url : substr($url, 0, $pos);
        $query = $pos === false ? '' : substr($url, $pos + 1);
        $params = array();
        if ($query !== '') {
            parse_str($query, $params);
        }

        $href = $this->getAdminPath() . $url;
        $sf = 0;
        if (!empty($params['controller']) && is_string($params['controller'])) {
            $href .= ($query !== '' ? '&' : '?') . 'token=' . Tools::getAdminTokenLite($params['controller']);
        } elseif ($path !== 'index.php') {
            // Ruta Symfony (index.php/sell/orders/...): el JS añade el _token de la sesión
            $sf = 1;
        }

        return array('href' => $href, 'ext' => 0, 'sf' => $sf);
    }

    /** Enlaces reales de los menús personalizados de tipo página/URL (el JS los aplica en el menú lateral). */
    public function getCustomLinksForJs()
    {
        $out = array();
        foreach (JosraFavMenu::getCustomRows() as $row) {
            if ($row['type'] === 'page' && $row['target'] !== '') {
                $out[$row['class_name']] = array(
                    'href' => $this->absAdmin($this->context->link->getAdminLink($row['target'])),
                    'ext' => 0,
                    'sf' => 0,
                );
            } elseif ($row['type'] === 'url' && $row['url'] !== '') {
                $out[$row['class_name']] = $this->buildHref($row['url']);
            } elseif ($row['type'] === 'group') {
                $out[$row['class_name']] = array('href' => '', 'ext' => 0, 'sf' => 0, 'group' => 1);
            }
        }

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Página de inicio por empleado                                       */
    /* ------------------------------------------------------------------ */

    public function getHomeUrl($idEmployee)
    {
        return (string) Configuration::getGlobalValue('JFAV_HOME_' . (int) $idEmployee);
    }

    public function setHomeUrl($idEmployee, $url)
    {
        if ($url === '') {
            Configuration::deleteByName('JFAV_HOME_' . (int) $idEmployee);
        } else {
            Configuration::updateGlobalValue('JFAV_HOME_' . (int) $idEmployee, $url);
        }
    }

    /** Identificador de la sesión actual del empleado (para redirigir a su inicio una vez por sesión). */
    private function getSessionMarker($idEmployee)
    {
        $cookie = $this->context->cookie;
        $raw = '';
        if (isset($cookie->session_id) && $cookie->session_id) {
            $raw = 's' . $cookie->session_id;
        } elseif (isset($cookie->date_add) && $cookie->date_add) {
            $raw = 'd' . $cookie->date_add;
        } else {
            $raw = 'x' . date('Ymd');
        }

        return md5((int) $idEmployee . '|' . $raw . '|' . _COOKIE_KEY_);
    }

    private function getHomeForJs($controllerName, $currentTabId)
    {
        $employee = $this->context->employee;
        $idEmployee = (int) $employee->id;
        $homeUrl = $this->getHomeUrl($idEmployee);

        $defaultClass = '';
        if ((int) $employee->default_tab) {
            $defaultClass = (string) Db::getInstance()->getValue(
                'SELECT `class_name` FROM `' . _DB_PREFIX_ . 'tab` WHERE `id_tab` = ' . (int) $employee->default_tab
            );
        }

        $home = array(
            'cls' => $currentTabId ? $controllerName : '',
            'isHome' => ($currentTabId && (int) $employee->default_tab === (int) $currentTabId) ? 1 : 0,
            'url' => $homeUrl,
            'href' => '',
            'sf' => 0,
            'ext' => 0,
            'landing' => ($controllerName !== '' && ($controllerName === 'AdminDashboard' || $controllerName === $defaultClass)) ? 1 : 0,
            'marker' => $this->getSessionMarker($idEmployee),
        );

        if ($homeUrl !== '') {
            $link = $this->buildHref($homeUrl);
            $home['href'] = $link['href'];
            $home['sf'] = $link['sf'];
        }

        return $home;
    }

    /* ------------------------------------------------------------------ */
    /* Aviso de menús deshechos por PrestaShop                             */
    /* ------------------------------------------------------------------ */

    /** Segundos que se guarda el recuento de cambios deshechos (para no recalcularlo en cada página) */
    const DRIFT_CACHE = 300;

    /** Cambios de la personalización de menús que PrestaShop ha deshecho (guardado unos minutos). */
    public function getDriftCount()
    {
        $raw = (string) Configuration::getGlobalValue('JFAV_DRIFT');
        $parts = explode('|', $raw);
        if (count($parts) === 2 && (int) $parts[0] > time() - self::DRIFT_CACHE) {
            return (int) $parts[1];
        }
        $count = 0;
        try {
            $count = (int) JosraFavMenu::drift();
        } catch (Exception $e) {
            $count = 0;
        }
        Configuration::updateGlobalValue('JFAV_DRIFT', time() . '|' . $count);

        return $count;
    }

    /** Tras tocar los menús desde el editor, el recuento se vuelve a calcular en la siguiente página. */
    public static function resetDriftCache()
    {
        Configuration::updateGlobalValue('JFAV_DRIFT', '');
    }

    /** Aviso para quien puede configurar el módulo (fuera de su propia configuración, que ya lo muestra). */
    private function getDriftForJs()
    {
        if (Tools::getValue('configure') === $this->name || !$this->canConfigure()) {
            return null;
        }
        $count = $this->getDriftCount();
        if ($count <= 0) {
            return null;
        }

        return array('n' => $count, 'configUrl' => $this->getConfigUrl());
    }

    /* ------------------------------------------------------------------ */
    /* Inyección en todas las páginas del back-office                      */
    /* ------------------------------------------------------------------ */

    public function hookDisplayBackOfficeHeader($params)
    {
        $ctx = $this->context;
        if (empty($ctx->employee) || !Validate::isLoadedObject($ctx->employee)) {
            return '';
        }
        if (Tools::getValue('ajax')) {
            return '';
        }

        $idEmployee = (int) $ctx->employee->id;
        $idLang = (int) $ctx->language->id;

        $controllerName = '';
        if (isset($ctx->controller) && is_object($ctx->controller) && isset($ctx->controller->controller_name)) {
            $controllerName = (string) $ctx->controller->controller_name;
        }
        $currentTabId = 0;
        if ($controllerName !== '' && $controllerName !== self::AJAX_TAB) {
            $currentTabId = (int) JosraFavMenu::getIdByClass($controllerName);
        }

        $title = Configuration::get('JFAV_TITLE', $idLang);
        if (!$title) {
            $title = 'Favoritos';
        }

        $cfg = array(
            'ajaxUrl' => $this->getAjaxUrl(),
            'adminPath' => $this->getAdminPath(),
            'favorites' => $this->getFavoritesForJs($idEmployee),
            'customLinks' => $this->getCustomLinksForJs(),
            'icons' => $this->getIconSuggestions(),
            'settings' => array(
                'sidebar' => (int) Configuration::get('JFAV_SIDEBAR'),
                'buttons' => (int) Configuration::get('JFAV_BUTTONS'),
                'homeBtn' => (int) Configuration::get('JFAV_HOME_BTN'),
                'title' => $title,
            ),
            'home' => $this->getHomeForJs($controllerName, $currentTabId),
            'drift' => $this->getDriftForJs(),
            'i18n' => array(
                'add' => $this->l('Añadir a favoritos'),
                'remove' => $this->l('Quitar de favoritos'),
                'added' => $this->l('Añadido a favoritos'),
                'removed' => $this->l('Quitado de favoritos'),
                'name' => $this->l('Nombre'),
                'icon' => $this->l('Icono'),
                'url' => $this->l('URL'),
                'cancel' => $this->l('Cancelar'),
                'save' => $this->l('Guardar'),
                'saved' => $this->l('Favoritos guardados'),
                'manage' => $this->l('Gestionar favoritos'),
                'collapse' => $this->l('Plegar favoritos'),
                'expand' => $this->l('Desplegar favoritos'),
                'myFavs' => $this->l('Mis favoritos'),
                'empty' => $this->l('Pulsa la estrella de cualquier página para añadirla aquí'),
                'emptyManager' => $this->l('Todavía no tienes favoritos.'),
                'addLink' => $this->l('Añadir enlace'),
                'addLinkHelp' => $this->l('Pega una URL del back-office o una dirección externa (https://...)'),
                'up' => $this->l('Subir'),
                'down' => $this->l('Bajar'),
                'delete' => $this->l('Eliminar'),
                'setHome' => $this->l('Usar esta página como página de inicio'),
                'isHome' => $this->l('Es tu página de inicio (pulsa para volver al panel de inicio)'),
                'homeSet' => $this->l('Página de inicio guardada'),
                'homeReset' => $this->l('Página de inicio restablecida al panel'),
                'errNet' => $this->l('No se pudo conectar con la tienda. Revisa la conexión a internet y vuelve a intentarlo.'),
                'errLogin' => $this->l('La sesión ha caducado o no tienes acceso: recarga la página e inicia sesión de nuevo.'),
                'errHttp' => $this->l('La tienda respondió con un error (código %s). Recarga la página y, si se repite, revisa el registro de errores de PHP.'),
                'errBad' => $this->l('La tienda no devolvió una respuesta válida (código %s). Puede que otro módulo esté escribiendo en la respuesta: revisa el registro de errores de PHP.'),
                'noUrl' => $this->l('Esta página no se puede guardar como favorito'),
                'driftMsg' => $this->l('PrestaShop ha deshecho %d cambio(s) de tu personalización de los menús (suele pasar al actualizar PrestaShop, un módulo o instalar un idioma).'),
                'driftApply' => $this->l('Reaplicar ahora'),
                'driftOpen' => $this->l('Ver el editor de menús'),
                'driftHide' => $this->l('Ocultar hasta la próxima sesión'),
                'reapplied' => $this->l('Personalización de los menús reaplicada'),
            ),
        );

        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $v = urlencode($this->version);

        $ps9 = version_compare(_PS_VERSION_, '9.0.0', '>=')
            ? "\n" . '<link rel="stylesheet" href="' . $this->_path . 'views/css/favoritos-ps9.css?v=' . $v . '" type="text/css" media="all">'
            : '';

        return "\n" . '<link rel="stylesheet" href="' . $this->_path . 'views/css/favoritos.css?v=' . $v . '" type="text/css" media="all">'
            . $ps9
            . "\n" . '<script>window.jfavConfig = ' . json_encode($cfg, $flags) . ';</script>'
            . "\n" . '<script src="' . $this->_path . 'views/js/favoritos.js?v=' . $v . '" defer></script>' . "\n";
    }

    /* ------------------------------------------------------------------ */
    /* Configuración (Módulos > Configurar)                                */
    /* ------------------------------------------------------------------ */

    public function getContent()
    {
        // Repara el controlador AJAX oculto si alguien lo ha borrado
        if (!JosraFavMenu::getIdByClass(self::AJAX_TAB)) {
            $this->installAjaxTab();
        }

        $updater = $this->getUpdater();
        $output = $updater->processRequest();
        if (Tools::isSubmit('submitJfavSettings')) {
            $titles = array();
            foreach (Language::getLanguages(false) as $lang) {
                $value = trim(strip_tags((string) Tools::getValue('JFAV_TITLE_' . (int) $lang['id_lang'])));
                $titles[(int) $lang['id_lang']] = $value !== '' ? Tools::substr($value, 0, 60) : 'Favoritos';
            }
            Configuration::updateValue('JFAV_TITLE', $titles);
            Configuration::updateValue('JFAV_SIDEBAR', (int) Tools::getValue('JFAV_SIDEBAR'));
            Configuration::updateValue('JFAV_BUTTONS', (int) Tools::getValue('JFAV_BUTTONS'));
            Configuration::updateValue('JFAV_HOME_BTN', (int) Tools::getValue('JFAV_HOME_BTN'));
            $output .= $this->displayConfirmation($this->l('Ajustes guardados.'));
        }

        if (method_exists($this->context->controller, 'addJqueryUI')) {
            $this->context->controller->addJqueryUI('ui.sortable');
        }

        $idLang = (int) $this->context->language->id;
        $canMenu = $this->canConfigure();

        $languages = array();
        foreach (Language::getLanguages(false) as $lang) {
            $languages[] = array('id_lang' => (int) $lang['id_lang'], 'iso_code' => $lang['iso_code'], 'name' => $lang['name']);
        }

        $homeId = (int) $this->context->employee->default_tab;
        $homeName = $homeId ? JosraFavMenu::getTabName($homeId, $idLang) : '';
        $homeUrl = $this->getHomeUrl((int) $this->context->employee->id);
        if ($homeUrl !== '') {
            $homeName = $homeUrl;
            foreach (JosraFavFavorites::getForEmployee((int) $this->context->employee->id) as $fav) {
                if ($fav['url'] === $homeUrl) {
                    $homeName = $fav['name'];
                    break;
                }
            }
        }

        $editorCfg = array(
            'ajaxUrl' => $this->getAjaxUrl(),
            'languages' => $languages,
            'icons' => $this->getIconSuggestions(),
            'i18n' => array(
                'saveOrder' => $this->l('Guardar orden'),
                'unsaved' => $this->l('Cambios sin guardar'),
                'orderSaved' => $this->l('Orden guardado'),
                'saved' => $this->l('Guardado'),
                'errNet' => $this->l('No se pudo conectar con la tienda. Revisa la conexión a internet y vuelve a intentarlo.'),
                'errLogin' => $this->l('La sesión ha caducado o no tienes acceso: recarga la página e inicia sesión de nuevo.'),
                'errHttp' => $this->l('La tienda respondió con un error (código %s). Recarga la página y, si se repite, revisa el registro de errores de PHP.'),
                'errBad' => $this->l('La tienda no devolvió una respuesta válida (código %s). Puede que otro módulo esté escribiendo en la respuesta: revisa el registro de errores de PHP.'),
                'root' => $this->l('— Nivel superior (sección) —'),
                'hidden' => $this->l('oculto'),
                'custom' => $this->l('personalizado'),
                'renamed' => $this->l('renombrado'),
                'edit' => $this->l('Editar'),
                'delete' => $this->l('Eliminar'),
                'up' => $this->l('Subir'),
                'down' => $this->l('Bajar'),
                'confirmDelete' => $this->l('¿Eliminar este menú? Sus submenús pasarán al menú superior.'),
                'confirmReset' => $this->l('Se restaurarán los menús originales y se eliminarán los menús creados con el editor. ¿Continuar?'),
                'confirmImport' => $this->l('Se sustituirá la personalización actual de los menús por la importada. ¿Continuar?'),
                'confirmDiscard' => $this->l('Hay cambios de orden sin guardar que se perderán. ¿Continuar?'),
                'tooDeep' => $this->l('El menú lateral solo admite 3 niveles: no se puede colocar ahí.'),
                'reapplied' => $this->l('Personalización reaplicada'),
                'restored' => $this->l('Menús originales restaurados'),
                'imported' => $this->l('Configuración importada'),
                'emptyImport' => $this->l('Pega o carga un archivo JSON exportado con este módulo.'),
                'noResults' => $this->l('No hay menús que coincidan.'),
                'drift' => $this->l('PrestaShop ha deshecho %d cambio(s) de tu personalización (suele pasar tras actualizar o instalar un idioma).'),
                'typeGroup' => $this->l('Grupo / desplegable'),
                'typePage' => $this->l('Acceso a una página del back-office'),
                'typeUrl' => $this->l('Enlace (URL interna o externa)'),
            ),
        );

        $this->context->smarty->assign(array(
            'jfav_settings_form' => $this->renderSettingsForm(),
            'jfav_can_menu' => $canMenu,
            'jfav_languages' => $languages,
            'jfav_icons' => $this->getIconSuggestions(),
            'jfav_home_name' => $homeName,
            'jfav_export_url' => $this->getAjaxUrl() . '&jfav_action=export',
            'jfav_editor_json' => json_encode($editorCfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            'jfav_module_path' => $this->_path,
            'jfav_version' => $this->version,
        ));

        $content = $this->display(__FILE__, 'views/templates/admin/configure.tpl');
        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $content
            : $output . $content . $panel;
    }

    private function renderSettingsForm()
    {
        $yesNo = array(
            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Sí')),
            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('No')),
        );

        $fields = array(
            'form' => array(
                'legend' => array('title' => $this->l('Ajustes de favoritos'), 'icon' => 'icon-star'),
                'input' => array(
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Favoritos en el menú lateral'),
                        'name' => 'JFAV_SIDEBAR',
                        'is_bool' => true,
                        'values' => $yesNo,
                        'desc' => $this->l('Muestra el bloque de favoritos de cada empleado arriba del todo del menú lateral.'),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Botón de favorito en cada página'),
                        'name' => 'JFAV_BUTTONS',
                        'is_bool' => true,
                        'values' => $yesNo,
                        'desc' => $this->l('Estrella junto al título de la página para añadirla o quitarla de favoritos.'),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Botón de página de inicio'),
                        'name' => 'JFAV_HOME_BTN',
                        'is_bool' => true,
                        'values' => $yesNo,
                        'desc' => $this->l('Permite a cada empleado marcar la sección actual como la página que se abre al entrar.'),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Título del bloque'),
                        'name' => 'JFAV_TITLE',
                        'lang' => true,
                        'class' => 'fixed-width-xl',
                    ),
                ),
                'submit' => array('title' => $this->l('Guardar')),
            ),
        );

        $values = array(
            'JFAV_SIDEBAR' => (int) Configuration::get('JFAV_SIDEBAR'),
            'JFAV_BUTTONS' => (int) Configuration::get('JFAV_BUTTONS'),
            'JFAV_HOME_BTN' => (int) Configuration::get('JFAV_HOME_BTN'),
            'JFAV_TITLE' => array(),
        );
        foreach (Language::getLanguages(false) as $lang) {
            $values['JFAV_TITLE'][(int) $lang['id_lang']] = Configuration::get('JFAV_TITLE', (int) $lang['id_lang']);
        }

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->identifier = $this->identifier;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        // URL completa: en PS 8/9 la configuración se abre por ruta Symfony y una relativa da 404
        $helper->currentIndex = $this->getConfigUrl(false) . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->submit_action = 'submitJfavSettings';
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->tpl_vars = array(
            'fields_value' => $values,
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => (int) $this->context->language->id,
        );

        return $helper->generateForm(array($fields));
    }
}
