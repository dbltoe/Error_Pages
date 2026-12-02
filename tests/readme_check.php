<?php
/**
 * README.md, the admin ReadMe page that shows it, the changelog, and the
 * packaged copy under dist/.
 *
 * README.md is Markdown, kept in the plugin folder and at the package root
 * (byte-identical). It isn't a public file: the ReadMe button in Plugin
 * Manager opens it through admin/error_pages_readme.php, behind the admin
 * login, for superusers only (zencart/zencart#8031).
 */

require __DIR__ . '/_bootstrap.php';

$PLUGIN = ep_plugin_dir();
$ROOT = ep_repo_root();
$readme = (string)file_get_contents($PLUGIN . '/README.md');
$version = basename($PLUGIN);

section('README.md, in two places');
check('README.md is in the plugin', is_file($PLUGIN . '/README.md'));
check('no readme.html anywhere', !is_file($PLUGIN . '/readme.html') && !is_file($ROOT . '/readme.html'));
check('the package-root README.md is byte-identical to the plugin\'s', is_file($ROOT . '/README.md') && md5_file($ROOT . '/README.md') === md5_file($PLUGIN . '/README.md'));
check('the top block has the agreed shape', strpos($readme, "# Error Pages\n\nVersion " . ltrim($version, 'v')
    . " \u{00B7} Zen Cart 1.5.8 through 3.0.0 \u{00B7} PHP 7.4 through 8.5 \u{00B7} GPL v2 \u{00B7} by myZenCartZone.com (dbltoe)\n\n") === 0);
check('no path in it names a version folder (it would go stale)', preg_match('~zc_plugins/ErrorPages/v[0-9]~', $readme) === 0);
check('it has at least 10 sections', preg_match_all('~^## ~m', $readme) >= 10);
check('it ends with Changelog, then License', preg_match('~\n## Changelog\n\nSee `changelog\.txt`\.[^\n]+\n\n## License\n\n[^\n]+\n$~', $readme) === 1);
check('it names the license: GPL version 2, with the GNU URL',
    strpos($readme, 'Error Pages is free software under the GNU General Public License, version 2 (https://www.gnu.org/licenses/old-licenses/gpl-2.0.html); the full text is in `LICENSE`.') !== false);
check('it carries the copyright sentence', strpos($readme, "Copyright \u{00A9} 2026 myZenCartZone.com (dbltoe).") !== false);
check('it says how to open it once installed', strpos($readme, "Once it's installed, a superuser can open this guide from the **ReadMe** button in Plugin Manager.") !== false);
check('LF line endings, no tabs', strpos($readme, "\r") === false && strpos($readme, "\t") === false);

section('only the Markdown the admin page renders');
check('no raw HTML', preg_match('~</?[a-z][^>\n]*>~i', preg_replace('~```.*?```|`[^`\n]*`~s', '', $readme)) === 0);
check('no [text](url) links and no images', preg_match('~\]\(|!\[~', $readme) === 0);
check('no nested lists', preg_match('~^[ \t]+(-|\d+\.)[ \t]~m', $readme) === 0);
check('no heading deeper than ###', preg_match('~^#{4,}~m', $readme) === 0);

section('the admin ReadMe page');
$pageFile = $PLUGIN . '/admin/error_pages_readme.php';
$page = (string)file_get_contents($pageFile);
$guard = strpos($page, "if (!defined('IS_ADMIN_FLAG'))");
$top = strpos($page, "require 'includes/application_top.php';");
check('404 guard, then application_top (the login check)', $guard !== false && $top !== false && $guard < $top);
check('superusers only', strpos($page, "if (!function_exists('zen_is_superuser') || !zen_is_superuser())") !== false && strpos($page, 'FILENAME_DENIED') !== false
    && strpos($page, 'zen_is_superuser()') > $top && strpos($page, 'zen_is_superuser()') < strpos($page, 'file_get_contents('));
foreach ([
    'HTML' => "header('Content-Type: text/html; charset=utf-8');",
    'nosniff' => "header('X-Content-Type-Options: nosniff');",
    'no framing' => "header('X-Frame-Options: DENY');",
    'a CSP with no scripts, no framing, sandboxed' => "header(\"Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; sandbox allow-popups allow-popups-to-escape-sandbox\");",
    'no referrer' => "header('Referrer-Policy: no-referrer');",
    'no caching' => "header('Cache-Control: no-store, private');",
] as $what => $line) {
    check("it sends $what", strpos($page, $line) !== false);
}
check('it reads only the plugin\'s own README.md', strpos($page, "dirname(__DIR__) . '/README.md'") !== false && substr_count($page, 'file_get_contents(') === 1);
check('it outputs only the escaped Markdown render', substr_count($page, 'echo ') === 1 && strpos($page, '<?php echo $errpgReadmeHtml; ?>') !== false);
check('it has no script', stripos($page, '<script') === false);
check('it takes nothing from the request', preg_match('~\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)~', $page) === 0);
check('it is not registered in admin_pages (reached by cmd, gated by its own superuser check)',
    strpos(file_get_contents($PLUGIN . '/Installer/ScriptedInstaller.php'), 'error_pages_readme') === false);

// The page is generated; a hand edit would be lost the next time it is made.
$generator = 'F:/Module License_ReadMe/tools/make_readme_page.php';
if (is_file($generator)) {
    $temp = tempnam(sys_get_temp_dir(), 'ep');
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($generator) . ' ' . escapeshellarg($temp) . ' ' . escapeshellarg('Error Pages') . ' ErrorPages error_pages errpg 2>&1');
    check('it is exactly what the shared generator makes (no hand edits)', md5_file($temp) === md5_file($pageFile));
    unlink($temp);
} else {
    echo "  --    the shared generator is not on this machine; the generated-file comparison is skipped\n";
}

// The renderer itself: lift the two functions out of the page and run them.
$a = strpos($page, "if (!function_exists('errpg_markdown_html'))");
$b = strpos($page, '$errpgReadmeFile');
eval(substr($page, $a, $b - $a));
$html = errpg_markdown_html($readme);
check('the guide renders with its headings', substr_count($html, '<h2>') === preg_match_all('~^## ~m', $readme)
    && substr_count($html, '<h3>') === preg_match_all('~^### ~m', $readme) && substr_count($html, '<h1>') === 1);
check('the settings render as a table, every row with two cells', substr_count($html, '<table>') === 1 && strpos($html, '<th>Setting</th>') !== false
    && preg_match_all('~<tr>~', $html) === preg_match_all('~<tr><t([hd])>.*?</t\1><t\1>.*?</t\1></tr>~', $html));
check('the install steps render as a numbered list, the .htaccess lines as a code block', substr_count($html, '<ol>') === 1 && substr_count($html, '<pre>') === 1
    && strpos($html, "ErrorDocument 404 /404.shtml\nErrorDocument 503 /503.shtml") !== false);
check('no Markdown is left unrendered', strpos($html, '**') === false && strpos($html, '`') === false);
check('nothing in the render but the tags the renderer makes',
    preg_match('~<(?!/?(h[1-3]|p|ul|ol|li|blockquote|pre|code|table|tr|th|td|strong|em|a)[ >])~', $html) === 0);
check('every link opens in a new window with no opener or referrer',
    preg_match_all('~<a ~', $html) === preg_match_all('~<a href="https?://[^"]+" target="_blank" rel="noopener noreferrer">~', $html));
$evil = errpg_markdown_html("# <script>alert(1)</script>\n\n<img src=x onerror=alert(1)> [x](javascript:alert(1))\n\n| <b>a</b> | `<i>` |\n| --- | --- |\n| \"onmouseover=\"x | javascript:alert(1) |\n\n```\n</code></pre><script>x</script>\n```\n");
check('markup in the file comes out escaped, never live',
    stripos($evil, '<script') === false && stripos($evil, '<img') === false && stripos($evil, '<b>') === false
    && stripos($evil, '<i>') === false && strpos($evil, 'href="javascript') === false && strpos($evil, '"onmouseover') === false);

section('the guide matches the plugin');
$admin = (string)file_get_contents($PLUGIN . '/admin/error_pages.php');
preg_match_all('~\$errpg(?:Switch|Input)\(\'ERRPG_\w+\', (?:\'([^\']+)\'|"([^"]+)")~', $admin, $m, PREG_SET_ORDER);
$labels = [];
foreach ($m as $hit) {
    $labels[] = $hit[1] !== '' ? $hit[1] : $hit[2];
}
$labels = array_values(array_unique($labels));
check('the settings screen has its 16 field labels', count($m) === 16);
$missing = array_values(array_filter($labels, static function ($label) use ($readme) {
    return strpos($readme, $label) === false;
}));
check('every field label on the settings screen is in the guide' . ($missing ? ': ' . implode(', ', $missing) : ''), $missing === []);
foreach (['Save Settings', 'Rebuild Pages', "Match My Store's Colors", 'Use The Default Colors'] as $button) {
    check("the \"$button\" button exists under that name", strpos($admin, '>' . $button . '</button>') !== false && (strpos($readme, '**' . $button . '**') !== false));
}
foreach (['Return To Home Page', 'Report This Error', 'Try Again'] as $button) {
    check("the page's \"$button\" button exists under that name", strpos(file_get_contents($PLUGIN . '/shared/ErrorPagesCore.php'), '>' . $button . '</') !== false && strpos($readme, '**' . $button . '**') !== false);
}
check('seven colors, as the guide says', substr_count($admin, "'ERRPG_COLOR_") >= 7 && strpos($readme, 'Seven colors') !== false && preg_match_all("~^    'ERRPG_COLOR_\w+' => '~m", $admin) === 7);
require $PLUGIN . '/shared/ErrorPagesCore.php';
check('the three file names are the ones written', array_values(ErrorPagesCore::files()) === ['404.shtml', '503.shtml', 'nddbc.html'] && strpos($readme, '`404.shtml`, `503.shtml` and `nddbc.html`') !== false);
check('the kept-original suffix is the one used', strpos($readme, '`' . ErrorPagesCore::BACKUP_SUFFIX . '`') !== false && strpos($readme, 'nddbc.html' . ErrorPagesCore::BACKUP_SUFFIX) !== false);
check('the report limits are the ones enforced', ErrorPagesCore::MAX_EMAILS_PER_HOUR === 10 && strpos($readme, 'never more than 10 emails an hour') !== false
    && ErrorPagesCore::MAX_REPORT_ROWS === 2000 && strpos($readme, '2,000 addresses') !== false);
check('the sign line length is the one enforced', strpos($readme, 'Up to 40 characters') !== false && strpos($admin, "'ERRPG_404_SIGN' => 40") !== false);
check('the menu path is right', strpos($readme, '**Tools > Error Pages**') !== false && strpos($readme, '**Modules > Plugin Manager**') !== false);
preg_match_all('~https?://[^\s<>()"\'`]+~', $readme, $urls);
$hosts = array_values(array_unique(array_map(static function ($u) {
    return (string)parse_url($u, PHP_URL_HOST);
}, $urls[0])));
sort($hosts);
check('it links only the GNU license, GitHub, the forum and the two donation pages', array_diff($hosts, ['www.gnu.org', 'github.com', 'www.zen-cart.com', 'myzencartzone.com']) === [] && in_array('www.gnu.org', $hosts, true));

section('American English, plain register');
$texts = ['README.md' => $readme, 'changelog.txt' => (string)file_get_contents($PLUGIN . '/changelog.txt')];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($PLUGIN, FilesystemIterator::SKIP_DOTS)) as $f) {
    if (strtolower($f->getExtension()) === 'php') {
        $texts[$f->getFilename()] = file_get_contents($f->getPathname());
    }
}
$bad = [];
foreach ($texts as $name => $text) {
    if (preg_match_all('~\b(colour\w*|centre\w*|organis\w*|customis\w*|recognis\w*|behaviour\w*|licence\w*|catalogue\w*|grey|authoris\w*|cancelled|whilst|amongst|shall|in order to|worked out)\b~i', $text, $m)) {
        $bad[] = $name . ': ' . implode(', ', array_unique($m[0]));
    }
}
check('no British spellings or stiff phrasing', $bad === []);
foreach ($bad as $b) {
    echo "          $b\n";
}
check('the readme uses contractions', preg_match_all("~\\b(doesn't|isn't|can't|won't|you'll|it's|don't|that's|you're|there's)\\b~", $readme) >= 8);
check('no em dashes in the guide', strpos($readme, "\u{2014}") === false);

section('version and changelog');
$changelog = $texts['changelog.txt'];
check('changelog.txt leads with this version and a date', preg_match('~^(v[0-9.]+)  (\d{4}-\d\d-\d\d)$~m', $changelog, $c) === 1 && $c[1] === $version);
check('LF line endings in every shipped text file', count(array_filter($texts, static function ($t) {
    return strpos($t, "\r") !== false;
})) === 0);

section('the packaged copy');
$name = 'error_pages_' . $version;
$distDir = $ROOT . '/dist/' . $name;
if (!is_dir($distDir)) {
    echo "  --    dist/ not built yet (tools\\build_package.ps1); skipping\n";
} else {
    check('the README.md at the package root is byte-identical to the plugin copy', is_file($distDir . '/README.md') && file_get_contents($distDir . '/README.md') === $readme);
    check('the package carries the current LICENSE', is_file($distDir . '/LICENSE') && md5_file($distDir . '/LICENSE') === md5_file($ROOT . '/LICENSE'));
    $stale = [];
    $count = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($PLUGIN, FilesystemIterator::SKIP_DOTS)) as $f) {
        $count++;
        $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($PLUGIN));
        $p = $distDir . '/zc_plugins/ErrorPages/' . $version . $rel;
        if (!is_file($p) || md5_file($p) !== md5_file($f->getPathname())) {
            $stale[] = $rel;
        }
    }
    check('every plugin file in dist/ matches the source' . ($stale ? ': ' . implode(', ', array_slice($stale, 0, 4)) : ''), $stale === []);
    $packed = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($distDir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $packed[] = substr(str_replace('\\', '/', $f->getPathname()), strlen($distDir) + 1);
    }
    check('the package holds the plugin, README.md and LICENSE, and nothing else', count($packed) === $count + 2
        && count(preg_grep('~^(zc_plugins/ErrorPages/' . preg_quote($version, '~') . '/|README\.md$|LICENSE$)~', $packed)) === count($packed));
    check('no tests, tools, dotfiles or generated error pages in the package', preg_grep('~(^|/)(tests|tools|dist|\.[^/]+)(/|$)|\.shtml$|nddbc\.html|errpg-original~', $packed) === []);
    $zip = $ROOT . '/' . $name . '.zip';
    check('the release zip is in the repository root (gitignored)', is_file($zip));
    if (is_file($zip) && class_exists('ZipArchive')) {
        $z = new ZipArchive();
        $z->open($zip);
        $entries = [];
        $differs = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $entry = $z->getNameIndex($i);
            $entries[] = $entry;
            $rel = substr($entry, strlen($name) + 1);
            if (strpos($entry, $name . '/') !== 0 || !is_file($distDir . '/' . $rel) || md5($z->getFromIndex($i)) !== md5_file($distDir . '/' . $rel)) {
                $differs[] = $entry;
            }
        }
        $z->close();
        check('the zip holds exactly the dist files, byte for byte, under ' . $name . '/', count($entries) === count($packed) && $differs === []);
        check('zip paths use forward slashes (a backslash path will not unpack on Linux)', preg_grep('~\\\\~', $entries) === []);
    } elseif (is_file($zip)) {
        echo "  --    this PHP has no zip extension; the zip's contents are checked by the build script only\n";
    }
}

ep_done('readme, changelog and package are complete');
