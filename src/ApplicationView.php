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

use Params;

final class ApplicationView
{
    private static ?array $data = null;

    public static function prepare(string $page, int $id, int $user): void
    {
        $employer = in_array($page, ['applicants', 'applicant'], true);
        if ($page === 'apply') {
            $item = Applications::opening($id, $user);
            if (!$item) {
                osc_add_flash_info_message(__('This job is not accepting applications.', 'jobs'));
                osc_redirect_to(osc_search_url());
            }
            self::$data = ['item' => $item, 'job' => Listings::get($id), 'resumes' => Resume::library($user)];
        } elseif ($page === 'application' || $page === 'applicant') {
            $row = ApplicationStore::find($id, $user, $employer);
            if (!$row) {
                \Rewrite::getInstance()->set_location('error');
                http_response_code(404);
                osc_current_web_theme_path(osc_locate_template(['404.php'], '404'));
                exit;
            }
            self::$data = ['row' => $row];
        } else {
            $job = $employer ? max(0, $id) : 0;
            $query = $employer ? Pipeline::query() : '';
            $board = $employer && Params::getParamString('view') === 'board';
            $stage = Params::getParamString('stage');
            if (!$employer || $board || !in_array($stage, ApplicationStore::STAGES, true)) {
                $stage = '';
            }
            $totals = ApplicationStore::totals($user, $employer, $job, $query);
            $total = array_sum($totals);
            $pages = (int) ceil(($stage ? ($totals[$stage] ?? 0) : $total) / ApplicationStore::PER_PAGE);
            $number = max(1, min($pages, Params::getParamInt('p', 1)));
            $rows = $board ? ApplicationStore::board($user, $job, $query)
                : ApplicationStore::page($user, $employer, $job, $stage, $number, query: $query);
            $roles = $employer ? ApplicationStore::roles($user) : [];
            $next = !$employer ? ApplicationStore::upcoming($user) : null;
            self::$data = compact('employer', 'job', 'query', 'board', 'stage', 'totals', 'total', 'pages', 'number', 'rows', 'roles', 'next');
        }
    }

    public static function render(): void
    {
        if (!self::$data) {
            return;
        }
        $template = match (Applications::page()) {
            'apply' => 'apply',
            'application' => 'application',
            'applicant' => 'applicant',
            'applications', 'applicants' => 'list',
        };
        extract(self::$data, EXTR_SKIP);
        echo defined('CAREERS_THEME') ? '<div class="jobs-applications">' : '<div class="jobs-applications jobs-default">';
        require dirname(__DIR__) . '/views/' . $template . '.php';
        echo '</div>';
    }

    public static function rows(array $rows, bool $employer): void
    {
        if (!$employer) {
            Employers::prime(array_column($rows, 'fk_i_employer_id'));
            (new \mindstellar\user\UserQuery())->primeAvatars(array_column($rows, 'fk_i_employer_id'));
        }
        require dirname(__DIR__) . '/views/rows.php';
    }

    public static function listUrl(
        bool $employer,
        int $job,
        string $stage = '',
        int $number = 1,
        string $query = '',
        bool $board = false
    ): string {
        $base = Applications::url($employer ? 'applicants' : 'applications', $job);
        $query = http_build_query([
            'stage' => $stage !== '' ? $stage : null,
            'p' => $number > 1 ? $number : null,
            'q' => $query !== '' ? $query : null,
            'view' => $board ? 'board' : null,
        ]);

        return $base . ($query === '' ? '' : (str_contains($base, '?') ? '&' : '?') . $query);
    }

    public static function label(string $stage): string
    {
        return match ($stage) {
            'applied' => __('Applied', 'jobs'),
            'review' => __('In review', 'jobs'),
            'shortlisted' => __('Shortlisted', 'jobs'),
            'interview' => __('Interview', 'jobs'),
            'declined' => __('Declined', 'jobs'),
            'offer' => __('Offer', 'jobs'),
            'withdrawn' => __('Withdrawn', 'jobs'),
            default => __('All', 'jobs'),
        };
    }

    public static function badge(string $stage): string
    {
        $status = match ($stage) {
            'review' => 'In review',
            default => ucfirst($stage),
        };

        return '<span class="status" data-status="' . osc_esc_html($status) . '">' . osc_esc_html(self::label($stage)) . '</span>';
    }

    public static function verification(int $id, string $name): void
    {
        if (function_exists('careers_verification')) {
            careers_verification($id, $name);
        } elseif (Employers::verified($id, $name)) {
            echo ' · ' . osc_esc_html(__('Verified employer', 'jobs'));
        }
    }

    public static function logo(int $id, string $company, int $size = 42): string
    {
        if (function_exists('careers_logo')) {
            return careers_logo(['fk_i_user_id' => $id, 's_contact_name' => $company], $size);
        }

        return self::avatar($company);
    }

    public static function avatar(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), 3);
        $initials = mb_substr($parts[0], 0, 1) . mb_substr($parts[1] ?? '', 0, 1);

        return '<span aria-hidden="true" class="avatar">' . osc_esc_html(mb_strtoupper($initials)) . '</span>';
    }

    public static function icon(string $name, int $size = 18): string
    {
        return function_exists('careers_icon') ? careers_icon($name, $size) : '';
    }

    public static function date(string $utc, string $format = 'M j'): string
    {
        return osc_esc_html(osc_format_date($utc . ' UTC', $format));
    }

    public static function download(string $name, int $id = 0, int $file = 0): string
    {
        $url = Applications::url('resume', $id);
        if ($file > 0) {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'file=' . $file;
        }

        return '<a class="file" href="' . osc_esc_html($url) . '">'
            . self::icon('file-earmark-text', 21) . '<span class="grow">' . osc_esc_html($name)
            . '</span>' . self::icon('download') . '</a>';
    }

    public static function fields(string $action, int $id = 0): string
    {
        return osc_csrf_token_form() . '<input type="hidden" name="jobs_action" value="' . osc_esc_html($action)
            . '"><input type="hidden" name="id" value="' . $id . '">';
    }
}
