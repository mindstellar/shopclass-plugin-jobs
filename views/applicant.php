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
$id = (int) $row['pk_i_id'];
$stageValue = \Params::getParamString('schedule') === '1' ? 'interview' : $row['s_stage'];
$zone = $row['s_interview_zone'] ?: date_default_timezone_get();
$zones = array_unique([$zone, ...\DateTimeZone::listIdentifiers()]);
$interview = $row['dt_interview']
    ? (new \DateTimeImmutable($row['dt_interview'] . ' UTC'))->setTimezone(new \DateTimeZone($zone))->format('Y-m-d\TH:i')
    : '';
?>
<a class="back" href="<?= osc_esc_html(Applications::url('applicants')) ?>">
    <?= self::icon('arrow-left', 16) ?> <?= osc_esc_html(__('Applicants', 'jobs')) ?>
</a>
<div class="between heading">
    <h1><?= osc_esc_html($row['s_name']) ?></h1>
    <?= self::badge($row['s_stage']) ?>
</div>
<div class="sub">
    <?= osc_esc_html($row['s_title']) ?> <i></i>
    <?= sprintf(osc_esc_html(__('Applied %s', 'jobs')), self::date($row['dt_applied'], 'M j, Y')) ?>
</div>
<div class="pair progression">
    <section>
        <h2><?= osc_esc_html(__('Candidate', 'jobs')) ?></h2>
        <p><a class="textlink" href="mailto:<?= osc_esc_html(rawurlencode($row['s_email'])) ?>"><?= osc_esc_html($row['s_email']) ?></a></p>
        <h3><?= osc_esc_html(__('Cover note', 'jobs')) ?></h3>
        <p><?= nl2br(osc_esc_html($row['s_note'] !== '' ? $row['s_note'] : __('No note attached.', 'jobs'))) ?></p>
        <?php if ($row['s_filename'] !== '') : ?>
            <?= self::download($row['s_filename'], $id) ?>
        <?php else : ?>
            <p class="hint"><?= osc_esc_html(__('The resume is no longer available.', 'jobs')) ?></p>
        <?php endif; ?>
        <?php if ($interview) {
            require __DIR__ . '/interview.php';
        } ?>
    </section>
    <form class="editor review nocsrf" method="post" action="<?= osc_esc_html(Applications::url('submit')) ?>">
        <?= self::fields('review', $id) ?>
        <label class="field">
            <?= osc_esc_html(__('Application stage', 'jobs')) ?>
            <select name="stage">
                <?php foreach (ApplicationStore::STAGES as $stage) : ?>
                    <option value="<?= osc_esc_html($stage) ?>" <?= $stage === $stageValue ? 'selected' : '' ?>><?= osc_esc_html(self::label($stage)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <details id="jobs-interview" <?= $stageValue === 'interview' ? 'open' : '' ?>>
            <summary><?= osc_esc_html(__('Schedule an interview', 'jobs')) ?></summary>
            <p class="hint"><?= osc_esc_html(__('Choose the Interview stage to share these details with the candidate.', 'jobs')) ?></p>
            <label class="field">
                <?= osc_esc_html(__('Date and time', 'jobs')) ?>
                <input type="datetime-local" name="interview" value="<?= osc_esc_html($interview) ?>">
            </label>
            <label class="field">
                <?= osc_esc_html(__('Time zone', 'jobs')) ?>
                <select name="interview_zone">
                    <?php foreach ($zones as $name) : ?>
                        <option value="<?= osc_esc_html($name) ?>" <?= $zone === $name ? 'selected' : '' ?>>
                            <?= osc_esc_html(str_replace('_', ' ', $name)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <?= osc_esc_html(__('Duration', 'jobs')) ?>
                <select name="interview_minutes">
                    <?php foreach (Interviews::DURATIONS as $minutes) : ?>
                        <option value="<?= $minutes ?>" <?= (int) $row['i_interview_minutes'] === $minutes ? 'selected' : '' ?>>
                            <?= osc_esc_html(sprintf(_n('%d minute', '%d minutes', $minutes, 'jobs'), $minutes)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <?= osc_esc_html(__('Video meeting link (optional)', 'jobs')) ?>
                <input type="url" name="meeting_url" value="<?= osc_esc_html($row['s_meeting_url'] ?? '') ?>" maxlength="2048"
                       placeholder="https://" autocomplete="off" aria-describedby="meeting-hint">
                <small id="meeting-hint"><?= osc_esc_html(__('Paste a Zoom, Google Meet or Microsoft Teams link.', 'jobs')) ?></small>
            </label>
            <label class="field">
                <?= osc_esc_html(__('Interview details', 'jobs')) ?>
                <textarea name="interview_info" rows="3" maxlength="1000"><?= osc_esc_html($row['s_interview_info'] ?? '') ?></textarea>
            </label>
        </details>
        <label class="field">
            <?= osc_esc_html(__('Private hiring notes', 'jobs')) ?>
            <textarea name="notes" rows="5" maxlength="5000"><?= osc_esc_html($row['s_private_notes'] ?? '') ?></textarea>
        </label>
        <button type="submit" class="btn primary"><?= osc_esc_html(__('Save review', 'jobs')) ?></button>
    </form>
</div>
