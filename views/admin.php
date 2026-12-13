<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use Params;

if (!defined('OC_ADMIN') || !Admin::allowed()) {
    http_response_code(403);
    exit;
}

$route = Params::getParamString('route');
$filters = Admin::filters();
$tabs = [];
foreach (Admin::pages() as $name => $label) {
    $tabs[] = ['label' => $label, 'url' => Admin::url($name), 'active' => $route === $name];
}
$tabs[] = ['label' => __('Settings', 'jobs'), 'url' => osc_settings_page_url('jobs')];
$requests = osc_admin_base_url(true) . '?page=users&requests=1&role=' . Listings::EMPLOYER;
$inbox = $route === Admin::APPLICATIONS;
$detail = $inbox ? Params::getParamInt('record') : 0;
?>
<div class="jobs-admin">
<?php
osc_admin_tab_nav($tabs);
if ($route === Admin::OVERVIEW) {
    require __DIR__ . '/admin-overview.php';
} elseif ($detail > 0) {
    require __DIR__ . '/admin-review.php';
} elseif ($inbox || $route === Admin::EMPLOYERS) {
    $results = $inbox ? Reports::applications($filters) : Reports::employers($filters);
    $labels = ['' => __('All stages', 'jobs'), 'hidden' => __('Hidden', 'jobs')];
    foreach ([...ApplicationStore::STAGES, 'withdrawn'] as $stage) {
        $labels[$stage] = ApplicationView::label($stage);
    }
    if (!$inbox) { ?>
        <div class="jobs-toolbar">
            <p><?= osc_esc_html(__('Verify a company after checking its identity. A badge does not grant hiring access.', 'jobs')) ?></p>
            <a class="btn btn-dim" href="<?= osc_esc_html($requests) ?>"><?= osc_esc_html(__('Review requests', 'jobs')) ?></a>
            <a class="btn btn-dim" href="<?= osc_esc_html(osc_admin_base_url(true) . '?page=users&action=settings') ?>"><?= osc_esc_html(__('Role settings', 'jobs')) ?></a>
        </div>
    <?php }
    $searchLabel = $inbox ? __('Candidate, job or company', 'jobs') : __('Employer name or email', 'jobs');
    ?>
    <form class="jobs-toolbar nocsrf" role="search" action="<?= osc_esc_html(osc_admin_base_url(true)) ?>" method="get">
        <input type="hidden" name="page" value="plugins">
        <input type="hidden" name="action" value="renderplugin">
        <input type="hidden" name="route" value="<?= osc_esc_html($route) ?>">
        <?php if ($inbox && isset($filters['days'])) { ?>
            <input type="hidden" name="days" value="30">
            <b><?= osc_esc_html(__('Last 30 days', 'jobs')) ?></b>
        <?php }
        if ($inbox && isset($filters['job'])) { ?>
            <input type="hidden" name="job" value="<?= $filters['job'] ?>">
            <b><?= osc_esc_html(sprintf(__('Job #%d', 'jobs'), $filters['job'])) ?></b>
        <?php } ?>
        <input type="search" class="form-control" name="q" maxlength="80" value="<?= osc_esc_html($filters['q'] ?? '') ?>"
               aria-label="<?= osc_esc_html($searchLabel) ?>" placeholder="<?= osc_esc_html($searchLabel) ?>">
        <?php if ($inbox) { ?>
            <select class="form-select" name="stage" aria-label="<?= osc_esc_html(__('Stage', 'jobs')) ?>">
                <?php foreach ($labels as $value => $label) { ?>
                    <option value="<?= osc_esc_html($value) ?>"<?= $value === ($filters['stage'] ?? '') ? ' selected' : '' ?>><?= osc_esc_html($label) ?></option>
                <?php } ?>
            </select>
        <?php } ?>
        <button class="btn btn-submit" type="submit"><?= osc_esc_html(__('Filter', 'jobs')) ?></button>
        <?php if (count($filters) > 1) { ?>
            <a href="<?= osc_esc_html(Admin::url($route)) ?>"><?= osc_esc_html(__('Clear', 'jobs')) ?></a>
        <?php } ?>
        <span><?= osc_esc_html(sprintf(_n('%d result', '%d results', $results['total'], 'jobs'), $results['total'])) ?></span>
    </form>
    <?php
    $rows = [];
    if ($inbox) {
        require __DIR__ . '/admin-applications.php';
    } else {
        require __DIR__ . '/admin-employers.php';
    }
    if ($results['pages'] > 1) { ?>
        <nav class="jobs-toolbar" aria-label="<?= osc_esc_html(__('Result pages', 'jobs')) ?>">
            <?php foreach ([-1 => __('Previous', 'jobs'), 1 => __('Next', 'jobs')] as $delta => $label) {
                $page = $results['page'] + $delta;
                if ($page >= 1 && $page <= $results['pages']) { ?>
                    <a class="btn btn-dim" href="<?= osc_esc_html(Admin::url($route, ['p' => $page] + $filters)) ?>"><?= osc_esc_html($label) ?></a>
                <?php }
            } ?>
            <span><?= osc_esc_html(sprintf(__('Page %1$d of %2$d', 'jobs'), $results['page'], $results['pages'])) ?></span>
        </nav>
    <?php }
}
?>
</div>
