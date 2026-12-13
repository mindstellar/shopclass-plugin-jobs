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

if (!isset($rows, $employer)) {
    return;
}
foreach ($rows as $row) : ?>
    <a class="applicant" href="<?= osc_esc_html(Applications::url($employer ? 'applicant' : 'application', (int) $row['pk_i_id'])) ?>">
        <?= $employer ? self::avatar($row['s_name']) : self::logo((int) $row['fk_i_employer_id'], $row['s_company']) ?>
        <span class="grow">
            <b><?= osc_esc_html($employer ? $row['s_name'] : $row['s_title']) ?></b>
            <small><?= osc_esc_html($employer ? $row['s_title'] : $row['s_company']) ?><?php
                if (!$employer) {
                    self::verification((int) $row['fk_i_employer_id'], $row['s_company']);
                } ?></small>
        </span>
        <small><?= $employer ? self::date($row['dt_applied']) : sprintf(osc_esc_html(__('Sent %s', 'jobs')), self::date($row['dt_applied'])) ?></small>
        <?= self::badge($row['s_stage']) ?>
        <?= self::icon('chevron-right', 15) ?>
    </a>
<?php endforeach; ?>
