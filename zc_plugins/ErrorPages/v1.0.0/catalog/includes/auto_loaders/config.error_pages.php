<?php
/**
 * Error Pages -- storefront auto-loader.
 *
 * One init script at breakpoint 95: after the configuration is read (40) and
 * the session is open (70), and just before core's init_sanitize.php (96)
 * decides what to do with an unknown main_page. The observer needs no entry
 * here: auto.*.php observers are found by Zen Cart itself.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

$autoLoadConfig[95][] = [
    'autoType' => 'init_script',
    'loadFile' => 'init_error_pages_missing.php',
];
