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

if (!isset($user) || !$user) {
    return;
}
?>
<section class="resume editor">
    <h2><?= osc_esc_html(__('Resume', 'jobs')) ?></h2>
    <?php if ($saved) : ?>
        <?= ApplicationView::download($saved['s_filename']) ?>
        <form class="nocsrf" method="post" action="<?= osc_esc_html(Applications::url('submit')) ?>">
            <?= ApplicationView::fields('remove') ?>
            <button class="btn link danger" type="submit"><?= osc_esc_html(__('Remove saved resume', 'jobs')) ?></button>
        </form>
    <?php endif; ?>
    <form class="editor nocsrf" method="post" action="<?= osc_esc_html(Applications::url('submit')) ?>" enctype="multipart/form-data">
        <?= ApplicationView::fields('replace') ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= Resume::limit() ?>">
        <label class="field">
            <?= osc_esc_html(Resume::label()) ?>
            <input type="file" name="resume" accept=".pdf,application/pdf" required>
        </label>
        <span class="hint"><?= osc_esc_html(__('Only you can see this file until you apply. Changes do not affect applications already sent.', 'jobs')) ?></span>
        <?php if ($days = Resume::days()) : ?>
            <span class="hint"><?= osc_esc_html(sprintf(_n('Saved resumes expire %d day after upload.', 'Saved resumes expire %d days after upload.', $days, 'jobs'), $days)) ?></span>
        <?php endif; ?>
        <button class="btn secondary" type="submit"><?= osc_esc_html(__('Save resume', 'jobs')) ?></button>
    </form>
</section>
