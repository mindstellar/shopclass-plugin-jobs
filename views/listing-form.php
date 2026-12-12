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

use mindstellar\currency\Money;

if (!defined('ABS_PATH')) {
    exit;
}

$decimals = Money::decimals($currency);
$step = Money::fromMicros(10 ** (6 - $decimals), $decimals);
$options = static function (array $values, string $selected): void {
    foreach ($values as $value => $label) { ?>
        <option value="<?= osc_esc_html($value) ?>"<?= $value === $selected ? ' selected' : '' ?>><?= osc_esc_html($label) ?></option>
    <?php }
};
?>
<?php if ($optional) { ?>
    <label><input type="checkbox" name="jobs_enabled" value="1" <?= $job ? 'checked' : '' ?>>
        <?= osc_esc_html(__('Accept job applications for this listing', 'jobs')) ?>
    </label>
<?php } ?>
<div class="jobs-fields"  data-currency="<?= osc_esc_html($currency) ?>">
    <div class="trio">
        <label class="field">
            <?= osc_esc_html(__('Workplace', 'jobs')) ?>
            <select name="job[mode]"<?= $optional ? '' : ' required' ?>>
                <?php $options(JobDetails::modes(), $job['mode'] ?? 'On-site'); ?>
            </select>
        </label>
        <label class="field">
            <?= osc_esc_html(__('Job type', 'jobs')) ?>
            <select name="job[type]"<?= $optional ? '' : ' required' ?>>
                <?php $options(JobDetails::types(), $job['type'] ?? 'Full-time'); ?>
            </select>
        </label>
        <label class="field">
            <?= osc_esc_html(__('Apply by', 'jobs')) ?>
            <input name="job[deadline]" type="date" min="<?= osc_esc_html($minDate) ?>" value="<?= osc_esc_html($job['deadline'] ?? '') ?>"<?= $optional ? '' : ' required' ?>>
        </label>
    </div>
    <div class="trio jobs-pay">
        <?php foreach (['low' => __('Minimum (%s)', 'jobs'), 'high' => __('Maximum (%s)', 'jobs')] as $key => $label) { ?>
            <label class="field">
                <?= osc_esc_html(sprintf($label, $symbol)) ?>
                <input name="job[<?= $key ?>]" type="number" min="<?= $step ?>" step="<?= $step ?>" max="999999999.999"
                       inputmode="decimal" value="<?= osc_esc_html($job[$key] ?? '') ?>"<?= $optional ? '' : ' required' ?>>
            </label>
        <?php } ?>
        <label class="field">
            <?= osc_esc_html(__('Pay period', 'jobs')) ?>
            <select name="job[unit]"<?= $optional ? '' : ' required' ?>>
                <?php $options(JobDetails::units(), $job['unit'] ?? 'year'); ?>
            </select>
        </label>
    </div>
    <?php foreach (['tasks' => __('Responsibilities, one per line', 'jobs'), 'skills' => __('Requirements, one per line', 'jobs')] as $key => $label) { ?>
        <label class="field">
            <?= osc_esc_html($label) ?>
            <textarea name="job[<?= $key ?>]" rows="4" maxlength="<?= JobDetails::MAX_TEXT ?>"<?= $optional ? '' : ' required' ?>><?= osc_esc_html($job[$key] ?? '') ?></textarea>
        </label>
    <?php } ?>
</div>
