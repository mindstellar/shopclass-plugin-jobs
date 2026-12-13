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

if (!defined('ABS_PATH')) {
    exit;
}
?>
<section class="jobs-details">
    <?php if (Employers::verified((int) $item['fk_i_user_id'])) { ?>
        <strong><?= osc_esc_html(__('Verified employer', 'jobs')) ?></strong>
    <?php } ?>
    <h2><?= osc_esc_html(__('Job details', 'jobs')) ?></h2>
    <p><?= osc_esc_html($job['mode_label'] . ' · ' . $job['type_label']) ?></p>
    <?php if ($job['pay'] !== '') { ?>
        <strong><?= osc_esc_html($job['pay'] . ' / ' . $job['unit_label']) ?></strong>
    <?php } ?>
    <?php foreach (['tasks' => __('Responsibilities', 'jobs'), 'skills' => __('Requirements', 'jobs')] as $key => $label) { ?>
        <h3><?= osc_esc_html($label) ?></h3>
        <ul>
            <?php foreach (explode("\n", $job[$key]) as $line) { ?>
                <?php if (trim($line) !== '') { ?>
                    <li><?= osc_esc_html(trim($line)) ?></li>
                <?php } ?>
            <?php } ?>
        </ul>
    <?php } ?>
    <p><?= osc_esc_html(sprintf(__('Apply by %s', 'jobs'), osc_format_date($job['deadline']))) ?></p>
    <?= Applications::cta($item) ?>
</section>
