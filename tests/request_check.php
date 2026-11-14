<?php
/**
 * The two storefront entry points that end in exit, each run in a process of
 * its own: the early script that answers an unknown main_page, and the page
 * that receives Report This Error.
 */

require __DIR__ . '/_bootstrap.php';

$PLUGIN = ep_plugin_dir();
$dir = ep_temp_store('request');
ep_define(['HTTP_SERVER' => 'https://www.example-store.com', 'DIR_WS_CATALOG' => '/', 'STORE_NAME' => 'Test Store']);
require $PLUGIN . '/shared/ErrorPagesCore.php';
ErrorPagesCore::build($dir, []);
$page404 = file_get_contents($dir . '404.shtml');
mkdir($dir . 'includes/modules/pages/index', 0777, true);
mkdir($dir . 'includes/modules/pages/page_not_found', 0777, true);
mkdir($dir . 'zc_plugins/Other/v1.0.0/catalog/includes/modules/pages/plugin_page', 0777, true);

/** One request through init_error_pages_missing.php. "passed on" means core would carry on. */
function ep_missing($dir, array $get, array $opt = [])
{
    $opt += ['method' => 'GET', 'settings' => []];
    $run = ep_child(
        'ep_define(' . var_export($opt['settings'] + [
            'IS_ADMIN_FLAG' => false, 'DIR_FS_CATALOG' => $dir, 'DIR_WS_MODULES' => 'includes/modules/',
            'ERRPG_STATUS' => 'true', 'ERRPG_CORE_404' => 'true', 'ERRPG_404_ENABLE' => 'true',
        ], true) . ');'
        . '$_GET = ' . var_export($get, true) . '; $_SERVER["REQUEST_METHOD"] = ' . var_export($opt['method'], true) . ';'
        . '$installedPlugins = [["unique_key" => "Other", "version" => "v1.0.0"], ["broken" => 1]];'
        . 'require ' . var_export(ep_plugin_dir() . '/catalog/includes/init_includes/init_error_pages_missing.php', true) . ';'
        . 'echo "###PASSED ON###", implode(",", preg_grep("/^errpg/", array_keys(get_defined_vars())));'
    );
    return $run;
}

section('an unknown main_page');
$r = ep_missing($dir, ['main_page' => 'no_such_page']);
check('gets the 404 page, whole, and the request stops there', $r['out'] === rtrim($page404, "\n") && $r['status'] === 0);
$r = ep_missing($dir, ['main_page' => 'page_not_found']);
check('so does core\'s own page_not_found', strpos($r['out'], '###PASSED ON###') === false && strpos($r['out'], 'aria-label="404 ') !== false);
$r = ep_missing($dir, ['main_page' => '../../etc/passwd']);
check('the name is cleaned the way core cleans it before any folder is looked at', strpos($r['out'], '###PASSED ON###') === false && ep_quiet($r['out']));
$r = ep_missing($dir, ['main_page' => 'no_such_page'], ['method' => 'HEAD']);
check('a HEAD request gets the status and no body', $r['out'] === '');

section('requests it leaves to Zen Cart');
foreach ([
    'a core page' => [['main_page' => 'index'], []],
    'another plugin\'s page' => [['main_page' => 'plugin_page'], []],
    'no main_page at all' => [[], []],
    'an empty main_page' => [['main_page' => ''], []],
    'main_page sent as an array' => [['main_page' => ['x']], []],
    'a POST' => [['main_page' => 'no_such_page'], ['method' => 'POST']],
    'Take Over Zen Cart\'s Own 404s switched off' => [['main_page' => 'no_such_page'], ['settings' => ['ERRPG_CORE_404' => 'false']]],
    'the 404 page switched off' => [['main_page' => 'no_such_page'], ['settings' => ['ERRPG_404_ENABLE' => 'false']]],
    'the master switch off' => [['main_page' => 'no_such_page'], ['settings' => ['ERRPG_STATUS' => 'false']]],
] as $what => $case) {
    $r = ep_missing($dir, $case[0], $case[1]);
    check($what . ', and no variable left behind', $r['out'] === '###PASSED ON###');
}
$own = ep_temp_store('request_own');
mkdir($own . 'includes/modules/pages', 0777, true);
file_put_contents($own . '404.shtml', '<html>the owner\'s own page</html>');
$r = ep_missing($own, ['main_page' => 'no_such_page']);
check('a 404.shtml the plugin did not write is never served by it', $r['out'] === '###PASSED ON###');
unlink($own . '404.shtml');
$r = ep_missing($own, ['main_page' => 'no_such_page']);
check('no 404.shtml yet (just installed)', $r['out'] === '###PASSED ON###');

section('the missing-page script, as written');
$src = file_get_contents($PLUGIN . '/catalog/includes/init_includes/init_error_pages_missing.php');
$loader = file_get_contents($PLUGIN . '/catalog/includes/auto_loaders/config.error_pages.php');
check('loaded at breakpoint 95, one step before core decides (96)', preg_match('~\$autoLoadConfig\[95\]\[\] = \[\s*\'autoType\' => \'init_script\',\s*\'loadFile\' => \'init_error_pages_missing\.php\',~', $loader) === 1
    && substr_count($loader, '$autoLoadConfig[') === 1);
check('it sends a real 404, as HTML, not for indexing', strpos($src, "header('HTTP/1.1 404 Not Found');") !== false && strpos($src, "header('Content-Type: text/html; charset=utf-8');") !== false
    && strpos($src, "header('X-Robots-Tag: noindex');") !== false);
check('the only file it can send is the fixed 404.shtml, and only when it is the plugin\'s own', substr_count($src, 'readfile(') === 1 && strpos($src, "\$errpgFile = DIR_FS_CATALOG . \$errpgFiles['404'];") !== false
    && strpos($src, 'if (ErrorPagesCore::isOurs($errpgFile) && !headers_sent())') !== false);
check('the request never reaches a path uncleaned', strpos($src, "preg_replace('/[^0-9a-zA-Z_]/', '', \$_GET['main_page'])") !== false && substr_count($src, '$_GET') === 3);

/** One request through the report page. Returns the page sent and what the fakes saw. */
function ep_report(array $post, array $opt = [])
{
    $opt += ['method' => 'POST', 'settings' => [], 'answers' => ['COUNT(*) AS total' => [['total' => 0, 'recent' => 0]]], 'server' => [], 'observer' => false];
    $run = ep_child(
        'ep_define(' . var_export($opt['settings'] + [
            'IS_ADMIN_FLAG' => false, 'DIR_FS_CATALOG' => 'Z:/nowhere/', 'DIR_WS_CATALOG' => '/', 'HTTP_SERVER' => 'https://www.example-store.com',
            'STORE_NAME' => 'Test Store', 'STORE_OWNER_EMAIL_ADDRESS' => 'owner@example-store.com', 'EMAIL_FROM' => 'store@example-store.com',
            'FILENAME_DEFAULT' => 'index', 'TABLE_ERRPG_REPORTS' => 'zen_errpg_reports',
        ], true) . ');'
        . '$GLOBALS["seen"] = ["mail" => [], "redirect" => []];'
        . 'function zen_mail($toName, $to, $subject, $text, $fromName, $from, $block = [], $module = "") { $GLOBALS["seen"]["mail"][] = compact("to", "subject", "text", "from", "block", "module"); }'
        . 'function zen_href_link($page) { return "LINK:" . $page; }'
        . 'function zen_redirect($url) { $GLOBALS["seen"]["redirect"][] = $url; exit; }'
        . '$db = new EpDb(); $db->answers = ' . var_export($opt['answers'], true) . ';'
        . 'register_shutdown_function(function () use ($db) { echo "\n###EP###" . json_encode($GLOBALS["seen"] + ["log" => $db->log]); });'
        . '$_POST = ' . var_export($post, true) . '; $_SERVER = ' . var_export($opt['server'] + ['REQUEST_METHOD' => $opt['method']], true) . ';'
        . ($opt['observer'] ? 'require ' . var_export(ep_plugin_dir() . '/catalog/includes/classes/observers/auto.error_pages.php', true) . ';' : '')
        . 'require ' . var_export(ep_plugin_dir() . '/catalog/includes/modules/pages/errpg_report/header_php.php', true) . ';'
        . 'echo "###NOT STOPPED###";'
    );
    $parts = explode("\n###EP###", $run['out'], 2);
    $seen = isset($parts[1]) ? json_decode($parts[1], true) : null;
    if (!is_array($seen)) {
        echo '          child failed: ' . substr($run['out'], 0, 400) . "\n";
        $seen = ['mail' => [['CHILD FAILED']], 'redirect' => [], 'log' => ['CHILD FAILED']];
    }
    return ['page' => $parts[0], 'quiet' => ep_quiet($run['out']) && $run['status'] === 0] + $seen;
}

$gone = 'https://example-store.com/widgets/blue-widget.html';
$thanks = ErrorPagesCore::render('thanks', []);

section('Report This Error');
$r = ep_report(['errpg_url' => $gone, 'errpg_ref' => 'https://search.example/?q=blue+widget', 'errpg_website' => '']);
check('runs clean and stops after the thank-you page', $r['quiet'] && $r['page'] === $thanks);
check('the address is logged once', count(array_filter($r['log'], static function ($s) { return strpos($s, 'INSERT INTO zen_errpg_reports') === 0; })) === 1 && strpos(implode(' ', $r['log']), $gone) !== false);
check('one email, to the store owner, from the store', count($r['mail']) === 1 && $r['mail'][0]['to'] === 'owner@example-store.com' && $r['mail'][0]['from'] === 'store@example-store.com'
    && $r['mail'][0]['subject'] === 'Missing page reported on Test Store' && $r['mail'][0]['module'] === 'error_page_report');
check('it names the missing address and where the visitor came from', strpos($r['mail'][0]['text'], 'Missing address: ' . $gone . "\n") !== false
    && strpos($r['mail'][0]['text'], 'They came from: https://search.example/?q=blue+widget') !== false);
$r = ep_report(['errpg_url' => 'https://example-store.com/x?a=<script>alert(1)</script>', 'errpg_website' => '']);
check('the HTML part of the email is escaped', count($r['mail']) === 1 && strpos($r['mail'][0]['block']['EMAIL_MESSAGE_HTML'], '<script>') === false
    && strpos($r['mail'][0]['block']['EMAIL_MESSAGE_HTML'], '&lt;script&gt;') !== false);
$r = ep_report(['errpg_url' => $gone], ['settings' => ['ERRPG_REPORT_EMAIL' => 'web@example.org']]);
check('Send Reports To overrides the store owner\'s address', count($r['mail']) === 1 && $r['mail'][0]['to'] === 'web@example.org');
$r = ep_report(['errpg_url' => $gone], ['settings' => ['STORE_OWNER_EMAIL_ADDRESS' => 'put your address here']]);
check('an owner address that is not an address: logged, no email, no error', $r['quiet'] && $r['mail'] === [] && count($r['log']) === 3);
$r = ep_report(['errpg_url' => $gone], ['answers' => ['SELECT report_id' => [['report_id' => 4]]]]);
check('a repeat report sends no second email', $r['mail'] === [] && strpos($r['log'][1], 'reports = reports + 1') !== false && $r['page'] === $thanks);
$r = ep_report([], ['server' => ['HTTP_REFERER' => $gone]]);
check('without JavaScript the browser\'s own referrer is the missing address', count($r['mail']) === 1 && strpos($r['mail'][0]['text'], 'Missing address: ' . $gone) !== false
    && strpos($r['mail'][0]['text'], 'They came from: (not known)') !== false);

section('reports it refuses, always with the same thank-you page');
foreach ([
    'the trap field filled in (a bot)' => [['errpg_url' => $gone, 'errpg_website' => 'http://spam.example'], []],
    'an address on another host' => [['errpg_url' => 'https://evil.example/phish.html'], []],
    'fields sent as arrays' => [['errpg_url' => ['a'], 'errpg_ref' => ['b']], []],
    'nothing sent at all' => [[], []],
    'the report button switched off' => [['errpg_url' => $gone], ['settings' => ['ERRPG_404_REPORT' => 'false']]],
    'the plugin switched off' => [['errpg_url' => $gone], ['settings' => ['ERRPG_STATUS' => 'false']]],
] as $what => $case) {
    $r = ep_report($case[0], $case[1]);
    check($what, $r['quiet'] && $r['log'] === [] && $r['mail'] === [] && $r['page'] === $thanks);
}
$r = ep_report(['errpg_url' => $gone], ['method' => 'GET']);
check('a GET goes to the home page and logs nothing', $r['redirect'] === ['LINK:index'] && $r['log'] === [] && $r['page'] === '');

section('the thank-you page');
$info = json_encode(['logo' => ['logo_url' => '/images/brand.webp', 'logo_width' => 300, 'logo_height' => 80]]);
$r = ep_report(['errpg_url' => $gone], ['observer' => true, 'settings' => ['ERRPG_BUILD_INFO' => $info, 'ERRPG_STATUS' => 'true']]);
check('shows the logo the error pages were last built with', $r['quiet'] && strpos($r['page'], '<img src="/images/brand.webp" alt="Test Store" width="300" height="80">') !== false);

section('the report page, as written');
$src = file_get_contents($PLUGIN . '/catalog/includes/modules/pages/errpg_report/header_php.php');
check('its folder is the page name the 404 page posts to', ErrorPagesCore::REPORT_PAGE === 'errpg_report' && is_file($PLUGIN . '/catalog/includes/modules/pages/' . ErrorPagesCore::REPORT_PAGE . '/header_php.php'));
check('the only thing it prints is the rendered thank-you page', substr_count($src, 'echo ') === 1 && strpos($src, "echo ErrorPagesCore::render('thanks', \$errpgCtx);") !== false);
check('the request reaches the database only through recordReport()', strpos($src, '$db->') === false && substr_count($src, 'ErrorPagesCore::recordReport($db, $errpgUrl, $errpgRef)') === 1);
check('the email is plain text built from the cleaned values, never from $_POST', preg_match('~zen_mail\([^;]*\$_(POST|GET|SERVER)~s', $src) === 0 && strpos($src, "\$errpgReport['url']") !== false);
check('nothing about the visitor is read: no IP, no cookie, no session', preg_match('~REMOTE_ADDR|\$_COOKIE|\$_SESSION|HTTP_USER_AGENT|HTTP_X_FORWARDED~', $src) === 0);

ep_done('unknown pages and reports are handled');
