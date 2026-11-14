<?php
/**
 * Error Pages -- storefront table name.
 *
 * catalog/includes/extra_datafiles/ is loaded for every installed plugin on
 * every release from v1.5.8 to v3.0.0.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GNU General Public License v3.0
 */

if (!defined('TABLE_ERRPG_REPORTS')) {
    define('TABLE_ERRPG_REPORTS', DB_PREFIX . 'errpg_reports');
}
