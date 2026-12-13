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

if (!isset($resumes)) {
    return;
}
$editing = isset($resume);
?>
<form class="editor nocsrf" method="post" action="<?= osc_esc_html(Applications::url('submit')) ?>" enctype="multipart/form-data">
    <?= ApplicationView::fields($editing ? 'replace' : 'add', (int) ($resume['pk_i_id'] ?? 0)) ?>
    <label class="field">
        <?= osc_esc_html(__('Private name (optional)', 'jobs')) ?>
        <input name="label" type="text" maxlength="<?= Resume::MAX_LABEL ?>" value="<?= osc_esc_html($resume['s_label'] ?? '') ?>"
            placeholder="<?= osc_esc_html(__('For example, customer support', 'jobs')) ?>">
    </label>
    <label class="field">
        <?= osc_esc_html(Resume::label()) ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= Resume::limit() ?>">
        <input type="file" name="resume" accept=".pdf,application/pdf" <?= $editing ? '' : 'required' ?>>
        <?php if ($editing) : ?>
            <small class="hint"><?= osc_esc_html(__('Leave the file empty to keep your PDF.', 'jobs')) ?></small>
        <?php endif; ?>
    </label>
    <button class="btn secondary" type="submit"><?= osc_esc_html(__('Save resume', 'jobs')) ?></button>
</form>
