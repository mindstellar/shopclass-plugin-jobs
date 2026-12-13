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

final class Pipeline
{
    public static function register(): void
    {
        osc_add_route_hook('jobs-move', 'jobs/move/?(?:\?.*)?$', 'jobs/move');
        osc_add_hook('jobs-move', [self::class, 'handle']);
        osc_add_hook('header', static function (): void {
            if (Applications::page() !== 'applicants') {
                return;
            }
            $assets = osc_plugin_url(dirname(__DIR__) . '/index.php') . 'assets/';
            osc_enqueue_style('jobs-pipeline', osc_asset_url_versioned($assets . 'pipeline.css'));
            if (Params::getParamString('view') === 'board') {
                osc_register_script('jobs-pipeline', osc_asset_url_versioned($assets . 'pipeline.js'));
                osc_enqueue_script('jobs-pipeline');
            }
        }, 2);
    }

    public static function query(): string
    {
        return mb_substr(trim(Params::getParamString('q', false, true, false)), 0, 100);
    }

    public static function handle(): never
    {
        header('Cache-Control: private, no-store');
        if (Params::getServerParam('REQUEST_METHOD') !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            exit;
        }
        osc_csrf_check();
        $user = Applications::userId();
        if (!$user || !Listings::isEmployer($user)) {
            http_response_code(403);
            exit;
        }
        $id = Params::getParamInt('id');
        $stage = Params::getParamString('stage');
        if (!ApplicationStore::move($id, $user, Params::getParamString('revision'), $stage)) {
            osc_add_flash_error_message(__('This application changed or is unavailable. Check the board and try again.', 'jobs'));
        } elseif ($stage === 'interview') {
            $url = Applications::url('applicant', $id);
            osc_redirect_to($url . '&schedule=1#jobs-interview');
        } else {
            osc_add_flash_ok_message(sprintf(__('Moved to %s.', 'jobs'), ApplicationView::label($stage)));
        }
        osc_redirect_to(ApplicationView::listUrl(true, max(0, Params::getParamInt('job')), query: self::query(), board: true));
    }
}
