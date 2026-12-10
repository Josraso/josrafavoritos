<?php
/**
 * Controlador AJAX (pestaña oculta, no aparece en el menú lateral).
 *
 * Todas las peticiones llevan ajax=1&jfav_action=...
 *  - Favoritos (cualquier empleado, solo los suyos): list, add, remove, saveAll, setHome
 *  - Editor de menús (quien pueda configurar el módulo): tree, saveTree, saveTab, addTab,
 *    deleteTab, reapply, reset, export, import
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'josrafavoritos/classes/JosraFavFavorites.php';
require_once _PS_MODULE_DIR_ . 'josrafavoritos/classes/JosraFavMenu.php';

class AdminJosraFavoritosAjaxController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();

        if (!($this->module instanceof Module) || $this->module->name !== 'josrafavoritos') {
            $this->module = Module::getInstanceByName('josrafavoritos');
        }
    }

    /** Si alguien abre la URL a mano, lo mandamos al panel. */
    public function initContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminDashboard'));
    }

    public function postProcess()
    {
        $action = (string) Tools::getValue('jfav_action');
        if ($action === '') {
            return;
        }

        if (!$this->checkToken()) {
            $this->out(false, array(), $this->module->l('Token no válido. Recarga la página.', 'adminjosrafavoritosajaxcontroller'));
        }

        $employee = $this->context->employee;
        if (!$employee || !$employee->id) {
            $this->out(false, array(), 'No autenticado.');
        }
        $idEmployee = (int) $employee->id;

        switch ($action) {
            /* ------------------------- Favoritos ------------------------- */
            case 'list':
                $this->outFavorites($idEmployee);
                break;

            case 'add':
                $result = JosraFavFavorites::add(
                    $idEmployee,
                    (string) Tools::getValue('url'),
                    (string) Tools::getValue('name'),
                    (string) Tools::getValue('icon')
                );
                if ($result === 'url') {
                    $this->out(false, array(), $this->module->l('Esta página no se puede guardar como favorito.', 'adminjosrafavoritosajaxcontroller'));
                }
                if ($result === 'max') {
                    $this->out(false, array(), sprintf(
                        $this->module->l('Has llegado al máximo de %d favoritos.', 'adminjosrafavoritosajaxcontroller'),
                        JosraFavFavorites::MAX_PER_EMPLOYEE
                    ));
                }
                $this->outFavorites($idEmployee);
                break;

            case 'remove':
                if ((int) Tools::getValue('id')) {
                    JosraFavFavorites::removeById($idEmployee, (int) Tools::getValue('id'));
                } else {
                    JosraFavFavorites::removeByUrl($idEmployee, (string) Tools::getValue('url'));
                }
                $this->outFavorites($idEmployee);
                break;

            case 'saveAll':
                $items = json_decode((string) Tools::getValue('items'), true);
                if (!is_array($items)) {
                    $this->out(false, array(), 'Datos no válidos.');
                }
                JosraFavFavorites::saveAll($idEmployee, $items);
                $this->outFavorites($idEmployee);
                break;

            case 'setHome':
                $this->processSetHome($employee);
                break;

            /* ---------------------- Editor de menús ---------------------- */
            case 'tree':
            case 'saveTree':
            case 'saveTab':
            case 'addTab':
            case 'deleteTab':
            case 'reapply':
            case 'reset':
            case 'export':
            case 'import':
                if (!$this->module->canConfigure($employee)) {
                    $this->out(false, array(), $this->module->l('No tienes permiso para editar los menús.', 'adminjosrafavoritosajaxcontroller'));
                }
                $this->processMenu($action);
                break;

            default:
                $this->out(false, array(), 'Acción desconocida.');
        }
    }

    /**
     * Página de inicio del empleado.
     * - Se guarda la URL exacta (sirve también para la configuración de un módulo concreto).
     * - Además se ajusta la "página predeterminada" nativa a la sección de esa URL, para que
     *   PrestaShop ya aterrice ahí al iniciar sesión; el JS completa el salto a la URL exacta.
     */
    private function processSetHome($employee)
    {
        $idEmployee = (int) $employee->id;
        $dashboard = (int) JosraFavMenu::getIdByClass('AdminDashboard');

        if ((int) Tools::getValue('reset')) {
            $this->module->setHomeUrl($idEmployee, '');
            if ($dashboard) {
                $this->setDefaultTab($idEmployee, $dashboard);
            }
            $this->out(true, array('isHome' => 0, 'homeUrl' => ''));
        }

        $url = JosraFavFavorites::cleanUrl((string) Tools::getValue('url'));
        if ($url === '' || preg_match('#^https?://#i', $url)) {
            $this->out(false, array(), $this->module->l('Esta página no se puede usar como página de inicio.', 'adminjosrafavoritosajaxcontroller'));
        }

        $class = JosraFavMenu::cleanClass(Tools::getValue('cls'));
        $idTab = (int) JosraFavMenu::getIdByClass($class);
        if (!$idTab || $class === JosraFavoritos::AJAX_TAB || strpos($class, JosraFavMenu::CUSTOM_PREFIX) === 0) {
            $idTab = 0;
        }
        if ($idTab && class_exists('Access') && method_exists('Access', 'isGranted')
            && (int) $employee->id_profile !== (int) _PS_ADMIN_PROFILE_
            && !Access::isGranted('ROLE_MOD_TAB_' . strtoupper($class) . '_READ', (int) $employee->id_profile)) {
            $this->out(false, array(), $this->module->l('No tienes acceso a esta sección.', 'adminjosrafavoritosajaxcontroller'));
        }

        $tabToSet = $idTab ? $idTab : $dashboard;
        if ($tabToSet) {
            $this->setDefaultTab($idEmployee, $tabToSet);
        }
        $this->module->setHomeUrl($idEmployee, $url);

        $this->out(true, array('isHome' => 1, 'homeUrl' => $url));
    }

    private function setDefaultTab($idEmployee, $idTab)
    {
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'employee` SET `default_tab` = ' . (int) $idTab . ' WHERE `id_employee` = ' . (int) $idEmployee
        );
        if ((int) $this->context->employee->id === (int) $idEmployee) {
            $this->context->employee->default_tab = (int) $idTab;
        }
    }

    private function processMenu($action)
    {
        $idLang = (int) $this->context->language->id;
        $result = true;

        switch ($action) {
            case 'tree':
                $this->out(true, JosraFavMenu::getTree($idLang));
                break;

            case 'saveTree':
                $items = json_decode((string) Tools::getValue('items'), true);
                $result = is_array($items) ? JosraFavMenu::saveTree($items) : 'Datos no válidos.';
                break;

            case 'saveTab':
                $result = JosraFavMenu::saveTab($this->postedTab());
                break;

            case 'addTab':
                $data = $this->postedTab();
                $data['type'] = (string) Tools::getValue('type');
                $result = JosraFavMenu::addCustom($data);
                break;

            case 'deleteTab':
                $result = JosraFavMenu::deleteCustom((string) Tools::getValue('c'));
                break;

            case 'reapply':
                $result = JosraFavMenu::reapply();
                break;

            case 'reset':
                $result = JosraFavMenu::restoreOriginal();
                break;

            case 'export':
                $json = json_encode(JosraFavMenu::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $file = 'josrafavoritos-menus-' . preg_replace('/[^a-z0-9\-]/i', '-', Tools::getShopDomain()) . '-' . date('Ymd-His') . '.json';
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $file . '"');
                header('Cache-Control: no-cache, must-revalidate');
                echo $json;
                exit;

            case 'import':
                $result = JosraFavMenu::import((string) Tools::getValue('json'));
                break;
        }

        if ($action !== 'tree') {
            JosraFavoritos::resetDriftCache();
        }

        if ($result !== true) {
            $this->out(false, array(), (string) $result);
        }

        $this->out(true, JosraFavMenu::getTree($idLang));
    }

    private function postedTab()
    {
        $names = Tools::getValue('names');
        if (is_string($names)) {
            $names = json_decode($names, true);
        }
        $data = array(
            'c' => (string) Tools::getValue('c'),
            'names' => is_array($names) ? $names : array(),
            'icon' => (string) Tools::getValue('icon'),
            'active' => (int) Tools::getValue('active'),
            'target' => (string) Tools::getValue('target'),
            'url' => (string) Tools::getValue('url'),
        );
        if (Tools::getIsset('p')) {
            $data['p'] = (string) Tools::getValue('p');
        }

        return $data;
    }

    private function outFavorites($idEmployee)
    {
        $this->out(true, array('favorites' => $this->module->getFavoritesForJs($idEmployee)));
    }

    private function out($ok, array $data = array(), $error = '')
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        $payload = array_merge(array('success' => (bool) $ok, 'error' => (string) $error), $data);
        echo json_encode($payload);
        exit;
    }
}
