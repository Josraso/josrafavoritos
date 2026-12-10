<?php
/**
 * Editor de menús del back-office.
 *
 * Todo se guarda por class_name (no por id_tab) para que la personalización:
 *  - se pueda reaplicar si PrestaShop la deshace (actualizaciones, instalar idiomas...)
 *  - se pueda exportar/importar entre tiendas.
 *
 * Tablas:
 *  josrafav_menu   -> estado deseado (NULL = no tocar ese campo)
 *  josrafav_backup -> estado original de cada menú antes de tocarlo por primera vez
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosraFavMenu
{
    const CUSTOM_PREFIX = 'AdminJosraFav';
    const AJAX_TAB = 'AdminJosraFavoritosAjax';
    const MODULE = 'josrafavoritos';
    /** Profundidad máxima del menú lateral: 0 = sección, 1 = menú con icono, 2 = submenú */
    const MAX_DEPTH = 2;

    private static $columns = array();

    /* ================================================================== */
    /* Utilidades básicas                                                  */
    /* ================================================================== */

    public static function t($name)
    {
        return '`' . _DB_PREFIX_ . $name . '`';
    }

    public static function hasColumn($table, $column)
    {
        $key = $table . '.' . $column;
        if (!isset(self::$columns[$key])) {
            $rows = Db::getInstance()->executeS(
                'SHOW COLUMNS FROM ' . self::t($table) . ' WHERE `Field` = \'' . pSQL($column) . '\''
            );
            self::$columns[$key] = !empty($rows);
        }

        return self::$columns[$key];
    }

    public static function cleanClass($value)
    {
        $value = preg_replace('/[^A-Za-z0-9_]/', '', (string) $value);

        return substr($value, 0, 64);
    }

    public static function cleanName($value)
    {
        $value = trim(strip_tags((string) $value));
        $value = preg_replace('/[<>={}]/u', '', $value);
        $value = preg_replace('/\s+/u', ' ', $value);

        return Tools::substr($value, 0, 64);
    }

    public static function getIdByClass($class)
    {
        $class = self::cleanClass($class);
        if ($class === '') {
            return 0;
        }

        return (int) Db::getInstance()->getValue(
            'SELECT `id_tab` FROM ' . self::t('tab') . ' WHERE `class_name` = \'' . pSQL($class) . '\' ORDER BY `id_tab` ASC'
        );
    }

    public static function getTabName($idTab, $idLang)
    {
        $name = Db::getInstance()->getValue(
            'SELECT `name` FROM ' . self::t('tab_lang') . ' WHERE `id_tab` = ' . (int) $idTab . ' AND `id_lang` = ' . (int) $idLang
        );

        return $name ? (string) $name : '';
    }

    private static function isoMap()
    {
        $map = array();
        foreach (Language::getLanguages(false) as $lang) {
            $map[(int) $lang['id_lang']] = (string) $lang['iso_code'];
        }

        return $map;
    }

    private static function nextPosition($idParent)
    {
        return (int) Db::getInstance()->getValue(
            'SELECT IFNULL(MAX(`position`), -1) + 1 FROM ' . self::t('tab') . ' WHERE `id_parent` = ' . (int) $idParent
        );
    }

    /* ================================================================== */
    /* Crear / borrar pestañas y permisos                                  */
    /* ================================================================== */

    public static function createTab($class, $module, $idParent, array $namesById, $icon, $active)
    {
        $class = self::cleanClass($class);
        $first = '';
        foreach ($namesById as $n) {
            if ((string) $n !== '') {
                $first = (string) $n;
                break;
            }
        }
        if ($first === '') {
            $first = $class;
        }

        $names = array();
        foreach (Language::getLanguages(false) as $lang) {
            $id = (int) $lang['id_lang'];
            $names[$id] = (isset($namesById[$id]) && (string) $namesById[$id] !== '') ? (string) $namesById[$id] : $first;
        }
        $default = (int) Configuration::get('PS_LANG_DEFAULT');
        if ($default && !isset($names[$default])) {
            $names[$default] = $first;
        }

        $position = self::nextPosition($idParent);
        $idTab = 0;

        try {
            $tab = new Tab();
            $tab->class_name = $class;
            $tab->module = $module;
            $tab->id_parent = (int) $idParent;
            $tab->active = (int) $active;
            $tab->icon = (string) $icon;
            $tab->position = $position;
            $tab->name = $names;
            if ($tab->add()) {
                $idTab = (int) $tab->id;
            }
        } catch (Exception $e) {
            $idTab = 0;
        } catch (Throwable $e) {
            $idTab = 0;
        }

        if (!$idTab) {
            $idTab = self::getIdByClass($class);
        }

        if (!$idTab) {
            // Inserción manual si el ObjectModel no lo permite en esta versión
            $data = array(
                'id_parent' => (int) $idParent,
                'position' => (int) $position,
                'module' => pSQL($module),
                'class_name' => pSQL($class),
                'active' => (int) $active,
            );
            if (self::hasColumn('tab', 'icon')) {
                $data['icon'] = pSQL($icon);
            }
            if (self::hasColumn('tab', 'enabled')) {
                $data['enabled'] = 1;
            }
            if (self::hasColumn('tab', 'hide_host_mode')) {
                $data['hide_host_mode'] = 0;
            }
            if (!Db::getInstance()->insert('tab', $data)) {
                return 0;
            }
            $idTab = (int) Db::getInstance()->Insert_ID();
        }

        // Garantiza los valores exactos (algunas versiones recalculan al añadir)
        $sql = 'UPDATE ' . self::t('tab') . ' SET `module` = \'' . pSQL($module) . '\', `id_parent` = ' . (int) $idParent . ',
                `active` = ' . (int) $active;
        if (self::hasColumn('tab', 'icon')) {
            $sql .= ', `icon` = \'' . pSQL($icon) . '\'';
        }
        $sql .= ' WHERE `id_tab` = ' . (int) $idTab;
        Db::getInstance()->execute($sql);

        self::writeNames($idTab, $names);
        self::setEnabled($idTab);

        return $idTab;
    }

    public static function setEnabled($idTab)
    {
        if (self::hasColumn('tab', 'enabled')) {
            Db::getInstance()->execute('UPDATE ' . self::t('tab') . ' SET `enabled` = 1 WHERE `id_tab` = ' . (int) $idTab);
        }
    }

    private static function roleSlugs($class)
    {
        $base = 'ROLE_MOD_TAB_' . strtoupper(self::cleanClass($class)) . '_';

        return array($base . 'CREATE', $base . 'READ', $base . 'UPDATE', $base . 'DELETE');
    }

    /** Da permisos completos sobre la pestaña a todos los perfiles (o solo a uno). */
    public static function grantAllProfiles($class, $idProfile = null)
    {
        if (!self::hasColumn('access', 'id_authorization_role')) {
            return;
        }
        $db = Db::getInstance();

        $profiles = array();
        if ($idProfile) {
            $profiles[] = (int) $idProfile;
        } else {
            foreach ((array) $db->executeS('SELECT `id_profile` FROM ' . self::t('profile')) as $row) {
                $profiles[] = (int) $row['id_profile'];
            }
        }

        foreach (self::roleSlugs($class) as $slug) {
            $idRole = (int) $db->getValue(
                'SELECT `id_authorization_role` FROM ' . self::t('authorization_role') . ' WHERE `slug` = \'' . pSQL($slug) . '\''
            );
            if (!$idRole) {
                $db->execute('INSERT INTO ' . self::t('authorization_role') . ' (`slug`) VALUES (\'' . pSQL($slug) . '\')');
                $idRole = (int) $db->Insert_ID();
            }
            if (!$idRole) {
                continue;
            }
            foreach ($profiles as $p) {
                $db->execute(
                    'INSERT IGNORE INTO ' . self::t('access') . ' (`id_profile`, `id_authorization_role`)
                     VALUES (' . (int) $p . ', ' . $idRole . ')'
                );
            }
        }
    }

    public static function revokeTab($class)
    {
        if (!self::hasColumn('access', 'id_authorization_role')) {
            return;
        }
        $in = array();
        foreach (self::roleSlugs($class) as $slug) {
            $in[] = '\'' . pSQL($slug) . '\'';
        }
        $in = implode(',', $in);
        Db::getInstance()->execute(
            'DELETE a FROM ' . self::t('access') . ' a
             INNER JOIN ' . self::t('authorization_role') . ' r ON r.`id_authorization_role` = a.`id_authorization_role`
             WHERE r.`slug` IN (' . $in . ')'
        );
        Db::getInstance()->execute('DELETE FROM ' . self::t('authorization_role') . ' WHERE `slug` IN (' . $in . ')');
    }

    public static function deleteTabByClass($class)
    {
        $class = self::cleanClass($class);
        if ($class === '') {
            return;
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `id_tab` FROM ' . self::t('tab') . ' WHERE `class_name` = \'' . pSQL($class) . '\''
        );
        foreach ((array) $rows as $row) {
            Db::getInstance()->execute('DELETE FROM ' . self::t('tab') . ' WHERE `id_tab` = ' . (int) $row['id_tab']);
            Db::getInstance()->execute('DELETE FROM ' . self::t('tab_lang') . ' WHERE `id_tab` = ' . (int) $row['id_tab']);
        }
        self::revokeTab($class);
    }

    /* ================================================================== */
    /* Lectura del árbol                                                   */
    /* ================================================================== */

    /** Todas las pestañas del menú (id_parent >= 0). */
    public static function loadTabs()
    {
        $iconCol = self::hasColumn('tab', 'icon') ? '`icon`' : '\'\' AS `icon`';
        $rows = Db::getInstance()->executeS(
            'SELECT `id_tab`, `id_parent`, `position`, `class_name`, `module`, `active`, ' . $iconCol . '
             FROM ' . self::t('tab') . '
             WHERE `id_parent` >= 0 AND `class_name` <> \'' . pSQL(self::AJAX_TAB) . '\'
             ORDER BY `id_parent` ASC, `position` ASC, `id_tab` ASC'
        );

        $out = array('byId' => array(), 'byClass' => array(), 'children' => array());
        foreach ((array) $rows as $row) {
            $id = (int) $row['id_tab'];
            $row['id_tab'] = $id;
            $row['id_parent'] = (int) $row['id_parent'];
            $row['position'] = (int) $row['position'];
            $row['active'] = (int) $row['active'];
            $row['class_name'] = (string) $row['class_name'];
            $row['module'] = (string) $row['module'];
            $row['icon'] = (string) $row['icon'];
            $out['byId'][$id] = $row;
            if ($row['class_name'] !== '' && !isset($out['byClass'][$row['class_name']])) {
                $out['byClass'][$row['class_name']] = $id;
            }
            $out['children'][$row['id_parent']][] = $id;
        }

        return $out;
    }

    public static function loadNames()
    {
        $out = array();
        foreach ((array) Db::getInstance()->executeS('SELECT `id_tab`, `id_lang`, `name` FROM ' . self::t('tab_lang')) as $row) {
            $out[(int) $row['id_tab']][(int) $row['id_lang']] = (string) $row['name'];
        }

        return $out;
    }

    private static function namesIsoFor($idTab, array $names, array $isoMap)
    {
        $out = array();
        if (isset($names[$idTab])) {
            foreach ($names[$idTab] as $idLang => $name) {
                if (isset($isoMap[$idLang])) {
                    $out[$isoMap[$idLang]] = $name;
                }
            }
        }

        return $out;
    }

    private static function parentClassOf($idTab, array $T)
    {
        if (!isset($T['byId'][$idTab])) {
            return null;
        }
        $pid = $T['byId'][$idTab]['id_parent'];
        if ($pid === 0) {
            return '';
        }

        return isset($T['byId'][$pid]) ? $T['byId'][$pid]['class_name'] : null;
    }

    /** Profundidad (0 = raíz) según un mapa id => id_parent. -1 si hay ciclo. */
    private static function depthIn($id, array $parentMap)
    {
        $depth = 0;
        $guard = 0;
        $cur = isset($parentMap[$id]) ? (int) $parentMap[$id] : 0;
        while ($cur > 0) {
            if ($cur === (int) $id || ++$guard > 30) {
                return -1;
            }
            ++$depth;
            $cur = isset($parentMap[$cur]) ? (int) $parentMap[$cur] : 0;
        }

        return $depth;
    }

    /** Niveles visibles que cuelgan de una pestaña (dentro de los 3 niveles del menú lateral). */
    private static function uiHeight($id, array $T, $currentDepth)
    {
        $height = 0;
        if ($currentDepth >= self::MAX_DEPTH || empty($T['children'][$id])) {
            return 0;
        }
        foreach ($T['children'][$id] as $child) {
            $height = max($height, 1 + self::uiHeight($child, $T, $currentDepth + 1));
        }

        return $height;
    }

    private static function parentMap(array $T)
    {
        $map = array();
        foreach ($T['byId'] as $id => $row) {
            $map[$id] = $row['id_parent'];
        }

        return $map;
    }

    public static function getMenuRows()
    {
        $out = array();
        foreach ((array) Db::getInstance()->executeS('SELECT * FROM ' . self::t('josrafav_menu')) as $row) {
            $out[$row['class_name']] = $row;
        }

        return $out;
    }

    public static function getBackupRows()
    {
        $out = array();
        foreach ((array) Db::getInstance()->executeS('SELECT * FROM ' . self::t('josrafav_backup')) as $row) {
            $out[$row['class_name']] = $row;
        }

        return $out;
    }

    public static function getCustomRows()
    {
        $out = array();
        $rows = Db::getInstance()->executeS('SELECT * FROM ' . self::t('josrafav_menu') . ' WHERE `custom` = 1');
        foreach ((array) $rows as $row) {
            $row['type'] = (string) $row['type'];
            $row['target'] = (string) $row['target'];
            $row['url'] = (string) $row['url'];
            $out[] = $row;
        }

        return $out;
    }

    public static function getCustomClasses()
    {
        $out = array();
        foreach (self::getCustomRows() as $row) {
            $out[] = $row['class_name'];
        }

        return $out;
    }

    /**
     * Árbol para el editor + lista de páginas enlazables + nº de cambios deshechos.
     */
    public static function getTree($idLang)
    {
        $T = self::loadTabs();
        $names = self::loadNames();
        $rows = self::getMenuRows();
        $backup = self::getBackupRows();
        $pages = array();

        $build = null;
        $build = function ($idParent, $depth, $path) use (&$build, &$pages, $T, $names, $rows, $backup, $idLang) {
            $out = array();
            if (empty($T['children'][$idParent])) {
                return $out;
            }
            foreach ($T['children'][$idParent] as $id) {
                $tab = $T['byId'][$id];
                $class = $tab['class_name'];
                if ($class === '') {
                    continue;
                }
                $row = isset($rows[$class]) ? $rows[$class] : null;
                $custom = $row && (int) $row['custom'] === 1;

                $tabNames = isset($names[$id]) ? $names[$id] : array();
                $name = isset($tabNames[$idLang]) && $tabNames[$idLang] !== '' ? $tabNames[$idLang] : '';
                if ($name === '') {
                    foreach ($tabNames as $n) {
                        if ($n !== '') {
                            $name = $n;
                            break;
                        }
                    }
                }
                if ($name === '') {
                    $name = $class;
                }

                $hiddenNative = !$custom && !$tab['active']
                    && (!isset($backup[$class]) || !(int) $backup[$class]['active']);

                $children = $depth < JosraFavMenu::MAX_DEPTH ? $build($id, $depth + 1, $path . $name . ' › ') : array();

                // Páginas enlazables: hojas del menú (los padres no tienen controlador propio)
                if (!$custom && ($depth === JosraFavMenu::MAX_DEPTH || empty($T['children'][$id]))) {
                    $pages[] = array('c' => $class, 'label' => $path . $name);
                }

                $out[] = array(
                    'id' => $id,
                    'c' => $class,
                    'n' => $name,
                    'names' => (object) $tabNames,
                    'icon' => $tab['icon'],
                    'active' => $tab['active'],
                    'module' => $tab['module'],
                    'custom' => $custom ? 1 : 0,
                    'type' => $custom ? (string) $row['type'] : '',
                    'target' => $custom ? (string) $row['target'] : '',
                    'url' => $custom ? (string) $row['url'] : '',
                    'renamed' => (!$custom && $row && $row['names'] !== null && $row['names'] !== '') ? 1 : 0,
                    'hiddenNative' => $hiddenNative ? 1 : 0,
                    'depth' => $depth,
                    'children' => $children,
                );
            }

            return $out;
        };

        $tree = $build(0, 0, '');

        usort($pages, function ($a, $b) {
            return strcmp($a['label'], $b['label']);
        });

        return array('tree' => $tree, 'pages' => $pages, 'drift' => self::drift($T));
    }

    /* ================================================================== */
    /* Copia de seguridad y registro del estado deseado                    */
    /* ================================================================== */

    /** Guarda el estado original de las pestañas que aún no tengan copia. */
    public static function ensureBackup(array $classes, $T = null)
    {
        $classes = array_values(array_unique(array_filter(array_map(array('JosraFavMenu', 'cleanClass'), $classes))));
        if (!$classes) {
            return;
        }
        $T = $T ? $T : self::loadTabs();
        $db = Db::getInstance();

        $in = array();
        foreach ($classes as $c) {
            $in[] = '\'' . pSQL($c) . '\'';
        }
        $have = array();
        foreach ((array) $db->executeS(
            'SELECT `class_name` FROM ' . self::t('josrafav_backup') . ' WHERE `class_name` IN (' . implode(',', $in) . ')'
        ) as $row) {
            $have[$row['class_name']] = true;
        }

        $customs = array_flip(self::getCustomClasses());
        $names = null;
        $iso = self::isoMap();

        foreach ($classes as $c) {
            if (isset($have[$c]) || isset($customs[$c]) || !isset($T['byClass'][$c])) {
                continue;
            }
            if ($names === null) {
                $names = self::loadNames();
            }
            $id = $T['byClass'][$c];
            $tab = $T['byId'][$id];
            $parentClass = self::parentClassOf($id, $T);
            $db->insert('josrafav_backup', array(
                'class_name' => pSQL($c),
                'parent_class' => $parentClass === null ? null : pSQL($parentClass),
                'position' => (int) $tab['position'],
                'active' => (int) $tab['active'],
                'icon' => pSQL($tab['icon']),
                'names' => pSQL(json_encode(self::namesIsoFor($id, $names, $iso)), true),
            ), true);
        }
    }

    private static function childClasses($idParent, array $T)
    {
        $out = array();
        if (!empty($T['children'][$idParent])) {
            foreach ($T['children'][$idParent] as $id) {
                $out[] = $T['byId'][$id]['class_name'];
            }
        }

        return $out;
    }

    public static function upsertMenu($class, array $fields)
    {
        $class = self::cleanClass($class);
        if ($class === '' || $class === self::AJAX_TAB) {
            return;
        }
        $db = Db::getInstance();
        $data = array();
        foreach ($fields as $k => $v) {
            if ($v === null) {
                $data[$k] = null;
            } elseif (is_int($v) || is_bool($v)) {
                $data[$k] = (int) $v;
            } else {
                $data[$k] = pSQL((string) $v, true);
            }
        }
        $data['date_upd'] = date('Y-m-d H:i:s');

        $exists = (bool) $db->getValue(
            'SELECT 1 FROM ' . self::t('josrafav_menu') . ' WHERE `class_name` = \'' . pSQL($class) . '\''
        );
        if ($exists) {
            $db->update('josrafav_menu', $data, '`class_name` = \'' . pSQL($class) . '\'', 0, true);
        } else {
            $data['class_name'] = pSQL($class);
            $db->insert('josrafav_menu', $data, true);
        }
    }

    public static function writeNames($idTab, array $namesById)
    {
        foreach ($namesById as $idLang => $name) {
            if ((int) $idLang <= 0) {
                continue;
            }
            Db::getInstance()->execute(
                'INSERT INTO ' . self::t('tab_lang') . ' (`id_tab`, `id_lang`, `name`)
                 VALUES (' . (int) $idTab . ', ' . (int) $idLang . ', \'' . pSQL((string) $name) . '\')
                 ON DUPLICATE KEY UPDATE `name` = VALUES(`name`)'
            );
        }
    }

    public static function normalize($idParent)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_tab` FROM ' . self::t('tab') . ' WHERE `id_parent` = ' . (int) $idParent . '
             ORDER BY `position` ASC, `id_tab` ASC'
        );
        $i = 0;
        foreach ((array) $rows as $row) {
            Db::getInstance()->execute(
                'UPDATE ' . self::t('tab') . ' SET `position` = ' . ($i++) . ' WHERE `id_tab` = ' . (int) $row['id_tab']
            );
        }
    }

    /** Registra padre y posición de todos los hijos de un padre (estado deseado). */
    private static function recordChildren($idParent)
    {
        $parentClass = '';
        if ((int) $idParent > 0) {
            $parentClass = (string) Db::getInstance()->getValue(
                'SELECT `class_name` FROM ' . self::t('tab') . ' WHERE `id_tab` = ' . (int) $idParent
            );
            if ($parentClass === '') {
                return;
            }
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `class_name`, `position` FROM ' . self::t('tab') . ' WHERE `id_parent` = ' . (int) $idParent . '
             ORDER BY `position` ASC, `id_tab` ASC'
        );
        foreach ((array) $rows as $row) {
            if ((string) $row['class_name'] === '') {
                continue;
            }
            self::upsertMenu($row['class_name'], array(
                'parent_class' => $parentClass,
                'position' => (int) $row['position'],
            ));
        }
    }

    /* ================================================================== */
    /* Acciones del editor                                                 */
    /* ================================================================== */

    /**
     * Guarda el orden completo del árbol.
     *
     * @param array $items [['c' => class, 'p' => parentClass, 'i' => index], ...]
     *
     * @return true|string
     */
    public static function saveTree(array $items)
    {
        $T = self::loadTabs();
        $map = self::parentMap($T);
        $lists = array();
        $inPayload = array();
        $oldParents = array();

        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $c = self::cleanClass(isset($it['c']) ? $it['c'] : '');
            $p = self::cleanClass(isset($it['p']) ? $it['p'] : '');
            if (!isset($T['byClass'][$c])) {
                continue;
            }
            $id = $T['byClass'][$c];
            if ($p === '') {
                $pid = 0;
            } elseif (isset($T['byClass'][$p])) {
                $pid = $T['byClass'][$p];
            } else {
                return 'No se encuentra el menú padre de "' . $c . '".';
            }
            if ($pid === $id) {
                return 'Un menú no puede estar dentro de sí mismo.';
            }
            if ($T['byId'][$id]['id_parent'] !== $pid) {
                $oldParents[$T['byId'][$id]['id_parent']] = true;
            }
            $map[$id] = $pid;
            $lists[$pid][] = array((int) (isset($it['i']) ? $it['i'] : 0), $id);
            $inPayload[$id] = true;
        }

        if (!$lists) {
            return true;
        }

        foreach (array_keys($inPayload) as $id) {
            $depth = self::depthIn($id, $map);
            if ($depth < 0) {
                return 'No puedes mover un menú dentro de sí mismo o de sus submenús.';
            }
            if ($depth > self::MAX_DEPTH) {
                return 'El menú lateral solo admite 3 niveles.';
            }
        }

        $affected = array_keys($lists + $oldParents);
        $classes = array();
        foreach ($affected as $pid) {
            $classes = array_merge($classes, self::childClasses($pid, $T));
        }
        foreach (array_keys($inPayload) as $id) {
            $classes[] = $T['byId'][$id]['class_name'];
        }
        self::ensureBackup($classes, $T);

        $db = Db::getInstance();
        foreach ($lists as $pid => $list) {
            usort($list, function ($a, $b) {
                return $a[0] - $b[0];
            });
            $ids = array();
            foreach ($list as $entry) {
                $ids[] = $entry[1];
            }
            // Hermanos no enviados (ocultos en el editor) van al final conservando su orden
            if (!empty($T['children'][$pid])) {
                foreach ($T['children'][$pid] as $cid) {
                    if (!isset($inPayload[$cid])) {
                        $ids[] = $cid;
                    }
                }
            }
            foreach ($ids as $pos => $cid) {
                $db->execute(
                    'UPDATE ' . self::t('tab') . ' SET `id_parent` = ' . (int) $pid . ', `position` = ' . (int) $pos . '
                     WHERE `id_tab` = ' . (int) $cid
                );
            }
        }

        foreach (array_keys($oldParents) as $pid) {
            if (!isset($lists[$pid])) {
                self::normalize($pid);
            }
        }
        foreach ($affected as $pid) {
            self::recordChildren($pid);
        }

        return true;
    }

    /**
     * Guarda nombre, icono, visibilidad y padre de un menú (nativo o personalizado).
     *
     * @return true|string
     */
    public static function saveTab(array $d)
    {
        $c = self::cleanClass(isset($d['c']) ? $d['c'] : '');
        $T = self::loadTabs();
        if (!isset($T['byClass'][$c])) {
            return 'Menú no encontrado.';
        }
        $id = $T['byClass'][$c];
        $tab = $T['byId'][$id];
        $rows = self::getMenuRows();
        $custom = isset($rows[$c]) && (int) $rows[$c]['custom'] === 1;

        self::ensureBackup(array($c), $T);
        $backups = self::getBackupRows();
        $backup = isset($backups[$c]) ? $backups[$c] : null;
        $iso = self::isoMap();
        $allNames = self::loadNames();
        $current = isset($allNames[$id]) ? $allNames[$id] : array();

        // --- Nombres
        $posted = isset($d['names']) && is_array($d['names']) ? $d['names'] : array();
        $newNames = array();
        $changed = false;
        foreach ($iso as $idLang => $code) {
            $value = isset($posted[$idLang]) ? self::cleanName($posted[$idLang]) : '';
            if ($value === '') {
                $value = isset($current[$idLang]) ? $current[$idLang] : '';
            }
            if ($value === '') {
                continue;
            }
            $newNames[$idLang] = $value;
            if (!isset($current[$idLang]) || $current[$idLang] !== $value) {
                $changed = true;
            }
        }
        if ($changed) {
            self::writeNames($id, $newNames);
        }
        $newIso = array();
        foreach ($newNames as $idLang => $value) {
            $newIso[$iso[$idLang]] = $value;
        }
        $backupIso = $backup ? (array) json_decode((string) $backup['names'], true) : array();
        $namesField = ($custom || $newIso != $backupIso) ? json_encode($newIso) : null;

        // --- Icono y visibilidad
        $icon = JosraFavFavorites::cleanIcon(isset($d['icon']) ? $d['icon'] : '');
        $active = !empty($d['active']) ? 1 : 0;
        $sql = 'UPDATE ' . self::t('tab') . ' SET `active` = ' . $active;
        if (self::hasColumn('tab', 'icon')) {
            $sql .= ', `icon` = \'' . pSQL($icon) . '\'';
        }
        Db::getInstance()->execute($sql . ' WHERE `id_tab` = ' . (int) $id);

        $fields = array(
            'names' => $namesField,
            'icon' => ($custom || !$backup || (string) $backup['icon'] !== $icon) ? $icon : null,
            'active' => ($custom || !$backup || (int) $backup['active'] !== $active) ? $active : null,
        );

        // --- Datos propios de los menús personalizados
        if ($custom) {
            $type = (string) $rows[$c]['type'];
            if ($type === 'page') {
                $target = self::cleanClass(isset($d['target']) ? $d['target'] : '');
                if ($target === '' || !isset($T['byClass'][$target])) {
                    return 'Elige la página de destino.';
                }
                $fields['target'] = $target;
            } elseif ($type === 'url') {
                $url = JosraFavFavorites::cleanUrl(isset($d['url']) ? $d['url'] : '');
                if ($url === '') {
                    return 'La URL no es válida. Usa una dirección https://... o una ruta del back-office (index.php?...).';
                }
                $fields['url'] = $url;
            }
        }

        self::upsertMenu($c, $fields);

        // --- Cambio de padre
        if (isset($d['p'])) {
            $p = self::cleanClass($d['p']);
            if ($p === '') {
                $pid = 0;
            } elseif (isset($T['byClass'][$p])) {
                $pid = $T['byClass'][$p];
            } else {
                return 'Menú padre no encontrado.';
            }

            $oldPid = $tab['id_parent'];
            if ($pid !== $oldPid) {
                $map = self::parentMap($T);
                $curDepth = self::depthIn($id, $map);
                $map[$id] = $pid;
                $newDepth = self::depthIn($id, $map);
                if ($newDepth < 0) {
                    return 'No puedes mover un menú dentro de sí mismo o de sus submenús.';
                }
                if ($newDepth + self::uiHeight($id, $T, max(0, $curDepth)) > self::MAX_DEPTH) {
                    return 'El menú lateral solo admite 3 niveles: este menú tiene submenús y no cabe ahí.';
                }

                self::ensureBackup(array_merge(self::childClasses($oldPid, $T), self::childClasses($pid, $T)), $T);
                Db::getInstance()->execute(
                    'UPDATE ' . self::t('tab') . ' SET `id_parent` = ' . (int) $pid . ', `position` = ' . self::nextPosition($pid) . '
                     WHERE `id_tab` = ' . (int) $id
                );
                self::normalize($oldPid);
                self::normalize($pid);
                self::recordChildren($oldPid);
                self::recordChildren($pid);
            }
        }

        return true;
    }

    /**
     * Crea un menú personalizado: grupo, acceso a página o enlace.
     *
     * @return true|string
     */
    public static function addCustom(array $d)
    {
        $type = isset($d['type']) ? (string) $d['type'] : 'group';
        if (!in_array($type, array('group', 'page', 'url'), true)) {
            $type = 'group';
        }

        $T = self::loadTabs();
        $p = self::cleanClass(isset($d['p']) ? $d['p'] : '');
        if ($p === '') {
            $pid = 0;
        } elseif (isset($T['byClass'][$p])) {
            $pid = $T['byClass'][$p];
        } else {
            return 'Menú padre no encontrado.';
        }
        $depth = $pid ? self::depthIn($pid, self::parentMap($T)) + 1 : 0;
        if ($depth > self::MAX_DEPTH) {
            return 'El menú lateral solo admite 3 niveles.';
        }

        $iso = self::isoMap();
        $posted = isset($d['names']) && is_array($d['names']) ? $d['names'] : array();
        $names = array();
        $first = '';
        foreach ($iso as $idLang => $code) {
            $value = isset($posted[$idLang]) ? self::cleanName($posted[$idLang]) : '';
            if ($value !== '' && $first === '') {
                $first = $value;
            }
            $names[$idLang] = $value;
        }
        if ($first === '') {
            return 'Escribe al menos un nombre.';
        }
        $namesIso = array();
        foreach ($names as $idLang => $value) {
            $names[$idLang] = $value !== '' ? $value : $first;
            $namesIso[$iso[$idLang]] = $names[$idLang];
        }

        $icon = JosraFavFavorites::cleanIcon(isset($d['icon']) ? $d['icon'] : '');
        $active = !isset($d['active']) || !empty($d['active']) ? 1 : 0;
        $target = null;
        $url = null;

        if ($type === 'page') {
            $target = self::cleanClass(isset($d['target']) ? $d['target'] : '');
            if ($target === '' || !isset($T['byClass'][$target])) {
                return 'Elige la página de destino.';
            }
        } elseif ($type === 'url') {
            $url = JosraFavFavorites::cleanUrl(isset($d['url']) ? $d['url'] : '');
            if ($url === '') {
                return 'La URL no es válida. Usa una dirección https://... o una ruta del back-office (index.php?...).';
            }
        }

        $letter = array('group' => 'G', 'page' => 'P', 'url' => 'U');
        do {
            $class = self::CUSTOM_PREFIX . $letter[$type] . strtoupper(Tools::passwdGen(8, 'ALPHANUMERIC'));
            $class = self::cleanClass($class);
        } while (self::getIdByClass($class));

        self::ensureBackup(self::childClasses($pid, $T), $T);

        $idTab = self::createTab($class, self::MODULE, $pid, $names, $icon, $active);
        if (!$idTab) {
            return 'No se pudo crear el menú.';
        }
        self::grantAllProfiles($class);

        self::upsertMenu($class, array(
            'custom' => 1,
            'type' => $type,
            'target' => $target,
            'url' => $url,
            'names' => json_encode($namesIso),
            'icon' => $icon,
            'active' => $active,
        ));
        self::normalize($pid);
        self::recordChildren($pid);

        return true;
    }

    /** @return true|string */
    public static function deleteCustom($class)
    {
        $c = self::cleanClass($class);
        $rows = self::getMenuRows();
        if (!isset($rows[$c]) || (int) $rows[$c]['custom'] !== 1 || strpos($c, self::CUSTOM_PREFIX) !== 0) {
            return 'Solo se pueden eliminar los menús creados con el editor. Los nativos se pueden ocultar.';
        }

        $T = self::loadTabs();
        $pid = 0;
        if (isset($T['byClass'][$c])) {
            $id = $T['byClass'][$c];
            $pid = $T['byId'][$id]['id_parent'];
            // Sus submenús suben al menú superior
            if (!empty($T['children'][$id])) {
                self::ensureBackup(self::childClasses($id, $T), $T);
                $pos = 1000;
                foreach ($T['children'][$id] as $child) {
                    Db::getInstance()->execute(
                        'UPDATE ' . self::t('tab') . ' SET `id_parent` = ' . (int) $pid . ', `position` = ' . ($pos++) . '
                         WHERE `id_tab` = ' . (int) $child
                    );
                }
            }
        }

        self::deleteTabByClass($c);
        Db::getInstance()->execute('DELETE FROM ' . self::t('josrafav_menu') . ' WHERE `class_name` = \'' . pSQL($c) . '\'');
        self::normalize($pid);
        self::recordChildren($pid);

        return true;
    }

    /** Número de cambios guardados que ahora mismo no están aplicados. */
    public static function drift($T = null)
    {
        $rows = self::getMenuRows();
        if (!$rows) {
            return 0;
        }
        $T = $T ? $T : self::loadTabs();
        $names = null;
        $iso = self::isoMap();
        $count = 0;

        foreach ($rows as $class => $row) {
            if (!isset($T['byClass'][$class])) {
                if ((int) $row['custom'] === 1) {
                    ++$count;
                }
                continue;
            }
            $id = $T['byClass'][$class];
            $tab = $T['byId'][$id];

            if ($row['parent_class'] !== null) {
                $cur = self::parentClassOf($id, $T);
                if ($cur !== (string) $row['parent_class']) {
                    ++$count;
                    continue;
                }
            }
            if ($row['active'] !== null && (int) $row['active'] !== $tab['active']) {
                ++$count;
                continue;
            }
            if ($row['icon'] !== null && (string) $row['icon'] !== $tab['icon']) {
                ++$count;
                continue;
            }
            if ($row['names'] !== null && $row['names'] !== '') {
                if ($names === null) {
                    $names = self::loadNames();
                }
                $want = (array) json_decode($row['names'], true);
                $have = self::namesIsoFor($id, $names, $iso);
                foreach ($want as $code => $value) {
                    if (isset($have[$code]) && $have[$code] !== $value) {
                        ++$count;
                        break;
                    }
                }
            }
        }

        return $count;
    }

    /** Vuelve a aplicar toda la personalización guardada. */
    public static function reapply()
    {
        $rows = self::getMenuRows();
        if (!$rows) {
            return true;
        }
        $db = Db::getInstance();
        $iso = self::isoMap();
        $isoToId = array_flip($iso);
        $T = self::loadTabs();

        // 1. Menús personalizados que falten (varias pasadas por si están anidados)
        for ($pass = 0; $pass < 4; ++$pass) {
            $created = false;
            foreach ($rows as $class => $row) {
                if ((int) $row['custom'] !== 1 || isset($T['byClass'][$class])) {
                    continue;
                }
                $parent = (string) $row['parent_class'];
                if ($parent !== '' && !isset($T['byClass'][$parent])) {
                    if (isset($rows[$parent]) && (int) $rows[$parent]['custom'] === 1 && $pass < 3) {
                        continue; // se crea en la siguiente pasada
                    }
                    $parent = '';
                }
                $pid = $parent === '' ? 0 : $T['byClass'][$parent];
                $namesById = array();
                foreach ((array) json_decode((string) $row['names'], true) as $code => $value) {
                    if (isset($isoToId[$code])) {
                        $namesById[$isoToId[$code]] = self::cleanName($value);
                    }
                }
                if (!$namesById) {
                    $namesById[(int) Configuration::get('PS_LANG_DEFAULT')] = 'Menú';
                }
                $idTab = self::createTab(
                    $class,
                    self::MODULE,
                    $pid,
                    $namesById,
                    (string) $row['icon'],
                    $row['active'] === null ? 1 : (int) $row['active']
                );
                if ($idTab) {
                    self::grantAllProfiles($class);
                    $created = true;
                }
            }
            if ($created) {
                $T = self::loadTabs();
            } else {
                break;
            }
        }

        self::ensureBackup(array_keys($rows), $T);

        // 2. Padres
        $map = self::parentMap($T);
        $touchedParents = array();
        foreach ($rows as $class => $row) {
            if ($row['parent_class'] === null || !isset($T['byClass'][$class])) {
                continue;
            }
            $id = $T['byClass'][$class];
            $parent = (string) $row['parent_class'];
            if ($parent !== '' && !isset($T['byClass'][$parent])) {
                continue;
            }
            $pid = $parent === '' ? 0 : $T['byClass'][$parent];
            if ($map[$id] === $pid) {
                continue;
            }
            $old = $map[$id];
            $map[$id] = $pid;
            $depth = self::depthIn($id, $map);
            if ($depth < 0 || $depth > self::MAX_DEPTH) {
                $map[$id] = $old;
                continue;
            }
            $touchedParents[$old] = true;
            $touchedParents[$pid] = true;
            $db->execute('UPDATE ' . self::t('tab') . ' SET `id_parent` = ' . (int) $pid . ' WHERE `id_tab` = ' . (int) $id);
        }

        // 3. Posición, visibilidad, icono y nombres
        $hasIcon = self::hasColumn('tab', 'icon');
        foreach ($rows as $class => $row) {
            if (!isset($T['byClass'][$class])) {
                continue;
            }
            $id = $T['byClass'][$class];
            $set = array();
            if ($row['position'] !== null) {
                $set[] = '`position` = ' . (int) $row['position'];
                $touchedParents[$map[$id]] = true;
            }
            if ($row['active'] !== null) {
                $set[] = '`active` = ' . (int) $row['active'];
            }
            if ($row['icon'] !== null && $hasIcon) {
                $set[] = '`icon` = \'' . pSQL($row['icon']) . '\'';
            }
            if ($set) {
                $db->execute('UPDATE ' . self::t('tab') . ' SET ' . implode(', ', $set) . ' WHERE `id_tab` = ' . (int) $id);
            }
            if ($row['names'] !== null && $row['names'] !== '') {
                $namesById = array();
                foreach ((array) json_decode($row['names'], true) as $code => $value) {
                    if (isset($isoToId[$code]) && (string) $value !== '') {
                        $namesById[$isoToId[$code]] = self::cleanName($value);
                    }
                }
                if ($namesById) {
                    self::writeNames($id, $namesById);
                }
            }
        }

        foreach (array_keys($touchedParents) as $pid) {
            self::normalize($pid);
        }

        return true;
    }

    /** Deja los menús como estaban y elimina los creados con el editor. */
    public static function restoreOriginal()
    {
        $db = Db::getInstance();

        // 1. Menús personalizados (los de la tabla y cualquier resto del módulo)
        $classes = self::getCustomClasses();
        $rows = $db->executeS(
            'SELECT `class_name` FROM ' . self::t('tab') . '
             WHERE `module` = \'' . pSQL(self::MODULE) . '\' AND `class_name` <> \'' . pSQL(self::AJAX_TAB) . '\''
        );
        foreach ((array) $rows as $row) {
            if (strpos($row['class_name'], self::CUSTOM_PREFIX) === 0) {
                $classes[] = $row['class_name'];
            }
        }
        $classes = array_unique($classes);

        $T = self::loadTabs();
        $touchedParents = array();
        foreach ($classes as $c) {
            if (isset($T['byClass'][$c])) {
                $id = $T['byClass'][$c];
                $pid = $T['byId'][$id]['id_parent'];
                $touchedParents[$pid] = true;
                if (!empty($T['children'][$id])) {
                    foreach ($T['children'][$id] as $child) {
                        $db->execute('UPDATE ' . self::t('tab') . ' SET `id_parent` = ' . (int) $pid . ' WHERE `id_tab` = ' . (int) $child);
                    }
                }
            }
            self::deleteTabByClass($c);
        }

        // 2. Estado original de los nativos tocados
        $T = self::loadTabs();
        $isoToId = array_flip(self::isoMap());
        $hasIcon = self::hasColumn('tab', 'icon');
        foreach (self::getBackupRows() as $class => $b) {
            if (!isset($T['byClass'][$class])) {
                continue;
            }
            $id = $T['byClass'][$class];
            $set = array('`position` = ' . (int) $b['position'], '`active` = ' . (int) $b['active']);
            if ($hasIcon) {
                $set[] = '`icon` = \'' . pSQL((string) $b['icon']) . '\'';
            }
            $touchedParents[$T['byId'][$id]['id_parent']] = true;
            if ($b['parent_class'] !== null) {
                $parent = (string) $b['parent_class'];
                if ($parent === '') {
                    $set[] = '`id_parent` = 0';
                    $touchedParents[0] = true;
                } elseif (isset($T['byClass'][$parent])) {
                    $set[] = '`id_parent` = ' . (int) $T['byClass'][$parent];
                    $touchedParents[$T['byClass'][$parent]] = true;
                }
            }
            $db->execute('UPDATE ' . self::t('tab') . ' SET ' . implode(', ', $set) . ' WHERE `id_tab` = ' . (int) $id);

            $namesById = array();
            foreach ((array) json_decode((string) $b['names'], true) as $code => $value) {
                if (isset($isoToId[$code]) && (string) $value !== '') {
                    $namesById[$isoToId[$code]] = (string) $value;
                }
            }
            if ($namesById) {
                self::writeNames($id, $namesById);
            }
        }

        foreach (array_keys($touchedParents) as $pid) {
            self::normalize($pid);
        }

        $db->execute('DELETE FROM ' . self::t('josrafav_menu'));
        $db->execute('DELETE FROM ' . self::t('josrafav_backup'));

        return true;
    }

    /* ================================================================== */
    /* Exportar / importar                                                 */
    /* ================================================================== */

    public static function export()
    {
        $menu = array();
        foreach (self::getMenuRows() as $row) {
            $menu[] = array(
                'class_name' => $row['class_name'],
                'parent_class' => $row['parent_class'],
                'position' => $row['position'] === null ? null : (int) $row['position'],
                'active' => $row['active'] === null ? null : (int) $row['active'],
                'icon' => $row['icon'],
                'names' => ($row['names'] === null || $row['names'] === '') ? null : json_decode($row['names'], true),
                'custom' => (int) $row['custom'],
                'type' => $row['type'],
                'target' => $row['target'],
                'url' => $row['url'],
            );
        }

        return array(
            'module' => self::MODULE,
            'format' => 1,
            'ps_version' => _PS_VERSION_,
            'date' => date('Y-m-d H:i:s'),
            'menu' => $menu,
        );
    }

    /** @return true|string */
    public static function import($json)
    {
        $data = json_decode((string) $json, true);
        if (!is_array($data) || !isset($data['module']) || $data['module'] !== self::MODULE || !isset($data['menu']) || !is_array($data['menu'])) {
            return 'El archivo no es una exportación válida de este módulo.';
        }

        $clean = array();
        foreach ($data['menu'] as $row) {
            if (!is_array($row) || empty($row['class_name'])) {
                continue;
            }
            $c = self::cleanClass($row['class_name']);
            if ($c === '' || $c === self::AJAX_TAB) {
                continue;
            }
            $custom = !empty($row['custom']) ? 1 : 0;
            if ($custom && strpos($c, self::CUSTOM_PREFIX) !== 0) {
                continue;
            }
            $type = isset($row['type']) && in_array($row['type'], array('group', 'page', 'url'), true) ? $row['type'] : null;
            $names = null;
            if (isset($row['names']) && is_array($row['names'])) {
                $n = array();
                foreach ($row['names'] as $code => $value) {
                    $code = preg_replace('/[^a-zA-Z\-]/', '', (string) $code);
                    if ($code !== '') {
                        $n[$code] = self::cleanName($value);
                    }
                }
                $names = json_encode($n);
            }
            $url = null;
            if ($custom && $type === 'url') {
                $url = JosraFavFavorites::cleanUrl(isset($row['url']) ? $row['url'] : '');
                if ($url === '') {
                    continue;
                }
            }

            $clean[$c] = array(
                'parent_class' => isset($row['parent_class']) && $row['parent_class'] !== null ? self::cleanClass($row['parent_class']) : null,
                'position' => isset($row['position']) && $row['position'] !== null ? (int) $row['position'] : null,
                'active' => isset($row['active']) && $row['active'] !== null ? (int) (bool) $row['active'] : null,
                'icon' => isset($row['icon']) && $row['icon'] !== null ? JosraFavFavorites::cleanIcon($row['icon']) : null,
                'names' => $names,
                'custom' => $custom,
                'type' => $custom ? ($type ? $type : 'group') : null,
                'target' => ($custom && $type === 'page' && !empty($row['target'])) ? self::cleanClass($row['target']) : null,
                'url' => $url,
            );
        }

        self::restoreOriginal();
        foreach ($clean as $class => $fields) {
            self::upsertMenu($class, $fields);
        }
        self::reapply();

        return true;
    }
}
