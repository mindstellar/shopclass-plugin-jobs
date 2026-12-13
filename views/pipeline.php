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

if (empty($employer) || empty($board)) {
    return;
}
if (!$total) { ?>
    <div class="empty"><h3><?= osc_esc_html(__('No matching applicants', 'jobs')) ?></h3></div>
    <?php return;
}
?>
<p class="pipeline-hint"><?= osc_esc_html(__('Drag a card or use Move to change its stage. Choosing Interview opens the scheduler.', 'jobs')) ?></p>
<div class="pipeline" data-confirm="<?= osc_esc_html(__('This changes the candidate’s status and clears any scheduled interview. Continue?', 'jobs')) ?>">
    <?php foreach (ApplicationStore::STAGES as $lane) :
        $cards = $rows[$lane] ?? [];
        $count = $totals[$lane] ?? 0;
        $url = self::listUrl(true, $job, $lane, query: $query);
        ?>
        <section class="pipeline-lane" data-stage="<?= osc_esc_html($lane) ?>" aria-labelledby="lane-<?= osc_esc_html($lane) ?>">
            <h2 id="lane-<?= osc_esc_html($lane) ?>">
                <a href="<?= osc_esc_html($url) ?>"><?= self::badge($lane) ?> <span><?= (int) $count ?></span></a>
            </h2>
            <?php if (!$cards) : ?>
                <p><?= osc_esc_html(__('No applicants', 'jobs')) ?></p>
            <?php endif; ?>
            <?php foreach ($cards as $card) :
                $id = (int) $card['pk_i_id'];
                ?>
                <article class="pipeline-card" draggable="true">
                    <a href="<?= osc_esc_html(Applications::url('applicant', $id)) ?>" draggable="false">
                        <?= self::avatar($card['s_name']) ?>
                        <span>
                            <strong><?= osc_esc_html($card['s_name']) ?></strong>
                            <small><?= osc_esc_html($card['s_title']) ?></small>
                            <small><?= sprintf(osc_esc_html(__('Applied %s', 'jobs')), self::date($card['dt_applied'])) ?></small>
                        </span>
                    </a>
                    <form class="nocsrf" method="post" action="<?= osc_esc_html(Applications::url('move')) ?>">
                        <?= self::fields('move', $id) ?>
                        <input type="hidden" name="revision" value="<?= osc_esc_html($card['revision']) ?>">
                        <input type="hidden" name="job" value="<?= (int) $job ?>">
                        <input type="hidden" name="q" value="<?= osc_esc_html($query) ?>">
                        <select name="stage" required aria-label="<?= osc_esc_html(sprintf(__('New stage for %s', 'jobs'), $card['s_name'])) ?>">
                            <option value=""><?= osc_esc_html(__('Move to…', 'jobs')) ?></option>
                            <?php foreach (ApplicationStore::STAGES as $target) :
                                if ($target !== $lane) : ?>
                                    <option value="<?= osc_esc_html($target) ?>"><?= osc_esc_html(self::label($target)) ?></option>
                                <?php endif;
                            endforeach; ?>
                        </select>
                        <button class="btn secondary" type="submit" aria-label="<?= osc_esc_html(sprintf(__('Move %s', 'jobs'), $card['s_name'])) ?>">
                            <?= osc_esc_html(__('Move', 'jobs')) ?>
                        </button>
                    </form>
                </article>
            <?php endforeach; ?>
            <?php if ($count > count($cards)) : ?>
                <a class="textlink" href="<?= osc_esc_html($url) ?>"><?= osc_esc_html(sprintf(__('View all %d', 'jobs'), $count)) ?> <?= self::icon('arrow-right', 15) ?></a>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
