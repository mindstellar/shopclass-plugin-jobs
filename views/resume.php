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

if (!isset($user, $resumes) || !$user) {
    return;
}
$url = osc_esc_html(Applications::url('submit'));
?>
<section class="resume editor" id="jobs-resumes">
    <div class="between">
        <h2><?= osc_esc_html(__('Resumes', 'jobs')) ?></h2>
        <small><?= osc_esc_html(sprintf(__('%1$d of %2$d saved', 'jobs'), count($resumes), Resume::MAX_FILES)) ?></small>
    </div>
    <span class="hint"><?= osc_esc_html(__('Only you can see these files until you apply. Changes do not affect applications already sent.', 'jobs')) ?></span>
    <?php if ($days = Resume::days()) : ?>
        <span class="hint"><?= osc_esc_html(sprintf(_n('Saved resumes expire %d day after upload.', 'Saved resumes expire %d days after upload.', $days, 'jobs'), $days)) ?></span>
    <?php endif; ?>
    <?php foreach ($resumes as $index => $resume) :
        $fileId = (int) $resume['pk_i_id'];
        $name = $resume['s_label'] ?: $resume['s_filename']; ?>
        <div class="jobs-resume-entry">
            <div class="jobs-resume-title">
                <?php if ($resume['s_label'] !== '') : ?>
                    <strong><?= osc_esc_html($resume['s_label']) ?></strong>
                <?php endif; ?>
                <?php if ($index === 0) : ?>
                    <span class="jobs-default-file"><?= osc_esc_html(__('Default', 'jobs')) ?></span>
                <?php else : ?>
                    <form class="nocsrf" method="post" action="<?= $url ?>">
                        <?= ApplicationView::fields('primary', $fileId) ?>
                        <button class="textlink" type="submit" aria-label="<?= osc_esc_html(sprintf(__('Make default: %s', 'jobs'), $name)) ?>">
                            <?= osc_esc_html(__('Make default', 'jobs')) ?>
                        </button>
                    </form>
                <?php endif; ?>
                <small><?= osc_esc_html(\mindstellar\utility\Formatting::bytes((int) $resume['bytes'])) ?> · <?= ApplicationView::date($resume['dt_saved'], 'M j, Y') ?></small>
            </div>
            <?= ApplicationView::download($resume['s_filename'], file: $fileId) ?>
            <details>
                <summary aria-label="<?= osc_esc_html(sprintf(__('Manage resume: %s', 'jobs'), $name)) ?>"><?= osc_esc_html(__('Manage resume', 'jobs')) ?></summary>
                <?php require __DIR__ . '/resume-editor.php'; ?>
                <form class="nocsrf jobs-resume-remove" method="post" action="<?= $url ?>">
                    <?= ApplicationView::fields('remove', $fileId) ?>
                    <label class="oe-check"><input type="checkbox" name="confirm" value="yes" required>
                        <?= osc_esc_html(__('Remove this PDF from my profile', 'jobs')) ?>
                    </label>
                    <button class="btn link danger" type="submit"><?= osc_esc_html(__('Remove saved resume', 'jobs')) ?></button>
                </form>
            </details>
        </div>
    <?php endforeach;
    unset($resume); ?>
    <?php if (count($resumes) < Resume::MAX_FILES) : ?>
        <details class="jobs-new-resume" <?= $resumes ? '' : 'open' ?>>
            <summary><?= osc_esc_html(__('Add a resume', 'jobs')) ?></summary>
            <?php require __DIR__ . '/resume-editor.php'; ?>
        </details>
    <?php endif; ?>
</section>
