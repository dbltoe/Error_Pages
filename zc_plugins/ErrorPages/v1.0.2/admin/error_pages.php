<?php
/**
 * Error Pages -- the admin page (Tools > Error Pages).
 *
 *   (no action)     status of the three files, the settings form, the reports
 *   save            POST: store the settings and ask for a rebuild
 *   rebuild         POST: ask for a rebuild
 *   delete_report   POST: remove one report (id)
 *   clear_reports   POST: remove every report
 *
 * Every POST carries Zen Cart's securityToken (checked by core). The pages
 * themselves are written by the storefront observer, which knows the template
 * and the logo; this page clears the saved fingerprint and then has the
 * admin's own browser load one storefront page, so nothing waits on a visitor
 * and the server never calls itself.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */
require 'includes/application_top.php';

if (!class_exists('ErrorPagesCore', false)) {
    require_once dirname(__DIR__) . '/shared/ErrorPagesCore.php';
}

$errpgAction = isset($_GET['action']) ? (string)$_GET['action'] : '';
$errpgIsPost = (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST');
$errpgSelf = str_replace('&amp;', '&', zen_href_link(FILENAME_ERROR_PAGES));

// What the form may change, and how each value is checked.
$errpgSwitches = ['ERRPG_STATUS', 'ERRPG_404_ENABLE', 'ERRPG_503_ENABLE', 'ERRPG_NDDBC_ENABLE', 'ERRPG_CORE_404',
    'ERRPG_404_SEARCH_STORE', 'ERRPG_404_SEARCH_GOOGLE', 'ERRPG_404_REPORT'];
$errpgTexts = ['ERRPG_404_SIGN' => 40, 'ERRPG_404_HEADING' => 200, 'ERRPG_404_REASONS' => 1000, 'ERRPG_503_SIGN' => 40,
    'ERRPG_503_HEADING' => 200, 'ERRPG_503_TEXT' => 500, 'ERRPG_503_CONTACT' => 300, 'ERRPG_LOGO' => 255];
$errpgColors = [
    'ERRPG_COLOR_BG' => 'Page Background',
    'ERRPG_COLOR_TEXT' => 'Page Text',
    'ERRPG_COLOR_PANE' => 'Sign Face',
    'ERRPG_COLOR_FRAME' => 'Sign Frame',
    'ERRPG_COLOR_ACCENT' => 'Sign Lettering',
    'ERRPG_COLOR_BUTTON_BG' => 'Button',
    'ERRPG_COLOR_BUTTON_TEXT' => 'Button Text',
];

if ($errpgIsPost && $errpgAction !== '') {
    switch ($errpgAction) {
        case 'save':
            foreach ($errpgSwitches as $errpgKey) {
                $errpgField = strtolower($errpgKey);
                ErrorPagesCore::store($db, $errpgKey, (isset($_POST[$errpgField]) && $_POST[$errpgField] === 'true') ? 'true' : 'false');
            }
            foreach ($errpgTexts as $errpgKey => $errpgMax) {
                $errpgField = strtolower($errpgKey);
                $errpgValue = (isset($_POST[$errpgField]) && is_string($_POST[$errpgField])) ? $_POST[$errpgField] : '';
                // Plain text only: the pages escape it, so tags would just show as typed.
                $errpgValue = trim(strip_tags(str_replace(["\r\n", "\r"], "\n", $errpgValue)));
                if ($errpgKey !== 'ERRPG_404_REASONS' && $errpgKey !== 'ERRPG_503_TEXT' && $errpgKey !== 'ERRPG_503_CONTACT') {
                    $errpgValue = str_replace("\n", ' ', $errpgValue);
                }
                $errpgValue = function_exists('mb_substr') ? mb_substr($errpgValue, 0, $errpgMax, 'UTF-8') : substr($errpgValue, 0, $errpgMax);
                ErrorPagesCore::store($db, $errpgKey, $errpgValue);
            }
            $errpgBad = [];
            foreach ($errpgColors as $errpgKey => $errpgLabel) {
                $errpgField = strtolower($errpgKey);
                $errpgValue = (isset($_POST[$errpgField]) && is_string($_POST[$errpgField])) ? trim($_POST[$errpgField]) : '';
                if (preg_match('/^#[0-9a-fA-F]{6}$/', $errpgValue)) {
                    ErrorPagesCore::store($db, $errpgKey, strtolower($errpgValue));
                } else {
                    $errpgBad[] = $errpgLabel;
                }
            }
            if (count($errpgBad) > 0) {
                $messageStack->add_session(sprintf(ERRPG_ERROR_COLOR, implode(', ', $errpgBad)), 'error');
            }
            $errpgValue = (isset($_POST['errpg_report_email']) && is_string($_POST['errpg_report_email'])) ? trim($_POST['errpg_report_email']) : '';
            if ($errpgValue === '' || filter_var($errpgValue, FILTER_VALIDATE_EMAIL) !== false) {
                ErrorPagesCore::store($db, 'ERRPG_REPORT_EMAIL', $errpgValue);
            } else {
                $messageStack->add_session(ERRPG_ERROR_EMAIL, 'error');
            }
            ErrorPagesCore::store($db, 'ERRPG_BUILD_HASH', '');
            $messageStack->add_session(ERRPG_TEXT_SAVED, 'success');
            zen_redirect($errpgSelf . (strpos($errpgSelf, '?') === false ? '?' : '&') . 'built=ask');
            break;

        case 'rebuild':
            ErrorPagesCore::store($db, 'ERRPG_BUILD_HASH', '');
            $messageStack->add_session(ERRPG_TEXT_REBUILD_ASKED, 'success');
            zen_redirect($errpgSelf . (strpos($errpgSelf, '?') === false ? '?' : '&') . 'built=ask');
            break;

        case 'delete_report':
            $db->Execute("DELETE FROM " . TABLE_ERRPG_REPORTS . " WHERE report_id = " . (int)($_POST['id'] ?? 0) . " LIMIT 1");
            $messageStack->add_session(ERRPG_TEXT_REPORT_DELETED, 'success');
            zen_redirect($errpgSelf);
            break;

        case 'clear_reports':
            $db->Execute("DELETE FROM " . TABLE_ERRPG_REPORTS);
            $messageStack->add_session(ERRPG_TEXT_REPORTS_CLEARED, 'success');
            zen_redirect($errpgSelf);
            break;
    }
}

// Read the settings fresh: the constants were defined before any save in this request.
$errpgCfg = ErrorPagesCore::defaults();
$errpgRows = $db->Execute("SELECT configuration_key, configuration_value FROM " . TABLE_CONFIGURATION . " WHERE configuration_key LIKE 'ERRPG\\_%'");
foreach ($errpgRows as $errpgRow) {
    $errpgCfg[$errpgRow['configuration_key']] = (string)$errpgRow['configuration_value'];
}
$errpgInfo = json_decode($errpgCfg['ERRPG_BUILD_INFO'], true);
if (!is_array($errpgInfo)) {
    $errpgInfo = ['time' => '', 'files' => [], 'errors' => []];
}
$errpgPending = ($errpgCfg['ERRPG_BUILD_HASH'] === '');
$errpgAsk = (isset($_GET['built']) && $_GET['built'] === 'ask');

$errpgCatalog = (defined('HTTPS_CATALOG_SERVER') && defined('ENABLE_SSL_CATALOG') && ENABLE_SSL_CATALOG === 'true')
    ? HTTPS_CATALOG_SERVER : HTTP_CATALOG_SERVER;
$errpgCatalog .= DIR_WS_CATALOG;

$errpgFileRows = [];
foreach (ErrorPagesCore::files() as $errpgFileKey => $errpgName) {
    $errpgPath = DIR_FS_CATALOG . $errpgName;
    if (!is_file($errpgPath)) {
        $errpgState = 'Not there';
    } elseif (ErrorPagesCore::isOurs($errpgPath)) {
        $errpgState = 'Written by this plugin, ' . date('Y-m-d H:i', (int)filemtime($errpgPath));
    } else {
        $errpgState = 'A file this plugin did not write';
    }
    $errpgFileRows[] = [
        'name' => $errpgName,
        'state' => $errpgState,
        'ours' => ErrorPagesCore::isOurs($errpgPath),
        'backup' => is_file($errpgPath . ErrorPagesCore::BACKUP_SUFFIX),
    ];
}

$errpgReports = $db->Execute(
    "SELECT report_id, url, referrer, reports, first_reported, last_reported
       FROM " . TABLE_ERRPG_REPORTS . " ORDER BY last_reported DESC LIMIT 200"
);

$errpgH = static function ($text) {
    return ErrorPagesCore::h($text);
};
$errpgSwitch = static function ($key, $label, $help) use ($errpgCfg) {
    $field = strtolower($key);
    $on = (isset($errpgCfg[$key]) && $errpgCfg[$key] === 'true');

    return '<div class="form-group"><span class="col-sm-3 control-label">' . $label . '</span><div class="col-sm-9">'
        . '<label class="radio-inline"><input type="radio" name="' . $field . '" value="true"' . ($on ? ' checked' : '') . '> On</label>'
        . '<label class="radio-inline"><input type="radio" name="' . $field . '" value="false"' . ($on ? '' : ' checked') . '> Off</label>'
        . '<span class="help-block">' . $help . '</span></div></div>';
};
$errpgInput = static function ($key, $label, $help, $max, $rows = 0) use ($errpgCfg) {
    $field = strtolower($key);
    $value = ErrorPagesCore::h($errpgCfg[$key] ?? '');
    $control = ($rows > 0)
        ? '<textarea class="form-control" id="' . $field . '" name="' . $field . '" rows="' . (int)$rows . '" maxlength="' . (int)$max . '">' . $value . '</textarea>'
        : '<input class="form-control" type="text" id="' . $field . '" name="' . $field . '" value="' . $value . '" maxlength="' . (int)$max . '">';

    return '<div class="form-group"><label class="col-sm-3 control-label" for="' . $field . '">' . $label . '</label><div class="col-sm-9">'
        . $control . ($help !== '' ? '<span class="help-block">' . $help . '</span>' : '') . '</div></div>';
};
?>
<!doctype html>
<html <?= HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.errpg h2 { font-size: 20px; line-height: 1.4; margin: 28px 0 12px; }
.errpg .errpg-colors { display: flex; flex-wrap: wrap; gap: 12px 20px; }
.errpg .errpg-color label { display: block; font-weight: 600; margin: 0 0 4px; }
.errpg .errpg-color input[type=color] { width: 56px; height: 34px; padding: 2px; vertical-align: middle; }
.errpg .errpg-color input[type=text] { width: 96px; display: inline-block; vertical-align: middle; }
.errpg .errpg-contrast td, .errpg .errpg-contrast th { padding: 4px 12px 4px 0; }
.errpg .errpg-ok { color: #1b5e20; font-weight: 600; }
.errpg .errpg-low { color: #b71c1c; font-weight: 600; }
.errpg .errpg-preview { width: 100%; height: 620px; border: 1px solid #999; background: #fff; }
.errpg .errpg-url { word-break: break-all; }
.errpg pre { white-space: pre-wrap; }
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid errpg">
  <h1><?= ERRPG_HEADING_TITLE; ?></h1>

  <h2>Status</h2>
  <?php if ($errpgPending) { ?>
    <div class="alert alert-info" id="errpg-pending">The pages are waiting to be written. They are written on the next storefront page view<?= $errpgAsk ? '; this page is asking for one now' : ''; ?>.</div>
  <?php } ?>
  <?php if (!$errpgPending && isset($_GET['built']) && $_GET['built'] === 'done' && empty($errpgInfo['errors'])) { ?>
    <div class="alert alert-success">Saved, and the pages were written again at <?= $errpgH($errpgInfo['time']); ?>.</div>
  <?php } ?>
  <?php if (!empty($errpgInfo['errors'])) { ?>
    <div class="alert alert-danger">The last build could not write everything: <?= $errpgH(implode('; ', $errpgInfo['errors'])); ?>. Check that the store folder is writable, then press Rebuild Pages.</div>
  <?php } ?>
  <table class="table table-striped">
    <thead><tr><th>File In The Store Folder</th><th>State</th><th>Earlier File Kept</th><th>View</th></tr></thead>
    <tbody>
    <?php foreach ($errpgFileRows as $errpgRow) { ?>
      <tr>
        <td><code><?= $errpgH($errpgRow['name']); ?></code></td>
        <td><?= $errpgH($errpgRow['state']); ?></td>
        <td><?= $errpgRow['backup'] ? '<code>' . $errpgH($errpgRow['name'] . ErrorPagesCore::BACKUP_SUFFIX) . '</code>' : 'None'; ?></td>
        <td><?php if ($errpgRow['ours']) { ?><a href="<?= $errpgH($errpgCatalog . $errpgRow['name']); ?>" target="_blank" rel="noopener noreferrer">Open</a><?php } ?></td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
  <p>Last build: <?= ($errpgInfo['time'] !== '') ? $errpgH($errpgInfo['time']) : 'not yet'; ?>.
     <span id="errpg-server-check"></span></p>
  <?= zen_draw_form('errpgRebuild', FILENAME_ERROR_PAGES, 'action=rebuild', 'post'); ?>
    <button type="submit" class="btn btn-default">Rebuild Pages</button>
    <a class="btn btn-default" href="<?= $errpgH($errpgCatalog . 'error-pages-test-' . date('His')); ?>" target="_blank" rel="noopener noreferrer">Open A Missing Address</a>
  </form>
  <div id="errpg-server-help" class="alert alert-warning" style="display:none;margin-top:16px">
    <p>Your server is not showing this plugin's page for a missing address. On cPanel hosting it does so without any setup. On other hosting, add these two lines to the <code>.htaccess</code> file in the store folder:</p>
    <pre>ErrorDocument 404 <?= $errpgH(DIR_WS_CATALOG); ?>404.shtml
ErrorDocument 503 <?= $errpgH(DIR_WS_CATALOG); ?>503.shtml</pre>
  </div>

  <h2>Settings</h2>
  <?= zen_draw_form('errpgSettings', FILENAME_ERROR_PAGES, 'action=save', 'post', 'class="form-horizontal"'); ?>
    <?php
    echo $errpgSwitch('ERRPG_STATUS', 'Error Pages', 'Off takes the generated files away and puts back any file that was there before them.');
echo $errpgSwitch('ERRPG_404_ENABLE', '404 Page', 'Writes <code>404.shtml</code>, shown for an address that does not exist.');
echo $errpgSwitch('ERRPG_CORE_404', "Take Over Zen Cart's Own 404s", 'An unknown <code>main_page</code> shows the same 404 page, at the address the visitor asked for. Off hands those requests back to Zen Cart, which redirects them.');
echo $errpgSwitch('ERRPG_503_ENABLE', '503 Page', 'Writes <code>503.shtml</code>, shown when the server cannot answer.');
echo $errpgSwitch('ERRPG_NDDBC_ENABLE', 'Database-Down Page', "Also writes the 503 page to <code>nddbc.html</code>, the file Zen Cart shows when it cannot reach the database. Zen Cart's own copy is kept and put back if this is switched off.");
?>

    <h2>404 Page Wording</h2>
    <?php
echo $errpgInput('ERRPG_404_SIGN', 'On The Sign', 'The short line under the number 404.', 40);
echo $errpgInput('ERRPG_404_HEADING', 'Opening Statement', 'The first thing the visitor reads.', 200);
echo $errpgInput('ERRPG_404_REASONS', 'Likely Reasons', 'One per line. Leave empty to show none.', 1000, 5);
echo $errpgSwitch('ERRPG_404_SEARCH_STORE', 'Store Search', "A search box that uses the store's own search.");
echo $errpgSwitch('ERRPG_404_SEARCH_GOOGLE', 'Google Search', 'A search box that searches this site with Google.');
echo $errpgSwitch('ERRPG_404_REPORT', 'Report This Error Button', 'One click sends you the missing address and the page the visitor came from. Reports are listed below.');
?>
    <div class="form-group"><label class="col-sm-3 control-label" for="errpg_report_email">Send Reports To</label><div class="col-sm-9">
      <input class="form-control" type="email" id="errpg_report_email" name="errpg_report_email" value="<?= $errpgH($errpgCfg['ERRPG_REPORT_EMAIL']); ?>" maxlength="96">
      <span class="help-block">Leave empty to use the store owner's address (<?= $errpgH(STORE_OWNER_EMAIL_ADDRESS); ?>). One email per new address, at most <?= (int)ErrorPagesCore::MAX_EMAILS_PER_HOUR; ?> an hour.</span>
    </div></div>

    <h2>503 Page Wording</h2>
    <?php
echo $errpgInput('ERRPG_503_SIGN', 'On The Sign', 'The short line under the number 503.', 40);
echo $errpgInput('ERRPG_503_HEADING', 'Opening Statement', '', 200);
echo $errpgInput('ERRPG_503_TEXT', 'Message', '', 500, 3);
echo $errpgInput('ERRPG_503_CONTACT', 'Contact Line', 'Optional, for example a phone number. The store cannot take a message while it is down.', 300, 2);
?>

    <h2>Logo And Colors</h2>
    <?= $errpgInput('ERRPG_LOGO', 'Logo', "Leave empty to use the logo your store's header shows, whatever its file type. To use another image, give its path from the store folder (for example <code>images/logo.png</code>) or a full https address.", 255); ?>
    <div class="form-group"><span class="col-sm-3 control-label">Colors</span><div class="col-sm-9">
      <div class="errpg-colors">
      <?php foreach ($errpgColors as $errpgKey => $errpgLabel) {
          $errpgField = strtolower($errpgKey);
          $errpgValue = preg_match('/^#[0-9a-fA-F]{6}$/', $errpgCfg[$errpgKey]) ? strtolower($errpgCfg[$errpgKey]) : '#000000'; ?>
        <div class="errpg-color">
          <label for="<?= $errpgField; ?>"><?= $errpgH($errpgLabel); ?></label>
          <input type="color" id="<?= $errpgField; ?>_pick" value="<?= $errpgH($errpgValue); ?>" aria-label="<?= $errpgH($errpgLabel); ?> picker">
          <input class="form-control" type="text" id="<?= $errpgField; ?>" name="<?= $errpgField; ?>" value="<?= $errpgH($errpgValue); ?>" maxlength="7" pattern="#[0-9a-fA-F]{6}">
        </div>
      <?php } ?>
      </div>
      <p style="margin-top:12px">
        <button type="button" class="btn btn-default" id="errpg-match">Match My Store's Colors</button>
        <button type="button" class="btn btn-default" id="errpg-defaults">Use The Default Colors</button>
        <span id="errpg-match-note"></span>
      </p>
      <table class="errpg-contrast" aria-live="polite">
        <thead><tr><th>Readability Check</th><th>Contrast</th><th></th></tr></thead>
        <tbody id="errpg-contrast"></tbody>
      </table>
      <span class="help-block">A contrast of 7 or more is easy to read for nearly everyone. Nothing is changed until you press Save Settings.</span>
    </div></div>

    <div class="form-group"><div class="col-sm-offset-3 col-sm-9">
      <button type="submit" class="btn btn-primary">Save Settings</button>
    </div></div>
  </form>

  <h2>Preview</h2>
  <p>These are the pages as last written. Save your settings to see a change here.</p>
  <div class="row">
    <div class="col-md-6"><iframe class="errpg-preview" id="errpg-preview-404" title="404 page preview" data-src="<?= $errpgH($errpgCatalog . '404.shtml'); ?>"></iframe></div>
    <div class="col-md-6"><iframe class="errpg-preview" id="errpg-preview-503" title="503 page preview" data-src="<?= $errpgH($errpgCatalog . '503.shtml'); ?>"></iframe></div>
  </div>

  <h2>Reported Missing Pages</h2>
  <?php if ($errpgReports->EOF) { ?>
    <p>No visitor has reported a missing page.</p>
  <?php } else { ?>
    <table class="table table-striped">
      <thead><tr><th>Missing Address</th><th>The Visitor Came From</th><th>Reports</th><th>First</th><th>Latest</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($errpgReports as $errpgRow) { ?>
        <tr>
          <td class="errpg-url"><?= $errpgH($errpgRow['url']); ?></td>
          <td class="errpg-url"><?= ($errpgRow['referrer'] !== '') ? $errpgH($errpgRow['referrer']) : 'Not known'; ?></td>
          <td><?= (int)$errpgRow['reports']; ?></td>
          <td><?= $errpgH($errpgRow['first_reported']); ?></td>
          <td><?= $errpgH($errpgRow['last_reported']); ?></td>
          <td><?= zen_draw_form('errpgDelete' . (int)$errpgRow['report_id'], FILENAME_ERROR_PAGES, 'action=delete_report', 'post'); ?><input type="hidden" name="id" value="<?= (int)$errpgRow['report_id']; ?>"><button type="submit" class="btn btn-default btn-sm">Remove</button></form></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    <?= zen_draw_form('errpgClear', FILENAME_ERROR_PAGES, 'action=clear_reports', 'post', 'onsubmit="return confirm(\'Remove every report?\');"'); ?>
      <button type="submit" class="btn btn-default">Remove All Reports</button>
    </form>
  <?php } ?>
</div>

<script>
(function () {
  var catalog = <?= json_encode($errpgCatalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var marker = <?= json_encode(ErrorPagesCore::MARKER, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var pending = <?= $errpgPending ? 'true' : 'false'; ?>;
  var want404 = <?= ($errpgCfg['ERRPG_STATUS'] === 'true' && $errpgCfg['ERRPG_404_ENABLE'] === 'true') ? 'true' : 'false'; ?>;
  var defaults = <?php
    $errpgDefaultColors = [];
$errpgAllDefaults = ErrorPagesCore::defaults();
foreach ($errpgColors as $errpgKey => $errpgLabel) {
    $errpgDefaultColors[strtolower($errpgKey)] = $errpgAllDefaults[$errpgKey];
}
echo json_encode($errpgDefaultColors, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>;
  var fields = Object.keys(defaults);

  function byId(id) { return document.getElementById(id); }

  // ----- previews and the server check -----
  function showPreviews() {
    ['errpg-preview-404', 'errpg-preview-503'].forEach(function (id) {
      var frame = byId(id);
      frame.src = frame.getAttribute('data-src') + '?t=' + Date.now();
    });
  }
  function serverCheck() {
    var note = byId('errpg-server-check');
    if (!want404 || !window.fetch) { return; }
    fetch(catalog + 'error-pages-check-' + Date.now(), {cache: 'no-store', credentials: 'omit'}).then(function (r) {
      return r.text().then(function (body) { return {status: r.status, body: body}; });
    }).then(function (r) {
      if (r.status === 404 && r.body.indexOf(marker) !== -1) {
        note.textContent = 'Checked just now: a missing address shows your 404 page, with a 404 status.';
      } else {
        note.textContent = 'Checked just now: a missing address does not show your 404 page (status ' + r.status + ').';
        byId('errpg-server-help').style.display = 'block';
      }
    }).catch(function () {
      note.textContent = 'The missing-address check could not run from this browser.';
    });
  }
  var ask = <?= $errpgAsk ? 'true' : 'false'; ?>;
  if (pending && ask && window.fetch) {
    // One storefront page view writes the files; then show the result. Only
    // right after a save or a rebuild request, so a build that cannot finish
    // never turns into a reload loop.
    fetch(catalog + 'index.php?main_page=index&errpg=' + Date.now(), {cache: 'no-store', credentials: 'omit'}).then(function () {
      window.location.replace(<?= json_encode($errpgSelf . (strpos($errpgSelf, '?') === false ? '?' : '&') . 'built=done', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
    }).catch(function () { showPreviews(); });
  } else {
    showPreviews();
    serverCheck();
  }

  // ----- colors -----
  function hex(n) { n = Math.max(0, Math.min(255, Math.round(n))); return (n < 16 ? '0' : '') + n.toString(16); }
  function parse(color) {
    var m = /rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)(?:[,\s\/]+([\d.]+))?/.exec(color || '');
    if (!m) { return null; }
    if (m[4] !== undefined && parseFloat(m[4]) < 0.5) { return null; }
    return '#' + hex(+m[1]) + hex(+m[2]) + hex(+m[3]);
  }
  function lum(h) {
    var c = [1, 3, 5].map(function (i) {
      var v = parseInt(h.substr(i, 2), 16) / 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function ratio(a, b) {
    var x = lum(a), y = lum(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  }
  function val(f) { var v = byId(f).value; return /^#[0-9a-fA-F]{6}$/.test(v) ? v.toLowerCase() : null; }
  function set(f, v) { byId(f).value = v; byId(f + '_pick').value = v; }
  function contrast() {
    var pairs = [
      ['Page text on the page background', 'errpg_color_text', 'errpg_color_bg'],
      ['Sign lettering on the sign face', 'errpg_color_accent', 'errpg_color_pane'],
      ['Button text on the button', 'errpg_color_button_text', 'errpg_color_button_bg'],
      ['Button against the page background', 'errpg_color_button_bg', 'errpg_color_bg']
    ];
    var body = byId('errpg-contrast');
    body.textContent = '';
    pairs.forEach(function (p, i) {
      var a = val(p[1]), b = val(p[2]), tr = document.createElement('tr');
      var r = (a && b) ? ratio(a, b) : 0, need = (i === 3) ? 3 : 7;
      [p[0], r ? r.toFixed(1) + ' to 1' : 'Not a color', r >= need ? 'Good' : (i === 3 ? 'Hard to see' : 'Hard to read')].forEach(function (text, n) {
        var td = document.createElement('td');
        td.textContent = text;
        if (n === 2) { td.className = (r >= need) ? 'errpg-ok' : 'errpg-low'; }
        tr.appendChild(td);
      });
      body.appendChild(tr);
    });
  }
  fields.forEach(function (f) {
    byId(f).addEventListener('input', function () { var v = val(f); if (v) { byId(f + '_pick').value = v; } contrast(); });
    byId(f + '_pick').addEventListener('input', function () { byId(f).value = this.value; contrast(); });
  });
  byId('errpg-defaults').addEventListener('click', function () {
    fields.forEach(function (f) { set(f, defaults[f]); });
    contrast();
  });

  // Reads the colors the storefront's home page actually renders with, in a
  // hidden same-site frame, and pushes any pair that is hard to read to black or white.
  function readable(fg, bg, need) {
    if (ratio(fg, bg) >= need) { return fg; }
    return ratio('#000000', bg) >= ratio('#ffffff', bg) ? '#000000' : '#ffffff';
  }
  byId('errpg-match').addEventListener('click', function () {
    var note = byId('errpg-match-note'), frame = document.createElement('iframe');
    note.textContent = ' Reading your storefront...';
    frame.style.cssText = 'position:absolute;left:-9999px;top:0;width:1280px;height:900px;visibility:hidden';
    frame.onload = function () {
      try {
        var doc = frame.contentDocument, win = frame.contentWindow;
        var css = function (el, prop) { return el ? parse(win.getComputedStyle(el)[prop]) : null; };
        var first = function (selectors, prop) {
          for (var i = 0; i < selectors.length; i++) {
            var list = doc.querySelectorAll(selectors[i]);
            for (var j = 0; j < list.length && j < 20; j++) { var c = css(list[j], prop); if (c) { return c; } }
          }
          return null;
        };
        var bg = css(doc.body, 'backgroundColor') || css(doc.documentElement, 'backgroundColor') || '#ffffff';
        var text = readable(css(doc.body, 'color') || '#1f2328', bg, 7);
        var head = first(['#headerWrapper', 'header', '#navMainWrapper', 'nav.navbar', '#navMain', '#navCatTabsWrapper'], 'backgroundColor');
        var link = first(['#mainWrapper a', 'main a', 'a'], 'color');
        var btnSel = ['.btn-primary', 'button.btn', 'input.cssButton', '.cssButton', 'input[type=submit]', '.button', 'button'];
        var btnBg = first(btnSel, 'backgroundColor');
        var frameColor = (head && ratio(head, bg) >= 1.5) ? head : text;
        if (!btnBg || ratio(btnBg, bg) < 3) { btnBg = (ratio(frameColor, bg) >= 3) ? frameColor : text; }
        set('errpg_color_bg', bg);
        set('errpg_color_text', text);
        set('errpg_color_pane', '#ffffff');
        set('errpg_color_frame', frameColor);
        set('errpg_color_accent', readable(link || frameColor, '#ffffff', 7));
        set('errpg_color_button_bg', btnBg);
        set('errpg_color_button_text', readable(first(btnSel, 'color') || '#ffffff', btnBg, 7));
        note.textContent = ' Colors read from your storefront. Adjust them if you like, then press Save Settings.';
      } catch (e) {
        note.textContent = ' Your storefront could not be read from this page (it may be on a different address than the admin). Set the colors by hand.';
      }
      contrast();
      frame.parentNode.removeChild(frame);
    };
    frame.src = catalog + 'index.php?main_page=index';
    document.body.appendChild(frame);
  });
  contrast();
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
