<?php
/**
 * One storefront page view, in a process of its own (run through ep_child()).
 *
 * $S: dir, settings (ERRPG_* overrides), hash ('' | 'MATCH' | 'STALE' | text),
 * info (ERRPG_BUILD_INFO), method, script, get, page, html, calls.
 * Prints the page as the store would send it, then "###EP###" and a JSON
 * summary of what the observer did.
 */

$S = array_merge([
    'settings' => [], 'hash' => '', 'info' => '', 'method' => 'GET', 'script' => '/index.php',
    'get' => [], 'page' => 'index', 'html' => '', 'calls' => 1, 'ws' => '/',
], $S);

ep_define([
    'IS_ADMIN_FLAG' => false,
    'DB_PREFIX' => 'zen_',
    'TABLE_CONFIGURATION' => 'zen_configuration',
    'DIR_FS_CATALOG' => $S['dir'],
    'DIR_WS_CATALOG' => $S['ws'],
    'HTTP_SERVER' => 'https://www.example-store.com',
    'STORE_NAME' => 'Test Store',
    'DIR_WS_TEMPLATE' => 'includes/templates/custom/',
    'HEADER_LOGO_IMAGE' => 'logo.gif',
]);
require ep_plugin_dir() . '/shared/ErrorPagesCore.php';
ep_define($S['settings']);

$headerFile = DIR_FS_CATALOG . DIR_WS_TEMPLATE . 'common/tpl_header.php';
$extras = ['template' => DIR_WS_TEMPLATE, 'logo' => HEADER_LOGO_IMAGE, 'header' => is_file($headerFile) ? (int)filemtime($headerFile) : 0];
$current = ErrorPagesCore::fingerprint($extras);
if ($S['hash'] === 'MATCH') {
    $S['hash'] = $current;
} elseif ($S['hash'] === 'STALE') {
    // What the last build saw before the header template was edited.
    $S['hash'] = ErrorPagesCore::fingerprint(['header' => $extras['header'] - 60] + $extras);
}
ep_define(['ERRPG_BUILD_HASH' => $S['hash'], 'ERRPG_BUILD_INFO' => $S['info']]);
ep_define(ErrorPagesCore::defaults());

$_SERVER['REQUEST_METHOD'] = $S['method'];
$_SERVER['SCRIPT_NAME'] = $S['script'];
$_GET = $S['get'];
$GLOBALS['template'] = new EpTemplate();
$GLOBALS['db'] = $db = new EpDb();
$GLOBALS['current_page_base'] = $S['page'];

require ep_plugin_dir() . '/catalog/includes/classes/observers/auto.error_pages.php';

$level = ob_get_level();
$observer = new zcObserverErrorPages();
$buffered = ob_get_level() > $level;
echo $S['html'];
// As core does: the footer notifier only reaches an observer that attached to it.
for ($i = 0; $i < $S['calls'] && isset(base::$attached['NOTIFY_FOOTER_END']); $i++) {
    $observer->update($observer, 'NOTIFY_FOOTER_END');
}
$leftOpen = ob_get_level() > $level;
while (ob_get_level() > $level) {
    ob_end_flush();
}

$files = [];
foreach (ErrorPagesCore::files() as $name) {
    $files[$name] = is_file(DIR_FS_CATALOG . $name) ? (string)file_get_contents(DIR_FS_CATALOG . $name) : null;
}
echo "\n###EP###" . json_encode([
    'attached' => array_keys(base::$attached),
    'buffered' => $buffered,
    'left_open' => $leftOpen,
    'log' => $db->log,
    'current' => $current,
    'files' => $files,
    'logo' => zcObserverErrorPages::logo(),
]);
