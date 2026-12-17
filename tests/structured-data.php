<?php

declare(strict_types=1);

use mindstellar\jobs\StructuredData;
use mindstellar\seo\event\ListingTypesCollecting;
use mindstellar\seo\ListingFacts;
use mindstellar\seo\ListingTypes;

if (PHP_SAPI !== 'cli') {
    exit;
}

$shopclass = getenv('SHOPCLASS_ROOT') ?: dirname(__DIR__, 2) . '/shopclass';
if (!is_file($shopclass . '/oc-includes/vendor/autoload.php')) {
    $shopclass = dirname(__DIR__, 4);
}
require $shopclass . '/oc-includes/vendor/autoload.php';
if (!class_exists(ListingTypesCollecting::class)) {
    echo "SKIP: this core has no listing types.\n";
    exit(0);
}
require dirname(__DIR__) . '/src/StructuredData.php';

function __(string $message, string $domain = ''): string
{
    return $message;
}

function check(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
}

$facts = new ListingFacts(
    id: 5,
    categoryId: 2,
    title: 'Driver',
    description: 'Deliver parcels.',
    url: 'https://example.test/driver',
    sellerName: 'Acme',
    street: '1 Main St',
    city: 'Leeds',
    zip: 'LS1',
    country: 'GB',
    published: '2026-12-01 09:00:00',
);
$job = [
    'mode' => 'On-site', 'type' => 'Full-time', 'unit' => 'year', 'currency' => 'GBP',
    'low' => '30000', 'high' => '40000', 'deadline' => '2027-01-31', 'closed' => false,
    'apply_url' => '', 'can_hire' => true,
];
$today = '2026-12-17';

$event = new ListingTypesCollecting();
StructuredData::register($event);
check(isset($event->types()['job_posting']), 'The job type was not registered');
check(isset((new ListingTypes($event->types()))->options()['job_posting']), 'The job type is missing from the options');

$node = StructuredData::node($facts, $job, $today);
check($node['@type'] === 'JobPosting' && $node['title'] === 'Driver' && $node['employmentType'] === 'FULL_TIME', 'Basic fields wrong');
check($node['validThrough'] === '2027-01-31T23:59:59' && $node['directApply'] === true, 'Deadline or direct apply wrong');
check($node['hiringOrganization']['name'] === 'Acme', 'Employer missing');
check($node['jobLocation']['address']['addressLocality'] === 'Leeds' && !isset($node['jobLocationType']), 'On-site location wrong');
check($node['baseSalary']['value']['minValue'] === 30000.0 && $node['baseSalary']['value']['unitText'] === 'YEAR' && $node['baseSalary']['currency'] === 'GBP', 'Salary wrong');

$remote = StructuredData::node($facts, ['mode' => 'Remote', 'type' => 'Custom', 'apply_url' => 'https://x.test/a'] + $job, $today);
check($remote['jobLocationType'] === 'TELECOMMUTE' && !isset($remote['jobLocation']), 'Remote job should be telecommute');
check($remote['applicantLocationRequirements']['name'] === 'GB', 'Remote country missing');
check(!isset($remote['employmentType']) && !isset($remote['directApply']), 'Custom type or off-site apply leaked');

$hidden = StructuredData::node($facts, ['low' => '', 'high' => '', 'unit' => '', 'pay' => ''] + $job, $today);
check($hidden !== null && !isset($hidden['baseSalary']), 'Hidden salary must not be printed');

check(StructuredData::node($facts, ['closed' => true] + $job, $today) === null, 'Closed job printed');
check(StructuredData::node($facts, ['deadline' => '2026-12-16'] + $job, $today) === null, 'Past deadline printed');
check(StructuredData::node($facts, [], $today) === null, 'Non-job listing printed');
check(StructuredData::node($facts, ['can_hire' => false] + $job, $today) === null, 'Job of a non-employer printed');

$hourly = StructuredData::node($facts, ['unit' => 'hour', 'low' => '24.75', 'high' => '35'] + $job, $today);
check($hourly['baseSalary']['value']['minValue'] === 24.75 && $hourly['baseSalary']['value']['unitText'] === 'HOUR', 'Hourly pay wrong');

check(isset($event->types()['job_posting']['claims']), 'The job type cannot claim a listing');
check(StructuredData::claims($job), 'A job was not claimed');
check(StructuredData::claims(['closed' => true] + $job), 'A closed job should still be claimed');
check(!StructuredData::claims([]), 'A listing with no job details was claimed');

echo "Job structured data passed.\n";
