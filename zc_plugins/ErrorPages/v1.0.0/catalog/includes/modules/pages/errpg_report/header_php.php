<?php
/**
 * Error Pages -- receives the 404 page's "Report This Error" button.
 *
 * The button is a plain POST from a static page, so it can carry no session
 * token; core asks for one only when a request names an action, and this one
 * doesn't. What it can do is therefore kept small: note one address on this
 * store's own host, and tell the store by email the first time that address
 * is reported (never more than a few emails an hour). It always answers with
 * the same thank-you page, whatever it did.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

if (!class_exists('ErrorPagesCore', false)) {
    require_once dirname(__DIR__, 5) . '/shared/ErrorPagesCore.php';
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    zen_redirect(zen_href_link(FILENAME_DEFAULT));
}

$errpgTrap = isset($_POST['errpg_website']) ? (string)$_POST['errpg_website'] : '';
$errpgUrl = (isset($_POST['errpg_url']) && is_string($_POST['errpg_url'])) ? $_POST['errpg_url'] : '';
$errpgRef = (isset($_POST['errpg_ref']) && is_string($_POST['errpg_ref'])) ? $_POST['errpg_ref'] : '';
if ($errpgUrl === '' && isset($_SERVER['HTTP_REFERER'])) {
    // No script in the visitor's browser: the form was sent from the missing address itself.
    $errpgUrl = (string)$_SERVER['HTTP_REFERER'];
}

if ($errpgTrap === '' && ErrorPagesCore::on('ERRPG_STATUS') && ErrorPagesCore::on('ERRPG_404_REPORT')) {
    $errpgReport = ErrorPagesCore::recordReport($db, $errpgUrl, $errpgRef);
    if ($errpgReport['email'] && function_exists('zen_mail')) {
        $errpgTo = trim(ErrorPagesCore::get('ERRPG_REPORT_EMAIL'));
        if ($errpgTo === '' && defined('STORE_OWNER_EMAIL_ADDRESS')) {
            $errpgTo = STORE_OWNER_EMAIL_ADDRESS;
        }
        // A placeholder or mistyped store address would only log an email error on every report.
        if ($errpgTo !== '' && filter_var($errpgTo, FILTER_VALIDATE_EMAIL) !== false) {
            $errpgText = "A visitor reported a page that could not be found.\n\n"
                . 'Missing address: ' . $errpgReport['url'] . "\n"
                . 'They came from: ' . ($errpgReport['referrer'] !== '' ? $errpgReport['referrer'] : '(not known)') . "\n\n"
                . "Every report is listed in your admin under Tools > Error Pages.\n";
            zen_mail(
                STORE_NAME,
                $errpgTo,
                'Missing page reported on ' . STORE_NAME,
                $errpgText,
                STORE_NAME,
                EMAIL_FROM,
                ['EMAIL_MESSAGE_HTML' => nl2br(ErrorPagesCore::h($errpgText))],
                'error_page_report'
            );
        }
    }
}

$errpgCtx = [];
if (class_exists('zcObserverErrorPages', false)) {
    $errpgCtx = zcObserverErrorPages::logo();
}
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
echo ErrorPagesCore::render('thanks', $errpgCtx);
if (function_exists('session_write_close')) {
    session_write_close();
}
exit;
