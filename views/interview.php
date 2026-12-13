<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

if (!isset($row, $id)) {
    return;
}
$start = $row['dt_interview'];
$provider = Interviews::provider((string) $row['s_meeting_url']);
?>
<section class="jobs-appointment">
    <h2><?= self::icon('calendar-check', 20) ?> <?= osc_esc_html(__('Interview', 'jobs')) ?></h2>
    <?php if ($start) : ?>
        <time datetime="<?= osc_esc_html(str_replace(' ', 'T', $start) . 'Z') ?>">
            <?= self::date($start, 'l, F j, Y, g:i a T') ?>
        </time>
        <small><?= osc_esc_html(sprintf(_n('%d minute', '%d minutes', (int) $row['i_interview_minutes'], 'jobs'), $row['i_interview_minutes'])) ?></small>
    <?php endif; ?>
    <?php if (!empty($row['s_interview_info'])) : ?>
        <p><?= nl2br(osc_esc_html($row['s_interview_info'] ?? '')) ?></p>
    <?php endif; ?>
    <?php if ($provider !== '') : ?>
        <a class="btn primary" href="<?= osc_esc_html($row['s_meeting_url']) ?>" target="_blank" rel="noopener noreferrer">
            <?= self::icon('camera-video') ?>
            <?= osc_esc_html(sprintf(__('Join via %s', 'jobs'), $provider)) ?>
        </a>
    <?php endif; ?>
    <?php if ($start) : ?>
        <a class="textlink" href="<?= osc_esc_html(Applications::url('calendar', $id)) ?>" download>
            <?= self::icon('download', 15) ?> <?= osc_esc_html(__('Add to calendar', 'jobs')) ?>
        </a>
    <?php endif; ?>
</section>
