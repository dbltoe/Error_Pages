<?php
/**
 * Error Pages -- keeps the generated files in step with the store.
 *
 * On every storefront page view it compares a fingerprint of the settings,
 * the store name and the template with the one saved at the last build. That
 * is a handful of constants and a few file checks. Only when they differ does
 * it write 404.shtml, 503.shtml and nddbc.html again, at the end of that page.
 * So a saved setting, a renamed store or a new logo reaches the pages on the
 * next page view, with no cron job and no request from the server to itself.
 *
 * The logo is taken from the header the store actually sent: on a page view
 * that is going to rebuild, the page's own output is read back and the logo
 * image is found in it. That follows whatever the template does (a .png, .jpg,
 * .webp or .svg, a renamed file, a logo typed straight into the header
 * template, a template with its own logo setting). The language file's
 * HEADER_LOGO_IMAGE is only the fallback, because an edited header leaves that
 * setting, and the old file, behind.
 *
 * Auto-discovered by Zen Cart (auto.<name>.php => zcObserver<Name>); it must
 * not also be listed in an auto_loader.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('ErrorPagesCore', false)) {
    require_once dirname(__DIR__, 4) . '/shared/ErrorPagesCore.php';
}

class zcObserverErrorPages extends base
{
    /** @var string the fingerprint this request computed */
    protected $fingerprint = '';

    /** @var bool */
    protected $done = false;

    /** @var int the output-buffer level of this class's own buffer, 0 when it has none */
    protected $bufferLevel = 0;

    public function __construct()
    {
        // Not installed (no settings rows) or nothing to do.
        if (!defined('ERRPG_STATUS') || !defined('ERRPG_BUILD_HASH') || !defined('DIR_FS_CATALOG')) {
            return;
        }
        $this->fingerprint = ErrorPagesCore::fingerprint([
            'template' => defined('DIR_WS_TEMPLATE') ? DIR_WS_TEMPLATE : '',
            'logo' => defined('HEADER_LOGO_IMAGE') ? HEADER_LOGO_IMAGE : '',
            'header' => self::headerTemplateTime(),
        ]);
        if ($this->fingerprint === ERRPG_BUILD_HASH) {
            // Up to date, unless a wanted file has gone missing and the last
            // build didn't already fail to write it (no retry on every view).
            $info = json_decode(ErrorPagesCore::get('ERRPG_BUILD_INFO'), true);
            if (!ErrorPagesCore::fileMissing(DIR_FS_CATALOG) || !empty($info['errors'])) {
                return;
            }
        }
        // Only an ordinary page view can rebuild: it is the one that draws the header.
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $script = isset($_SERVER['SCRIPT_NAME']) ? basename($_SERVER['SCRIPT_NAME']) : 'index.php';
        $page = (isset($_GET['main_page']) && is_string($_GET['main_page'])) ? $_GET['main_page'] : '';
        // Not a file download either: its output is the file, and must not be held in memory.
        if ($method !== 'GET' || $script !== 'index.php' || $page === 'download') {
            return;
        }
        $this->attach($this, ['NOTIFY_FOOTER_END']);
        // A template that never fires the footer notifier still gets its pages built.
        register_shutdown_function([$this, 'atShutdown']);
        // Read the page back at the end, to find the logo it really shows.
        if (ErrorPagesCore::get('ERRPG_LOGO') === '' && ob_start()) {
            $this->bufferLevel = ob_get_level();
        }
    }

    public function update(&$class, $eventID)
    {
        $this->finish();
    }

    public function atShutdown()
    {
        if ($this->done || !function_exists('http_response_code') || http_response_code() !== 200) {
            return;
        }
        $this->finish();
    }

    protected function finish()
    {
        if ($this->done) {
            return;
        }
        $this->done = true;

        $html = '';
        if ($this->bufferLevel > 0 && ob_get_level() === $this->bufferLevel) {
            $html = (string)ob_get_contents();
            ob_end_flush();
        }
        $this->bufferLevel = 0;

        $logo = self::customLogo();
        if ($logo === null && $html !== '') {
            $logo = self::logoFromHtml($html);
        }
        if ($logo === null) {
            // A pop-up window, or a page with its header switched off, shows
            // no logo to read. Leave the build to the next ordinary page.
            $page = isset($GLOBALS['current_page_base']) ? (string)$GLOBALS['current_page_base'] : '';
            if (strpos($page, 'popup') === 0 || !empty($GLOBALS['flag_disable_header'])) {
                return;
            }
            $logo = self::logoFromLanguageFile();
        }
        $this->rebuild($logo);
    }

    /**
     * @param array $logo logo_url, logo_width, logo_height
     */
    protected function rebuild(array $logo)
    {
        global $db;

        $result = ErrorPagesCore::build(DIR_FS_CATALOG, array_merge($this->context(), $logo));
        $errors = [];
        foreach ($result as $name => $state) {
            if (strpos($state, 'error') === 0) {
                $errors[] = $name . ': ' . substr($state, 7);
            }
        }
        ErrorPagesCore::store($db, 'ERRPG_BUILD_INFO', json_encode([
            'time' => date('Y-m-d H:i:s'),
            'files' => $result,
            'errors' => $errors,
            'logo' => $logo,
        ]));
        // Saved even after an error, so an unwritable folder isn't retried on every page view.
        ErrorPagesCore::store($db, 'ERRPG_BUILD_HASH', $this->fingerprint);
    }

    /**
     * What only the storefront knows, besides the logo: the search page.
     *
     * @return array
     */
    protected function context()
    {
        return [
            'store_name' => defined('STORE_NAME') ? STORE_NAME : '',
            'home_url' => DIR_WS_CATALOG,
            'search_action' => DIR_WS_CATALOG . 'index.php',
            'search_page' => defined('FILENAME_SEARCH_RESULT') ? FILENAME_SEARCH_RESULT
                : (defined('FILENAME_ADVANCED_SEARCH_RESULT') ? FILENAME_ADVANCED_SEARCH_RESULT : 'advanced_search_result'),
            'report_action' => DIR_WS_CATALOG . 'index.php?main_page=' . ErrorPagesCore::REPORT_PAGE,
        ];
    }

    /**
     * The logo the pages were last built with (the report's thank-you page
     * shows the same one).
     *
     * @return array logo_url, logo_width, logo_height
     */
    public static function logo()
    {
        $custom = self::customLogo();
        if ($custom !== null) {
            return $custom;
        }
        $info = json_decode(ErrorPagesCore::get('ERRPG_BUILD_INFO'), true);
        if (is_array($info) && isset($info['logo']['logo_url'])) {
            return [
                'logo_url' => (string)$info['logo']['logo_url'],
                'logo_width' => isset($info['logo']['logo_width']) ? (int)$info['logo']['logo_width'] : 0,
                'logo_height' => isset($info['logo']['logo_height']) ? (int)$info['logo']['logo_height'] : 0,
            ];
        }

        return self::logoFromLanguageFile();
    }

    /**
     * When the active template's header file was last changed, so an edited
     * header (a new logo typed into it) rebuilds the pages. 0 when unknown.
     *
     * @return int
     */
    protected static function headerTemplateTime()
    {
        if (!isset($GLOBALS['template']) || !is_object($GLOBALS['template']) || !defined('DIR_WS_TEMPLATE')) {
            return 0;
        }
        $page = $GLOBALS['current_page_base'] ?? 'index';
        $file = rtrim($GLOBALS['template']->get_template_dir('tpl_header.php', DIR_WS_TEMPLATE, $page, 'common'), '/') . '/tpl_header.php';
        foreach ([$file, DIR_FS_CATALOG . $file] as $path) {
            if (is_file($path)) {
                return (int)filemtime($path);
            }
        }

        return 0;
    }

    /**
     * The logo named in the settings, or null when the setting is empty.
     *
     * @return array|null
     */
    protected static function customLogo()
    {
        $custom = trim(ErrorPagesCore::get('ERRPG_LOGO'));
        if ($custom === '') {
            return null;
        }
        $logo = self::resolve($custom, 0, 0);

        return ($logo !== null) ? $logo : ['logo_url' => '', 'logo_width' => 0, 'logo_height' => 0];
    }

    /**
     * Find the header logo in a page the store just produced: the first
     * image that is, or sits inside, an element whose id or class names it a
     * logo. Null when the page shows none this can use.
     *
     * @param string $html
     * @return array|null
     */
    public static function logoFromHtml($html)
    {
        $html = substr((string)$html, 0, 200000);
        if (!preg_match_all('/<([a-z][a-z0-9]*)\b([^>]*)>/i', $html, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return null;
        }
        foreach ($tags as $tag) {
            $name = strtolower($tag[1][0]);
            if (in_array($name, ['html', 'body', 'link', 'script', 'style', 'meta', 'form', 'input'], true)) {
                continue;
            }
            if (!preg_match_all('/(?<![-\w])(?:id|class)\s*=\s*(["\'])(.*?)\1/is', $tag[2][0], $attributes)) {
                continue;
            }
            $named = false;
            foreach (preg_split('/\s+/', implode(' ', $attributes[2])) as $token) {
                // "logo", "site-logo", "logoWrapper" and the like; never "logoff" or "logout".
                if (stripos($token, 'logo') !== false && !preg_match('/logo(?:ff|ut)/i', $token)) {
                    $named = true;
                    break;
                }
            }
            if (!$named) {
                continue;
            }
            $image = $tag[0][0];
            if ($name !== 'img') {
                if (!preg_match('/<img\b[^>]*>/i', substr($html, $tag[0][1], 4000), $found)) {
                    continue;
                }
                $image = $found[0];
            }
            $logo = self::logoFromImageTag($image);
            if ($logo !== null) {
                return $logo;
            }
        }

        return null;
    }

    /**
     * @param string $image one <img ...> tag
     * @return array|null
     */
    protected static function logoFromImageTag($image)
    {
        $source = '';
        // A lazy-loading template keeps the real address in data-src.
        foreach (['/(?<![-\w])data-src\s*=\s*(["\'])(.*?)\1/is', '/(?<![-\w])src\s*=\s*(["\'])(.*?)\1/is'] as $pattern) {
            if (preg_match($pattern, $image, $match) && stripos(trim($match[2]), 'data:') !== 0 && trim($match[2]) !== '') {
                $source = html_entity_decode(trim($match[2]), ENT_QUOTES, 'UTF-8');
                break;
            }
        }
        if ($source === '') {
            return null;
        }
        $width = preg_match('/(?<![-\w])width\s*=\s*["\']?(\d+)["\']?(?![\d%.])/i', $image, $match) ? (int)$match[1] : 0;
        $height = preg_match('/(?<![-\w])height\s*=\s*["\']?(\d+)["\']?(?![\d%.])/i', $image, $match) ? (int)$match[1] : 0;

        return self::resolve($source, $width, $height);
    }

    /**
     * Turn an image address as a template writes it into one that works from
     * any page of the site, and make sure a local file is really there.
     *
     * @param string $source relative, root-relative or full address
     * @param int $width 0 when not known
     * @param int $height 0 when not known
     * @return array|null null when it is a local file that doesn't exist
     */
    protected static function resolve($source, $width, $height)
    {
        $source = str_replace('\\', '/', trim((string)$source));
        if (strpos($source, '//') === 0) {
            $source = 'https:' . $source;
        }
        if (preg_match('~^https?://~i', $source)) {
            $host = strtolower(preg_replace('/^www\./i', '', (string)parse_url($source, PHP_URL_HOST)));
            if ($host !== ErrorPagesCore::storeHost()) {
                // An image kept on another host (a CDN): use it as it is.
                return ['logo_url' => $source, 'logo_width' => (int)$width, 'logo_height' => (int)$height];
            }
            $query = (string)parse_url($source, PHP_URL_QUERY);
            $source = (string)parse_url($source, PHP_URL_PATH) . ($query !== '' ? '?' . $query : '');
        }
        if (strpos($source, '/') !== 0) {
            // Zen Cart pages carry a <base> of the store folder.
            $source = DIR_WS_CATALOG . $source;
        }
        $path = rawurldecode((string)strtok($source, '?'));
        if (strpos($path, '..') !== false || strpos($path, DIR_WS_CATALOG) !== 0) {
            return null;
        }
        $file = DIR_FS_CATALOG . substr($path, strlen(DIR_WS_CATALOG));
        if (!is_file($file)) {
            return null;
        }
        if ((int)$width <= 0 || (int)$height <= 0) {
            $size = @getimagesize($file);
            $width = is_array($size) ? (int)$size[0] : 0;
            $height = is_array($size) ? (int)$size[1] : 0;
        }

        return ['logo_url' => $source, 'logo_width' => (int)$width, 'logo_height' => (int)$height];
    }

    /**
     * The fallback: the active template's HEADER_LOGO_IMAGE, when that file
     * exists. Otherwise no logo, and the pages show the store's name.
     *
     * @return array logo_url, logo_width, logo_height
     */
    protected static function logoFromLanguageFile()
    {
        $none = ['logo_url' => '', 'logo_width' => 0, 'logo_height' => 0];
        if (!defined('HEADER_LOGO_IMAGE') || HEADER_LOGO_IMAGE === '' || !isset($GLOBALS['template'])
            || !is_object($GLOBALS['template']) || !defined('DIR_WS_TEMPLATE')) {
            return $none;
        }
        $page = $GLOBALS['current_page_base'] ?? 'index';
        $relative = rtrim($GLOBALS['template']->get_template_dir(HEADER_LOGO_IMAGE, DIR_WS_TEMPLATE, $page, 'images'), '/')
            . '/' . HEADER_LOGO_IMAGE;
        $logo = self::resolve($relative, 0, 0);

        return ($logo !== null) ? $logo : $none;
    }
}
