<?php
/**
 * Error Pages -- Plugin Manager installer.
 *
 * Only `executeInstallerSql()` and `$this->dbConn` are used for database
 * work (the helper methods don't exist on v1.5.8), and every step is
 * idempotent, so an upgrade is a re-run of the install.
 *
 * Install writes no file into the store: the pages are generated on the
 * first storefront page view afterward. Uninstall takes the generated files
 * away and puts back whatever was there before them.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

// During an upgrade the installed version's copy of the class may already be loaded.
if (!class_exists('ErrorPagesCore', false)) {
    require_once dirname(__DIR__) . '/shared/ErrorPagesCore.php';
}

class ScriptedInstaller extends ScriptedInstallBase
{
    public const ADMIN_PAGE_KEYS = ['toolsErrorPages'];

    /** plugin_control.unique_key: the zc_plugins folder name. */
    public const PLUGIN_KEY = 'ErrorPages';

    /** Settings live in Zen Cart's hidden "Module Options" group; the plugin has its own settings page. */
    public const CONFIG_GROUP_ID = 6;

    protected function executeInstall()
    {
        $table = DB_PREFIX . 'errpg_reports';
        $created = $this->executeInstallerSql(
            "CREATE TABLE IF NOT EXISTS " . $table . " (
                report_id int(11) NOT NULL AUTO_INCREMENT,
                url varchar(500) NOT NULL DEFAULT '',
                url_hash char(32) NOT NULL DEFAULT '',
                referrer varchar(500) NOT NULL DEFAULT '',
                reports int(11) NOT NULL DEFAULT 1,
                first_reported datetime NOT NULL DEFAULT '0001-01-01 00:00:00',
                last_reported datetime NOT NULL DEFAULT '0001-01-01 00:00:00',
                PRIMARY KEY (report_id),
                UNIQUE KEY idx_errpg_url_hash (url_hash),
                KEY idx_errpg_first_reported (first_reported)
            )"
        );
        if ($created === false) {
            return false;
        }

        $sort = 0;
        foreach (ErrorPagesCore::defaults() as $key => $value) {
            $sort += 10;
            $added = $this->executeInstallerSql(
                "INSERT IGNORE INTO " . TABLE_CONFIGURATION . "
                    (configuration_title, configuration_key, configuration_value, configuration_description,
                     configuration_group_id, sort_order, date_added)
                 VALUES
                    ('" . $this->dbConn->prepare_input('Error Pages: ' . $key) . "',
                     '" . $this->dbConn->prepare_input($key) . "',
                     '" . $this->dbConn->prepare_input($value) . "',
                     'Set under Tools, Error Pages.',
                     " . self::CONFIG_GROUP_ID . ", " . $sort . ", now())"
            );
            if ($added === false) {
                return false;
            }
        }
        // An upgrade must rebuild the pages with the new version's template.
        $this->executeInstallerSql(
            "UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '' WHERE configuration_key = 'ERRPG_BUILD_HASH' LIMIT 1"
        );

        // zen_register_admin_page() performs a plain INSERT, so clear first.
        zen_deregister_admin_pages(self::ADMIN_PAGE_KEYS);
        zen_register_admin_page('toolsErrorPages', 'BOX_TOOLS_ERROR_PAGES', 'FILENAME_ERROR_PAGES', '', 'tools', 'Y', 9050);

        $this->errpgLog('Error Pages: installed/upgraded. The 404 and 503 pages are written on the next storefront page view.');
        $this->errpgRefreshPluginDescription();

        return true;
    }

    protected function executeUpgrade($oldVersion = null)
    {
        return $this->executeInstall();
    }

    protected function executeUninstall()
    {
        $files = defined('DIR_FS_CATALOG') ? ErrorPagesCore::removeAll(DIR_FS_CATALOG) : [];

        zen_deregister_admin_pages(self::ADMIN_PAGE_KEYS);
        $this->executeInstallerSql(
            "DELETE FROM " . TABLE_CONFIGURATION . " WHERE configuration_key LIKE 'ERRPG\\_%'"
        );
        $this->executeInstallerSql("DROP TABLE IF EXISTS " . DB_PREFIX . 'errpg_reports');

        $summary = [];
        foreach ($files as $name => $state) {
            $summary[] = $name . ' ' . $state;
        }
        $this->errpgLog('Error Pages: uninstalled. Settings and reports removed. Files: ' . implode(', ', $summary) . '.');
        $this->errpgRefreshPluginDescription();

        return true;
    }

    /**
     * Save the manifest's description again, now that the Settings page has
     * been registered (install, upgrade) or removed (uninstall). Needed on
     * v1.5.8, v2.0 and v2.1, which store the description only when Plugin
     * Manager first sees the plugin.
     */
    protected function errpgRefreshPluginDescription()
    {
        if (!defined('TABLE_PLUGIN_CONTROL')) {
            return true;
        }
        $manifest = require dirname(__DIR__) . '/manifest.php';
        if (!is_array($manifest) || !isset($manifest['pluginDescription'])) {
            return true;
        }

        return $this->executeInstallerSql(
            "UPDATE " . TABLE_PLUGIN_CONTROL . "
                SET description = '" . $this->dbConn->prepare_input($manifest['pluginDescription']) . "'
              WHERE unique_key = '" . $this->dbConn->prepare_input(self::PLUGIN_KEY) . "'
              LIMIT 1"
        );
    }

    protected function errpgLog($message)
    {
        if (function_exists('zen_record_admin_activity')) {
            zen_record_admin_activity($message, 'warning');
        }
    }
}
