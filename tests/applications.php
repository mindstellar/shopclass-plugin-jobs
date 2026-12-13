<?php

/*
 * This file is part of the Jobs plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use DomainException;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    exit;
}

define('DB_TABLE_PREFIX', 'test_');
require __DIR__ . '/../src/ApplicationActions.php';
require __DIR__ . '/../src/ApplicationStore.php';
require __DIR__ . '/../src/ApplicationView.php';
require __DIR__ . '/../src/Applications.php';
require __DIR__ . '/../src/Resume.php';

function jobs_expect(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException($label);
    }
}

function __(string $text, string $domain): string
{
    return $text;
}

function osc_esc_html(string $text): string
{
    return htmlspecialchars($text);
}

function osc_get_preference(string $key, string $page): mixed
{
    return $GLOBALS['preferences'][$page][$key] ?? null;
}

function osc_settings_value(string $page, string $key): mixed
{
    return $GLOBALS['preferences'][$page][$key] ?? null;
}

function osc_route_url(string $route): string
{
    return '/index.php?page=custom&route=' . $route;
}

function osc_format_date(string $utc, string $format): string
{
    return date($format, strtotime($utc));
}

$pdf = "%PDF-1.5\n%binary\n%%EOF\n";
jobs_expect(Resume::valid('Resume.PDF', $pdf), 'PDF not recognized.');
jobs_expect(!Resume::valid('Resume.php', $pdf), 'Disallowed file extension.');
jobs_expect(!Resume::valid('Resume.pdf', $pdf . '<html>'), 'Trailing non-PDF bytes.');
jobs_expect(!Resume::valid('Resume.pdf', "%PDF-1.7\n" . str_repeat('X', 2097153) . '\n%%EOF'), 'Oversized document.');
jobs_expect(!Resume::valid('Resume.pdf', 'Plain text'), 'Missing header.');
jobs_expect(!Resume::valid('Resume.pdf', '%PDF-1.4'), 'Truncated file.');
$preferences['jobs']['resume_mb'] = 1;
jobs_expect(!Resume::valid('Large.pdf', "%PDF-1.7\n" . str_repeat('X', 1048576) . "\n%%EOF"), 'Configured upload limit ignored.');
$preferences['jobs']['resume_mb'] = 10;
jobs_expect(Resume::limit() <= 10485760, 'Plugin limit exceeded.');
$uploadMax = ini_parse_quantity((string) ini_get('upload_max_filesize'));
$postMax = ini_parse_quantity((string) ini_get('post_max_size'));
if (($uploadMax <= 0 || $uploadMax >= 2097152) && ($postMax <= 0 || $postMax >= 2129920)) {
    jobs_expect(Resume::limit() >= 2097152, 'Larger upload limit ignored.');
}
jobs_expect($uploadMax <= 0 || Resume::limit() <= $uploadMax, 'PHP upload limit exceeded.');
jobs_expect($postMax <= 0 || Resume::limit() < $postMax, 'No space for the form fields.');
$time = strtotime('2026-03-23 12:00:00 UTC');
jobs_expect(Resume::cutoff($time) < '1970-01-01', 'Retention should be off by default.');
$preferences['jobs']['retention_days'] = 30;
jobs_expect(Resume::cutoff($time) === '2026-02-21 12:00:00', 'Unexpected retention cutoff.');
$preferences['jobs']['retention_days'] = -1;
jobs_expect(Resume::days() === 0, 'Invalid retention setting allowed deletion.');
$preferences['jobs']['expired_before'] = '2026-02-21 12:00:00';
jobs_expect(Resume::cutoff($time) === '2026-02-21 12:00:00', 'Expired files restored.');
jobs_expect(!ApplicationStore::canWithdraw('declined') && ApplicationStore::canWithdraw('review'), 'Withdrawal eligibility.');
jobs_expect(ApplicationStore::canWithdraw('shortlisted') && ApplicationView::label('shortlisted') === 'Shortlisted', 'Shortlist stage.');
$board = ApplicationView::listUrl(true, 3, query: 'Anne & René', board: true);
jobs_expect(str_ends_with($board, '&id=3&q=Anne+%26+Ren%C3%A9&view=board'), 'Board filters lost.');
jobs_expect(!ApplicationStore::review(1, 1, 'withdrawn', ''), 'Employer stage validation.');
try {
    ApplicationStore::submit(1, 2, 2, '', '', '', '', '', '', '');
    throw new RuntimeException('Self application accepted.');
} catch (DomainException) {
}

date_default_timezone_set('America/Chicago');
jobs_expect(ApplicationActions::interviewTime('2027-01-02T09:30') === '2027-01-02 15:30:00', 'Winter interview conversion.');
jobs_expect(ApplicationActions::interviewTime('2027-08-02T09:30') === '2027-08-02 14:30:00', 'Summer interview conversion.');
foreach (['2027-02-31T09:30', '2027-03-14T02:30', 'tomorrow'] as $invalid) {
    try {
        ApplicationActions::interviewTime($invalid);
        throw new RuntimeException('Accepted invalid interview time.');
    } catch (DomainException) {
    }
}
jobs_expect(Applications::url('application', 17) === '/index.php?page=custom&route=jobs-application&id=17', 'Plain URL.');
jobs_expect(str_ends_with(ApplicationView::listUrl(true, 1, 'offer', 3), '&id=1&stage=offer&p=3'), 'Filters lost during paging.');
ob_start();
ApplicationView::rows([[
    'pk_i_id' => 7,
    'fk_i_employer_id' => 3,
    's_stage' => 'review',
    's_name' => '<span>Test</span>',
    's_title' => 'Installer',
    's_company' => 'Company',
    'dt_applied' => '2026-01-03 00:00:00',
]], true);
$html = ob_get_clean();
jobs_expect(str_contains($html, '&lt;span&gt;Test') && str_contains($html, 'jobs-applicant&amp;id=7'), 'Applicant escaping or link failed.');
echo "Application checks passed.\n";
