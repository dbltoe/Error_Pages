<?php
/**
 * Error Pages -- settings, the page renderer, the file writer and the report log.
 *
 * One plain class with no Zen Cart dependency beyond the constants and the
 * $db object handed to it, so the storefront observer, the early missing-page
 * script, the report page, the admin page and the installer all share it.
 *
 * Source must parse on PHP 7.4 (Zen Cart 1.5.8) and stay clean on PHP 8.5.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!class_exists('ErrorPagesCore', false)) {
    class ErrorPagesCore
    {
        public const VERSION = '1.0.0';

        /** Written near the top of every file this plugin generates; how it knows a file is its own. */
        public const MARKER = '<!-- error-pages-plugin: generated file, rebuilt from Admin > Tools > Error Pages -->';

        /** A file that was there before the plugin is kept beside it under this suffix and put back on uninstall. */
        public const BACKUP_SUFFIX = '.errpg-original';

        public const REPORT_PAGE = 'errpg_report';

        public const MAX_REPORT_ROWS = 2000;

        public const MAX_EMAILS_PER_HOUR = 10;

        /**
         * The files written into the store's root folder.
         *
         * @return array
         */
        public static function files()
        {
            return ['404' => '404.shtml', '503' => '503.shtml', 'nddbc' => 'nddbc.html'];
        }

        /**
         * Every setting, with its default. BUILD_* are the plugin's own bookkeeping.
         *
         * @return array
         */
        public static function defaults()
        {
            return [
                'ERRPG_STATUS' => 'true',
                'ERRPG_404_ENABLE' => 'true',
                'ERRPG_503_ENABLE' => 'true',
                'ERRPG_NDDBC_ENABLE' => 'true',
                'ERRPG_CORE_404' => 'true',
                'ERRPG_404_SIGN' => 'Page Not Found',
                'ERRPG_404_HEADING' => "We're sorry, we can't find the page you asked for.",
                'ERRPG_404_REASONS' => "The page was moved or renamed.\nThe product is no longer sold.\nThe link you followed is out of date.\nThe address was typed incorrectly.",
                'ERRPG_404_SEARCH_STORE' => 'true',
                'ERRPG_404_SEARCH_GOOGLE' => 'true',
                'ERRPG_404_REPORT' => 'true',
                'ERRPG_REPORT_EMAIL' => '',
                'ERRPG_503_SIGN' => 'Be Right Back',
                'ERRPG_503_HEADING' => "We're sorry, the store is unavailable right now.",
                'ERRPG_503_TEXT' => 'This is usually brief. Please try again in a few minutes.',
                'ERRPG_503_CONTACT' => '',
                'ERRPG_LOGO' => '',
                'ERRPG_COLOR_BG' => '#f4f1ea',
                'ERRPG_COLOR_TEXT' => '#1f2328',
                'ERRPG_COLOR_PANE' => '#ffffff',
                'ERRPG_COLOR_FRAME' => '#343c3f',
                'ERRPG_COLOR_ACCENT' => '#8a2c0d',
                'ERRPG_COLOR_BUTTON_BG' => '#343c3f',
                'ERRPG_COLOR_BUTTON_TEXT' => '#ffffff',
                'ERRPG_BUILD_HASH' => '',
                'ERRPG_BUILD_INFO' => '',
            ];
        }

        /**
         * A setting's current value: the configuration constant, or the default
         * when the constant isn't there (plugin not installed yet, CLI).
         *
         * @param string $key
         * @return string
         */
        public static function get($key)
        {
            if (defined($key)) {
                return (string)constant($key);
            }
            $defaults = self::defaults();

            return $defaults[$key] ?? '';
        }

        public static function on($key)
        {
            return self::get($key) === 'true';
        }

        /**
         * A color setting, or its default when the stored value isn't #rrggbb.
         *
         * @param string $key
         * @return string
         */
        public static function color($key)
        {
            $value = self::get($key);
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                $defaults = self::defaults();
                $value = $defaults[$key];
            }

            return strtolower($value);
        }

        /**
         * Which files the current settings ask for.
         *
         * @return array file key => bool
         */
        public static function wanted()
        {
            $on = self::on('ERRPG_STATUS');

            return [
                '404' => $on && self::on('ERRPG_404_ENABLE'),
                '503' => $on && self::on('ERRPG_503_ENABLE'),
                'nddbc' => $on && self::on('ERRPG_503_ENABLE') && self::on('ERRPG_NDDBC_ENABLE'),
            ];
        }

        /**
         * A fingerprint of everything the generated files depend on. The
         * storefront observer compares it with the stored one on each page
         * view and rebuilds only when they differ.
         *
         * @param array $extra values only the caller knows (template folder, logo name)
         * @return string
         */
        public static function fingerprint(array $extra = [])
        {
            $parts = ['v' => self::VERSION, 'extra' => $extra];
            foreach (self::defaults() as $key => $unused) {
                if (strpos($key, 'ERRPG_BUILD_') === 0) {
                    continue;
                }
                $parts[$key] = self::get($key);
            }
            foreach (['STORE_NAME', 'DIR_WS_CATALOG', 'HTTP_SERVER'] as $constant) {
                $parts[$constant] = defined($constant) ? (string)constant($constant) : '';
            }

            return md5(json_encode($parts));
        }

        /**
         * True when a file the settings ask for isn't in $dir (deleted by
         * hand, or a restored backup of the site without it).
         *
         * @param string $dir with trailing slash
         * @return bool
         */
        public static function fileMissing($dir)
        {
            $wanted = self::wanted();
            foreach (self::files() as $fileKey => $name) {
                if ($wanted[$fileKey] && !is_file($dir . $name)) {
                    return true;
                }
            }

            return false;
        }

        public static function h($text)
        {
            return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
        }

        /**
         * The store's host name without a leading "www.", for the Google site search.
         *
         * @return string
         */
        public static function storeHost()
        {
            $host = defined('HTTP_SERVER') ? (string)parse_url(HTTP_SERVER, PHP_URL_HOST) : '';

            return strtolower(preg_replace('/^www\./i', '', $host));
        }

        /**
         * Build one complete, self-contained page.
         *
         * $ctx keys: store_name, home_url, logo_url, logo_width, logo_height,
         * search_action, search_page, report_action, host. Everything else
         * comes from the settings.
         *
         * @param string $type '404', '503' or 'thanks'
         * @param array $ctx
         * @return string
         */
        public static function render($type, array $ctx)
        {
            $ctx = array_merge([
                'store_name' => defined('STORE_NAME') ? STORE_NAME : '',
                'home_url' => defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/',
                'logo_url' => '',
                'logo_width' => 0,
                'logo_height' => 0,
                'search_action' => (defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/') . 'index.php',
                'search_page' => 'search_result',
                'report_action' => (defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/') . 'index.php?main_page=' . self::REPORT_PAGE,
                'host' => self::storeHost(),
            ], $ctx);

            $is503 = ($type === '503');
            $isThanks = ($type === 'thanks');
            $code = $is503 ? '503' : '404';
            $signLine = $is503 ? self::get('ERRPG_503_SIGN') : self::get('ERRPG_404_SIGN');
            if ($isThanks) {
                $heading = 'Thank you. We have been told about the missing page.';
                $title = 'Thank You';
            } elseif ($is503) {
                $heading = self::get('ERRPG_503_HEADING');
                $title = 'Temporarily Unavailable';
            } else {
                $heading = self::get('ERRPG_404_HEADING');
                $title = 'Page Not Found';
            }
            // Zen Cart keeps the store name HTML-encoded ("A &amp; B"); decode it once so it isn't escaped twice.
            $store = html_entity_decode((string)$ctx['store_name'], ENT_QUOTES, 'UTF-8');
            $home = self::h($ctx['home_url']);

            $out = "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n" . self::MARKER . "\n"
                . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
                . '<meta name="robots" content="noindex">' . "\n"
                . '<title>' . self::h($title . ($store !== '' ? ' - ' . $store : '')) . "</title>\n"
                . '<style>' . self::css() . "</style>\n</head>\n<body>\n<main class=\"ep\">\n";

            // Logo, or the store's name when there is no logo to show.
            if ($ctx['logo_url'] !== '') {
                $size = ((int)$ctx['logo_width'] > 0 && (int)$ctx['logo_height'] > 0)
                    ? ' width="' . (int)$ctx['logo_width'] . '" height="' . (int)$ctx['logo_height'] . '"' : '';
                $out .= '<a class="ep-logo" href="' . $home . '"><img src="' . self::h($ctx['logo_url']) . '" alt="'
                    . self::h($store !== '' ? $store : 'Home') . '"' . $size . "></a>\n";
            } elseif ($store !== '') {
                $out .= '<a class="ep-logo ep-name" href="' . $home . '">' . self::h($store) . "</a>\n";
            }

            $out .= self::sign($code, $signLine) . "\n";
            $out .= '<h1>' . self::h($heading) . "</h1>\n";

            if ($isThanks) {
                $out .= '<div class="ep-actions"><a class="ep-btn" href="' . $home . '">Return To Home Page</a></div>' . "\n";
            } elseif ($is503) {
                foreach (['ERRPG_503_TEXT', 'ERRPG_503_CONTACT'] as $key) {
                    if (trim(self::get($key)) !== '') {
                        $out .= '<p>' . nl2br(self::h(trim(self::get($key)))) . "</p>\n";
                    }
                }
                // An empty href is the address being asked for, so this simply asks again.
                $out .= '<div class="ep-actions"><a class="ep-btn" href="">Try Again</a></div>' . "\n";
            } else {
                $out .= self::body404($ctx);
            }

            $out .= "</main>\n";
            if (!$is503 && !$isThanks) {
                $out .= '<script>' . self::js() . "</script>\n";
            }

            return $out . "</body>\n</html>\n";
        }

        /**
         * The reasons, the two searches and the buttons of the 404 page.
         *
         * @param array $ctx
         * @return string
         */
        protected static function body404(array $ctx)
        {
            $out = '';
            $reasons = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', self::get('ERRPG_404_REASONS'))), 'strlen');
            if (count($reasons) > 0) {
                $out .= "<p>This can happen when:</p>\n<ul>\n";
                foreach ($reasons as $reason) {
                    $out .= '<li>' . self::h($reason) . "</li>\n";
                }
                $out .= "</ul>\n";
            }
            // Filled in and shown by the script; stays hidden without it.
            $out .= '<p class="ep-asked" hidden>The address you asked for: <code id="ep-url"></code></p>' . "\n";

            if (self::on('ERRPG_404_SEARCH_STORE')) {
                $out .= '<form class="ep-search" method="get" action="' . self::h($ctx['search_action']) . '" role="search">'
                    . '<input type="hidden" name="main_page" value="' . self::h($ctx['search_page']) . '">'
                    . '<input type="hidden" name="search_in_description" value="1">'
                    . '<label for="ep-q1">Search Our Store</label>'
                    . '<span class="ep-row"><input class="ep-q" id="ep-q1" type="search" name="keyword" maxlength="100" required>'
                    . '<button class="ep-btn" type="submit">Search</button></span></form>' . "\n";
            }
            if (self::on('ERRPG_404_SEARCH_GOOGLE') && $ctx['host'] !== '') {
                $out .= '<form class="ep-search" method="get" action="https://www.google.com/search" role="search">'
                    . '<input type="hidden" name="as_sitesearch" value="' . self::h($ctx['host']) . '">'
                    . '<label for="ep-q2">Search This Site With Google</label>'
                    . '<span class="ep-row"><input class="ep-q" id="ep-q2" type="search" name="q" maxlength="100" required>'
                    . '<button class="ep-btn" type="submit">Search Google</button></span></form>' . "\n";
            }

            $out .= '<div class="ep-actions"><a class="ep-btn" href="' . self::h($ctx['home_url']) . '">Return To Home Page</a>';
            if (self::on('ERRPG_404_REPORT')) {
                // The middle field is a trap for form-filling bots: people never see it.
                $out .= '<form method="post" action="' . self::h($ctx['report_action']) . '">'
                    . '<input type="hidden" name="errpg_url" id="ep-url-field" value="">'
                    . '<input type="hidden" name="errpg_ref" id="ep-ref-field" value="">'
                    . '<span class="ep-hp" aria-hidden="true"><label for="ep-hp">Leave this empty</label>'
                    . '<input type="text" name="errpg_website" id="ep-hp" tabindex="-1" autocomplete="off"></span>'
                    . '<button class="ep-btn ep-btn-alt" type="submit">Report This Error</button></form>';
            }

            return $out . "</div>\n";
        }

        /**
         * The hanging sign, drawn as inline SVG so it needs no script, font or image.
         *
         * @param string $code
         * @param string $line
         * @return string
         */
        protected static function sign($code, $line)
        {
            $line = trim((string)$line);
            if (function_exists('mb_substr')) {
                $line = mb_substr($line, 0, 40, 'UTF-8');
            } else {
                $line = substr($line, 0, 40);
            }
            // Long lines are squeezed to the pane's width rather than cut off.
            $fit = (strlen($line) > 20) ? ' textLength="264" lengthAdjust="spacingAndGlyphs"' : '';

            return '<svg class="ep-sign" viewBox="0 0 320 250" role="img" aria-label="' . self::h($code . ' ' . $line) . '">'
                . '<g class="ep-swing">'
                . '<line class="ep-f" x1="160" y1="26" x2="44" y2="88"/><line class="ep-f" x1="160" y1="26" x2="276" y2="88"/>'
                . '<circle class="ep-f" cx="160" cy="16" r="10"/>'
                . '<rect class="ep-p" x="10" y="84" width="300" height="158" rx="6"/>'
                . '<text class="ep-c" x="160" y="170" text-anchor="middle">' . self::h($code) . '</text>'
                . ($line !== '' ? '<text class="ep-l" x="160" y="212" text-anchor="middle"' . $fit . '>' . self::h($line) . '</text>' : '')
                . '</g></svg>';
        }

        protected static function css()
        {
            return ':root{--bg:' . self::color('ERRPG_COLOR_BG') . ';--tx:' . self::color('ERRPG_COLOR_TEXT')
                . ';--pane:' . self::color('ERRPG_COLOR_PANE') . ';--frame:' . self::color('ERRPG_COLOR_FRAME')
                . ';--accent:' . self::color('ERRPG_COLOR_ACCENT') . ';--bb:' . self::color('ERRPG_COLOR_BUTTON_BG')
                . ';--bt:' . self::color('ERRPG_COLOR_BUTTON_TEXT') . '}'
                . '*{box-sizing:border-box}'
                . 'html{-webkit-text-size-adjust:100%}'
                . 'body{margin:0;background:var(--bg);color:var(--tx);font:18px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}'
                . '.ep{max-width:640px;margin:0 auto;padding:32px 20px 56px}'
                . '.ep-logo{display:block;text-align:center;margin:0 0 20px;color:var(--tx)}'
                . '.ep-logo img{max-width:100%;height:auto;max-height:140px;width:auto;border:0}'
                . '.ep-name{font-size:28px;font-weight:700;line-height:1.3;text-decoration:none}'
                . '.ep-sign{display:block;width:100%;max-width:320px;height:auto;margin:0 auto 28px;overflow:visible}'
                . '.ep-swing{transform-box:view-box;transform-origin:160px 16px;animation:ep-swing 1.8s ease-out 1}'
                . '.ep-f{fill:none;stroke:var(--frame);stroke-width:7;stroke-linecap:round}'
                . '.ep-p{fill:var(--pane);stroke:var(--frame);stroke-width:12}'
                . '.ep-c{fill:var(--accent);font-size:78px;font-weight:700;letter-spacing:-2px}'
                . '.ep-l{fill:var(--accent);font-size:22px;font-weight:600}'
                . '@keyframes ep-swing{0%{transform:rotate(-14deg)}30%{transform:rotate(8deg)}55%{transform:rotate(-5deg)}78%{transform:rotate(2deg)}100%{transform:rotate(0)}}'
                . '@media (prefers-reduced-motion:reduce){.ep-swing{animation:none}}'
                . 'h1{font-size:28px;line-height:1.3;margin:0 0 20px;font-weight:700}'
                . 'p{margin:0 0 12px}'
                . 'ul{margin:0 0 20px;padding-left:24px}'
                . 'li{margin:0 0 4px}'
                . 'code{font-family:ui-monospace,Consolas,monospace;font-size:16px;word-break:break-all}'
                . '.ep-asked{margin:0 0 24px}'
                . '.ep-search{margin:0 0 20px}'
                . '.ep-search label{display:block;font-weight:600;margin:0 0 6px}'
                . '.ep-row{display:flex;gap:8px}'
                . '.ep-q{flex:1 1 auto;min-width:0;font:inherit;color:#1f2328;background:#fff;border:2px solid var(--frame);border-radius:6px;padding:8px 12px}'
                . '.ep-btn{display:inline-block;font:inherit;font-weight:600;line-height:1.4;color:var(--bt);background:var(--bb);border:2px solid var(--bb);border-radius:6px;padding:8px 18px;text-decoration:none;cursor:pointer;white-space:nowrap}'
                . '.ep-btn-alt{color:var(--tx);background:transparent;border-color:var(--tx)}'
                . '.ep-btn:hover,.ep-btn:focus{text-decoration:underline}'
                . '.ep-btn:focus-visible,.ep-q:focus-visible,.ep-logo:focus-visible{outline:3px solid var(--tx);outline-offset:3px}'
                . '.ep-actions{display:flex;flex-wrap:wrap;gap:12px;margin:28px 0 0}'
                . '.ep-actions form{margin:0}'
                . '.ep-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}'
                . '@media (max-width:480px){body{font-size:17px}h1{font-size:24px}.ep-row{flex-direction:column}.ep-actions .ep-btn,.ep-actions form{width:100%;text-align:center}}';
        }

        /**
         * Shows the address that was asked for, hands it to the report form and
         * offers the words in it as a first search. The page works without it.
         */
        protected static function js()
        {
            return '(function(){var d=document,l=window.location,e=d.getElementById("ep-url-field");if(e){e.value=l.href;}'
                . 'e=d.getElementById("ep-ref-field");if(e){e.value=d.referrer||"";}'
                . 'e=d.getElementById("ep-url");if(e){e.textContent=l.pathname+l.search;e.parentNode.hidden=false;}'
                . 'var s=l.pathname,m=/[?&](?:keyword|q|main_page)=([^&]+)/.exec(l.search);'
                . 'try{s=decodeURIComponent(m?m[1].replace(/\\+/g," "):s);}catch(x){}'
                . 's=s.replace(/\\/+$/,"").split("/").pop()||"";'
                . 's=s.replace(/\\.[a-z0-9]{2,5}$/i,"").replace(/-(?:p|c|m|a|pi|pr|pri|ezp)-[\\d_]+$/i,"")'
                . '.replace(/[^A-Za-z0-9\\u00C0-\\uFFFF]+/g," ").replace(/\\b\\d+\\b/g," ").replace(/\\s+/g," ").replace(/^ | $/g,"");'
                . 'if(/^(index|page not found|main page)$/i.test(s)){s="";}'
                . 'if(s){var q=d.querySelectorAll(".ep-q");for(var i=0;i<q.length;i++){if(!q[i].value){q[i].value=s;}}}'
                . '})();';
        }

        /**
         * True when the file exists and was generated by this plugin.
         *
         * @param string $path
         * @return bool
         */
        public static function isOurs($path)
        {
            if (!is_file($path)) {
                return false;
            }
            $head = (string)@file_get_contents($path, false, null, 0, 1024);

            return strpos($head, self::MARKER) !== false;
        }

        /**
         * Bring the files in $dir to the wanted state.
         *
         * $pages maps a file key to the HTML to write, or null to take the
         * plugin's file away (and put back whatever was there before it).
         * A file the plugin didn't make is copied aside once before it is
         * replaced, and is never deleted.
         *
         * @param string $dir with trailing slash
         * @param array $pages
         * @return array file name => 'written' | 'removed' | 'restored' | 'unchanged' | 'error: ...'
         */
        public static function sync($dir, array $pages)
        {
            $result = [];
            $names = self::files();
            foreach ($pages as $fileKey => $html) {
                if (!isset($names[$fileKey])) {
                    continue;
                }
                $name = $names[$fileKey];
                $path = $dir . $name;
                $backup = $path . self::BACKUP_SUFFIX;

                if ($html === null) {
                    if (self::isOurs($path)) {
                        if (!@unlink($path)) {
                            $result[$name] = 'error: could not remove';
                            continue;
                        }
                        if (is_file($backup)) {
                            $result[$name] = @rename($backup, $path) ? 'restored' : 'error: could not restore the original';
                        } else {
                            $result[$name] = 'removed';
                        }
                    } else {
                        $result[$name] = 'unchanged';
                    }
                    continue;
                }

                if (is_file($path) && !self::isOurs($path) && !is_file($backup) && !@copy($path, $backup)) {
                    $result[$name] = 'error: could not keep a copy of the existing file';
                    continue;
                }
                $temp = $path . '.errpg-tmp';
                if (@file_put_contents($temp, $html) === false) {
                    $result[$name] = 'error: the store folder is not writable';
                    continue;
                }
                if (!@rename($temp, $path)) {
                    // Windows refuses to rename over an open file; fall back to a plain write.
                    @unlink($temp);
                    if (@file_put_contents($path, $html) === false) {
                        $result[$name] = 'error: could not write';
                        continue;
                    }
                }
                $result[$name] = 'written';
            }

            return $result;
        }

        /**
         * Take every generated file away and put the originals back (uninstall).
         *
         * @param string $dir with trailing slash
         * @return array
         */
        public static function removeAll($dir)
        {
            return self::sync($dir, ['404' => null, '503' => null, 'nddbc' => null]);
        }

        /**
         * Render and write whatever the settings ask for.
         *
         * @param string $dir with trailing slash
         * @param array $ctx see render()
         * @return array see sync()
         */
        public static function build($dir, array $ctx)
        {
            $wanted = self::wanted();
            $page503 = ($wanted['503'] || $wanted['nddbc']) ? self::render('503', $ctx) : null;

            return self::sync($dir, [
                '404' => $wanted['404'] ? self::render('404', $ctx) : null,
                '503' => $wanted['503'] ? $page503 : null,
                'nddbc' => $wanted['nddbc'] ? $page503 : null,
            ]);
        }

        /**
         * Save one of the plugin's own configuration values.
         *
         * @param object $db
         * @param string $key
         * @param string $value
         */
        public static function store($db, $key, $value)
        {
            $db->Execute(
                "UPDATE " . TABLE_CONFIGURATION . "
                    SET configuration_value = '" . $db->prepare_input((string)$value) . "', last_modified = now()
                  WHERE configuration_key = '" . $db->prepare_input((string)$key) . "'
                  LIMIT 1"
            );
        }

        /**
         * A reported address, cleaned: http(s), on this store's own host, at
         * most 500 characters, no control characters. '' when it isn't one.
         *
         * @param string $url
         * @param bool $sameHostOnly
         * @return string
         */
        public static function cleanUrl($url, $sameHostOnly = true)
        {
            $url = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', (string)$url));
            if ($url === '' || strlen($url) > 500) {
                return '';
            }
            $parts = parse_url($url);
            if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])
                || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
                return '';
            }
            if ($sameHostOnly) {
                $host = strtolower(preg_replace('/^www\./i', '', $parts['host']));
                if ($host !== self::storeHost()) {
                    return '';
                }
            }

            return $url;
        }

        /**
         * Log a visitor's report of a missing page.
         *
         * A repeat report of the same address only raises its count. A new
         * address is stored (up to MAX_REPORT_ROWS) and, unless more than
         * MAX_EMAILS_PER_HOUR new ones arrived in the last hour, the returned
         * array says an email is due.
         *
         * @param object $db
         * @param string $url
         * @param string $referrer
         * @return array ['stored' => bool, 'new' => bool, 'email' => bool, 'url' => string, 'referrer' => string]
         */
        public static function recordReport($db, $url, $referrer)
        {
            $none = ['stored' => false, 'new' => false, 'email' => false, 'url' => '', 'referrer' => ''];
            $url = self::cleanUrl($url);
            if ($url === '' || !defined('TABLE_ERRPG_REPORTS')) {
                return $none;
            }
            // A report of the report page itself or of a page that is plainly there says nothing.
            if (strpos($url, 'main_page=' . self::REPORT_PAGE) !== false) {
                return $none;
            }
            $referrer = self::cleanUrl($referrer, false);
            $hash = md5($url);

            // The fifth argument skips the storefront's per-request query cache.
            $found = $db->Execute(
                "SELECT report_id FROM " . TABLE_ERRPG_REPORTS . " WHERE url_hash = '" . $hash . "' LIMIT 1",
                null,
                false,
                0,
                true
            );
            if (!$found->EOF) {
                $db->Execute(
                    "UPDATE " . TABLE_ERRPG_REPORTS . "
                        SET reports = reports + 1, last_reported = now()
                      WHERE report_id = " . (int)$found->fields['report_id'] . " LIMIT 1"
                );

                return ['stored' => true, 'new' => false, 'email' => false, 'url' => $url, 'referrer' => $referrer];
            }

            $count = $db->Execute(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN first_reported > DATE_SUB(now(), INTERVAL 1 HOUR) THEN 1 ELSE 0 END) AS recent
                   FROM " . TABLE_ERRPG_REPORTS,
                null,
                false,
                0,
                true
            );
            if ((int)$count->fields['total'] >= self::MAX_REPORT_ROWS) {
                return $none;
            }
            $db->Execute(
                "INSERT INTO " . TABLE_ERRPG_REPORTS . " (url, url_hash, referrer, reports, first_reported, last_reported)
                 VALUES ('" . $db->prepare_input($url) . "', '" . $hash . "', '" . $db->prepare_input($referrer) . "', 1, now(), now())"
            );

            return [
                'stored' => true,
                'new' => true,
                'email' => ((int)$count->fields['recent'] < self::MAX_EMAILS_PER_HOUR),
                'url' => $url,
                'referrer' => $referrer,
            ];
        }
    }
}
