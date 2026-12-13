<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use mindstellar\database\Db;
use mindstellar\search\AlertEnvelope;
use Params;

final class SavedSearches
{
    public const GROUP = 'jobs_searches';
    public const LIMIT = 20;
    public const MAX_NAME = 70;

    public static function register(): void
    {
        osc_add_route_hook('jobs-searches', 'jobs/searches/?(?:\?.*)?$', 'jobs/searches');
        osc_add_hook('jobs-searches', [self::class, 'handle']);
        osc_add_hook('delete_user', static function (int $id): void {
            osc_kv_delete(self::GROUP, (string) $id);
        });
        osc_add_filter('personal_data_export', static function ($data, $id = 0) {
            if (is_array($data) && (int) $id > 0) {
                $data['data']['jobs_searches'] = [
                    'retention' => 'deleted',
                    'why' => __('Job searches saved to your account.', 'jobs'),
                    'rows' => array_values(self::read((int) $id)),
                ];
            }

            return $data;
        });
    }

    private static function read(int $user): array
    {
        return (array) osc_kv_get(self::GROUP, (string) $user, []);
    }

    public static function all(): array
    {
        $user = Applications::userId();

        return $user ? self::read($user) : [];
    }

    public static function url(string $search): string
    {
        $params = AlertEnvelope::validate($search);
        if ($params === null) {
            return '';
        }
        foreach (['sCity', 'sCountry', 'sRegion', 'sCityArea', 'sLocale'] as $key) {
            if (isset($params[$key])) {
                $params[$key] = implode(',', $params[$key]);
            }
        }

        return osc_search_url($params);
    }

    public static function handle(): never
    {
        $user = Applications::userId();
        if (Params::getServerParam('REQUEST_METHOD') !== 'POST' || !$user || !defined('CAREERS_THEME')) {
            osc_redirect_to(osc_search_url());
        }
        osc_csrf_check();
        $name = trim(Params::getParamString('name', false, true, false));
        $action = Params::getParamString('operation');
        $id = Params::getParamString('key');
        $search = $action === 'save' ? AlertEnvelope::fromToken(Params::getParamString('alert')) : null;
        $error = Db::transaction(static function () use ($user, $action, $id, $search, $name): string {
            Db::scalar('SELECT pk_i_id FROM ' . DB_TABLE_PREFIX . 't_user WHERE pk_i_id = ? FOR UPDATE', [$user]);
            $rows = self::read($user);
            if ($action === 'remove' && isset($rows[$id])) {
                unset($rows[$id]);
            } elseif ($name === '' || mb_strlen($name) > self::MAX_NAME) {
                return sprintf(__('Use a search name of up to %d characters.', 'jobs'), self::MAX_NAME);
            } elseif ($action === 'rename' && isset($rows[$id])) {
                $rows[$id]['name'] = $name;
            } elseif ($action === 'save' && $search !== null) {
                $id = hash('sha256', $search);
                if (!isset($rows[$id]) && count($rows) >= self::LIMIT) {
                    return __('Remove a saved search before adding another.', 'jobs');
                }
                $rows = [$id => ['name' => $name, 'search' => $search]] + $rows;
            } else {
                return __('This search is unavailable. Try a new search.', 'jobs');
            }
            osc_kv_set(self::GROUP, (string) $user, $rows);

            return '';
        });
        if ($error !== '') {
            osc_add_flash_error_message($error);
        } else {
            osc_add_flash_ok_message($action === 'remove' ? __('Search removed.', 'jobs') : __('Search saved.', 'jobs'));
        }
        osc_redirect_to(osc_route_url('careers-saved') . '#searches');
    }
}
