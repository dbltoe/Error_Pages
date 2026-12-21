<?php
/**
 * manifest.php: the Plugin Manager panel and the release identity.
 *
 * Run with: not-installed (default) | settings
 *
 * "settings" is an admin read with Tools > Error Pages registered (fake db),
 * so the Settings button is in the row. A constant can't be undefined, so it
 * runs in its own process; the default run starts it and folds in its result.
 *
 * The Forum Thread and GitHub buttons are left out while their addresses are
 * empty; once an address is filled in, the checks below hold it to its shape.
 */

require __DIR__ . '/_bootstrap.php';

$state = $argv[1] ?? 'not-installed';
if ($state === 'settings') {
    define('IS_ADMIN_FLAG', true);
    define('TABLE_ADMIN_PAGES', 'zen_admin_pages');
    $db = new EpDb();
    $db->answers["page_key = 'toolsErrorPages'"] = [['main_page' => 'FILENAME_ERROR_PAGES']];
    $GLOBALS['db'] = $db;
}

$PLUGIN = ep_plugin_dir();
$ROOT = ep_repo_root();
$version = basename($PLUGIN);
$manifest = require $PLUGIN . '/manifest.php';
$desc = $manifest['pluginDescription'];
$src = file_get_contents($PLUGIN . '/manifest.php');

section("manifest shape (state: $state)");
foreach (['pluginVersion', 'pluginName', 'pluginDescription', 'pluginAuthor', 'pluginId', 'zcVersions', 'changelog', 'github_repo', 'pluginGroups'] as $key) {
    check("has $key", array_key_exists($key, $manifest));
}
check('only one version folder in the source tree', count(glob(dirname($PLUGIN) . '/v*', GLOB_ONLYDIR)) === 1);
check('pluginVersion matches the folder: ' . $version, $manifest['pluginVersion'] === $version);
check('the shared class reports the same version', strpos(file_get_contents($PLUGIN . '/shared/ErrorPagesCore.php'), "const VERSION = '" . ltrim($version, 'v') . "';") !== false);
check('changelog exists and leads with this version', is_file($PLUGIN . '/' . $manifest['changelog'])
    && preg_match('~^(v[0-9.]+)  \d{4}-\d\d-\d\d$~m', file_get_contents($PLUGIN . '/' . $manifest['changelog']), $m) === 1 && $m[1] === $version);
check('declares 1.5.8 through 3.0', $manifest['zcVersions'] === ['v1.5.8', 'v2.0.0', 'v2.0.1', 'v2.0.2', 'v2.1.0', 'v2.1.1', 'v2.2.0', 'v2.2.1', 'v2.2.2', 'v2.2.3', 'v2.3.0', 'v3.0.0']);
check('author is the agreed string', $manifest['pluginAuthor'] === 'myZenCartZone.com (dbltoe)');
check('pluginId is a bare integer', is_int($manifest['pluginId']) && preg_match("~'pluginId' => \d+,~", $src) === 1);
check('the name is Error Pages', $manifest['pluginName'] === 'Error Pages');

section('panel buttons');
check('ReadMe opens the admin readme page in its own window, not a public file',
    strpos($desc, '<a href="index.php?cmd=error_pages_readme" target="_blank" rel="noopener noreferrer" class="btn btn-primary" role="button"') !== false
    && strpos($desc, 'readme.html') === false && strpos($desc, 'zc_plugins/') === false);
check('the page and the README.md it shows exist', is_file($PLUGIN . '/admin/error_pages_readme.php') && is_file($PLUGIN . '/README.md') && !is_file($PLUGIN . '/readme.html'));
check('no version-specific path is hard-coded in the manifest', strpos($src, 'zc_plugins/ErrorPages/v') === false && strpos($src, 'DIR_WS_CATALOG') === false);
check('the ReadMe button is for superusers, asked only once admin access exists',
    strpos($src, "\$errpgShowReadme = true;\nif (function_exists('zen_is_superuser') && defined('SUPERUSER_PROFILE')) {\n    \$errpgShowReadme = zen_is_superuser();\n}") !== false
    && strpos($src, "(\$errpgShowReadme ? \$errpgButton(\$errpgReadmeUrl, 'ReadMe', true) : '')") !== false);

$hasSettings = ($state === 'settings');
$expected = ['ReadMe'];
if ($hasSettings) {
    $expected[] = 'Settings';
}
$forum = preg_match("~^\\\$errpgForumUrl = '([^']*)';~m", $src, $m) === 1 ? $m[1] : null;
$github = preg_match("~^\\\$errpgGithubUrl = '([^']*)';~m", $src, $m) === 1 ? $m[1] : null;
check('the forum and GitHub addresses are each set in one place', $forum !== null && $github !== null && $manifest['github_repo'] === $github);
if ($forum !== '') {
    $expected[] = 'Forum Thread';
    check('Forum Thread links the opening-post permalink', preg_match('~^https://www\.zen-cart\.com/threads/\d+\?page=1#post-\d+$~', (string)$forum) === 1
        && strpos($desc, 'href="' . htmlspecialchars((string)$forum, ENT_QUOTES, 'UTF-8') . '"') !== false);
} else {
    echo "  --    no forum thread yet: the Forum Thread button is left out\n";
}
if ($github !== '') {
    $expected[] = 'GitHub';
    check('GitHub links the dbltoe repository', preg_match('~^https://github\.com/dbltoe/[A-Za-z0-9_]+$~', (string)$github) === 1 && strpos($desc, 'href="' . $github . '"') !== false);
} else {
    echo "  --    no GitHub repository yet: the GitHub button is left out\n";
}
preg_match_all('~role="button"[^>]*>([^<]+)</a>~', $desc, $labels);
check('the row reads ' . implode(' | ', $expected), $labels[1] === $expected);
check('every button is styled as a core button, 4px apart, 8px side padding', substr_count($desc, 'class="btn btn-primary" role="button" style="margin:0 4px 0 0;padding-left:8px;padding-right:8px"') === count($expected)
    && strpos($desc, 'padding:0 0 0 4px') !== false);
check('they share a single row', substr_count($desc, '<div') === 1 && substr_count($desc, '</div>') === 1);
$newWindow = count($expected) - ($hasSettings ? 1 : 0);
check('every button but Settings opens a new window, safely', substr_count($desc, 'target="_blank" rel="noopener noreferrer"') === $newWindow && substr_count($desc, 'target="_blank"') === $newWindow);
check('no old labels', strpos($desc, 'Read Me') === false && strpos($desc, 'Forum Support Thread') === false);

section('the Settings button');
if ($hasSettings) {
    check('links relatively to Tools > Error Pages, in the same tab', strpos($desc, '<a href="index.php?cmd=error_pages" class="btn btn-primary"') !== false);
    check('looked up by the installer\'s page key', count($db->matching("page_key = 'toolsErrorPages'")) === 1);
} else {
    check('absent when the page is not registered or this is no admin read', strpos($desc, '>Settings<') === false);
}
check('the lookup is guarded (admin, admin_pages table, a database object)',
    strpos($src, "defined('IS_ADMIN_FLAG') && IS_ADMIN_FLAG === true && defined('TABLE_ADMIN_PAGES')") !== false
    && strpos($src, "isset(\$GLOBALS['db']) && is_object(\$GLOBALS['db'])") !== false);
check('the page key is the one the installer registers', strpos(file_get_contents($PLUGIN . '/Installer/ScriptedInstaller.php'), "zen_register_admin_page('toolsErrorPages'") !== false);
check('the description says where the settings are, and names the three files', strpos($desc, 'Tools &gt; Error Pages') !== false && strpos($desc, '404.shtml, 503.shtml, nddbc.html') !== false);
check('the description is valid in the panel: no raw < outside the buttons', strpos(substr($desc, 0, strpos($desc, '<div')), '<') === false);

section('license');
$all = '';
$noHeader = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($PLUGIN, FilesystemIterator::SKIP_DOTS)) as $f) {
    $text = file_get_contents($f->getPathname());
    $all .= $text;
    if (strtolower($f->getExtension()) === 'php'
        && (substr_count($text, '@license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0') !== 1 || strpos($text, '@package  ErrorPages') === false)) {
        $noHeader[] = $f->getFilename();
    }
}
check('every PHP file carries @package ErrorPages and the GPL v2 @license line, once' . ($noHeader ? ': ' . implode(', ', $noHeader) : ''), $noHeader === []);
check('LICENSE is the canonical gnu.org GPL v2 text', md5(str_replace("\r\n", "\n", (string)@file_get_contents($ROOT . '/LICENSE'))) === '570a9b3749dd0463a1778803b12a6dce');
check('no zen-cart.com license URL anywhere (GNU URL only)', strpos($all, 'zen-cart.com/license') === false);
check('nothing shipped says GPL v3', preg_match('~gpl-3\.0|Public License,? (V|version )3(?![.\d])|GPL[ -]?v?3(?![.\d])|29 June 2007~i', $all) === 0);

if ($state === 'not-installed') {
    // Each in a child PHP, so zen_is_superuser() can be defined three ways.
    $child = static function ($prelude, $test) use ($PLUGIN) {
        $run = ep_child($prelude . ' $m = require ' . var_export($PLUGIN . '/manifest.php', true) . '; $d = $m["pluginDescription"]; echo (' . $test . ') ? "yes" : "no";');
        return trim($run['out']);
    };
    section('who sees the ReadMe button');
    check('a non-superuser sees none', $child('define("SUPERUSER_PROFILE", 1); function zen_is_superuser() { return false; }', 'strpos($d, "ReadMe") === false && strpos($d, "error_pages_readme") === false') === 'yes');
    check('a superuser sees it', $child('define("SUPERUSER_PROFILE", 1); function zen_is_superuser() { return true; }', 'strpos($d, ">ReadMe</a>") !== false') === 'yes');
    // Zen Cart 3.0.0 reads manifests early on every admin page, before SUPERUSER_PROFILE
    // exists; core's zen_is_superuser() then dies on the undefined constant.
    check('the manifest loads before admin access exists (3.0.0 reads it on every admin page)',
        $child('function zen_is_superuser() { return 1 === SUPERUSER_PROFILE; }', 'strpos($d, ">ReadMe</a>") !== false') === 'yes');

    $out = [];
    $status = 1;
    exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=E_ALL ' . escapeshellarg(__FILE__) . ' settings 2>&1', $out, $status);
    echo "\n" . implode("\n", $out) . "\n";
    if ($status !== 0 || !preg_match('/^PASS:/m', implode("\n", $out))) {
        $GLOBALS['ep_failures']++;
    }
}

ep_done("manifest is consistent (state: $state)");
