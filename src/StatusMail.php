<?php

/*
 * This file is part of the Jobs plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use mindstellar\database\Db;
use mindstellar\security\RateLimit;
use Throwable;

final class StatusMail
{
    /** The review has committed. Only the candidate's current account can open this link. */
    public static function send(int $applicationId, string $stage): void
    {
        try {
            if (!osc_settings_value('jobs', 'notify_status') || !in_array($stage, ApplicationStore::STAGES, true)) {
                return;
            }

            $recipient = Db::scalar(
                'SELECT u.s_email FROM ' . DB_TABLE_PREFIX . 't_jobs_application a
                 JOIN ' . DB_TABLE_PREFIX . 't_user u ON u.pk_i_id = a.fk_i_candidate_id
                 WHERE a.pk_i_id = ? AND a.s_stage = ? AND a.s_hold_reason IS NULL AND u.b_active = 1 AND u.b_enabled = 1',
                [$applicationId, $stage]
            );
            if (!is_string($recipient) || !osc_validate_email($recipient)
                || !RateLimit::hit('jobs_status', (string) $applicationId, 6, 3600, false)) {
                return;
            }

            $url = Applications::url('application', $applicationId);
            osc_sendMail([
                'to' => $recipient,
                'subject' => __('Your job application has been updated', 'jobs'),
                'body' => '<p>' . osc_esc_html(__('Current status', 'jobs')) . '</p>'
                    . '<p><strong>' . osc_esc_html(ApplicationView::label($stage)) . '</strong></p>'
                    . '<p><a href="' . osc_esc_html($url) . '">' . osc_esc_html(__('View your application', 'jobs')) . '</a></p>',
            ]);
        } catch (Throwable) {
            error_log('Jobs: could not send the application status email.');
        }
    }
}
