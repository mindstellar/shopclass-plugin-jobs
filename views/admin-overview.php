<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

if (!defined('OC_ADMIN') || !Admin::allowed() || !isset($requests)) {
    exit;
}

$report = Reports::overview();
$stages = $report['stages'];
$cards = [
    [__('Open jobs', 'jobs'), $report['openings'], osc_search_url(['jobsOnly' => '1'])],
    [__('Applications in 30 days', 'jobs'), $report['recent'], Admin::url(Admin::APPLICATIONS, ['days' => 30])],
    [__('Interviews', 'jobs'), $stages['interview'] ?? 0, Admin::url(Admin::APPLICATIONS, ['stage' => 'interview'])],
    [__('Employer requests', 'jobs'), $report['requests'], $requests],
];
?>
<div class="jobs-metrics">
    <?php foreach ($cards as [$label, $count, $url]) { ?>
        <a href="<?= osc_esc_html($url) ?>">
            <span><?= osc_esc_html($label) ?> <i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
            <strong><?= (int) $count ?></strong>
        </a>
    <?php } ?>
</div>
<div class="jobs-columns">
    <section>
        <h2><?= osc_esc_html(__('Applications by stage', 'jobs')) ?></h2>
        <p><?= osc_esc_html(__('Current stage of all submissions', 'jobs')) ?></p>
        <?php foreach ([...ApplicationStore::STAGES, 'withdrawn'] as $stage) {
            $count = $stages[$stage] ?? 0;
            $label = ApplicationView::label($stage); ?>
            <a class="jobs-measure" href="<?= osc_esc_html(Admin::url(Admin::APPLICATIONS, ['stage' => $stage])) ?>">
                <span><?= osc_esc_html($label) ?></span>
                <meter min="0" max="<?= max(1, array_sum($stages)) ?>" value="<?= $count ?>" aria-label="<?= osc_esc_html($label) ?>"></meter>
                <b><?= $count ?></b>
            </a>
        <?php } ?>
    </section>
    <section>
        <h2><?= osc_esc_html(__('Jobs with the most applications', 'jobs')) ?></h2>
        <p><?= osc_esc_html(__('Applications received in the last 30 days', 'jobs')) ?></p>
        <?php foreach ($report['top'] as $row) {
            $job = (int) $row['fk_i_item_id']; ?>
            <a class="jobs-measure" href="<?= osc_esc_html(Admin::url(Admin::APPLICATIONS, ['job' => $job, 'days' => 30])) ?>">
                <span><?= osc_esc_html($report['titles'][$job] ?? '#' . $job) ?></span>
                <b><?= (int) $row['total'] ?></b>
            </a>
        <?php }
        if (!$report['top']) { ?>
            <p><?= osc_esc_html(__('No applications received in this period.', 'jobs')) ?></p>
        <?php } ?>
    </section>
</div>
