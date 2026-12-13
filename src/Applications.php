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

use mindstellar\database\Db;
use mindstellar\listing\ListingStatus;
use Params;

final class Applications
{
    private const PAGES = ['apply', 'applications', 'application', 'applicants', 'applicant'];

    public static function register(): void
    {
        $folder = osc_plugin_folder(dirname(__DIR__) . '/index.php');
        $end = '/?(?:\?.*)?$';
        foreach (self::PAGES as $page) {
            $path = 'jobs/' . $page;
            osc_add_route('jobs-' . $page, $path . $end, $path, $folder . 'views/applications.php');
        }
        osc_add_route_hook('jobs-submit', 'jobs/submit' . $end, 'jobs/submit');
        osc_add_route_hook('jobs-resume', 'jobs/resume' . $end, 'jobs/resume');
        osc_add_hook('jobs-submit', [ApplicationActions::class, 'handle']);
        osc_add_hook('jobs-resume', [self::class, 'download']);
        osc_add_hook('init_custom', [self::class, 'prepare']);
        osc_add_hook('account_page_after', static function (string $page): void {
            if ($page === 'user-profile' && !defined('CAREERS_THEME')) {
                echo '<div class="jobs-applications jobs-default">';
                self::resumeField();
                echo '</div>';
            }
        });
        osc_add_hook('header', static function (): void {
            if (self::page() || osc_is_user_profile()) {
                if (osc_is_user_profile() || self::page() === 'apply') {
                    osc_enqueue_style('jobs-resumes', osc_plugin_url(dirname(__DIR__) . '/index.php') . 'assets/resumes.css');
                }
                osc_enqueue_style('jobs-applications', osc_plugin_url(dirname(__DIR__) . '/index.php') . 'assets/applications.css');
            }
        }, 1);
        osc_add_filter('user_menu_filter', [self::class, 'menu']);
        osc_add_filter('personal_data_export', [ApplicationStore::class, 'export']);
    }

    public static function uninstall(): void
    {
        Db::execute('DROP TABLE IF EXISTS ' . DB_TABLE_PREFIX . 't_jobs_application');
        Db::execute('DROP TABLE IF EXISTS ' . DB_TABLE_PREFIX . 't_jobs_resume');
    }

    public static function menu(array $items): array
    {
        if (self::canApply(self::userId()) || self::hasHistory()) {
            $items[] = ['name' => __('Applications', 'jobs'), 'url' => self::url('applications'), 'class' => 'opt_jobs_applications'];
        }
        if (Listings::isEmployer()) {
            $items[] = ['name' => __('Applicants', 'jobs'), 'url' => self::url('applicants'), 'class' => 'opt_jobs_applicants'];
        }

        return $items;
    }

    public static function requirePost(): void
    {
        header('Cache-Control: private, no-store');
        if (Params::getServerParam('REQUEST_METHOD') !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            exit;
        }
        osc_csrf_check();
    }

    public static function withQuery(string $url, array $params): string
    {
        $query = http_build_query($params, '', '&');

        return $query === '' ? $url : $url . (str_contains($url, '?') ? '&' : '?') . $query;
    }

    public static function url(string $page, int $id = 0): string
    {
        $url = (string) osc_route_url('jobs-' . $page);

        return $id > 0 ? self::withQuery($url, ['id' => $id]) : $url;
    }

    public static function userId(): int
    {
        return osc_is_web_user_logged_in() ? (int) osc_logged_user_id() : 0;
    }

    public static function counts(array $itemIds): array
    {
        return ApplicationStore::counts(self::userId(), $itemIds);
    }

    public static function newCount(): int
    {
        return ApplicationStore::totals(self::userId(), true)['applied'] ?? 0;
    }

    public static function latest(): void
    {
        $rows = ApplicationStore::page(self::userId(), true, limit: 4);
        if (!$rows) {
            return;
        }
        echo '<div class="between sect"><h2>' . osc_esc_html(__('Latest applicants', 'jobs')) . '</h2><a class="textlink" href="'
            . osc_esc_html(self::url('applicants')) . '">' . osc_esc_html(__('View all', 'jobs')) . '</a></div>';
        ApplicationView::rows($rows, true);
    }

    public static function resumeField(): void
    {
        if ($user = self::userId()) {
            $resumes = Resume::library($user);
            require dirname(__DIR__) . '/views/resume.php';
        }
    }

    public static function sentForItems(array $ids): array
    {
        return ApplicationStore::sentForItems(self::userId(), $ids);
    }

    public static function hasHistory(): bool
    {
        static $history = [];
        $user = self::userId();

        return $user && ($history[$user] ??= (bool) ApplicationStore::totals($user, false));
    }

    public static function canApply(int $user): bool
    {
        return $user > 0 && (osc_settings_value('jobs', 'employers_apply') || !Listings::isEmployer($user));
    }

    public static function cta(array $item, ?array $sentIds = null): string
    {
        $user = self::userId();
        $id = (int) ($item['pk_i_id'] ?? 0);
        $owner = (int) ($item['fk_i_user_id'] ?? 0);
        $job = Listings::get($id);
        if (!$id || !$owner || !$job) {
            return '';
        }
        if ($owner === $user && Listings::isEmployer($owner)) {
            $url = self::url('applicants', $id);
            $label = __('View applicants', 'jobs');
        } elseif ($user && ($sent = $sentIds === null ? ApplicationStore::sent($user, $id) : (int) ($sentIds[$id] ?? 0))) {
            $url = self::url('application', $sent);
            $label = __('View application', 'jobs');
        } elseif (!ListingStatus::isLive($item) || !Listings::isOpen($id)) {
            return '<b>' . osc_esc_html(__('Applications closed', 'jobs')) . '</b>';
        } elseif ($user && !self::canApply($user)) {
            return '<b>' . osc_esc_html(__('Employer accounts cannot apply', 'jobs')) . '</b>';
        } elseif ($job['apply_url'] !== '') {
            return '<a class="btn primary jobs-cta" rel="nofollow noreferrer noopener" href="' . osc_esc_html($job['apply_url']) . '">'
                . osc_esc_html(__('Apply on employer website', 'jobs')) . '</a>';
        } else {
            $url = self::url('apply', $id);
            $label = $user ? __('Apply now', 'jobs') : __('Sign in to apply', 'jobs');
            if (!$user) {
                $url = osc_user_login_url($url);
            }
        }

        return '<a class="btn primary jobs-cta" href="' . osc_esc_html($url) . '">' . osc_esc_html($label) . '</a>';
    }

    public static function opening(int $id, int $user): ?array
    {
        $item = $id > 0 ? \Item::getInstance()->findByPrimaryKey($id) : null;
        $owner = (int) ($item['fk_i_user_id'] ?? 0);
        $job = Listings::get($id);
        if (!self::canApply($user) || !$owner || $owner === $user || !$job || $job['apply_url'] !== '' || !Listings::isEmployer($owner)
            || !ListingStatus::isLive($item) || !Listings::isOpen($id)) {
            return null;
        }
        $employer = \User::getInstance()->findByPrimaryKey($owner);
        if (empty($employer['b_enabled']) || empty($employer['b_active'])) {
            return null;
        }
        $item['s_company'] = $employer['s_name'];

        return $item;
    }

    public static function download(): never
    {
        header('Cache-Control: private, no-store');
        $user = self::userId();
        if (!$user) {
            http_response_code(404);
            exit;
        }
        Resume::download(Params::getParamInt('id'), $user, Params::getParamInt('file'));
    }

    public static function page(): string
    {
        $route = Params::getParamString('route');
        $page = substr($route, 5);

        return str_starts_with($route, 'jobs-') && in_array($page, self::PAGES, true) ? $page : '';
    }

    public static function prepare(): void
    {
        $page = self::page();
        if ($page === '') {
            return;
        }
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: same-origin');
        $user = self::userId();
        $id = Params::getParamInt('id');
        if (!$user) {
            osc_redirect_to(osc_user_login_url(self::url($page, $id)));
        }
        if (in_array($page, ['applicants', 'applicant'], true) && !Listings::isEmployer($user)) {
            osc_redirect_to(osc_user_profile_url() . '#roles');
        }
        if ($page === 'apply' && ($sent = ApplicationStore::sent($user, $id))) {
            osc_redirect_to(self::url('application', $sent));
        }
        $title = match ($page) {
            'apply' => __('Apply for a job', 'jobs'),
            'applications' => __('Applications', 'jobs'),
            'application' => __('Application details', 'jobs'),
            'applicants' => __('Applicants', 'jobs'),
            'applicant' => __('Applicant details', 'jobs'),
        };
        osc_add_filter('meta_title_filter', static fn () => $title . ' · ' . osc_page_title());
        ApplicationView::prepare($page, $id, $user);
    }
}
