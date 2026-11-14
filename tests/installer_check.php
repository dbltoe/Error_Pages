<?php
/**
 * The Plugin Manager installer: settings created without overwriting what the
 * store owner set, the Tools page registered, and an uninstall that leaves
 * the store folder as it was found.
 */

require __DIR__ . '/_bootstrap.php';

$PLUGIN = ep_plugin_dir();
$dir = ep_temp_store('installer');
ep_define([
    'IS_ADMIN_FLAG' => true,
    'DB_PREFIX' => 'zen_',
    'DIR_FS_CATALOG' => $dir,
    'DIR_WS_CATALOG' => '/shop/',
    'HTTP_SERVER' => 'https://www.example-store.com',
    'TABLE_CONFIGURATION' => 'zen_configuration',
    'TABLE_PLUGIN_CONTROL' => 'zen_plugin_control',
    'TABLE_ADMIN_PAGES' => 'zen_admin_pages',
]);

$GLOBALS['ep_pages'] = [];
$GLOBALS['ep_activity'] = [];
function zen_register_admin_page($key, $lang, $file, $params, $menu, $display, $sort)
{
    $GLOBALS['ep_pages'][$key] = compact('lang', 'file', 'params', 'menu', 'display', 'sort');
}
function zen_deregister_admin_pages($keys)
{
    foreach ((array)$keys as $k) {
        unset($GLOBALS['ep_pages'][$k]);
    }
}
function zen_record_admin_activity($message, $severity)
{
    $GLOBALS['ep_activity'][] = [$message, $severity];
}

require __DIR__ . '/stubs/ScriptedInstallerBase.inc';
require $PLUGIN . '/Installer/ScriptedInstaller.php';

/**
 * The manifest's admin_pages lookup answers from the pages the fake
 * zen_register_admin_page() holds right now, so the description the
 * installer saves shows whether it ran before or after the page changed.
 */
class EpInstallerDb extends EpDb
{
    public function Execute($sql, $limit = null, $cache = false, $cachetime = 0, $removeFromQueryCache = false)
    {
        if (stripos($sql, 'FROM zen_admin_pages') !== false && preg_match("~page_key = '([^']+)'~", $sql, $m)) {
            $this->log[] = preg_replace('/\s+/', ' ', trim($sql));
            $page = $GLOBALS['ep_pages'][$m[1]] ?? null;
            return new EpResult($page === null ? [] : [['main_page' => $page['file']]]);
        }
        return parent::Execute($sql);
    }
}

$db = new EpInstallerDb();
$GLOBALS['db'] = $db;
$installer = new ScriptedInstaller($db, null);
$defaults = ErrorPagesCore::defaults();

section('install');
check('returns true', $installer->doInstall() === true);
$create = $db->matching('CREATE TABLE');
check('one report table, created only if missing, with the store\'s prefix', count($create) === 1 && strpos($create[0], 'CREATE TABLE IF NOT EXISTS zen_errpg_reports (') === 0);
check('one row per address (unique hash), and an index for the hourly email count', strpos($create[0], 'UNIQUE KEY idx_errpg_url_hash (url_hash)') !== false && strpos($create[0], 'KEY idx_errpg_first_reported (first_reported)') !== false);
check('no visitor detail has a column', preg_match('~\b(ip|ip_address|email|customer|session|user_agent)\w*\s+(var)?char~i', $create[0]) === 0);
foreach (['catalog/includes/extra_datafiles/error_pages_tables.php', 'admin/includes/extra_datafiles/error_pages_filenames.php'] as $f) {
    check("$f names the same table", strpos(file_get_contents($PLUGIN . '/' . $f), "define('TABLE_ERRPG_REPORTS', DB_PREFIX . 'errpg_reports');") !== false);
}
$inserts = $db->matching('INSERT');
check('26 settings, every one INSERT IGNORE (a setting already there is never overwritten)', count($inserts) === 26 && count($db->matching('INSERT IGNORE INTO zen_configuration')) === 26);
$keys = [];
foreach ($inserts as $sql) {
    if (preg_match("~VALUES \('Error Pages: (ERRPG_[A-Z0-9_]+)', '(ERRPG_[A-Z0-9_]+)', '(.*)', 'Set under Tools, Error Pages\.', 6, \d+, now\(\)\)$~s", $sql, $m) && $m[1] === $m[2]) {
        $keys[$m[2]] = stripslashes($m[3]);
    }
}
check('they are exactly the class\'s defaults, in the hidden group 6', $keys === array_map(static function ($v) {
    return preg_replace('/\s+/', ' ', $v);
}, $defaults));
check('the apostrophes in the default wording are escaped', count($db->matching("We\\'re sorry, we can\\'t find")) === 1);
check('no Configuration menu group is made (settings live on the plugin\'s own page)', $db->matching('configuration_group ') === [] && $db->matching('zen_configuration_group') === []);
$updates = $db->matching('UPDATE zen_configuration ');
check('the only setting ever reset is the build fingerprint, so the pages are rebuilt', count($updates) === 1
    && $updates[0] === "UPDATE zen_configuration SET configuration_value = '' WHERE configuration_key = 'ERRPG_BUILD_HASH' LIMIT 1");
check('Tools > Error Pages is registered', $GLOBALS['ep_pages'] === ['toolsErrorPages' => ['lang' => 'BOX_TOOLS_ERROR_PAGES', 'file' => 'FILENAME_ERROR_PAGES', 'params' => '', 'menu' => 'tools', 'display' => 'Y', 'sort' => 9050]]);
$lang = require $PLUGIN . '/admin/includes/languages/english/extra_definitions/lang.error_pages.php';
check('its menu label and its file name are defined', isset($lang['BOX_TOOLS_ERROR_PAGES']) && strpos(file_get_contents($PLUGIN . '/admin/includes/extra_datafiles/error_pages_filenames.php'), "define('FILENAME_ERROR_PAGES', 'error_pages');") !== false
    && is_file($PLUGIN . '/admin/error_pages.php'));
$desc = $db->matching('UPDATE zen_plugin_control SET description');
check('the saved description has the Settings button (refreshed after the page was registered)', count($desc) === 1 && strpos($desc[0], '>Settings</a>') !== false
    && strpos($desc[0], "WHERE unique_key = 'ErrorPages' LIMIT 1") !== false);
check('install writes no file into the store', glob($dir . '*') === []);
check('one line in the admin activity log', count($GLOBALS['ep_activity']) === 1 && strpos($GLOBALS['ep_activity'][0][0], 'Error Pages: installed/upgraded.') === 0);

section('upgrade');
$before = count($db->log);
check('returns true', $installer->doUpgrade('v1.0.0') === true);
$again = array_slice($db->log, $before);
check('it is the install run again, statement for statement', $again === array_slice($db->log, 0, $before));
check('still one page registered', count($GLOBALS['ep_pages']) === 1);
$src = file_get_contents($PLUGIN . '/Installer/ScriptedInstaller.php');
check('executeUpgrade takes the old version as an optional argument (1.5.8 passes none)', strpos($src, 'protected function executeUpgrade($oldVersion = null)') !== false);
check('only the three hooks every release calls are overridden', preg_match_all('~protected function (execute\w+)\(~', $src, $m) === 3 && $m[1] === ['executeInstall', 'executeUpgrade', 'executeUninstall']);
check('database work goes through executeInstallerSql() only', strpos($src, 'dbConn->Execute') === false && strpos($src, '$db->') === false && strpos($src, 'global $db') === false);

section('uninstall');
file_put_contents($dir . 'nddbc.html', 'Zen Cart\'s own page');
file_put_contents($dir . 'index.php', '<?php // the store');
ErrorPagesCore::build($dir, []);
check('(the store now holds the three generated files and one kept original)', count(glob($dir . '*')) === 5);
$db->log = [];
$GLOBALS['ep_activity'] = [];
check('returns true', $installer->doUninstall() === true);
$left = array_map('basename', glob($dir . '*'));
sort($left);
check('the generated files are gone and Zen Cart\'s nddbc.html is back', $left === ['index.php', 'nddbc.html'] && file_get_contents($dir . 'nddbc.html') === 'Zen Cart\'s own page');
check('every ERRPG_ setting removed, and nothing else (the underscore is escaped)', $db->matching('DELETE FROM zen_configuration') === ["DELETE FROM zen_configuration WHERE configuration_key LIKE 'ERRPG\\_%'"]);
check('the report table dropped', $db->matching('DROP TABLE') === ['DROP TABLE IF EXISTS zen_errpg_reports']);
check('the Tools page deregistered', $GLOBALS['ep_pages'] === []);
$desc = $db->matching('UPDATE zen_plugin_control SET description');
check('the saved description loses the Settings button', count($desc) === 1 && strpos($desc[0], '>Settings</a>') === false && strpos($desc[0], '>ReadMe</a>') !== false);
check('the activity log says what happened to each file', count($GLOBALS['ep_activity']) === 1
    && strpos($GLOBALS['ep_activity'][0][0], 'Files: 404.shtml removed, 503.shtml removed, nddbc.html restored.') !== false);
$db->log = [];
check('a second uninstall is harmless', $installer->doUninstall() === true && array_map('basename', glob($dir . '*')) === ['index.php', 'nddbc.html']);

ep_done('installer creates, upgrades and removes cleanly');
