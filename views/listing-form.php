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

$maxDate = ListingSettings::deadline(true);
if ($maxDate !== '') {
    $maxDate = max($maxDate, $stored['deadline'] ?? '');
}
$private = !ListingSettings::salaryVisible();
$decimals = Money::decimals($currency);
$step = Money::fromMicros(10 ** (6 - $decimals), $decimals);
$options = static function (array $values, string $selected): void {
    foreach ($values as $value => $label) { ?>
        <option value="<?= osc_esc_html($value) ?>"<?= (string) $value === $selected ? ' selected' : '' ?>><?= osc_esc_html($label) ?></option>
    <?php }
};
?>
<?php if ($optional) { ?>
    <label><input type="checkbox" name="jobs_enabled" value="1" <?= $job ? 'checked' : '' ?>>
        <?= osc_esc_html(__('Accept job applications for this listing', 'jobs')) ?>
    </label>
<?php } ?>
<div class="jobs-fields" data-salary="<?= $private ? 'hidden' : 'public' ?>" data-currency="<?= osc_esc_html($currency) ?>">
    <div class="trio">
        <label class="field">
            <?= osc_esc_html(__('Workplace', 'jobs')) ?>
            <select name="job[mode]"<?= $optional ? '' : ' required' ?>>
                <?php $options(JobDetails::modes($stored['mode'] ?? ''), $job['mode'] ?? ''); ?>
            </select>
        </label>
        <label class="field">
            <?= osc_esc_html(__('Job type', 'jobs')) ?>
            <select name="job[type]"<?= $optional ? '' : ' required' ?>>
                <?php $options(JobDetails::types($stored['type'] ?? ''), $job['type'] ?? ''); ?>
            </select>
        </label>
        <label class="field">
            <?= osc_esc_html(__('Apply by', 'jobs')) ?>
            <input name="job[deadline]" type="date" min="<?= osc_esc_html($minDate) ?>"
                   <?= $maxDate !== '' ? 'max="' . osc_esc_html($maxDate) . '"' : '' ?>
                   value="<?= osc_esc_html($job['deadline'] ?? ListingSettings::deadline()) ?>"<?= $optional ? '' : ' required' ?>>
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
    <?php if ($private) { ?>
        <small class="hint"><?= osc_esc_html(__('The salary is saved privately and does not appear on the listing or in search.', 'jobs')) ?></small>
    <?php } ?>
    <?php if (ListingSettings::externalAllowed()) { ?>
        <label class="field">
            <?= osc_esc_html(__('Application link (optional)', 'jobs')) ?>
            <input type="url" name="job[apply_url]" placeholder="https://" maxlength="2048"
                   value="<?= osc_esc_html($job['apply_url'] ?? '') ?>">
            <small class="hint"><?= osc_esc_html(__('Use an HTTPS link to your hiring page. Leave blank to collect applications here.', 'jobs')) ?></small>
        </label>
    <?php } elseif (!empty($stored['apply_url'])) { ?>
        <div class="field">
            <p><?= osc_esc_html(__('External links are disabled. This job is paused until you switch to this site or links are allowed again.', 'jobs')) ?></p>
            <label class="oe-check"><input type="checkbox" name="job[use_local]" value="1">
                <?= osc_esc_html(__('Accept applications here instead and remove the link', 'jobs')) ?>
            </label>
        </div>
    <?php } ?>
    <?php foreach (['tasks' => __('Responsibilities, one per line', 'jobs'), 'skills' => __('Requirements, one per line', 'jobs')] as $key => $label) { ?>
        <label class="field">
            <?= osc_esc_html($label) ?>
            <textarea name="job[<?= $key ?>]" rows="4" maxlength="<?= JobDetails::MAX_TEXT ?>"<?= $optional ? '' : ' required' ?>><?= osc_esc_html($job[$key] ?? '') ?></textarea>
        </label>
    <?php } ?>
</div>
