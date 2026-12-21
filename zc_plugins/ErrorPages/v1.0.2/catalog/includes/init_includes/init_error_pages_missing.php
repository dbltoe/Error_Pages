<?php
/**
 * Error Pages -- answer an unknown main_page with the store's own 404 page.
 *
 * Core answers index.php?main_page=<no such page> by redirecting to the home
 * page or to page_not_found, so the address the visitor asked for is lost.
 * With "Take Over Zen Cart's Own 404s" switched on, this sends the generated
 * 404.shtml instead, with a real 404 status, at the address that was asked
 * for. It reads one small file and stops: no template, no further queries.
 *
 * Runs at breakpoint 95, in the global scope, just before init_sanitize.php.
 * It does nothing unless the plugin's 404 page exists and is its own.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (defined('ERRPG_STATUS') && ERRPG_STATUS === 'true'
    && defined('ERRPG_CORE_404') && ERRPG_CORE_404 === 'true'
    && defined('ERRPG_404_ENABLE') && ERRPG_404_ENABLE === 'true'
    && isset($_GET['main_page']) && is_string($_GET['main_page'])
    && (!isset($_SERVER['REQUEST_METHOD']) || in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true))
) {
    // The same cleaning core applies before it looks the page up.
    $errpgPage = preg_replace('/[^0-9a-zA-Z_]/', '', $_GET['main_page']);
    if ($errpgPage !== '') {
        $errpgKnown = ($errpgPage !== 'page_not_found') && is_dir(DIR_FS_CATALOG . DIR_WS_MODULES . 'pages/' . $errpgPage);
        if (!$errpgKnown && $errpgPage !== 'page_not_found' && isset($GLOBALS['installedPlugins']) && is_array($GLOBALS['installedPlugins'])) {
            foreach ($GLOBALS['installedPlugins'] as $errpgPlugin) {
                if (!isset($errpgPlugin['unique_key'], $errpgPlugin['version'])) {
                    continue;
                }
                if (is_dir(DIR_FS_CATALOG . 'zc_plugins/' . $errpgPlugin['unique_key'] . '/' . $errpgPlugin['version']
                    . '/catalog/includes/modules/pages/' . $errpgPage)) {
                    $errpgKnown = true;
                    break;
                }
            }
        }
        if (!$errpgKnown) {
            if (!class_exists('ErrorPagesCore', false)) {
                require_once dirname(__DIR__, 3) . '/shared/ErrorPagesCore.php';
            }
            $errpgFiles = ErrorPagesCore::files();
            $errpgFile = DIR_FS_CATALOG . $errpgFiles['404'];
            if (ErrorPagesCore::isOurs($errpgFile) && !headers_sent()) {
                if (function_exists('session_write_close')) {
                    session_write_close();
                }
                header('HTTP/1.1 404 Not Found');
                header('Content-Type: text/html; charset=utf-8');
                header('X-Robots-Tag: noindex');
                if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
                    readfile($errpgFile);
                }
                exit;
            }
        }
        unset($errpgKnown, $errpgPlugin, $errpgFiles, $errpgFile);
    }
    unset($errpgPage);
}
