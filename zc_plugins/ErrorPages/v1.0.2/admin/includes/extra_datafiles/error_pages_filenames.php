<?php
/**
 * Error Pages -- admin page name, table name and request sanitizing rules.
 *
 * admin/includes/extra_datafiles/ is loaded for every installed plugin on
 * every release from v1.5.8 to v3.0.0 (a plugin-root filenames.php only from
 * v2.2.0), after the AdminRequestSanitizer class exists and before it runs.
 *
 * @package  ErrorPages
 * @license  https://www.gnu.org/licenses/old-licenses/gpl-2.0.html GNU General Public License v2.0
 */

if (!defined('FILENAME_ERROR_PAGES')) {
    define('FILENAME_ERROR_PAGES', 'error_pages');
}
if (!defined('TABLE_ERRPG_REPORTS')) {
    define('TABLE_ERRPG_REPORTS', DB_PREFIX . 'errpg_reports');
}

// The store owner's own wording: without a rule the sanitizer would store
// "We're sorry" as "We&#039;re sorry" and it would show double-escaped. The
// page escapes every value itself when it prints it. Scoped to this page.
if (class_exists('AdminRequestSanitizer')) {
    $errpgRules = [];
    foreach (['errpg_404_sign', 'errpg_404_heading', 'errpg_404_reasons', 'errpg_503_sign', 'errpg_503_heading',
        'errpg_503_text', 'errpg_503_contact'] as $errpgField) {
        $errpgRules[$errpgField] = ['sanitizerType' => 'PRODUCT_DESC_REGEX', 'method' => 'post', 'pages' => ['error_pages']];
    }
    AdminRequestSanitizer::getInstance()->addComplexSanitization($errpgRules);
    unset($errpgRules, $errpgField);
}
