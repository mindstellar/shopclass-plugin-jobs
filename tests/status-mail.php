<?php

/*
 * This file is part of the Jobs plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\database;

if (PHP_SAPI !== 'cli') {
    exit;
}

final class Db
{
    public static string $email = 'candidate@example.test';

    public static function scalar(string $sql, array $params): ?string
    {
        return in_array($params, [[42, 'review'], [42, 'withdrawn']], true) ? self::$email : null;
    }
}

namespace mindstellar\security;

final class RateLimit
{
    public static bool $allowed = true;

    public static function hit(string $context, string $key, int $max, int $windowSeconds, bool $failOpen): bool
    {
        return self::$allowed && $context === 'jobs_status' && $key === '42' && $max === 6 && $windowSeconds === 3600 && !$failOpen;
    }
}

namespace mindstellar\jobs;

use mindstellar\security\RateLimit;

use mindstellar\database\Db;
use RuntimeException;

define('DB_TABLE_PREFIX', 'test_');
require __DIR__ . '/../src/ApplicationStore.php';
require __DIR__ . '/../src/Applications.php';
require __DIR__ . '/../src/ApplicationView.php';
require __DIR__ . '/../src/StatusMail.php';

function osc_settings_value(string $page, string $name): bool
{
    return $page === 'jobs' && $name === 'notify_status' && $GLOBALS['enabled'];
}

function osc_validate_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function __(string $text, string $domain): string
{
    return $text;
}

function osc_esc_html(string $text): string
{
    return htmlspecialchars($text);
}

function osc_route_url(string $route): string
{
    return 'https://example.test/index.php?page=custom&route=' . $route;
}

function osc_sendMail(array $mail): bool
{
    $GLOBALS['mail'][] = $mail;
    if ($GLOBALS['fail']) {
        throw new RuntimeException('Transport error');
    }

    return true;
}

function error_log(string $error): void
{
    $GLOBALS['logged'] = true;
}

$mail = [];
$enabled = $fail = $logged = false;
StatusMail::send(42, 'review');
$enabled = true;
StatusMail::send(42, 'offer');
StatusMail::send(42, 'withdrawn');
StatusMail::send(99, 'review');
Db::$email = 'invalid';
StatusMail::send(42, 'review');
if ($mail) {
    throw new RuntimeException('Sent mail when disabled, stale or missing a recipient.');
}

Db::$email = 'current@example.test';
StatusMail::send(42, 'review');
if (count($mail) !== 1 || $mail[0]['to'] !== Db::$email || !str_contains($mail[0]['body'], ApplicationView::label('review'))
    || !str_contains($mail[0]['body'], 'href="https://example.test/index.php?page=custom&amp;route=jobs-application&amp;id=42"')) {
    throw new RuntimeException('Candidate, status or private application link missing.');
}

RateLimit::$allowed = false;
StatusMail::send(42, 'review');
if (count($mail) !== 1) {
    throw new RuntimeException('Rate limit ignored.');
}
RateLimit::$allowed = true;
$fail = true;
StatusMail::send(42, 'review');
if (!$logged || count($mail) !== 2) {
    throw new RuntimeException('Mail failure was not handled.');
}
echo "Application status mail checks passed.\n";
