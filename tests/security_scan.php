<?php
/**
 * The pre-release security scan, as a test. A hit is a question; where a
 * pattern stands legitimately, the exemption says why.
 */

require __DIR__ . '/_bootstrap.php';

$PLUGIN = ep_plugin_dir();
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($PLUGIN, FilesystemIterator::SKIP_DOTS)) as $f) {
    $files[] = str_replace('\\', '/', $f->getPathname());
}

function rel($p)
{
    global $PLUGIN;
    return substr($p, strlen($PLUGIN) + 1);
}

function scan(array $files, $pattern, array $exempt = [], $exts = ['php'])
{
    $hits = [];
    foreach ($files as $path) {
        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $exts, true)) {
            continue;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES) as $i => $line) {
            if (preg_match($pattern, $line) !== 1) {
                continue;
            }
            foreach ($exempt as $ex) {
                if (preg_match($ex, rel($path) . ':' . $line) === 1) {
                    continue 2;
                }
            }
            $hits[] = rel($path) . ':' . ($i + 1) . '  ' . trim($line);
        }
    }
    return $hits;
}

function report($label, array $hits)
{
    check($label, $hits === []);
    foreach (array_slice($hits, 0, 8) as $h) {
        echo "          $h\n";
    }
}

$src = [];
foreach ($files as $p) {
    $src[rel($p)] = (string)file_get_contents($p);
}
$core = $src['shared/ErrorPagesCore.php'];
$admin = $src['admin/error_pages.php'];
$readmePage = $src['admin/error_pages_readme.php'];
$observer = $src['catalog/includes/classes/observers/auto.error_pages.php'];
$missing = $src['catalog/includes/init_includes/init_error_pages_missing.php'];
$installer = $src['Installer/ScriptedInstaller.php'];
echo 'scanning ' . count($files) . " shipped files\n";

section('what is shipped');
$kinds = array_count_values(array_map(static function ($p) {
    return strtolower(pathinfo($p, PATHINFO_EXTENSION));
}, $files));
ksort($kinds);
check('PHP, one README.md and one changelog.txt; no script, style, image or archive files', array_keys($kinds) === ['md', 'php', 'txt'] && $kinds['md'] === 1 && $kinds['txt'] === 1);
check('no file writes into core or a template: everything is under admin/, catalog/includes/, shared/ or Installer/',
    preg_grep('~^(admin/(includes/(extra_datafiles|languages/english/extra_definitions)/)?[a-z_.]+\.php|catalog/includes/(auto_loaders|classes/observers|extra_datafiles|init_includes|modules/pages/errpg_report)/[a-z_.]+\.php|shared/ErrorPagesCore\.php|Installer/ScriptedInstaller\.php|manifest\.php|README\.md|changelog\.txt)$~', array_keys($src)) === array_keys($src));

section('dynamic code, obfuscation, DOM injection');
report('no eval/exec/system/shell_exec/proc_open/assert', scan($files, '~(?<![a-z_$>:.])(eval|exec|system|passthru|shell_exec|proc_open|create_function|assert|popen)\s*\(~i'));
report('no base64/gzinflate/str_rot13', scan($files, '~\b(base64_(en|de)code|gzinflate|gzuncompress|str_rot13)\s*\(~i'));
report('no innerHTML/outerHTML/document.write in any script', scan($files, '~\b(innerHTML|outerHTML|document\.write|insertAdjacentHTML)\b~i'));
report('no variable variables, no include of a computed path', scan($files, '~\$\$[a-z_]|\$\{\s*\$|\b(include|include_once)\s*[\(\$]~i'));
report('every require names a fixed file of this plugin (or application_top)', scan($files, '~\b(require|require_once)\b~', [
    "~:\s*require 'includes/application_top\.php';~",
    "~:\s*require_once dirname\(__DIR__(, [345])?\) \. '/shared/ErrorPagesCore\.php';~",
    "~ScriptedInstaller\.php:\s*\\\$manifest = require dirname\(__DIR__\) \. '/manifest\.php';~",
    // Core's own admin page frame.
    "~^admin/error_pages\.php:.*<\?php require DIR_WS_INCLUDES \. '(admin_html_head|header|footer|application_bottom)\.php'; \?>~",
]));

section('remote calls and files');
report('the server never calls out: no curl, sockets, fopen, mail() or unserialize', scan($files, '~\b(unserialize|curl_init|curl_exec|fsockopen|stream_socket_client|fopen|mail|copy|rename|unlink|file_put_contents|file_get_contents|readfile)\s*\(~i', [
    // The file writer: every path is the store folder plus one of three fixed names (checked below).
    '~^shared/ErrorPagesCore\.php:~',
    // Sends the plugin's own 404.shtml, a fixed name, after isOurs().
    '~^catalog/includes/init_includes/init_error_pages_missing\.php:\s*readfile\(\$errpgFile\);~',
    // Reads its own README.md, a fixed path.
    '~^admin/error_pages_readme\.php:\$errpgReadmeText = is_file\(\$errpgReadmeFile\) \? \(string\)file_get_contents\(\$errpgReadmeFile\)~',
]));
preg_match_all('~\b(unlink|copy|rename|file_put_contents|file_get_contents)\(([^,)]+)~', $core, $m, PREG_SET_ORDER);
$targets = array_values(array_unique(array_map(static function ($hit) {
    return trim($hit[2]);
}, $m)));
sort($targets);
check('the writer touches only $path, its kept original and its temp file', $targets === ['$backup', '$path', '$temp']);
check('and those are the store folder plus a fixed name', strpos($core, "\$path = \$dir . \$name;") !== false && strpos($core, "\$backup = \$path . self::BACKUP_SUFFIX;") !== false
    && strpos($core, "\$temp = \$path . '.errpg-tmp';") !== false && strpos($core, "if (!isset(\$names[\$fileKey])) {\n                    continue;") !== false
    && strpos($core, "return ['404' => '404.shtml', '503' => '503.shtml', 'nddbc' => 'nddbc.html'];") !== false);
check('a file is deleted only after isOurs() says the plugin wrote it', preg_match('~if \(self::isOurs\(\$path\)\) \{\s*if \(!@unlink\(\$path\)\)~', $core) === 1 && substr_count($core, 'unlink($path)') === 1);
check('an existing file that is not the plugin\'s is copied aside before it is replaced', strpos($core, 'if (is_file($path) && !self::isOurs($path) && !is_file($backup) && !@copy($path, $backup)) {') !== false);
$all = implode("\n", $src);
preg_match_all('~https?://[a-z0-9.-]+[a-z0-9/._-]*~i', preg_replace('~^.*@license.*$~m', '', $all), $m);
$urls = array_values(array_unique($m[0]));
sort($urls);
check('the only outside addresses in the code: Google\'s search form, and the links in the guide', array_values(array_diff($urls, ['https://www.gnu.org/licenses/old-licenses/gpl-2.0.html'])) === ['https://www.google.com/search']
    || array_values(preg_grep('~^https://(www\.google\.com/search|www\.gnu\.org/|github\.com/dbltoe/|www\.zen-cart\.com/threads/|www\.zen-cart\.com/donate$|myzencartzone\.com/index\.php$)~', $urls, PREG_GREP_INVERT)) === []);
check('no call-home, update check or tracking', preg_match('~myzencart|dbltoe\.com|analytics|gtag|pixel|beacon|sendBeacon|navigator\.userAgent~i', preg_replace('~myZenCartZone\.com \(dbltoe\)|github\.com/dbltoe|https://myzencartzone\.com/index\.php\?main_page=page&id=215(?=\n)~', '', $all . file_get_contents(ep_repo_root() . '/README.md'))) === 0);

section('the browser script on the admin screen');
preg_match_all('~<script>(.*?)</script>~s', $admin, $m);
$js = implode("\n", $m[1]);
check('there is one, inline, with no outside script or style', count($m[1]) === 1 && preg_match('~<script[^>]+src=|<link[^>]+href=~i', $admin) === 0);
preg_match_all('~fetch\(([^,]+),\s*(\{[^}]*\})~', $js, $fetches, PREG_SET_ORDER);
check('it fetches only from the store\'s own folder, without cookies', count($fetches) >= 2 && count($fetches) === substr_count($js, 'fetch(')
    && count(array_filter($fetches, static function ($f) {
        return strpos($f[1], 'catalog + ') === 0 && strpos($f[2], "credentials: 'omit'") !== false;
    })) === count($fetches));
check('no XMLHttpRequest, eval, Function, cookie or storage use', preg_match('~XMLHttpRequest|\beval\(|new Function|document\.cookie|localStorage|sessionStorage|postMessage~', $js) === 0);

section('the admin screen: input');
check('application_top (the login and page-permission check) is the first statement', preg_match('~^<\?php\s*/\*\*.*?\*/\s*require \'includes/application_top\.php\';~s', $admin) === 1);
check('it changes nothing unless the request is a POST with an action (core then demands the securityToken)', strpos($admin, 'if ($errpgIsPost && $errpgAction !== \'\') {') !== false
    && strpos($admin, "\$errpgIsPost = (isset(\$_SERVER['REQUEST_METHOD']) && \$_SERVER['REQUEST_METHOD'] === 'POST');") !== false);
preg_match_all("~zen_draw_form\('[A-Za-z]+'[^,]*, FILENAME_ERROR_PAGES, 'action=([a-z_]+)', 'post'~", $admin, $forms);
preg_match_all("~case '([a-z_]+)':~", $admin, $cases);
sort($forms[1]);
sort($cases[1]);
check('every action has a zen_draw_form POST form (which carries the token), and no other', $forms[1] === $cases[1] && $cases[1] === ['clear_reports', 'delete_report', 'rebuild', 'save']);
check('no hand-written <form> tag', stripos($admin, '<form') === false);
check('colors are stored only as #rrggbb', preg_match('~preg_match\(\'/\^#\[0-9a-fA-F\]\{6\}\$/\', \$errpgValue\)~', $admin) === 1);
check('the report address is stored only if it is an email address', strpos($admin, 'FILTER_VALIDATE_EMAIL') !== false);
check('the wording is stripped of tags and cut to its length before it is stored', strpos($admin, 'strip_tags(') !== false && preg_match('~(mb_substr|substr)\(\$errpgValue, 0, \$errpg(Max|Length|Limit)\w*~', $admin) === 1);
report('request data reaches SQL only as an integer', scan($files, '~(SELECT|INSERT|UPDATE|DELETE|WHERE|VALUES)\b[^;]*\$_(GET|POST|REQUEST|COOKIE)~i', [
    '~^admin/error_pages\.php:.*WHERE report_id = " \. \(int\)\(\$_POST\[\'id\'\] \?\? 0\) \. " LIMIT 1"\);~',
]));
report('every table through a constant or the store\'s prefix', scan($files, '~"\s*(SELECT|INSERT[A-Z ]*INTO|UPDATE|DELETE FROM|DROP TABLE[A-Z ]*|CREATE TABLE[A-Z ]*)\b[^"]*\b(FROM|INTO|UPDATE|EXISTS)\s+[a-z_]{3,}\b~i'));
check('values saved to the configuration table go through prepare_input', substr_count($core, "\$db->prepare_input((string)\$value)") === 1 && preg_match('~\$db->Execute\(\s*"UPDATE " \. TABLE_CONFIGURATION~', $admin) === 0);
check('the sanitizer rules are scoped to this page and to POST', preg_match_all("~'sanitizerType' => 'PRODUCT_DESC_REGEX', 'method' => 'post', 'pages' => \['error_pages'\]~", $src['admin/includes/extra_datafiles/error_pages_filenames.php']) === 1);

section('the admin screen: output');
// Every output statement on its own, in either spelling (echo, or the short echo tag), so a
// safe one cannot vouch for an unsafe one on the same line. Each whole expression must
// be one of these.
$allowedOutput = [
    // The page's escaping helper around the whole expression.
    '~^\$errpgH(\((?:[^()]|(?1))*\))$~',
    // A number.
    '~^\(int\)(\$errpgRow\[\'[a-z_]+\'\]|ErrorPagesCore::[A-Z_]+)$~',
    // The page's own field builders, called with fixed text only (they escape the stored value).
    '~^\$errpg(Switch|Input)\(\'ERRPG_[A-Z0-9_]+\', (\'|")[^$]*\)$~',
    '~^zen_draw_form\(\'errpg[A-Za-z]+\'( \. \(int\)\$errpgRow\[\'report_id\'\])?, FILENAME_ERROR_PAGES, \'action=[a-z_]+\', \'post\'(, \'[^$]*\')?\)$~',
    // A choice between two fixed texts.
    '~^\$errpg[A-Za-z]+ \? \'[^\'$]*\' : \'[^\'$]*\'$~',
    '~^\(\$errpgCfg\[\'ERRPG_[A-Z0-9_]+\'\] === \'true\' && \$errpgCfg\[\'ERRPG_[A-Z0-9_]+\'\] === \'true\'\) \? \'true\' : \'false\'$~',
    // A stored value through the escaping helper, or a fixed word.
    '~^\$errpgRow\[\'backup\'\] \? \'<code>\' \. \$errpgH\(\$errpgRow\[\'name\'\] \. ErrorPagesCore::BACKUP_SUFFIX\) \. \'</code>\' : \'None\'$~',
    '~^\(\$errpg[A-Za-z]+\[\'[a-z_]+\'\] !== \'\'\) \? \$errpgH\(\$errpg[A-Za-z]+\[\'[a-z_]+\'\]\) : \'[A-Za-z ]+\'$~',
    // Into the page's script: JSON with every HTML-significant character hex-encoded.
    '~^json_encode\([^;]*, JSON_HEX_TAG \| JSON_HEX_AMP \| JSON_HEX_APOS \| JSON_HEX_QUOT\)$~',
    // The plugin's own language string (a fixed text from its language file).
    '~^ERRPG_HEADING_TITLE$~',
    // Core's own constant for the <html> tag.
    '~^HTML_PARAMS$~',
    // A color setting's key, lowercased: one of the page's own fixed list, never input.
    '~^\$errpgField$~',
];
preg_match_all('~(?:<\?=|\becho\b)\s*(.+?)\s*(?:;?\s*\?>|;\s*$)~m', $admin, $outputs);
$unsafeOutput = [];
foreach ($outputs[1] as $expression) {
    foreach ($allowedOutput as $allowed) {
        if (preg_match($allowed, $expression) === 1) {
            continue 2;
        }
    }
    $unsafeOutput[] = 'admin/error_pages.php  ' . $expression;
}
check('the admin screen prints in both spellings and the scan sees them (' . count($outputs[1]) . ' output statements, as many as there are echo and <?= in the file)', count($outputs[1]) >= 40
    && count($outputs[1]) === preg_match_all('~<\?=|\becho\b~', $admin));
check('the field key that is printed bare comes from the page\'s own list of color settings', preg_match('~foreach \(\$errpgColors as \$errpgKey => \$errpgLabel\) \{\s*\$errpgField = strtolower\(\$errpgKey\);~', $admin) === 1);
report('every output is escaped, a number, a literal choice, or one of the page\'s own escaping helpers', $unsafeOutput);
check('the escaping helper is htmlspecialchars with ENT_QUOTES', preg_match('~\$errpgH = static function \(\$\w+\) \{\s*return (ErrorPagesCore::h\(\$\w+\)|htmlspecialchars\(\(string\)\$\w+, ENT_QUOTES, \'UTF-8\'\));~', $admin) === 1
    && strpos($core, "return htmlspecialchars((string)\$text, ENT_QUOTES, 'UTF-8');") !== false);
report('nothing is printed with print/printf/print_r/var_dump', scan($files, '~\b(print|printf|print_r|var_dump|var_export)\b\s*[\(\'"$]~'));
report('no variable echoed bare anywhere else', scan(array_values(array_filter($files, static function ($p) {
    return rel($p) !== 'admin/error_pages.php';
})), '~(\becho|<\?=)\s*\$[a-z_]~i', [
    // The escape-first Markdown render; pinned down in readme_check.php.
    '~^admin/error_pages_readme\.php:<\?php echo \$errpgReadmeHtml; \?>~',
]));

section('the generated pages');
check('every value placed in a page goes through h(), an (int) cast or the color check', preg_match_all('~\. \$(ctx\[\'[a-z_]+\'\]|store|heading|title|line|code|reason|signLine)\b(?! *[!=]==)~', preg_replace('~self::h\([^;]*?\)(?= *\.| *;|\))~', 'H', $core)) === 0);
check('colors reach the stylesheet only through color(), which accepts #rrggbb or the default', substr_count($core, "self::color('ERRPG_COLOR_") === 7 && preg_match('~self::get\(\'ERRPG_COLOR_~', $core) === 0);
check('the visitor\'s address is shown with textContent, by the browser, never written into the file', strpos($core, 'e.textContent=l.pathname+l.search') !== false && preg_match('~REQUEST_URI|QUERY_STRING|PHP_SELF~', $all) === 0);

section('the report form');
check('addresses are limited to http(s), 500 characters, this store\'s host', strpos($core, "in_array(strtolower(\$parts['scheme']), ['http', 'https'], true)") !== false && strpos($core, 'strlen($url) > 500') !== false
    && strpos($core, 'if ($host !== self::storeHost()) {') !== false);
check('the log and the email rate are capped', strpos($core, "(int)\$count->fields['total'] >= self::MAX_REPORT_ROWS") !== false && strpos($core, "(int)\$count->fields['recent'] < self::MAX_EMAILS_PER_HOUR") !== false);
check('nothing about the visitor is read or stored anywhere', preg_match('~REMOTE_ADDR|HTTP_USER_AGENT|HTTP_X_FORWARDED|customer_id|customers_email~', $all) === 0);
check('the hash in SQL is md5 output, the id an integer', strpos($core, "url_hash = '\" . \$hash . \"'") !== false && strpos($core, '$hash = md5($url);') !== false && strpos($core, "(int)\$found->fields['report_id']") !== false);

section('the logo');
check('a logo path can\'t climb out of the store, and a local file must exist', strpos($observer, "if (strpos(\$path, '..') !== false || strpos(\$path, DIR_WS_CATALOG) !== 0) {") !== false && strpos($observer, 'if (!is_file($file)) {') !== false);
check('only the first 200,000 bytes of a page are searched', strpos($observer, 'substr((string)$html, 0, 200000)') !== false);
check('the page buffer is closed only if it is still the observer\'s own', strpos($observer, 'if ($this->bufferLevel > 0 && ob_get_level() === $this->bufferLevel) {') !== false);

section('direct-access guards');
$noGuard = [];
foreach ($src as $name => $text) {
    if (substr($name, -4) !== '.php' || preg_match('~^(manifest\.php|admin/includes/languages/)~', $name) === 1) {
        continue;
    }
    $head = implode("\n", array_slice(explode("\n", $text), 0, 40));
    $guarded = strpos($head, "defined('IS_ADMIN_FLAG')") !== false;
    // A file that only defines (constants, a class behind class_exists) does nothing when opened directly.
    $definesOnly = preg_match('~^<\?php\s*/\*\*.*?\*/\s*(if \(!defined\(\'[A-Z_]+\'\)\) \{|if \(!class_exists\(\'ErrorPagesCore\', false\)\) \{)~s', $text) === 1;
    // An admin page: application_top is its first statement and can't be found from zc_plugins/.
    $adminPage = preg_match('~^admin/[a-z_]+\.php$~', $name) === 1 && preg_match('~^<\?php\s*/\*\*.*?\*/\s*require \'includes/application_top\.php\';~s', $text) === 1;
    if (!$guarded && !$definesOnly && !$adminPage) {
        $noGuard[] = $name;
    }
}
report('every file that does anything when loaded carries a guard', $noGuard);
check('the language file and the manifest only return an array', substr(trim($src['admin/includes/languages/english/extra_definitions/lang.error_pages.php']), -15) === 'return $define;'
    && preg_match('~\b(echo|header|Execute)\b~', $src['admin/includes/languages/english/extra_definitions/lang.error_pages.php']) === 0);

section('the installer');
check('uninstall removes only this plugin\'s rows and table', strpos($installer, "WHERE configuration_key LIKE 'ERRPG\\\\_%'") !== false && substr_count($installer, 'DROP TABLE') === 1
    && strpos($installer, "DROP TABLE IF EXISTS \" . DB_PREFIX . 'errpg_reports'") !== false);
check('it drops or alters no core table or column', preg_match('~ALTER TABLE|DROP COLUMN|TRUNCATE~i', $all) === 0);
check('it takes nothing from the request', preg_match('~\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)~', $installer) === 0);

ep_done('security scan clean');
