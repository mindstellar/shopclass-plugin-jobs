<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

if (!defined('OC_ADMIN') || !Admin::allowed() || !isset($detail, $filters)) {
    exit;
}

$application = Reports::application($detail);
$back = Admin::url(Admin::APPLICATIONS, $filters);
?>
<a href="<?= osc_esc_html($back) ?>"><?= osc_esc_html(__('Back to applications', 'jobs')) ?></a>
<?php
if (!$application) {
    osc_admin_callout('warning', __('This application no longer exists.', 'jobs'));
    return;
}
$reason = $application['s_hold_reason'];
?>
<section class="jobs-review">
    <h2><?= osc_esc_html($application['s_title']) ?></h2>
    <p><?= osc_esc_html($application['s_company']) ?></p>
    <dl>
        <dt><?= osc_esc_html(__('Candidate', 'jobs')) ?></dt>
        <dd><?= osc_esc_html($application['s_name']) ?></dd>
        <dt><?= osc_esc_html(__('Stage', 'jobs')) ?></dt>
        <dd><?= osc_esc_html(ApplicationView::label($application['s_stage'])) ?></dd>
        <dt><?= osc_esc_html(__('Received', 'jobs')) ?></dt>
        <dd><?= osc_admin_when($application['dt_applied'] . ' UTC') ?></dd>
    </dl>
    <?php if ($application['s_stage'] !== 'withdrawn') { ?>
        <h3><?= osc_esc_html(__('Cover note', 'jobs')) ?></h3>
        <p><?= nl2br(osc_esc_html($application['s_note'] ?: __('No cover note added.', 'jobs'))) ?></p>
        <form method="post" action="<?= osc_esc_html($back) ?>">
            <input type="hidden" name="record" value="<?= $detail ?>">
            <?php if ($reason !== null) { ?>
                <h3><?= osc_esc_html(__('Hidden from the employer', 'jobs')) ?></h3>
                <p><?= osc_esc_html($reason) ?></p>
                <button class="btn btn-submit" name="jobs_action" value="release"><?= osc_esc_html(__('Restore application', 'jobs')) ?></button>
            <?php } else { ?>
                <h3><?= osc_esc_html(__('Hide from employer', 'jobs')) ?></h3>
                <p><?= osc_esc_html(__('The employer will lose access to this submission and its resume until you restore it.', 'jobs')) ?></p>
                <label for="jobs-reason"><?= osc_esc_html(__('Reason shown to the candidate', 'jobs')) ?></label>
                <textarea id="jobs-reason" class="form-control" name="reason" rows="3" maxlength="<?= ApplicationStore::HOLD_LIMIT ?>" required></textarea>
                <button class="btn btn-dim" name="jobs_action" value="hold"><?= osc_esc_html(__('Hide application', 'jobs')) ?></button>
            <?php } ?>
        </form>
    <?php } ?>
</section>
