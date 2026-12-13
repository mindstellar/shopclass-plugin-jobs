<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use mindstellar\database\Db;
use mindstellar\job\JobWorker;
use mindstellar\security\RateLimit;
use Throwable;

final class Interviews
{
    private const REMINDER = 'jobs.interview_reminders';
    public const DURATIONS = [15, 30, 45, 60, 75, 90, 120];

    public static function register(): void
    {
        osc_add_route_hook('jobs-calendar', 'jobs/calendar/?(?:\?.*)?$', 'jobs/calendar');
        osc_add_hook('jobs-calendar', [InterviewCalendar::class, 'download']);
        osc_add_hook('header', static function (): void {
            if (in_array(Applications::page(), ['application', 'applicant', 'applications'], true)) {
                $url = osc_plugin_url(dirname(__DIR__) . '/index.php') . 'assets/';
                osc_enqueue_style('jobs-interviews', osc_asset_url_versioned($url . 'interviews.css'));
                osc_register_script('jobs-interviews', osc_asset_url_versioned($url . 'interviews.js'));
                osc_enqueue_script('jobs-interviews');
            }
        }, 1);
        osc_add_hook('cron_hourly', [self::class, 'remind']);
        osc_add_hook('register_jobs', static function (): void {
            osc_job_register_handler(self::REMINDER, [self::class, 'remind']);
        });
        osc_add_hook('init', [self::class, 'schedule']);
    }

    public static function provider(string $url): string
    {
        if ($url === '' || !JobDetails::validLink($url)) {
            return '';
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        if (($parts['port'] ?? 443) !== 443 || !preg_match('~^/[^/]+~', $path)) {
            return '';
        }

        return match (true) {
            (bool) preg_match('/(^|\.)zoom\.(us|com)$/D', $host) && preg_match('~^/(j|s|my|wc|join)/.+~', $path) => 'Zoom',
            $host === 'meet.google.com' => 'Google Meet',
            in_array($host, ['teams.microsoft.com', 'teams.live.com', 'teams.cloud.microsoft'], true)
                && preg_match('~^/(l/meetup-join|meet)/.+~', $path) => 'Microsoft Teams',
            default => '',
        };
    }

    /** The first visit after a quiet period also checks for reminders on sites without cron. */
    public static function schedule(): void
    {
        try {
            if (!osc_settings_value('jobs', 'interview_reminders') || osc_kv_get('jobs', 'interview_mail')) {
                return;
            }
            osc_kv_set('jobs', 'interview_mail', true, 300);
            if (Db::scalar('SELECT 1 FROM ' . DB_TABLE_PREFIX . "t_jobs_application WHERE s_stage = 'interview'
                    AND dt_interview > UTC_TIMESTAMP() AND dt_remind_at <= UTC_TIMESTAMP() LIMIT 1")
                && osc_job_ensure(self::REMINDER)) {
                JobWorker::afterResponse(self::REMINDER);
            }
        } catch (Throwable $error) {
            error_log('Jobs reminder scheduling failed (' . $error->getCode() . ').');
        }
    }

    public static function remind(): void
    {
        if (!osc_settings_value('jobs', 'interview_reminders')) {
            return;
        }
        try {
            $prefix = DB_TABLE_PREFIX;
            $due = Db::select(
                "SELECT a.pk_i_id, a.i_interview_revision, c.s_email
                 FROM {$prefix}t_jobs_application a
                 JOIN {$prefix}t_item i ON i.pk_i_id = a.fk_i_item_id AND i.fk_i_user_id = a.fk_i_employer_id
                 JOIN {$prefix}t_user c ON c.pk_i_id = a.fk_i_candidate_id AND c.b_active = 1 AND c.b_enabled = 1
                 JOIN {$prefix}t_user e ON e.pk_i_id = a.fk_i_employer_id AND e.b_active = 1 AND e.b_enabled = 1
                 JOIN {$prefix}t_user_role r ON r.fk_i_user_id = e.pk_i_id AND r.s_role = ? AND r.s_state = 'held'
                 WHERE a.s_stage = 'interview' AND a.s_hold_reason IS NULL
                 AND a.dt_interview > UTC_TIMESTAMP() AND a.dt_interview <= DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 DAY)
                 AND a.dt_remind_at <= UTC_TIMESTAMP() ORDER BY a.dt_interview LIMIT 5",
                [Listings::EMPLOYER]
            );
            foreach ($due as $row) {
                self::notify($row);
            }
        } catch (Throwable $error) {
            error_log('Jobs interview reminders failed (' . $error->getCode() . ').');
        }
    }

    private static function notify(array $row): void
    {
        $id = (int) $row['pk_i_id'];
        $version = [$id, $row['i_interview_revision']];
        $table = DB_TABLE_PREFIX . 't_jobs_application';
        // Claim only this schedule. A reschedule, hold or withdrawal supersedes the batch.
        if (Db::execute(
            "UPDATE $table SET dt_remind_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
             WHERE pk_i_id = ? AND i_interview_revision = ? AND s_stage = 'interview'
             AND dt_interview > UTC_TIMESTAMP() AND dt_remind_at <= UTC_TIMESTAMP() AND s_hold_reason IS NULL",
            $version
        ) !== 1 || !osc_validate_email($row['s_email']) || !RateLimit::hit('jobs_interview', (string) $id, 3, 86400, false)) {
            return;
        }
        $sent = osc_sendMail([
            'to' => $row['s_email'],
            'subject' => __('Upcoming interview reminder', 'jobs'),
            'body' => '<p>' . osc_esc_html(__('Your interview starts within the next 24 hours.', 'jobs')) . '</p>'
                . '<p><a href="' . osc_esc_html(Applications::url('application', $id)) . '">'
                . osc_esc_html(__('View interview details', 'jobs')) . '</a></p>',
        ]);
        if ($sent) {
            Db::execute("UPDATE $table SET dt_remind_at = NULL WHERE pk_i_id = ? AND i_interview_revision = ?", $version);
        }
    }
}
