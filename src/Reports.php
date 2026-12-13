<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use mindstellar\database\Db;
use mindstellar\listing\ListingStore;
use mindstellar\user\role\UserRoleStore;

final class Reports
{
    private const LIMIT = 20;

    public static function overview(): array
    {
        $prefix = DB_TABLE_PREFIX;
        [$open, $args] = Listings::openCondition('i.pk_i_id');
        $live = implode(' AND ', \Item::liveConditions('i.'));
        $openings = Db::scalar("SELECT COUNT(*) FROM {$prefix}t_jobs_listing j JOIN {$prefix}t_item i
            ON i.pk_i_id = j.fk_i_item_id WHERE $live AND $open", $args);
        $counts = Db::select("SELECT s_stage, COUNT(*) AS total FROM {$prefix}t_jobs_application GROUP BY s_stage");
        $stages = array_map('intval', array_column($counts, 'total', 's_stage'));
        $requests = (new UserRoleStore())->countWaiting([Listings::EMPLOYER]);
        $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        $recent = Db::scalar("SELECT COUNT(*) FROM {$prefix}t_jobs_application WHERE dt_applied >= ?",
            [$since]);
        $top = Db::select("SELECT fk_i_item_id, COUNT(*) AS total FROM {$prefix}t_jobs_application
            WHERE dt_applied >= ? GROUP BY fk_i_item_id ORDER BY total DESC, fk_i_item_id DESC LIMIT 6",
            [$since]);
        $titles = ListingStore::titles(array_column($top, 'fk_i_item_id'));

        return compact('openings', 'requests', 'stages', 'recent', 'top', 'titles');
    }

    public static function applications(array $filters): array
    {
        $where = [];
        $args = [];
        if (isset($filters['stage'])) {
            if ($filters['stage'] === 'hidden') {
                $where[] = 's_hold_reason IS NOT NULL';
            } else {
                $where[] = 's_stage = ?';
                $args[] = $filters['stage'];
            }
        }
        if (isset($filters['days'])) {
            $where[] = 'dt_applied >= ?';
            $args[] = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        }
        if (isset($filters['job'])) {
            $where[] = 'fk_i_item_id = ?';
            $args[] = $filters['job'];
        }
        if (isset($filters['q'])) {
            $where[] = '(LOCATE(?, s_name) OR LOCATE(?, s_title) OR LOCATE(?, s_company))';
            array_push($args, ...array_fill(0, 3, $filters['q']));
        }
        $from = ' FROM ' . DB_TABLE_PREFIX . 't_jobs_application' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');

        return self::page($filters, $from, $args,
            'pk_i_id, s_title, s_company, s_name, s_stage, s_hold_reason, dt_applied, fk_i_item_id',
            'dt_applied DESC, pk_i_id DESC');
    }

    public static function application(int $id): ?array
    {
        return Db::selectOne(
            "SELECT pk_i_id, s_title, s_company, s_name, s_stage, s_hold_reason, dt_applied, fk_i_item_id,
             CASE WHEN s_stage <> 'withdrawn' THEN s_note END AS s_note
             FROM " . DB_TABLE_PREFIX . 't_jobs_application WHERE pk_i_id = ?', [$id]
        );
    }

    public static function employers(array $filters): array
    {
        $prefix = DB_TABLE_PREFIX;
        $from = " FROM {$prefix}t_user_role r JOIN {$prefix}t_user u ON u.pk_i_id = r.fk_i_user_id
            LEFT JOIN {$prefix}t_key_value k ON k.s_group = ? AND k.s_key = CAST(u.pk_i_id AS CHAR)
            WHERE r.s_role = ? AND r.s_state = 'held' AND u.b_enabled = 1 AND u.b_active = 1";
        $args = [Employers::GROUP, Listings::EMPLOYER];
        if (isset($filters['q'])) {
            $from .= ' AND (LOCATE(?, u.s_name) OR LOCATE(?, u.s_email))';
            array_push($args, $filters['q'], $filters['q']);
        }

        return self::page($filters, $from, $args,
            'u.pk_i_id, u.s_name, u.s_email, u.s_website, u.b_company, r.dt_date, k.s_value', 'r.fk_i_user_id DESC');
    }

    private static function page(array $filters, string $from, array $args, string $columns, string $order): array
    {
        $total = (int) Db::scalar('SELECT COUNT(*)' . $from, $args);
        $pages = max(1, (int) ceil($total / self::LIMIT));
        $page = min($pages, $filters['p'] ?? 1);
        $offset = ($page - 1) * self::LIMIT;
        $rows = Db::select("SELECT $columns $from ORDER BY $order LIMIT " . self::LIMIT . " OFFSET $offset", $args);

        return compact('rows', 'total', 'page', 'pages');
    }
}
