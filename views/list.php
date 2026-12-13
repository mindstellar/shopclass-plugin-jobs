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

if (!isset($employer)) {
    return;
}
?>
<div class="between heading">
    <h1><?= osc_esc_html($employer ? __('Applicants', 'jobs') : __('Applications', 'jobs')) ?></h1>
    <?php if ($employer) : ?>
        <form method="get" class="row nocsrf" action="<?= osc_esc_html(Applications::url('applicants')) ?>">
            <?php if (!osc_rewrite_enabled()) : ?>
                <input type="hidden" name="page" value="custom">
                <input type="hidden" name="route" value="jobs-applicants">
            <?php endif; ?>
            <select name="id" aria-label="<?= osc_esc_html(__('Filter jobs', 'jobs')) ?>">
                <option value=""><?= osc_esc_html(__('All jobs', 'jobs')) ?></option>
                <?php foreach ($roles as $roleId => $title) : ?>
                    <option value="<?= (int) $roleId ?>" <?= $job === (int) $roleId ? 'selected' : '' ?>><?= osc_esc_html($title) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn secondary" type="submit"><?= osc_esc_html(__('Filter', 'jobs')) ?></button>
        </form>
    <?php else : ?>
        <a class="textlink" href="<?= osc_esc_html(osc_search_url()) ?>"><?= osc_esc_html(__('Find jobs', 'jobs')) ?> <?= self::icon('arrow-right', 15) ?></a>
    <?php endif; ?>
</div>
<?php if ($employer) : ?>
    <div class="stages">
        <?php foreach (array_merge([''], ApplicationStore::STAGES) as $tab) : ?>
            <a class="btn link <?= $stage === $tab ? 'selected' : '' ?>" <?= $stage === $tab ? 'aria-current="page"' : '' ?> href="<?= osc_esc_html(self::listUrl(true, $job, $tab)) ?>">
                <?= osc_esc_html(self::label($tab)) ?> <small><?= $tab === '' ? $total : ($totals[$tab] ?? 0) ?></small>
            </a>
        <?php endforeach; ?>
    </div>
<?php else : ?>
    <?php if ($next) : ?>
        <a class="meeting" href="<?= osc_esc_html(Applications::url('application', (int) $next['pk_i_id'])) ?>">
            <span class="date"><small><?= mb_strtoupper(self::date($next['dt_interview'], 'M')) ?></small><strong><?= self::date($next['dt_interview'], 'j') ?></strong></span>
            <span class="grow">
                <b><?= osc_esc_html(sprintf(__('Interview with %s', 'jobs'), $next['s_company'])) ?><?php
                    self::verification((int) $next['fk_i_employer_id'], $next['s_company']); ?></b>
                <span class="sub"><?= self::date($next['dt_interview'], 'l, g:i a T') ?></span>
            </span>
            <span class="textlink"><?= osc_esc_html(__('Details', 'jobs')) ?> <?= self::icon('arrow-right') ?></span>
        </a>
    <?php endif; ?>
    <div class="sect"><h2><?= osc_esc_html(sprintf(__('All applications (%d)', 'jobs'), $total)) ?></h2></div>
<?php endif; ?>
<?php if ($rows) : ?>
    <?php self::rows($rows, $employer); ?>
<?php else : ?>
    <div class="empty">
        <h3><?= osc_esc_html($employer ? __('No matching applicants', 'jobs') : __('No applications yet', 'jobs')) ?></h3>
        <?php if ($employer && ($job || $stage)) : ?>
            <a class="textlink" href="<?= osc_esc_html(Applications::url('applicants')) ?>"><?= osc_esc_html(__('Clear filters', 'jobs')) ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($pages > 1) : ?>
    <nav class="between sect" aria-label="<?= osc_esc_html(__('Applications', 'jobs')) ?>">
        <?php if ($number > 1) : ?>
            <a class="textlink" href="<?= osc_esc_html(self::listUrl($employer, $job, $stage, $number - 1)) ?>"><?= osc_esc_html(__('Previous', 'jobs')) ?></a>
        <?php endif; ?>
        <span><?= osc_esc_html(sprintf(__('Page %1$d of %2$d', 'jobs'), $number, $pages)) ?></span>
        <?php if ($number < $pages) : ?>
            <a class="textlink" href="<?= osc_esc_html(self::listUrl($employer, $job, $stage, $number + 1)) ?>"><?= osc_esc_html(__('Next', 'jobs')) ?></a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
