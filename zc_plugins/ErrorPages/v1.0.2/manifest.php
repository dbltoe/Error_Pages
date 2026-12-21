<?php
/**
 * Error Pages -- plugin manifest.
 *
 * The description is echoed as raw HTML in the Plugin Manager's info panel,
 * so the ReadMe, Settings, Forum Thread and GitHub buttons go here, on one row.
 *
 * ReadMe opens README.md through the plugin's own admin page
 * (index.php?cmd=error_pages_readme): behind the admin login, superusers
 * only, in its own window. Forum Thread and GitHub go off-site, so they open
 * in a new window with rel="noopener noreferrer"; each is left out while its
 * address is empty.
 *
 * On v2.2 and later the description is refreshed from this file on every
 * Plugin Manager scan; on v1.5.8, v2.0 and v2.1 it is captured once and only
 * this plugin's installer refreshes it (at Install, Upgrade and Uninstall).
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

$errpgReadmeUrl = 'index.php?cmd=error_pages_readme';
// Zen Cart 3.0.0 reads every manifest on every admin page, early, before
// admin access is set up: zen_is_superuser() there is a fatal. Ask only once
// SUPERUSER_PROFILE exists.
$errpgShowReadme = true;
if (function_exists('zen_is_superuser') && defined('SUPERUSER_PROFILE')) {
    $errpgShowReadme = zen_is_superuser();
}
$errpgGithubUrl = 'https://github.com/dbltoe/Error_Pages';
$errpgForumUrl = 'https://www.zen-cart.com/threads/207496?page=1#post-1348037';

/**
 * The Settings button: Tools > Error Pages, shown only once the plugin is
 * installed (the installer registers the page under the key toolsErrorPages).
 * Guarded so a manifest read with no database just leaves the button out.
 */
$errpgSettingsUrl = '';
if (defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true && defined('TABLE_ADMIN_PAGES')
    && isset($GLOBALS['db']) && is_object($GLOBALS['db'])) {
    $errpgPage = $GLOBALS['db']->Execute(
        "SELECT main_page FROM " . TABLE_ADMIN_PAGES . " WHERE page_key = 'toolsErrorPages' LIMIT 1"
    );
    if (!$errpgPage->EOF) {
        $errpgSettingsUrl = 'index.php?cmd=error_pages';
    }
}

$errpgGap = '4px';
$errpgButtonStyle = ' style="margin:0 ' . $errpgGap . ' 0 0;padding-left:8px;padding-right:8px"';
$errpgButton = static function ($url, $label, $newTab) use ($errpgButtonStyle) {
    return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
        . ($newTab ? ' target="_blank" rel="noopener noreferrer"' : '')
        . ' class="btn btn-primary" role="button"' . $errpgButtonStyle . '>' . $label . '</a>';
};

$errpgLinks =
    '<div style="margin:10px 0 0;padding:0 0 0 ' . $errpgGap . '">'
    . ($errpgShowReadme ? $errpgButton($errpgReadmeUrl, 'ReadMe', true) : '')
    . ($errpgSettingsUrl !== '' ? $errpgButton($errpgSettingsUrl, 'Settings', false) : '')
    . ($errpgForumUrl !== '' ? $errpgButton($errpgForumUrl, 'Forum Thread', true) : '')
    . ($errpgGithubUrl !== '' ? $errpgButton($errpgGithubUrl, 'GitHub', true) : '')
    . '</div>';

return [
    'pluginVersion' => 'v1.0.2',
    'pluginName' => 'Error Pages',
    'pluginDescription' =>
        'Gives the store its own 404 (page not found) and 503 (temporarily unavailable) pages: a hanging-sign page '
        . 'with the store\'s logo and colors, your own opening statement, likely reasons, a store search, a Google '
        . 'site search, a link home and a one-click Report This Error button. The pages are plain files written '
        . 'into the store folder (404.shtml, 503.shtml, nddbc.html), so they still show when PHP or the database '
        . 'is down, and they are rebuilt whenever a setting changes. Settings are under Tools &gt; Error Pages.'
        . $errpgLinks,
    'pluginAuthor' => 'myZenCartZone.com (dbltoe)',
    'pluginId' => 3026, // the Plugins Library listing id, once it has one
    'zcVersions' => ['v1.5.8', 'v2.0.0', 'v2.0.1', 'v2.0.2', 'v2.1.0', 'v2.1.1', 'v2.2.0', 'v2.2.1', 'v2.2.2', 'v2.2.3', 'v2.3.0', 'v3.0.0'],
    'changelog' => 'changelog.txt',
    'github_repo' => $errpgGithubUrl,
    'pluginGroups' => [],
];
