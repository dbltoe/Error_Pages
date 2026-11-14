<?php
/**
 * ErrorPagesCore: the pages it renders, the files it writes and takes away,
 * and the report log.
 */

require __DIR__ . '/_bootstrap.php';

ep_define([
    'DB_PREFIX' => 'zen_',
    'TABLE_CONFIGURATION' => 'zen_configuration',
    'TABLE_ERRPG_REPORTS' => 'zen_errpg_reports',
    'STORE_NAME' => 'Stoke &amp; Trent',
    'DIR_WS_CATALOG' => '/shop/',
    'HTTP_SERVER' => 'https://www.example-store.com',
    // Wording a store owner might type, or an attacker with admin access might try.
    'ERRPG_404_SIGN' => 'Gone <b>Fishing</b>',
    'ERRPG_404_HEADING' => 'Sorry "friend" <script>alert(1)</script>',
    'ERRPG_404_REASONS' => "It moved.\r\n\r\n  <img src=x onerror=alert(1)>  \nIt's sold out.",
    'ERRPG_503_CONTACT' => "Call 555-0100\n</p><script>x</script>",
    'ERRPG_COLOR_BG' => 'red;}body{display:none',
    'ERRPG_COLOR_ACCENT' => '#AA0000',
]);
require ep_plugin_dir() . '/shared/ErrorPagesCore.php';

$ctx = ['logo_url' => '/shop/images/My%20Logo.webp?v=3', 'logo_width' => 300, 'logo_height' => 80];
$p404 = ErrorPagesCore::render('404', $ctx);
$p503 = ErrorPagesCore::render('503', $ctx);
$thanks = ErrorPagesCore::render('thanks', $ctx);
$pages = ['404' => $p404, '503' => $p503, 'thanks' => $thanks];

section('settings');
$defaults = ErrorPagesCore::defaults();
check('26 settings, every key ERRPG_*', count($defaults) === 26 && count(preg_grep('/^ERRPG_[A-Z0-9_]+$/', array_keys($defaults))) === 26);
check('every default is a string', count(array_filter($defaults, 'is_string')) === 26);
check('the seven default colors are #rrggbb', count(preg_grep('/^#[0-9a-f]{6}$/', array_intersect_key($defaults, array_flip(preg_grep('/^ERRPG_COLOR_/', array_keys($defaults)))))) === 7);
check('a setting with no constant reads as its default', ErrorPagesCore::get('ERRPG_503_SIGN') === 'Be Right Back' && ErrorPagesCore::on('ERRPG_STATUS'));
check('a stored color that is not #rrggbb falls back to the default', ErrorPagesCore::color('ERRPG_COLOR_BG') === '#f4f1ea');
check('a good color is used, lower-cased', ErrorPagesCore::color('ERRPG_COLOR_ACCENT') === '#aa0000');
check('the version constant matches the folder', 'v' . ErrorPagesCore::VERSION === basename(ep_plugin_dir()));
check('the Google search host drops www.', ErrorPagesCore::storeHost() === 'example-store.com');

section('every page');
foreach ($pages as $name => $html) {
    $name = (string)$name; // PHP turns the key "404" into an integer
    check("$name: a complete document carrying the marker in its first 1024 bytes",
        strpos($html, '<!DOCTYPE html>') === 0 && substr($html, -8) === "</html>\n" && strpos(substr($html, 0, 1024), ErrorPagesCore::MARKER) !== false);
    // nddbc.html is include()d by core, so a "<?" in it would be run as PHP.
    check("$name: no \"<?\" anywhere (core includes nddbc.html through PHP)", strpos($html, '<?') === false);
    check("$name: loads nothing from anywhere (no link, script src, import, font or url())",
        preg_match('~<link\b|<script\b[^>]*\bsrc\s*=|@import|@font-face|url\(|<iframe|<object|<embed~i', $html) === 0);
    preg_match_all('~(?:src|href|action)="(https?:)?//[^"]*"~', $html, $m);
    check("$name: the only outside address is the Google search form", array_values(array_unique($m[0])) === ($name === '404' ? ['action="https://www.google.com/search"'] : []));
    check("$name: noindex, viewport, charset", strpos($html, '<meta name="robots" content="noindex">') !== false
        && strpos($html, 'width=device-width') !== false && strpos($html, '<meta charset="utf-8">') !== false);
    check("$name: the store name is decoded once, then escaped once", strpos($html, 'Stoke &amp; Trent') !== false && strpos($html, '&amp;amp;') === false);
    check("$name: the logo links home, with alt text and its size", strpos($html, '<a class="ep-logo" href="/shop/"><img src="/shop/images/My%20Logo.webp?v=3" alt="Stoke &amp; Trent" width="300" height="80"></a>') !== false);
    check("$name: the sign is inline SVG with a text alternative", preg_match('~<svg class="ep-sign"[^>]* role="img" aria-label="(404|503) ~', $html) === 1);
    check("$name: the swing stops for reduced motion and runs once", strpos($html, '@media (prefers-reduced-motion:reduce){.ep-swing{animation:none}}') !== false && strpos($html, 'ease-out 1}') !== false);
    check("$name: the bad color never reaches the stylesheet", strpos($html, 'display:none') === false && strpos($html, '--bg:#f4f1ea;') !== false && strpos($html, '--accent:#aa0000;') !== false);
    check("$name: one h1", substr_count($html, '<h1>') === 1);
}

section('the owner\'s wording is text, never markup');
check('no live script, image or bold from the settings', substr_count($p404, '<script>') === 1 && stripos($p404, '<img src=x') === false && strpos($p404, '<b>') === false
    && substr_count($p503, '<script') === 0);
check('it is shown escaped instead', strpos($p404, 'Sorry &quot;friend&quot; &lt;script&gt;alert(1)&lt;/script&gt;') !== false
    && strpos($p404, 'Gone &lt;b&gt;Fishing&lt;/b&gt;') !== false && strpos($p503, '&lt;/p&gt;&lt;script&gt;x&lt;/script&gt;') !== false);
check('reasons: one per line, blank lines dropped, trimmed', substr_count($p404, '<li>') === 3 && strpos($p404, '<li>It moved.</li>') !== false
    && strpos($p404, '<li>It&#039;s sold out.</li>') !== false && strpos($p404, '<li>&lt;img src=x onerror=alert(1)&gt;</li>') !== false);
check('the 503 contact line keeps its line break', strpos($p503, "Call 555-0100<br />\n") !== false);

section('the 404 page');
check('store search posts keyword to the store\'s own search page', strpos($p404, '<form class="ep-search" method="get" action="/shop/index.php" role="search"><input type="hidden" name="main_page" value="search_result">') !== false
    && strpos($p404, 'name="keyword"') !== false);
check('Google search is limited to this site', strpos($p404, '<input type="hidden" name="as_sitesearch" value="example-store.com">') !== false && strpos($p404, 'name="q"') !== false);
check('both search boxes are labeled', strpos($p404, '<label for="ep-q1">Search Our Store</label>') !== false && strpos($p404, '<label for="ep-q2">Search This Site With Google</label>') !== false);
check('Return To Home Page and Report This Error, Title Case', strpos($p404, '<a class="ep-btn" href="/shop/">Return To Home Page</a>') !== false
    && strpos($p404, '<button class="ep-btn ep-btn-alt" type="submit">Report This Error</button>') !== false);
check('the report form posts to the report page with no action and no token', strpos($p404, '<form method="post" action="/shop/index.php?main_page=errpg_report">') !== false
    && preg_match('~name="(action|securityToken)"~', $p404) === 0 && strpos($p404, 'action=') === strpos($p404, 'action="/shop/index.php" role'));
check('it carries the address, the referrer and the trap field', strpos($p404, 'name="errpg_url"') !== false && strpos($p404, 'name="errpg_ref"') !== false
    && strpos($p404, '<span class="ep-hp" aria-hidden="true">') !== false && strpos($p404, 'name="errpg_website" id="ep-hp" tabindex="-1" autocomplete="off"') !== false);
check('the address asked for stays hidden until the script fills it', strpos($p404, '<p class="ep-asked" hidden>') !== false);
$js = substr($p404, strpos($p404, '<script>') + 8, strpos($p404, '</script>') - strpos($p404, '<script>') - 8);
check('the script writes text only (textContent/value), never markup', preg_match('~innerHTML|outerHTML|document\.write|insertAdjacentHTML|eval\(|Function\(|setTimeout|fetch\(|XMLHttpRequest|cookie|localStorage~', $js) === 0
    && strpos($js, 'e.textContent=l.pathname+l.search') !== false);
check('it prefills from keyword, q or main_page', strpos($js, '(?:keyword|q|main_page)') !== false);

section('the 503 and thank-you pages');
check('503: no search, no report, no script, no link into the store but the logo', strpos($p503, '<form') === false && strpos($p503, '<script') === false && substr_count($p503, 'href="/shop/') === 1);
check('503: Try Again asks for the same address', strpos($p503, '<a class="ep-btn" href="">Try Again</a>') !== false);
check('503: the default message is there', strpos($p503, 'This is usually brief. Please try again in a few minutes.') !== false);
check('thanks: a 404 sign, a thank-you, one button home, no form or script', strpos($thanks, 'aria-label="404 ') !== false && strpos($thanks, '<h1>Thank you.') !== false
    && strpos($thanks, 'Return To Home Page') !== false && strpos($thanks, '<form') === false && strpos($thanks, '<script') === false);
$noLogo = ErrorPagesCore::render('503', []);
check('with no logo, the store name stands in', strpos($noLogo, '<a class="ep-logo ep-name" href="/shop/">Stoke &amp; Trent</a>') !== false && strpos($noLogo, '<img') === false);

section('the sign line');
$long = ep_child('define("ERRPG_404_SIGN", str_repeat("W", 60)); require ' . var_export(ep_plugin_dir() . '/shared/ErrorPagesCore.php', true) . '; echo ErrorPagesCore::render("404", []);');
check('a long line is cut to 40 characters and squeezed to the pane', strpos($long['out'], '>' . str_repeat('W', 40) . '</text>') !== false
    && strpos($long['out'], 'textLength="264" lengthAdjust="spacingAndGlyphs"') !== false && ep_quiet($long['out']));
check('a short line is left at its natural width', strpos($p503, 'textLength') === false);

section('fingerprint');
$fp = ErrorPagesCore::fingerprint(['template' => 'a', 'logo' => 'logo.gif', 'header' => 1]);
check('stable for the same input', $fp === ErrorPagesCore::fingerprint(['template' => 'a', 'logo' => 'logo.gif', 'header' => 1]) && strlen($fp) === 32);
check('changes with the template, the logo name or the header file time', count(array_unique([$fp,
    ErrorPagesCore::fingerprint(['template' => 'b', 'logo' => 'logo.gif', 'header' => 1]),
    ErrorPagesCore::fingerprint(['template' => 'a', 'logo' => 'logo.png', 'header' => 1]),
    ErrorPagesCore::fingerprint(['template' => 'a', 'logo' => 'logo.gif', 'header' => 2])])) === 4);
$other = ep_child('define("STORE_NAME", "Other"); define("ERRPG_BUILD_HASH", "abc"); define("ERRPG_BUILD_INFO", "{}"); require ' . var_export(ep_plugin_dir() . '/shared/ErrorPagesCore.php', true)
    . '; echo ErrorPagesCore::fingerprint([]), " "; ');
$mine = ep_child('define("ERRPG_BUILD_HASH", "xyz"); require ' . var_export(ep_plugin_dir() . '/shared/ErrorPagesCore.php', true) . '; echo ErrorPagesCore::fingerprint([]);');
$plain = ep_child('require ' . var_export(ep_plugin_dir() . '/shared/ErrorPagesCore.php', true) . '; echo ErrorPagesCore::fingerprint([]);');
check('changes with the store name', trim($other['out']) !== trim($plain['out']) && strlen(trim($plain['out'])) === 32);
check('its own bookkeeping (BUILD_HASH, BUILD_INFO) is left out, or it could never match', trim($mine['out']) === trim($plain['out']));

section('writing the files');
$dir = ep_temp_store('core');
file_put_contents($dir . 'nddbc.html', "<html>Zen Cart's own database-down page</html>");
file_put_contents($dir . '503.shtml', '<html>the owner\'s own 503</html>');
$first = ErrorPagesCore::build($dir, $ctx);
check('first build writes all three', $first === ['404.shtml' => 'written', '503.shtml' => 'written', 'nddbc.html' => 'written']);
check('each is the plugin\'s own', ErrorPagesCore::isOurs($dir . '404.shtml') && ErrorPagesCore::isOurs($dir . '503.shtml') && ErrorPagesCore::isOurs($dir . 'nddbc.html'));
check('nddbc.html is the 503 page', file_get_contents($dir . 'nddbc.html') === $p503 && file_get_contents($dir . '404.shtml') === $p404);
check('the two files that were already there are kept beside the new ones', file_get_contents($dir . 'nddbc.html.errpg-original') === "<html>Zen Cart's own database-down page</html>"
    && file_get_contents($dir . '503.shtml.errpg-original') === '<html>the owner\'s own 503</html>' && !is_file($dir . '404.shtml.errpg-original'));
check('no temporary file is left', glob($dir . '*.errpg-tmp') === []);
check('nothing wanted is missing', ErrorPagesCore::fileMissing($dir) === false);
ErrorPagesCore::build($dir, $ctx);
check('a second build never copies its own file over the kept original', file_get_contents($dir . 'nddbc.html.errpg-original') === "<html>Zen Cart's own database-down page</html>");
unlink($dir . '404.shtml');
check('a deleted file is noticed', ErrorPagesCore::fileMissing($dir) === true);
ErrorPagesCore::build($dir, $ctx);

$partial = ErrorPagesCore::sync($dir, ['503' => null]);
check('taking one page away puts its original back', $partial === ['503.shtml' => 'restored'] && file_get_contents($dir . '503.shtml') === '<html>the owner\'s own 503</html>' && !is_file($dir . '503.shtml.errpg-original'));
check('a file the plugin did not write is never removed', ErrorPagesCore::sync($dir, ['503' => null]) === ['503.shtml' => 'unchanged'] && is_file($dir . '503.shtml'));
$gone = ErrorPagesCore::removeAll($dir);
check('uninstall: 404 removed, nddbc restored, the owner\'s 503 untouched', $gone === ['404.shtml' => 'removed', '503.shtml' => 'unchanged', 'nddbc.html' => 'restored']);
$left = array_map('basename', glob($dir . '*'));
sort($left);
check('the folder is as it was found', $left === ['503.shtml', 'nddbc.html'] && file_get_contents($dir . 'nddbc.html') === "<html>Zen Cart's own database-down page</html>");
check('an unknown file key is ignored', ErrorPagesCore::sync($dir, ['index' => '<html>']) === [] && !is_file($dir . 'index.php'));
$bad = ErrorPagesCore::sync($dir . 'no-such-folder/', ['404' => 'x']);
check('an unwritable folder is reported, not fatal', $bad === ['404.shtml' => 'error: the store folder is not writable']);

section('which files the switches ask for');
$switches = ep_child('define("ERRPG_503_ENABLE", "false"); require ' . var_export(ep_plugin_dir() . '/shared/ErrorPagesCore.php', true) . '; echo json_encode(ErrorPagesCore::wanted());');
check('503 off also drops the database-down page', json_decode($switches['out'], true) === ['404' => true, '503' => false, 'nddbc' => false]);
$switches = ep_child('define("ERRPG_STATUS", "false"); require ' . var_export(ep_plugin_dir() . '/shared/ErrorPagesCore.php', true) . '; echo json_encode(ErrorPagesCore::wanted());');
check('the master switch drops all three', json_decode($switches['out'], true) === ['404' => false, '503' => false, 'nddbc' => false]);
$switches = ep_child('define("ERRPG_NDDBC_ENABLE", "false"); require ' . var_export(ep_plugin_dir() . '/shared/ErrorPagesCore.php', true) . '; echo json_encode(ErrorPagesCore::wanted());');
check('the database-down page has its own switch', json_decode($switches['out'], true) === ['404' => true, '503' => true, 'nddbc' => false]);

section('reported addresses');
check('this store, with or without www.', ErrorPagesCore::cleanUrl('https://example-store.com/shop/gone.html') === 'https://example-store.com/shop/gone.html'
    && ErrorPagesCore::cleanUrl(' http://WWW.Example-Store.com/x ') === 'http://WWW.Example-Store.com/x');
check('another host is refused', ErrorPagesCore::cleanUrl('https://evil.example/shop/gone.html') === '' && ErrorPagesCore::cleanUrl('https://example-store.com.evil.example/') === '');
check('not http(s), relative, empty or over 500 characters is refused', ErrorPagesCore::cleanUrl('javascript:alert(1)') === '' && ErrorPagesCore::cleanUrl('/shop/gone.html') === ''
    && ErrorPagesCore::cleanUrl('') === '' && ErrorPagesCore::cleanUrl('https://example-store.com/' . str_repeat('a', 500)) === '' && ErrorPagesCore::cleanUrl('ftp://example-store.com/x') === '');
check('control characters are dropped', ErrorPagesCore::cleanUrl("https://example-store.com/a\r\nb\x00c") === 'https://example-store.com/abc');
check('a referrer may be on another host', ErrorPagesCore::cleanUrl('https://search.example/?q=x', false) === 'https://search.example/?q=x');

$db = new EpDb();
$db->answers['COUNT(*) AS total'] = [['total' => 3, 'recent' => 2]];
$r = ErrorPagesCore::recordReport($db, "https://example-store.com/shop/o'brien.html", 'https://search.example/?q=x');
check('a new address is stored and an email is due', $r['stored'] && $r['new'] && $r['email'] && $r['referrer'] === 'https://search.example/?q=x');
$insert = $db->matching('INSERT INTO zen_errpg_reports');
check('one INSERT, the address escaped, keyed by its md5', count($insert) === 1 && strpos($insert[0], "o\\'brien.html") !== false
    && strpos($insert[0], "'" . md5("https://example-store.com/shop/o'brien.html") . "'") !== false);
check('both lookups skip the storefront query cache', $db->uncached[0] === true && $db->uncached[1] === true && strpos($db->log[0], 'SELECT report_id') === 0);

$db = new EpDb();
$db->answers['SELECT report_id'] = [['report_id' => 7]];
$r = ErrorPagesCore::recordReport($db, 'https://example-store.com/shop/gone.html', '');
check('a repeat only raises the count, with no email', $r['stored'] && !$r['new'] && !$r['email'] && count($db->log) === 2
    && strpos($db->log[1], 'SET reports = reports + 1, last_reported = now() WHERE report_id = 7 LIMIT 1') !== false);

$db = new EpDb();
$db->answers['COUNT(*) AS total'] = [['total' => 50, 'recent' => ErrorPagesCore::MAX_EMAILS_PER_HOUR]];
$r = ErrorPagesCore::recordReport($db, 'https://example-store.com/shop/gone.html', '');
check('the eleventh new address in an hour is stored without an email', $r['stored'] && $r['new'] && !$r['email']);

$db = new EpDb();
$db->answers['COUNT(*) AS total'] = [['total' => ErrorPagesCore::MAX_REPORT_ROWS, 'recent' => 0]];
$r = ErrorPagesCore::recordReport($db, 'https://example-store.com/shop/gone.html', '');
check('a full list (2,000) takes no more', !$r['stored'] && $db->matching('INSERT') === []);

$db = new EpDb();
$r1 = ErrorPagesCore::recordReport($db, 'https://evil.example/x', '');
$r2 = ErrorPagesCore::recordReport($db, 'https://example-store.com/shop/index.php?main_page=errpg_report', '');
check('another host, or the report page itself, touches no table', !$r1['stored'] && !$r2['stored'] && $db->log === []);
$db = new EpDb();
$db->answers['COUNT(*) AS total'] = [['total' => 0, 'recent' => 0]];
$r = ErrorPagesCore::recordReport($db, 'https://example-store.com/shop/gone.html', 'javascript:alert(1)');
check('a referrer that is not an address is stored empty', $r['stored'] && $r['referrer'] === '' && strpos($db->matching('INSERT')[0], "', '', 1, now(), now())") !== false);

$db = new EpDb();
ErrorPagesCore::store($db, 'ERRPG_BUILD_HASH', "a'b");
check('store() updates one configuration row, escaped', count($db->log) === 1
    && $db->log[0] === "UPDATE zen_configuration SET configuration_value = 'a\\'b', last_modified = now() WHERE configuration_key = 'ERRPG_BUILD_HASH' LIMIT 1");

ep_done('pages, files and reports behave');
