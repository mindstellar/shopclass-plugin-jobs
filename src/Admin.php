<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use mindstellar\admin\ListPaging;
use Params;

final class Admin
{
    public const OVERVIEW = 'jobs-overview';
    public const APPLICATIONS = 'jobs-inbox';
    public const EMPLOYERS = 'jobs-employers';

    public static function register(): void
    {
        $file = osc_plugin_folder(dirname(__DIR__) . '/index.php') . 'views/admin.php';
        foreach (array_keys(self::pages()) as $route) {
            osc_add_route($route, $route . '/?$', $route, $file);
        }
        osc_add_hook('admin_menu_init', [self::class, 'menu']);
        osc_add_hook('init_admin', [self::class, 'handle']);
    }

    public static function pages(): array
    {
        return [
            self::OVERVIEW => __('Overview', 'jobs'),
            self::APPLICATIONS => __('Applications', 'jobs'),
            self::EMPLOYERS => __('Employers', 'jobs'),
        ];
    }

    public static function menu(): void
    {
        osc_add_admin_submenu_divider('plugins', __('Jobs', 'jobs'), 'jobs', 'administrator');
        foreach (self::pages() as $key => $label) {
            osc_add_admin_submenu_page('plugins', $label, self::url($key), $key, 'administrator');
        }
        osc_add_admin_submenu_page('plugins', __('Job settings', 'jobs'), osc_settings_page_url('jobs'), 'settings-page-jobs', 'administrator');
    }

    public static function url(string $route, array $args = []): string
    {
        $query = http_build_query($args, '', '&', PHP_QUERY_RFC3986);
        return osc_route_admin_url($route) . ($query !== '' ? '&' . $query : '');
    }

    public static function allowed(): bool
    {
        return defined('OC_ADMIN') && OC_ADMIN && osc_is_admin_user_logged_in() && !osc_is_moderator();
    }

    public static function handle(): void
    {
        $route = Params::getParamString('route');
        if (!isset(self::pages()[$route]) || Params::getParamString('page') !== 'plugins'
            || Params::getParamString('action') !== 'renderplugin') {
            return;
        }
        if (!self::allowed()) {
            osc_redirect_to(osc_admin_base_url(true));
        }
        header('Cache-Control: private, no-store');
        osc_add_hook('admin_header', static function (): void {
            $css = osc_plugin_url(dirname(__DIR__) . '/index.php') . 'assets/admin.css';
            echo '<link rel="stylesheet" href="' . osc_esc_html(osc_asset_url_versioned($css)) . '">';
        });
        osc_admin_plugin_page($route, [
            'title' => __('Jobs', 'jobs'),
            'heading' => __('Jobs', 'jobs'),
            'actions' => [['icon' => 'bi-gear', 'title' => __('Job settings', 'jobs'), 'url' => osc_settings_page_url('jobs')]],
        ]);
        if (Params::getServerParam('REQUEST_METHOD') !== 'POST') {
            return;
        }

        osc_csrf_check();
        $action = Params::getParamString('jobs_action');
        $id = Params::getParamInt('record');
        $reason = trim(Params::getParamString('reason', false, true, false));
        $changed = false;
        if ($id > 0 && $route === self::APPLICATIONS) {
            if ($action === 'hold') {
                $changed = ApplicationStore::moderate($id, $reason);
            } elseif ($action === 'release') {
                $changed = ApplicationStore::moderate($id, null);
            }
        } elseif ($id > 0 && $route === self::EMPLOYERS) {
            if ($action === 'verify') {
                $changed = Employers::verify($id, Params::getParamString('identity'));
            } elseif ($action === 'unverify') {
                $changed = Employers::forget($id);
            }
        }
        if ($changed) {
            \Log::getInstance()->insertLog('jobs', $action, $id, '', 'admin', osc_logged_admin_id());
            osc_add_flash_ok_message(match ($action) {
                'hold' => __('Application hidden from the employer.', 'jobs'),
                'release' => __('Application restored.', 'jobs'),
                'verify' => __('Employer verified.', 'jobs'),
                default => __('Verification removed.', 'jobs'),
            }, 'admin');
        } else {
            osc_add_flash_error_message(__('Nothing changed. Check the current details and try again.', 'jobs'), 'admin');
        }
        osc_redirect_to(self::url($route, self::filters()));
    }

    public static function filters(): array
    {
        $stage = Params::getParamString('stage');
        return array_filter([
            'stage' => in_array($stage, [...ApplicationStore::STAGES, 'withdrawn', 'hidden'], true) ? $stage : '',
            'days' => Params::getParamInt('days') === 30 ? 30 : 0,
            'job' => max(0, Params::getParamInt('job')),
            'q' => mb_substr(trim(Params::getParamString('q', false, true, false)), 0, 80),
            'p' => ListPaging::page('p'),
        ], static fn ($value) => $value !== '' && $value !== 0);
    }
}
