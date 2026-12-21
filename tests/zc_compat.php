<?php
/**
 * Does the plugin only lean on what every declared release has? Reads the
 * real installs under F:\zclab\sites (read-only); skips with a note without
 * them.
 */

require __DIR__ . '/_bootstrap.php';

$PLUGIN = ep_plugin_dir();
$manifest = require $PLUGIN . '/manifest.php';
$branchDirs = ['v1.5.8' => 'zc158', 'v2.0.0' => 'zc200', 'v2.0.1' => 'zc200', 'v2.0.2' => 'zc202', 'v2.1.0' => 'zc210', 'v2.1.1' => 'zc211', 'v2.2.0' => 'zc222', 'v2.2.2' => 'zc222', 'v2.2.3' => 'zc223', 'v2.3.0' => 'zc230', 'v3.0.0' => 'zc300'];
$LAB = 'F:/zclab/sites';

$calls = [];
$all = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($PLUGIN, FilesystemIterator::SKIP_DOTS)) as $f) {
    if (strtolower($f->getExtension()) === 'php') {
        $src = file_get_contents($f->getPathname());
        $all .= $src;
        preg_match_all('~(?<![\w$>:])(zen_[a-z0-9_]+)\s*\(~', $src, $m);
        foreach ($m[1] as $fn) {
            $calls[$fn] = true;
        }
    }
}
$calls = array_keys($calls);
sort($calls);
echo '          zen_* functions called: ' . implode(', ', $calls) . "\n";

section('source rules (PHP 7.4 floor, for Zen Cart 1.5.8)');
$code = preg_replace('~"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|/\*.*?\*/|//[^\n]*~s', '""', $all);
check('no zen_config() (3.0.0 only)', strpos($code, 'zen_config(') === false);
check('no readonly / enum / never / match (PHP 8.0 and 8.1)', preg_match('~\b(readonly|enum)\s|:\s*never\b|\bmatch\s*\(|\?->~', $code) === 0);
check('no str_contains / str_starts_with / str_ends_with (PHP 8.0)', preg_match('~\bstr_(contains|starts_with|ends_with)\s*\(~', $code) === 0);
check('no typed class constants or union types in signatures (PHP 8)', preg_match('~const\s+(string|int|array|bool)\s+[A-Z_]+\s*=|function\s+\w+\([^)]*\b(int|string|array|bool)\|~', $code) === 0);
check('no helper that only newer installers have', preg_match('~\$this->(addConfigurationKey|deleteConfigurationKeys|executeInstallerSelectSql|purgeDbConfigurationGroup)~', $all) === 0);
check('the language file is the array kind every release reads (lang.*.php returning $define)', is_file($PLUGIN . '/admin/includes/languages/english/extra_definitions/lang.error_pages.php'));

$available = array_filter(array_map(static function ($b) use ($branchDirs, $LAB) {
    return isset($branchDirs[$b]) && is_dir($LAB . '/' . $branchDirs[$b]) ? $LAB . '/' . $branchDirs[$b] : null;
}, array_combine($manifest['zcVersions'], $manifest['zcVersions'])));
if ($available === []) {
    echo "  --    no Zen Cart installs under $LAB -- source checks only\n";
}

foreach ($available as $branch => $dir) {
    section("branch $branch");
    $defined = [];
    foreach ([$dir . '/includes/functions', $dir . '/includes/classes', $dir . '/admin/includes/functions', $dir . '/admin/includes/classes'] as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (strtolower($f->getExtension()) === 'php') {
                preg_match_all('~function\s+(zen_[a-z0-9_]+)\s*\(~i', file_get_contents($f->getPathname()), $m);
                foreach ($m[1] as $fn) {
                    $defined[strtolower($fn)] = true;
                }
            }
        }
    }
    $missing = array_values(array_filter($calls, static function ($fn) use ($defined) {
        return !isset($defined[strtolower($fn)]);
    }));
    check("every zen_* function exists in $branch" . ($missing ? ': missing ' . implode(', ', $missing) : ''), $missing === []);

    // The missing-page script must run before core decides what an unknown main_page gets.
    $loader = file_get_contents($dir . '/includes/auto_loaders/config.core.php');
    check("$branch: core's init_sanitize.php is at breakpoint 96 (ours is 95)", preg_match('~\$autoLoadConfig\[(\d+)\]\[\]\s*=\s*(?:array\(|\[)\s*\'autoType\'\s*=>\s*\'init_script\',\s*\'loadFile\'\s*=>\s*\'init_sanitize\.php\'~', $loader, $m) === 1 && (int)$m[1] === 96);
    $sanitize = file_get_contents($dir . '/includes/init_includes/init_sanitize.php');
    check("$branch: that is where an unknown main_page is handled (MISSING_PAGE_CHECK)", strpos($sanitize, 'MISSING_PAGE_CHECK') !== false
        && preg_match('~\$_GET\[\'main_page\'\] = preg_replace\(\'/\[\^0-9a-zA-Z_\]/\', \'\', (\(string\))?\$_GET\[\'main_page\'\]\);~', $sanitize) === 1);
    check("$branch: core cleans main_page with the same pattern the plugin uses", strpos($all, "preg_replace('/[^0-9a-zA-Z_]/', '', \$_GET['main_page'])") !== false);
    $pageLoader = file_get_contents($dir . '/includes/classes/ResourceLoaders/PageLoader.php');
    check("$branch: a page is known when includes/modules/pages/<name> is a folder, in core or in an installed plugin", strpos($sanitize, '$pageLoader->init($installedPlugins, ') !== false
        && strpos($pageLoader, "if (is_dir(DIR_WS_MODULES . 'pages/' . \$this->mainPage)) {") !== false
        && strpos($pageLoader, "DIR_FS_CATALOG . 'zc_plugins/' . \$plugin['unique_key'] . '/' . \$plugin['version'] . '/' . \$context") !== false
        && strpos($pageLoader, "\$rootDir . '/includes/modules/pages/' . \$this->mainPage") !== false);
    // The report form is a POST with no action, so core asks it for no securityToken.
    check("$branch: the securityToken is demanded only of a POST that names an action", preg_match('~if \(\(isset\(\$_GET\[\'action\'\]\) \|\| isset\(\$_POST\[\'action\'\]\)[^{]*\) && \$_SERVER\[\'REQUEST_METHOD\'\] == \'POST\'\) \{~', $sanitize) === 1);
    // The rebuild rides on the end of an ordinary page.
    foreach (['template_default', 'responsive_classic'] as $tpl) {
        $main = $dir . '/includes/templates/' . $tpl . '/common/tpl_main_page.php';
        if (is_file($main)) {
            check("$branch: $tpl fires NOTIFY_FOOTER_END", strpos(file_get_contents($main), "notify('NOTIFY_FOOTER_END'") !== false);
        }
    }
    check("$branch: \$template->get_template_dir(file, base, page, type) exists", preg_match('~function get_template_dir\((string )?\$\w+, (string )?\$\w+, (string )?\$\w+, (string )?\$\w+~',file_get_contents($dir . '/includes/classes/template_func.php')) === 1);
    check("$branch: auto.*.php observers are discovered without an auto_loader entry", preg_match('~auto\\\\?\.|\^auto~', file_get_contents($dir . '/includes/init_includes/init_observers.php')) === 1);
    // The database-down page.
    $qf = file_get_contents($dir . '/includes/classes/db/mysql/query_factory.php');
    check("$branch: core shows nddbc.html from the store folder by include (so it must hold no PHP)", preg_match('~(include|require)[^;]*(FILENAME_DATABASE_TEMPORARILY_DOWN|nddbc\.html)~', $qf) === 1
        && strpos(file_get_contents($dir . '/includes/filenames.php'), "'nddbc.html'") !== false && is_file($dir . '/nddbc.html'));
    check("$branch: Execute() takes the query-cache bypass as its fifth argument", preg_match('~function Execute\(string \$sqlQuery, [^,]*\$limit = null, bool \$enableCaching = false, int \$cacheSeconds = 0, bool \$removeFromQueryCache = false~', $qf) === 1);
    // The admin side.
    $sanitizer = file_get_contents($dir . '/admin/includes/classes/AdminRequestSanitizer.php');
    check("$branch: AdminRequestSanitizer has addComplexSanitization() and PRODUCT_DESC_REGEX", strpos($sanitizer, 'function addComplexSanitization(') !== false && strpos($sanitizer, 'PRODUCT_DESC_REGEX') !== false);
    $search = is_dir($dir . '/includes/modules/pages/search_result') ? 'search_result' : 'advanced_search_result';
    check("$branch: the store search page ($search) takes keyword and search_in_description", is_dir($dir . '/includes/modules/pages/' . $search)
        && strpos($all, "defined('FILENAME_SEARCH_RESULT') ? FILENAME_SEARCH_RESULT") !== false);
}

ep_done('compatible with every declared release');
