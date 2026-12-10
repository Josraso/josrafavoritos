<?php
/**
 * Favoritos por empleado.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JosraFavFavorites
{
    const MAX_PER_EMPLOYEE = 60;

    private static function table()
    {
        return '`' . _DB_PREFIX_ . 'josrafav_favorite`';
    }

    public static function getForEmployee($idEmployee)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_favorite`, `name`, `icon`, `url`, `position` FROM ' . self::table() . '
             WHERE `id_employee` = ' . (int) $idEmployee . '
             ORDER BY `position` ASC, `id_favorite` ASC'
        );

        return is_array($rows) ? $rows : array();
    }

    public static function findByUrl($idEmployee, $url)
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `id_favorite` FROM ' . self::table() . '
             WHERE `id_employee` = ' . (int) $idEmployee . ' AND `url` = \'' . pSQL($url, true) . '\''
        );
    }

    public static function count($idEmployee)
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE `id_employee` = ' . (int) $idEmployee
        );
    }

    /**
     * @return int|string id del favorito o mensaje de error
     */
    public static function add($idEmployee, $url, $name, $icon)
    {
        $url = self::cleanUrl($url);
        if ($url === '') {
            return 'url';
        }

        $existing = self::findByUrl($idEmployee, $url);
        if ($existing) {
            return $existing;
        }

        if (self::count($idEmployee) >= self::MAX_PER_EMPLOYEE) {
            return 'max';
        }

        $name = self::cleanName($name);
        if ($name === '') {
            $name = 'Favorito';
        }

        $position = (int) Db::getInstance()->getValue(
            'SELECT IFNULL(MAX(`position`), -1) + 1 FROM ' . self::table() . ' WHERE `id_employee` = ' . (int) $idEmployee
        );

        Db::getInstance()->insert('josrafav_favorite', array(
            'id_employee' => (int) $idEmployee,
            'name' => pSQL($name),
            'icon' => pSQL(self::cleanIcon($icon)),
            'url' => pSQL($url, true),
            'position' => $position,
            'date_add' => date('Y-m-d H:i:s'),
        ));

        return (int) Db::getInstance()->Insert_ID();
    }

    public static function removeByUrl($idEmployee, $url)
    {
        $url = self::cleanUrl($url);
        if ($url === '') {
            return false;
        }

        return Db::getInstance()->execute(
            'DELETE FROM ' . self::table() . '
             WHERE `id_employee` = ' . (int) $idEmployee . ' AND `url` = \'' . pSQL($url, true) . '\''
        );
    }

    public static function removeById($idEmployee, $idFavorite)
    {
        return Db::getInstance()->execute(
            'DELETE FROM ' . self::table() . '
             WHERE `id_employee` = ' . (int) $idEmployee . ' AND `id_favorite` = ' . (int) $idFavorite
        );
    }

    /**
     * Guarda la lista completa del gestor: orden, nombres, iconos, altas (id = 0) y bajas (los que faltan).
     */
    public static function saveAll($idEmployee, array $items)
    {
        $db = Db::getInstance();
        $keep = array();
        $position = 0;

        foreach ($items as $item) {
            if (!is_array($item) || count($keep) >= self::MAX_PER_EMPLOYEE) {
                continue;
            }
            $id = isset($item['id']) ? (int) $item['id'] : 0;
            $name = self::cleanName(isset($item['name']) ? $item['name'] : '');
            $icon = self::cleanIcon(isset($item['icon']) ? $item['icon'] : '');

            if ($id > 0) {
                $owner = (int) $db->getValue(
                    'SELECT `id_employee` FROM ' . self::table() . ' WHERE `id_favorite` = ' . $id
                );
                if ($owner !== (int) $idEmployee) {
                    continue;
                }
                $data = array('icon' => pSQL($icon), 'position' => $position);
                if ($name !== '') {
                    $data['name'] = pSQL($name);
                }
                $db->update('josrafav_favorite', $data, '`id_favorite` = ' . $id);
                $keep[] = $id;
                ++$position;
            } else {
                $url = self::cleanUrl(isset($item['url']) ? $item['url'] : '');
                if ($url === '') {
                    continue;
                }
                $dup = self::findByUrl($idEmployee, $url);
                if ($dup) {
                    if (!in_array($dup, $keep)) {
                        $db->update('josrafav_favorite', array('position' => $position), '`id_favorite` = ' . (int) $dup);
                        $keep[] = $dup;
                        ++$position;
                    }
                    continue;
                }
                $db->insert('josrafav_favorite', array(
                    'id_employee' => (int) $idEmployee,
                    'name' => pSQL($name !== '' ? $name : 'Enlace'),
                    'icon' => pSQL($icon),
                    'url' => pSQL($url, true),
                    'position' => $position,
                    'date_add' => date('Y-m-d H:i:s'),
                ));
                $keep[] = (int) $db->Insert_ID();
                ++$position;
            }
        }

        $sql = 'DELETE FROM ' . self::table() . ' WHERE `id_employee` = ' . (int) $idEmployee;
        if ($keep) {
            $sql .= ' AND `id_favorite` NOT IN (' . implode(',', array_map('intval', $keep)) . ')';
        }
        $db->execute($sql);

        return true;
    }

    /* ------------------------------ Limpieza ------------------------------ */

    public static function cleanName($name)
    {
        $name = trim(strip_tags((string) $name));
        $name = preg_replace('/\s+/u', ' ', $name);

        return Tools::substr($name, 0, 120);
    }

    public static function cleanIcon($icon)
    {
        $icon = Tools::strtolower(trim((string) $icon));
        $icon = preg_replace('/[^a-z0-9_]/', '', $icon);

        return Tools::substr($icon, 0, 60);
    }

    /**
     * Acepta:
     *  - rutas relativas al directorio admin: index.php?controller=... / index.php/sell/orders/...
     *  - URLs absolutas http(s) (enlaces externos)
     * Quita siempre token, _token y conf para que el enlace sea reutilizable.
     */
    public static function cleanUrl($url)
    {
        $url = trim((string) $url);
        if ($url === '' || Tools::strlen($url) > 2000) {
            return '';
        }
        if (preg_match('/[\s"\'<>`\\\\]/', $url)) {
            return '';
        }

        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
        }

        $url = ltrim($url, '/');
        $url = preg_replace('/#.*$/', '', $url);
        $pos = strpos($url, '?');
        $path = $pos === false ? $url : substr($url, 0, $pos);

        // Ruta relativa a la carpeta admin: index.php?... o rutas Symfony (index.php/sell/orders/...)
        if ($path === '' || !preg_match('#^[A-Za-z0-9_\-./]+$#', $path) || strpos($path, '..') !== false) {
            return '';
        }
        if ($pos === false) {
            return $path;
        }

        $parts = array();
        foreach (explode('&', substr($url, $pos + 1)) as $pair) {
            if ($pair === '') {
                continue;
            }
            $key = urldecode(strtok($pair, '='));
            if (in_array($key, array('token', '_token', 'conf'), true)) {
                continue;
            }
            $parts[] = $pair;
        }
        sort($parts, SORT_STRING);

        return $path . ($parts ? '?' . implode('&', $parts) : '');
    }
}
