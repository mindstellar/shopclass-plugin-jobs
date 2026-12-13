<?php

declare(strict_types=1);

use mindstellar\jobs\JobDetails;
use mindstellar\jobs\Listings;
use mindstellar\jobs\ListingSettings;
use mindstellar\search\AlertEnvelope;

if (PHP_SAPI !== 'cli') {
    exit;
}

$shopclass = getenv('SHOPCLASS_ROOT') ?: dirname(__DIR__, 2) . '/shopclass';
if (!is_file($shopclass . '/oc-includes/vendor/autoload.php')) {
    $shopclass = dirname(__DIR__, 4);
}
require $shopclass . '/oc-includes/vendor/autoload.php';
require $shopclass . '/oc-includes/osclass/helpers/hSanitize.php';
require $shopclass . '/oc-includes/osclass/helpers/hPlugins.php';
require dirname(__DIR__) . '/src/JobDetails.php';
require dirname(__DIR__) . '/src/ListingSettings.php';
require dirname(__DIR__) . '/src/Listings.php';

function __(string $message, string $domain): string
{
    return $message;
}

function osc_settings_value(string $page, string $name): mixed
{
    if ($name === 'posting') {
        return $GLOBALS['posting'] ?? 'auto';
    }

    return $GLOBALS['settings'][$name] ?? $GLOBALS['defaults'][$name] ?? null;
}

function osc_user_has_role(string $role, ?int $userId = null): bool
{
    return $role === 'jobs_employer' && $userId === 7;
}

function osc_theme(): string
{
    return $GLOBALS['activeTheme'] ?? 'storefront';
}

function osc_theme_supports(string $feature): array
{
    return ['board' => defined('CAREERS_THEME')];
}

function _osc_user_locale_row(): array
{
    return $GLOBALS['testLocale'];
}

function osc_locale_thousands_sep(): string
{
    return _osc_user_locale_row()['s_thousands_sep'];
}

function osc_locale_dec_point(): string
{
    return _osc_user_locale_row()['s_dec_point'];
}

function osc_currency(): string
{
    return 'USD';
}

function check(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
}

$settings = [];
$fieldsByName = array_column(array_merge(...array_column(ListingSettings::groups(), 'fields')), null, 'name');
$defaults = array_column($fieldsByName, 'default', 'name');
Listings::register();

$testLocale = [
    'pk_c_code' => 'en_US',
    's_thousands_sep' => '',
    's_dec_point' => '.',
    's_currency_format' => '{CURRENCY}{NUMBER}',
];
check(JobDetails::amount(108000000000, '$', 2) === '$108,000', 'Missing salary grouping');
check(JobDetails::amount(24750000, '$', 2) === '$24.75', 'Hourly rate lost its cents');
$testLocale['s_currency_format'] = '{NUMBER} {CURRENCY}';
$testLocale['s_dec_point'] = ',';
check(JobDetails::amount(12750500000, '€', 2) === '12.750,50 €', 'Decimal comma lost');
$testLocale['s_thousands_sep'] = ' ';
check(JobDetails::amount(12750500000, '€', 2) === '12 750,50 €', 'Custom salary grouping lost');

$job = [
    'mode'     => 'Hybrid',
    'type'     => 'Part-time',
    'low'      => '24.75',
    'high'     => '35',
    'unit'     => 'hour',
    'deadline' => date('Y-m-d'),
    'tasks'    => "Work with drivers\nPlan shifts",
    'skills'   => 'Team leadership',
];

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['job'] = $job + ['currency' => 'EUR'];
Params::init();
check(osc_apply_filter('item_prepare_data', []) === [], 'A regular listing must not require job details');
$_POST['jobs_enabled'] = '1';
Params::init();
$prepared = osc_apply_filter('item_prepare_data', []);
check($prepared === ['job' => JobDetails::fields($job)], 'Only known fields should be accepted');
check(Listings::validate('', $prepared) !== '', 'A guest could post a job');
check(Listings::validate('', ['userId' => 8, 'b_company' => 1] + $prepared) !== '', 'Company status gave posting rights');
$prepared['userId'] = 7;
$invalid = $prepared;
$invalid['job']['high'] = '9.50';
foreach (['pre_item_add_error', 'pre_item_edit_error'] as $hook) {
    check(osc_apply_filter($hook, '', $invalid) !== '', 'Inverted pay range accepted through ' . $hook);
}
check(osc_apply_filter('pre_item_add_error', '', $prepared) === '', 'The whole deadline day should be open');
check(Listings::validate("Other error\n", $prepared) === "Other error\n", 'Core errors should be kept');
check(Listings::validate('', []) === '', 'A non-job update should be unaffected');
foreach ([
    ['deadline' => date('Y-m-d', strtotime('yesterday'))],
    ['deadline' => '2030-02-29'],
    ['deadline' => '2031-2-3'],
    ['mode' => 'any'],
    ['type' => 'unknown'],
    ['unit' => 'week'],
    ['low' => ['2']],
    ['low' => '0'],
    ['low' => '12.345'],
    ['high' => '1e4'],
    ['high' => '10'],
    ['tasks' => str_repeat('A', JobDetails::MAX_TEXT + 1)],
    ['skills' => ' '],
] as $change) {
    $fields = JobDetails::fields($change + $job);
    check(osc_apply_filter('pre_item_edit_error', '', ['userId' => 7, 'job' => $fields]) !== '', 'Accepted invalid ' . key($change));
}

$filters = ['jobsOnly' => '1', 'jobMode' => 'Hybrid', 'jobType' => 'Contract', 'jobPay' => 'hour-30', 'jobAge' => '7'];
$envelope = AlertEnvelope::fromValues(['sPattern' => 'Nurse'], $filters);
check(AlertEnvelope::validate($envelope) == ['sPattern' => 'Nurse'] + $filters, 'Dropped a saved alert criterion');
check(Listings::alertParams([], [
    'jobAge' => ['7'],
    'jobType' => 'Training',
    'jobPay' => 'hour-1',
    'jobMode' => 'Everywhere',
]) === [], 'Unrecognized filter accepted');

define('ABS_PATH', $shopclass . '/');
$job['tasks'] = '</textarea><b>Text</b>';
$currency = 'USD';
$symbol = '$';
$minDate = date('Y-m-d');
ob_start();
$optional = false;
require dirname(__DIR__) . '/views/listing-form.php';
$html = ob_get_clean();
check(substr_count($html, '</textarea>') === 2, 'Tasks escaped their input');
check(str_contains($html, 'value="Hybrid" selected'), 'Missing workplace on edit');
check(str_contains($html, 'value="24.75"'), 'Cents lost on edit');

$options = $fieldsByName['job_types'];
check($options['sanitize']("Seasonal\r\n  Internship  \n\n") === "Seasonal\nInternship", 'Whitespace changed the options');
check($options['validate']("Temporary\nTEMPORARY") !== null, 'Duplicate choices accepted');
check($options['validate'](str_repeat('a', 17)) !== null, 'Oversized choice accepted');
$settings = [
    'workplaces' => 'Field',
    'job_types' => "Seasonal\nInternship",
    'max_days' => 10,
    'salary_visibility' => 'hidden',
];
check(ListingSettings::deadline() === date('Y-m-d', strtotime('+10 days')), 'Default exceeded the maximum deadline');
check(Listings::validate('', $prepared) !== '', 'Removed options can still be posted');
JobDetails::validate($prepared['job'], $currency, $prepared['job']);
$custom = ['userId' => 7, 'job' => ['mode' => 'Field', 'type' => 'Seasonal'] + $prepared['job']];
check(Listings::validate('', $custom) === '', 'New options were refused');
check(Listings::alertParams([], $filters) === ['jobsOnly' => '1', 'jobAge' => '7'], 'Retired choices or hidden pay accepted as filters');
check(Listings::filterLabels(['jobMode' => 'Field', 'jobType' => 'Seasonal']) === ['Field', 'Seasonal'], 'New filters missing');
$custom['job']['deadline'] = date('Y-m-d', strtotime('+11 days'));
check(Listings::validate('', $custom) !== '', 'Deadline over limit accepted');
JobDetails::validate($custom['job'], $currency, $custom['job']);
$custom['job']['deadline'] = ListingSettings::deadline();
$custom['job']['apply_url'] = 'https://jobs.example.test/submit?job=1&ref=site';
check(Listings::validate('', $custom) !== '', 'External link accepted while disabled');
JobDetails::validate($custom['job'], $currency, $custom['job']);
$settings['external_apply'] = 'on';
check(Listings::validate('', $custom) === '', 'HTTPS link refused');
foreach (['http://example.test', 'javascript:alert(1)', '//example.test', 'https://alice@example.test',
          'https://example.test\\@bad.test', "https://example.test/\n", 'https://example.test/' . str_repeat('a', 2048)] as $url) {
    check(!JobDetails::validLink($url), 'Invalid application link accepted');
}
$stored = $prepared['job'];
ob_start();
require dirname(__DIR__) . '/views/listing-form.php';
$html = ob_get_clean();
check(str_contains($html, 'value="Hybrid" selected'), 'Removed workplace lost on edit');
check(str_contains($html, 'data-salary="hidden"') && str_contains($html, 'value="24.75"'), 'Hidden salary lost on edit');
check(str_contains($html, 'name="job[apply_url]"'), 'Missing external application field');
$settings = [];

$activeTheme = 'careers';
check(Listings::validate('', ['userId' => 8]) !== '', 'Missing job fields bypassed employer checks');
check(Listings::validate('', ['userId' => 7]) !== '', 'Board accepted a listing with no job details');
define('CAREERS_THEME', true);
$_POST = ['action' => 'item_add_post'];
Params::init();
check(Listings::validate('', Listings::prepare(['userId' => 7])) !== '', 'Missing job fields should fail validation');

$posting = 'optional';
check(Listings::validate('', ['userId' => 8]) !== '', 'Optional job fields bypassed the board role');
check(Listings::validate('', ['userId' => 7]) === '', 'An employer cannot post when details are optional');
check(Listings::prepare([]) === [], 'Optional job fields must allow ordinary listings');
echo "Job fields, application deadlines and alert filters passed.\n";
