<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use DomainException;
use RuntimeException;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../src/ApplicationActions.php';
require __DIR__ . '/../src/JobDetails.php';
require __DIR__ . '/../src/Interviews.php';
require __DIR__ . '/../src/InterviewCalendar.php';

function __(string $text, string $domain): string
{
    return $text;
}

function osc_base_url(): string
{
    return 'https://jobs.example.test/';
}

function expect(bool $pass, string $message): void
{
    if (!$pass) {
        throw new RuntimeException($message);
    }
}

date_default_timezone_set('UTC');
$time = ApplicationActions::interviewTime('2030-01-10T09:30', 'Asia/Kolkata');
expect($time === '2030-01-10 04:00:00', 'Incorrect UTC time for India.');
expect(ApplicationActions::interviewTime('2030-07-01T23:00', 'America/New_York') === '2030-07-02 03:00:00', 'Incorrect summer offset.');
foreach ([
    ['2027-03-14T02:05', 'America/Chicago'],
    ['2027-11-07T01:30', 'America/Chicago'],
    ['2030-01-01T08:00', 'Unknown/Zone'],
] as [$value, $zone]) {
    try {
        ApplicationActions::interviewTime($value, $zone);
        throw new RuntimeException('Invalid or ambiguous time accepted.');
    } catch (DomainException) {
    }
}

$link = 'https://us02web.zoom.us/j/123456789?pwd=abc&from=invite';
expect(Interviews::provider($link) === 'Zoom', 'Missing Zoom meeting.');
expect(Interviews::provider('https://meet.google.com/abc-defg-hij') === 'Google Meet', 'Missing Google Meet meeting.');
expect(Interviews::provider('https://teams.microsoft.com/l/meetup-join/id') === 'Microsoft Teams', 'Missing Teams meeting.');
foreach (['http://zoom.us/j/1', 'https://zoom.us.example.test/j/1', 'https://notzoom.us/j/1',
    'https://name@meet.google.com/abc', 'https://zoom.us/j/a' . "\r\n" . 'URL:test', 'https://teams.microsoft.com:9999/meet/x'] as $invalid) {
    expect(Interviews::provider($invalid) === '', 'Invalid meeting link accepted.');
}
$row = [
    'pk_i_id' => 4,
    'dt_interview' => $time,
    'i_interview_minutes' => 45,
    'i_interview_revision' => 2,
    's_interview_info' => "Ask for Miguel.\nATTENDEE:person@example.test",
    's_meeting_url' => $link,
    's_private_notes' => 'Confidential',
    's_title' => str_repeat('Éditrice, 研究者; ', 12),
    's_company' => 'Books &amp; More',
];
$event = InterviewCalendar::event($row);
foreach (explode("\r\n", $event) as $line) {
    expect(strlen($line) <= 75 && mb_check_encoding($line, 'UTF-8'), 'Invalid calendar line folding.');
}
$unfolded = str_replace("\r\n ", '', $event);
expect(str_contains($event, 'DTSTART:20300110T040000Z') && str_contains($event, 'DTEND:20300110T044500Z'), 'Incorrect calendar time.');
expect(str_contains($event, 'SEQUENCE:2') && str_contains($event, 'CLASS:PRIVATE'), 'Missing event metadata.');
expect(str_contains($unfolded, 'URL:' . $link) && str_contains($unfolded, 'Books & More'), 'Missing event details.');
expect(str_contains($unfolded, 'Éditrice\, 研究者\;'), 'Missing calendar text escaping.');
expect(str_contains($unfolded, 'Ask for Miguel.\nATTENDEE:person@example.test'), 'Missing interview instructions.');
expect(!str_contains($event, 'Confidential') && !str_contains($unfolded, "\nATTENDEE:"), 'Private notes or injected property.');
echo "Interview checks passed.\n";
