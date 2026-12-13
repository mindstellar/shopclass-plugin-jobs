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
    $id = (int) $row['pk_i_id'];
    $identity = Employers::identity($row);
    $verified = $row['b_company'] && $identity === json_decode((string) $row['s_value'], true);
    $edit = osc_admin_base_url(true) . '?page=users&action=edit&id=' . $id;
    $rows[] = [
        'employer' => ['html' => '<a href="' . osc_esc_html($edit) . '">' . osc_esc_html($row['s_name']) . '</a><small>' . osc_esc_html($row['s_email']) . '</small>'],
        'website' => $row['s_website'] ?: '—',
        'date' => ['html' => osc_admin_when($row['dt_date'] . ' UTC')],
        'badge' => $verified ? ['status' => ['active', __('Verified', 'jobs')]] : ($row['b_company'] ? __('Unverified', 'jobs') : __('Individual', 'jobs')),
        'check' => !$row['b_company'] ? '—' : ['render' => static function () use ($filters, $id, $identity, $verified): void { ?>
            <form method="post" action="<?= osc_esc_html(Admin::url(Admin::EMPLOYERS, $filters)) ?>">
                <input type="hidden" name="record" value="<?= $id ?>">
                <input type="hidden" name="identity" value="<?= osc_esc_html($identity) ?>">
                <button class="btn btn-sm btn-dim" name="jobs_action" value="<?= $verified ? 'unverify' : 'verify' ?>">
                    <?= osc_esc_html($verified ? __('Remove badge', 'jobs') : __('Verify company', 'jobs')) ?>
                </button>
            </form>
        <?php }],
    ];
}
osc_admin_table([
    'employer' => __('Employer', 'jobs'),
    'website' => __('Website', 'jobs'),
    'date' => __('Access granted', 'jobs'),
    'badge' => __('Company badge', 'jobs'),
    'check' => ['label' => __('Actions', 'jobs'), 'hide_label' => true, 'col_name' => false],
], $rows, ['stack' => true, 'empty' => ['title' => __('No employers found', 'jobs')]]);
