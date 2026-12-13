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

if (!isset($item, $job)) {
    return;
}
?>
<div class="wrap apply">
    <a class="back" href="<?= osc_esc_html(osc_item_url_from_item($item)) ?>"><?= self::icon('arrow-left', 16) ?> <?= osc_esc_html(__('Back to job', 'jobs')) ?></a>
    <div class="feed">
        <section>
            <h1><?= osc_esc_html(sprintf(__('Apply for %s', 'jobs'), $item['s_title'])) ?></h1>
            <form class="editor nocsrf" method="post" enctype="multipart/form-data" action="<?= osc_esc_html(Applications::url('submit')) ?>">
                <input type="hidden" name="employer" value="<?= (int) $item['fk_i_user_id'] ?>">
                <?= self::fields('apply', (int) $item['pk_i_id']) ?>
                <h3><?= osc_esc_html(__('Contact details', 'jobs')) ?></h3>
                <div class="pair">
                    <label class="field">
                        <?= osc_esc_html(__('Full name', 'jobs')) ?>
                        <input autocomplete="name" name="name" maxlength="100" value="<?= osc_esc_html(osc_logged_user_name()) ?>" required>
                    </label>
                    <label class="field">
                        <?= osc_esc_html(__('Email', 'jobs')) ?>
                        <input autocomplete="email" name="email" type="email" maxlength="254" value="<?= osc_esc_html(osc_logged_user_email()) ?>" required>
                    </label>
                </div>
                <h3><?= osc_esc_html(__('Resume', 'jobs')) ?></h3>
                <?php if ($saved && $saved['bytes'] > Resume::limit()) : ?>
                    <p class="hint"><?= osc_esc_html(__('Your saved resume exceeds the current size limit. Upload a smaller PDF for this application.', 'jobs')) ?></p>
                    <?php $saved = null; ?>
                <?php elseif ($saved) : ?>
                    <?= self::download($saved['s_filename']) ?>
                    <input type="hidden" name="saved" value="<?= osc_esc_html($saved['digest']) ?>">
                <?php endif; ?>
                <label class="field">
                    <?= osc_esc_html(Resume::label((bool) $saved)) ?>
                    <input type="hidden" name="MAX_FILE_SIZE" value="<?= Resume::limit() ?>">
                    <input name="resume" type="file" accept=".pdf,application/pdf" <?= $saved ? '' : 'required' ?>>
                </label>
                <label class="field">
                    <?= osc_esc_html(__('Note to the hiring team (optional)', 'jobs')) ?>
                    <textarea name="note" rows="5" maxlength="5000"></textarea>
                </label>
                <p class="hint"><?= osc_esc_html(sprintf(__('Your contact information, resume and note will be shared with %s.', 'jobs'), $item['s_company'])) ?></p>
                <?php if ($days = Resume::days()) : ?>
                    <p class="hint"><?= osc_esc_html(sprintf(_n('The PDF attached to this application expires %d day after you apply.', 'The PDF attached to this application expires %d days after you apply.', $days, 'jobs'), $days)) ?></p>
                <?php endif; ?>
                <button type="submit" class="btn primary"><?= osc_esc_html(__('Send application', 'jobs')) ?> <?= self::icon('arrow-right') ?></button>
            </form>
        </section>
        <aside class="bioside">
            <?= self::logo((int) $item['fk_i_user_id'], $item['s_company'], 50) ?>
            <h2><?= osc_esc_html($item['s_company']) ?><?php self::verification((int) $item['fk_i_user_id'], $item['s_company']); ?></h2>
            <p><?= osc_esc_html(implode(' · ', array_filter([$item['s_city'] ?? '', $job['mode_label'], $job['type_label']]))) ?></p>
            <?php if ($job['pay'] !== '') : ?>
                <span class="pay"><?= osc_esc_html($job['pay']) ?> <small>/ <?= osc_esc_html($job['unit_label']) ?></small></span>
            <?php endif; ?>
        </aside>
    </div>
</div>
