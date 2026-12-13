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

if (!isset($row)) {
    return;
}
$history = array_reverse(json_decode($row['s_history'], true, 512, JSON_THROW_ON_ERROR));
$id = (int) $row['pk_i_id'];
$owner = (int) $row['fk_i_employer_id'];
?>
<a class="back" href="<?= osc_esc_html(Applications::url('applications')) ?>">
    <?= self::icon('arrow-left', 16) ?> <?= osc_esc_html(__('Applications', 'jobs')) ?>
</a>
<div class="between heading">
    <h1><?= osc_esc_html($row['s_title']) ?></h1>
    <?= self::badge($row['s_stage']) ?>
</div>
<?php $profile = function_exists('careers_company_url') ? careers_company_url($owner) : osc_user_public_profile_url($owner); ?>
<div class="companylink">
    <?= self::logo($owner, $row['s_company'], 36) ?>
    <?php if ($profile) { ?>
        <a href="<?= osc_esc_html($profile) ?>"><?= osc_esc_html($row['s_company']) ?></a>
    <?php } else {
        echo osc_esc_html($row['s_company']);
    }
    self::verification($owner, $row['s_company']); ?>
</div>
<?php if ($row['s_hold_reason'] !== null) : ?>
    <section class="jobs-hold" role="status">
        <h2><?= osc_esc_html(__('Hidden from the employer', 'jobs')) ?></h2>
        <p><?= osc_esc_html($row['s_hold_reason']) ?></p>
        <a class="textlink" href="<?= osc_esc_html(osc_contact_url()) ?>"><?= osc_esc_html(__('Contact the site team', 'jobs')) ?></a>
    </section>
<?php endif; ?>
<div class="pair progression">
    <section>
        <?php if ($row['s_stage'] === 'interview' && $row['s_hold_reason'] === null) {
            require __DIR__ . '/interview.php';
        } ?>
        <h2><?= osc_esc_html(__('Application history', 'jobs')) ?></h2>
        <ol class="jobs-history">
            <?php foreach ($history as $i => [$stage, $date]) : ?>
                <li class="step" <?= !$i ? 'aria-current="step"' : '' ?>>
                    <?= self::icon($i ? 'check-circle' : 'check-circle-fill', 20) ?>
                    <div>
                        <b><?= osc_esc_html(self::label($stage)) ?></b>
                        <time datetime="<?= osc_esc_html(str_replace(' ', 'T', $date) . 'Z') ?>">
                            <?= self::date($date, 'M j, Y, g:i a T') ?>
                        </time>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>
    <section>
        <h2><?= osc_esc_html(__('Your submission', 'jobs')) ?></h2>
        <?php if ($row['s_filename'] !== '') : ?>
            <?= self::download($row['s_filename'], $id) ?>
        <?php else : ?>
            <p class="hint"><?= osc_esc_html(__('The resume is no longer available.', 'jobs')) ?></p>
        <?php endif; ?>
        <p><?= nl2br(osc_esc_html($row['s_note'] !== '' ? $row['s_note'] : __('No cover note added.', 'jobs'))) ?></p>
        <a class="textlink" href="<?= osc_esc_html(osc_item_url_ns((int) $row['fk_i_item_id'])) ?>"><?= osc_esc_html(__('View job', 'jobs')) ?> <?= self::icon('arrow-right', 15) ?></a>
    </section>
</div>
<?php if (ApplicationStore::canWithdraw($row['s_stage'])) : ?>
    <details>
        <summary class="danger"><?= osc_esc_html(__('Withdraw application', 'jobs')) ?></summary>
        <form class="editor nocsrf" action="<?= osc_esc_html(Applications::url('submit')) ?>" method="post">
            <?= self::fields('withdraw', $id) ?>
            <p><?= osc_esc_html(__('The hiring team will lose access to your submission. You cannot apply to this job again.', 'jobs')) ?></p>
            <button class="btn secondary danger" name="confirm" value="yes" type="submit"><?= osc_esc_html(__('Confirm withdrawal', 'jobs')) ?></button>
        </form>
    </details>
<?php endif; ?>
