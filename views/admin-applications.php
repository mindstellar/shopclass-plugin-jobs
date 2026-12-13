<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

if (!defined('OC_ADMIN') || !Admin::allowed() || !isset($results, $filters)) {
    exit;
}

foreach ($results['rows'] as $row) {
    $detailUrl = Admin::url(Admin::APPLICATIONS, ['record' => (int) $row['pk_i_id']] + $filters);
    $rows[] = [
        'candidate' => ['html' => '<strong><a href="' . osc_esc_html($detailUrl) . '">' . osc_esc_html($row['s_name']) . '</a></strong>'],
        'job' => ['html' => osc_esc_html($row['s_title']) . '<small>' . osc_esc_html($row['s_company']) . '</small>'],
        'stage' => ApplicationView::label($row['s_stage']),
        'date' => ['html' => osc_admin_when($row['dt_applied'] . ' UTC')],
        'access' => $row['s_hold_reason'] !== null ? ['status' => ['inactive', __('Hidden', 'jobs')]] : '—',
        'open' => ['html' => '<a class="btn btn-sm btn-dim" href="' . osc_esc_html($detailUrl) . '">' . osc_esc_html(__('Review', 'jobs')) . '</a>'],
    ];
}
osc_admin_table([
    'candidate' => __('Candidate', 'jobs'),
    'job' => __('Job', 'jobs'),
    'stage' => __('Stage', 'jobs'),
    'date' => __('Received', 'jobs'),
    'access' => __('Moderation', 'jobs'),
    'open' => ['label' => __('Actions', 'jobs'), 'hide_label' => true, 'col_name' => false],
], $rows, ['stack' => true, 'empty' => ['title' => __('No applications found', 'jobs')]]);
