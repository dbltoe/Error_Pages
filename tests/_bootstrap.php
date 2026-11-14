<?php
/**
 * Shared scaffolding for the Error Pages harnesses.
 *
 * check() with its argument order enforced, Zen Cart's notifier, a fake
 * database that answers by matching text in the SQL, a fake template object,
 * a throw-away store folder, and ep_child() for the code paths that end in
 * exit (the missing-page script and the report page).
 */

function ep_plugin_dir()
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }
    $found = [];
    foreach (glob(dirname(__DIR__) . '/zc_plugins/ErrorPages/v*', GLOB_ONLYDIR) as $candidate) {
        if (is_file($candidate . '/manifest.php')) {
            $found[] = str_replace('\\', '/', $candidate);
        }
    }
    if ($found === []) {
        fwrite(STDERR, "cannot locate the plugin directory\n");
        exit(2);
    }
    usort($found, static function ($a, $b) {
        return version_compare(basename($a), basename($b));
    });
    return $dir = end($found);
}

function ep_repo_root()
{
    return dirname(ep_plugin_dir(), 3);
}

$GLOBALS['ep_failures'] = 0;

function check($label, $cond)
{
    if (!is_string($label) || is_string($cond)) {
        fwrite(STDERR, "\n  ABORT check() takes (label, condition) -- arguments look reversed\n");
        exit(2);
    }
    if ($cond) {
        echo "  ok    $label\n";
    } else {
        $GLOBALS['ep_failures']++;
        echo "  FAIL  $label\n";
    }
}

function section($title)
{
    echo "\n[$title]\n";
}

function ep_done($summary)
{
    echo "\n";
    if ($GLOBALS['ep_failures'] > 0) {
        echo "FAIL: {$GLOBALS['ep_failures']} check(s) failed -- $summary\n";
        exit(1);
    }
    echo "PASS: $summary\n";
    exit(0);
}

/** Zen Cart's notifier, as far as the observer uses it. */
class base
{
    public static $attached = [];

    public function attach(&$observer, $eventIDArray)
    {
        foreach ($eventIDArray as $eventID) {
            self::$attached[$eventID][] = $observer;
        }
    }
}

class EpResult
{
    public $fields = [];
    public $EOF = true;

    public function __construct(array $rows = [])
    {
        $this->fields = $rows[0] ?? [];
        $this->EOF = ($rows === []);
    }
}

/**
 * $answers maps text found in a statement to the rows it returns; the first
 * match wins. Execute() takes core's five arguments and records the fifth
 * (the query-cache bypass) beside each statement.
 */
class EpDb
{
    public $log = [];
    public $uncached = [];
    public $answers = [];

    public function Execute($sql, $limit = null, $cache = false, $cachetime = 0, $removeFromQueryCache = false)
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        $this->log[] = $sql;
        $this->uncached[] = (bool)$removeFromQueryCache;
        foreach ($this->answers as $needle => $rows) {
            if (stripos($sql, $needle) !== false) {
                return new EpResult($rows);
            }
        }
        return new EpResult([]);
    }

    public function prepare_input($s)
    {
        return addslashes((string)$s);
    }

    public function matching($needle)
    {
        return array_values(array_filter($this->log, static function ($s) use ($needle) {
            return stripos($s, $needle) !== false;
        }));
    }
}

/** $template->get_template_dir(): the folder holding a template file. */
class EpTemplate
{
    public function get_template_dir($file, $base, $page, $type)
    {
        return $base . $type . '/';
    }
}

/**
 * A throw-away store folder (trailing slash), removed at the end of the run.
 */
function ep_temp_store($tag)
{
    $dir = str_replace('\\', '/', sys_get_temp_dir()) . '/errpg_' . $tag . '_' . getmypid() . '_' . mt_rand(1000, 9999) . '/';
    mkdir($dir, 0777, true);
    register_shutdown_function('ep_remove_dir', $dir);
    return $dir;
}

function ep_remove_dir($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

function ep_put($path, $content)
{
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }
    file_put_contents($path, $content);
}

/**
 * Define constants (the plugin's settings and the store's) that aren't
 * defined yet. A constant can't change, so a harness that needs a second
 * set of settings runs that part through ep_child().
 */
function ep_define(array $constants)
{
    foreach ($constants as $k => $v) {
        if (!defined($k)) {
            define($k, $v);
        }
    }
}

/**
 * Run PHP in a process of its own and return ['out' => text, 'status' => int].
 *
 * For code that ends in exit, and for a second set of constants. $code runs
 * after this file is loaded, so the fakes above are there. A temp script is
 * used because escapeshellarg() strips double quotes on Windows.
 */
function ep_child($code)
{
    $script = tempnam(sys_get_temp_dir(), 'ep');
    file_put_contents($script, '<?php require ' . var_export(str_replace('\\', '/', __FILE__), true) . ";\n" . $code);
    $out = [];
    $status = 1;
    exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=E_ALL -d display_errors=1 ' . escapeshellarg($script) . ' 2>&1', $out, $status);
    unlink($script);
    return ['out' => implode("\n", $out), 'status' => $status];
}

/** No PHP notice, warning or fatal in a child's output. */
function ep_quiet($text)
{
    return preg_match('~^(PHP )?(Warning|Deprecated|Notice|Fatal error|Parse error)~m', $text) === 0;
}
