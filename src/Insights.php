<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use mindstellar\database\Db;
use mindstellar\listing\ListingStore;
use Search;

final class Insights
{
    /** Shopclass tracks views and saves by date. Count each application only once. */
    public static function performance(): array
    {
        $user = Applications::userId();
        if (!$user || !Listings::isEmployer($user)) {
            return [];
        }
        $prefix = DB_TABLE_PREFIX;
        $rows = Db::select(
            "SELECT i.pk_i_id, COALESCE(s.i_num_views, 0) AS views,
                    COALESCE(s.i_num_saved, 0) AS saves, j.s_apply_url <> '' AS external
             FROM {$prefix}t_item i JOIN {$prefix}t_jobs_listing j ON j.fk_i_item_id = i.pk_i_id
             LEFT JOIN {$prefix}t_item_stats s ON s.fk_i_item_id = i.pk_i_id
             WHERE i.fk_i_user_id = ?
             ORDER BY i.pk_i_id DESC LIMIT 10", [$user]
        );
        if (!$rows) {
            return [];
        }
        $ids = array_column($rows, 'pk_i_id');
        $counts = ApplicationStore::counts($user, $ids);
        $titles = ListingStore::titles($ids);
        foreach ($rows as &$row) {
            $row['title'] = $titles[$row['pk_i_id']] ?? '';
            $row['applicants'] = $counts[$row['pk_i_id']] ?? 0;
        }

        return $rows;
    }

    /** Recommend other live openings in categories the candidate chose. */
    public static function related(array $saved): array
    {
        $user = Applications::userId();
        if (!$user || !Applications::canApply($user)) {
            return [];
        }
        $prefix = DB_TABLE_PREFIX;
        $applied = Db::select(
            "SELECT fk_i_item_id FROM {$prefix}t_jobs_application
             WHERE fk_i_candidate_id = ? AND s_stage <> 'withdrawn' ORDER BY dt_applied DESC LIMIT 20", [$user]
        );
        $ids = array_unique([...array_slice($saved, 0, 20), ...array_column($applied, 'fk_i_item_id')]);
        if (!$ids) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $categories = Db::select(
            "SELECT DISTINCT fk_i_category_id FROM {$prefix}t_item WHERE pk_i_id IN ($marks)", array_values($ids)
        );
        if (!$categories) {
            return [];
        }
        $item = $prefix . 't_item';
        $search = new Search();
        $marks = implode(',', array_fill(0, count($categories), '?'));
        $search->addCondition("$item.fk_i_category_id IN ($marks)", array_column($categories, 'fk_i_category_id'));
        $search->addJoinTable('matching', $prefix . Listings::TABLE . ' matching', "matching.fk_i_item_id = $item.pk_i_id", 'INNER');
        Listings::onlyOpen($search);
        $search->addCondition("$item.fk_i_user_id <> ?", [$user]);
        $search->addCondition("NOT EXISTS (SELECT 1 FROM {$prefix}t_jobs_application a
            WHERE a.fk_i_candidate_id = ? AND a.fk_i_item_id = $item.pk_i_id)", [$user]);
        if ($saved) {
            $marks = implode(',', array_fill(0, count($saved), '?'));
            $search->addCondition("$item.pk_i_id NOT IN ($marks)", array_values($saved));
        }
        $search->limit(0, 4);

        return $search->doSearch(true, false);
    }
}
