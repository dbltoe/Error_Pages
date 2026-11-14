<?php
/**
 * The storefront observer: when it rebuilds, when it stays out of the way,
 * and where it takes the logo from.
 *
 * Run with a catalog folder as the argument ("/" by default); the default
 * run starts a second one for a store in a subfolder ("/shop/").
 */

require __DIR__ . '/_bootstrap.php';

$sub = $argv[1] ?? '/';
$dir = ep_temp_store('observer');
$gif = static function ($w, $h) {
    return 'GIF89a' . pack('vv', $w, $h) . hex2bin('800000000000ffffff21f90401000000002c00000000010001000002024401003b');
};
ep_put($dir . 'includes/templates/custom/images/logo.gif', $gif(254, 68));
ep_put($dir . 'includes/templates/custom/images/logo.png', 'x');
ep_put($dir . 'images/brand/My Logo.webp', 'x');
ep_put($dir . 'images/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
ep_put($dir . 'images/banner.jpg', 'x');
ep_put($dir . 'includes/templates/custom/common/tpl_header.php', '<?php // header');

ep_define([
    'IS_ADMIN_FLAG' => false,
    'DIR_FS_CATALOG' => $dir,
    'DIR_WS_CATALOG' => $sub,
    'HTTP_SERVER' => 'https://www.example-store.com',
]);
require ep_plugin_dir() . '/catalog/includes/classes/observers/auto.error_pages.php';

section("the logo, read from the header the store sent (store folder: $sub)");
$cases = [
    'stock responsive_classic' => ['<div id="logoWrapper"><div id="logo"><a href="/"><img src="includes/templates/custom/images/logo.gif" alt="x" width="254" height="68"></a></div>', $sub . 'includes/templates/custom/images/logo.gif', 254],
    'a .png typed into the header' => ['<header><a class="navbar-brand" href="/"><img class="site-logo img-fluid" src="includes/templates/custom/images/logo.png" alt=""></a>', $sub . 'includes/templates/custom/images/logo.png', 0],
    'a .webp with a space, full same-host address, after a Log Off link' => ['<a href="/logoff">Log Off</a><div class="logoff-box"><img src="images/banner.jpg"></div><div class="header-logo"><picture><source srcset="x.avif"><img src="https://example-store.com' . $sub . 'images/brand/My%20Logo.webp?v=3" width="300" height="80"></picture></div>', $sub . 'images/brand/My%20Logo.webp?v=3', 300],
    'a lazy-loaded .svg, root-relative' => ['<div class="logo"><img src="data:image/gif;base64,R0lG" data-src="' . $sub . 'images/logo.svg"></div>', $sub . 'images/logo.svg', 0],
    'an image on another host' => ['<div id="logo"><img src="//cdn.example.net/brand/logo.png" width="200" height="50"></div>', 'https://cdn.example.net/brand/logo.png', 200],
    'a missing file is skipped and the next logo used' => ['<div id="logo"><img src="images/gone.png"></div><div class="footer-logo"><img src="images/logo.svg"></div>', $sub . 'images/logo.svg', 0],
    'no logo at all' => ['<div id="header"><img src="images/banner.jpg"><a href="index.php?main_page=logoff" class="logout">x</a></div>', null, 0],
    'a text-only logo' => ['<div id="logo"><a href="/">My Store</a></div><p>' . str_repeat('lorem ', 900) . '</p><img src="images/banner.jpg">', null, 0],
    'a path that climbs out of the store' => ['<div id="logo"><img src="../../etc/logo.png"></div>', null, 0],
    'the size is read from the file when the tag gives none' => ['<div id="logo"><img src="includes/templates/custom/images/logo.gif"></div>', $sub . 'includes/templates/custom/images/logo.gif', 254],
];
foreach ($cases as $name => $c) {
    $got = zcObserverErrorPages::logoFromHtml($c[0]);
    $url = ($got === null) ? null : $got['logo_url'];
    check($name, $url === $c[1] && ($got === null || $got['logo_width'] === $c[2]));
}

if ($sub !== '/') {
    ep_done("logo detection in a store under $sub");
}

/** Run one page view; returns the page text and the observer's summary. */
function ep_view(array $scenario)
{
    $run = ep_child('$S = ' . var_export($scenario, true) . '; require ' . var_export(str_replace('\\', '/', __DIR__) . '/_observer_child.php', true) . ';');
    $parts = explode("\n###EP###", $run['out'], 2);
    $summary = isset($parts[1]) ? json_decode($parts[1], true) : null;
    if (!is_array($summary)) {
        echo "          child failed: " . substr($run['out'], 0, 400) . "\n";
        $summary = ['attached' => [], 'buffered' => false, 'left_open' => false, 'log' => ['CHILD FAILED'], 'current' => '', 'files' => [], 'logo' => []];
    }
    return ['page' => $parts[0], 'quiet' => ep_quiet($run['out']) && $run['status'] === 0] + $summary;
}

function ep_clear($dir)
{
    foreach (['404.shtml', '503.shtml', 'nddbc.html', 'nddbc.html.errpg-original'] as $f) {
        @unlink($dir . $f);
    }
}

$pngHeader = '<html><body><div id="logo"><a href="/"><img src="includes/templates/custom/images/logo.png" alt="Store"></a></div><p>the page</p></body></html>';

section('first page view after install');
$v = ep_view(['dir' => $dir, 'html' => $pngHeader]);
check('runs clean', $v['quiet']);
check('it listens for the footer, and buffers the page to read the logo', $v['attached'] === ['NOTIFY_FOOTER_END'] && $v['buffered'] && !$v['left_open']);
check('the visitor still gets the page, byte for byte', $v['page'] === $pngHeader);
check('all three files are written', count(array_filter($v['files'])) === 3);
check('they show the logo the header shows (.png), not the language file\'s logo.gif', strpos($v['files']['404.shtml'], 'src="/includes/templates/custom/images/logo.png"') !== false
    && strpos($v['files']['503.shtml'], 'logo.png') !== false && strpos($v['files']['404.shtml'], 'logo.gif') === false);
check('two settings saved: what was built, then the fingerprint', count($v['log']) === 2 && strpos($v['log'][0], "configuration_key = 'ERRPG_BUILD_INFO'") !== false
    && strpos($v['log'][1], "configuration_value = '" . $v['current'] . "'") !== false && strpos($v['log'][1], "'ERRPG_BUILD_HASH'") !== false);
check('the build record names the logo and no errors', strpos($v['log'][0], 'logo.png') !== false && strpos($v['log'][0], '\\"errors\\":[]') !== false);
$info = '{"time":"2026-01-01 00:00:00","files":{},"errors":[],"logo":{"logo_url":"/includes/templates/custom/images/logo.png","logo_width":0,"logo_height":0}}';

section('an up-to-date store');
$v = ep_view(['dir' => $dir, 'hash' => 'MATCH', 'info' => $info, 'html' => $pngHeader]);
check('nothing attached, no buffer, no query, no file touched', $v['quiet'] && $v['attached'] === [] && !$v['buffered'] && $v['log'] === [] && $v['page'] === $pngHeader);
check('the thank-you page gets the logo of the last build', $v['logo']['logo_url'] === '/includes/templates/custom/images/logo.png');

section('what makes it rebuild');
unlink($dir . '404.shtml');
$v = ep_view(['dir' => $dir, 'hash' => 'MATCH', 'info' => $info, 'html' => $pngHeader]);
check('a file deleted by hand comes back on the next view', $v['files']['404.shtml'] !== null && count($v['log']) === 2);
unlink($dir . '404.shtml');
$v = ep_view(['dir' => $dir, 'hash' => 'MATCH', 'info' => '{"errors":["404.shtml: the store folder is not writable"]}', 'html' => $pngHeader]);
check('but not on every view when the last build could not write it', $v['attached'] === [] && $v['files']['404.shtml'] === null && $v['log'] === []);
$v = ep_view(['dir' => $dir, 'hash' => 'STALE', 'html' => str_replace('logo.png', 'logo.gif', $pngHeader)]);
check('an edited header template rebuilds, and the pages follow its logo', count($v['log']) === 2 && strpos($v['files']['404.shtml'], 'logo.gif" alt="Test Store" width="254" height="68"') !== false);
$v = ep_view(['dir' => $dir, 'hash' => 'an-old-hash', 'html' => $pngHeader, 'calls' => 2]);
check('one build per page view, however often the footer fires', count($v['log']) === 2);

section('requests that never rebuild');
foreach ([
    'a POST' => ['method' => 'POST'],
    'ajax.php' => ['script' => '/ajax.php'],
    'a file download' => ['get' => ['main_page' => 'download']],
] as $what => $extra) {
    $v = ep_view(['dir' => $dir, 'html' => $pngHeader] + $extra);
    check($what, $v['quiet'] && $v['attached'] === [] && !$v['buffered'] && $v['log'] === []);
}
$v = ep_view(['dir' => $dir, 'html' => $pngHeader, 'get' => ['main_page' => ['x']]]);
check('main_page sent as an array is no notice and no fatal', $v['quiet']);

section('fallbacks');
ep_clear($dir);
$v = ep_view(['dir' => $dir, 'html' => '<html><body><div id="header">no image here</div></body></html>']);
check('a header with no logo image: the language file\'s logo', strpos((string)$v['files']['404.shtml'], 'src="/includes/templates/custom/images/logo.gif"') !== false);
ep_clear($dir);
$v = ep_view(['dir' => $dir, 'page' => 'popup_image', 'html' => '<html><body><img src="images/banner.jpg"></body></html>']);
check('a pop-up window builds nothing and leaves it to the next ordinary page', $v['quiet'] && $v['log'] === [] && $v['files']['404.shtml'] === null);
rename($dir . 'includes/templates/custom/images/logo.gif', $dir . 'includes/templates/custom/images/logo.gif.off');
$v = ep_view(['dir' => $dir, 'html' => '<html><body>plain</body></html>']);
check('no logo anywhere: the store\'s name, and no broken image', strpos((string)$v['files']['404.shtml'], '<a class="ep-logo ep-name" href="/">Test Store</a>') !== false && strpos($v['files']['404.shtml'], '<img') === false);
rename($dir . 'includes/templates/custom/images/logo.gif.off', $dir . 'includes/templates/custom/images/logo.gif');

section('the Logo setting');
ep_clear($dir);
$v = ep_view(['dir' => $dir, 'settings' => ['ERRPG_LOGO' => 'images/logo.svg'], 'html' => $pngHeader]);
check('it overrides the header, and the page is not buffered', !$v['buffered'] && strpos((string)$v['files']['404.shtml'], 'src="/images/logo.svg"') !== false && strpos($v['files']['404.shtml'], 'logo.png') === false);
$v = ep_view(['dir' => $dir, 'settings' => ['ERRPG_LOGO' => 'https://cdn.example.net/l.png'], 'html' => $pngHeader]);
check('a full https address is used as given', strpos((string)$v['files']['503.shtml'], 'src="https://cdn.example.net/l.png"') !== false);
$v = ep_view(['dir' => $dir, 'settings' => ['ERRPG_LOGO' => 'images/not-there.png'], 'html' => $pngHeader]);
check('a file that is not there shows the store\'s name instead', strpos((string)$v['files']['404.shtml'], 'ep-name') !== false && strpos($v['files']['404.shtml'], '<img') === false);

section('switched off');
$v = ep_view(['dir' => $dir, 'settings' => ['ERRPG_STATUS' => 'false'], 'html' => $pngHeader]);
check('the master switch takes the files away on the next view', $v['files'] === ['404.shtml' => null, '503.shtml' => null, 'nddbc.html' => null] && count($v['log']) === 2);
$bare = ep_child('define("IS_ADMIN_FLAG", false); define("DIR_FS_CATALOG", ' . var_export($dir, true) . '); require ' . var_export(ep_plugin_dir() . '/catalog/includes/classes/observers/auto.error_pages.php', true)
    . '; $l = ob_get_level(); new zcObserverErrorPages(); echo (base::$attached === [] && ob_get_level() === $l) ? "idle" : "busy";');
check('files present but no settings rows (not installed): it does nothing', trim($bare['out']) === 'idle');

section('the observer file');
$src = file_get_contents(ep_plugin_dir() . '/catalog/includes/classes/observers/auto.error_pages.php');
check('named for auto-discovery (auto.error_pages.php => zcObserverErrorPages)', strpos($src, 'class zcObserverErrorPages extends base') !== false);
$loader = file_get_contents(ep_plugin_dir() . '/catalog/includes/auto_loaders/config.error_pages.php');
check('and not also listed in the auto_loader', strpos($loader, 'zcObserverErrorPages') === false && strpos($loader, 'auto.error_pages') === false);
check('the shared class is loaded only if it is not there yet', strpos($src, "if (!class_exists('ErrorPagesCore', false)) {\n    require_once dirname(__DIR__, 4) . '/shared/ErrorPagesCore.php';") !== false);
check('the shutdown fallback only builds from a page that answered 200', strpos($src, 'http_response_code() !== 200') !== false);

$child = [];
$status = 1;
exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=E_ALL ' . escapeshellarg(__FILE__) . ' /shop/ 2>&1', $child, $status);
echo "\n" . implode("\n", $child) . "\n";
if ($status !== 0 || !preg_match('/^PASS:/m', implode("\n", $child))) {
    $GLOBALS['ep_failures']++;
}

ep_done('the observer rebuilds when it should and finds the logo');
