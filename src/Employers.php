<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\jobs;

use mindstellar\database\Db;

final class Employers
{
    public const GROUP = 'jobs_verified';

    /** @var array<int, string|null> Verified names for the current page, including misses. */
    private static array $names = [];

    public static function forget(int $id): bool
    {
        unset(self::$names[$id]);

        return osc_kv_delete(self::GROUP, (string) $id);
    }

    public static function profileChanged(int $id): void
    {
        unset(self::$names[$id]);
        if (osc_kv_get(self::GROUP, (string) $id) && !self::verified($id)) {
            self::forget($id);
        }
    }

    /** A new company name, website, email or role grant needs a fresh check. */
    public static function identity(array $row): string
    {
        return hash('sha256', serialize([
            (int) $row['pk_i_id'], $row['s_name'], $row['s_email'], $row['s_website'], $row['dt_date'],
        ]));
    }

    public static function prime(array $ids): void
    {
        $missing = array_values(array_diff(array_unique(array_filter(array_map('intval', $ids))), array_keys(self::$names)));
        if (!$missing) {
            return;
        }

        $prefix = DB_TABLE_PREFIX;
        $marks = implode(',', array_fill(0, count($missing), '?'));
        $rows = Db::select(
            "SELECT u.pk_i_id, u.s_name, u.s_email, u.s_website, r.dt_date, k.s_value FROM {$prefix}t_user u
             JOIN {$prefix}t_user_role r ON r.fk_i_user_id = u.pk_i_id
             JOIN {$prefix}t_key_value k ON k.s_group = ? AND k.s_key = CAST(u.pk_i_id AS CHAR)
             WHERE u.pk_i_id IN ($marks) AND u.b_company = 1 AND u.b_active = 1 AND u.b_enabled = 1
             AND r.s_role = ? AND r.s_state = 'held'", [self::GROUP, ...$missing, Listings::EMPLOYER]
        );
        self::$names += array_fill_keys($missing, null);
        foreach ($rows as $row) {
            if (self::identity($row) === json_decode($row['s_value'], true)) {
                self::$names[(int) $row['pk_i_id']] = $row['s_name'];
            }
        }
    }

    public static function verified(int $id, ?string $displayName = null): bool
    {
        self::prime([$id]);

        return isset(self::$names[$id]) && ($displayName === null || $displayName === self::$names[$id]);
    }

    public static function verify(int $id, string $identity): bool
    {
        $row = self::company($id);
        if (!$row || !hash_equals(self::identity($row), $identity)) {
            return false;
        }
        unset(self::$names[$id]);
        osc_kv_set(self::GROUP, (string) $id, $identity);

        return true;
    }

    private static function company(int $id): ?array
    {
        $prefix = DB_TABLE_PREFIX;

        return Db::selectOne(
            "SELECT u.pk_i_id, u.s_name, u.s_email, u.s_website, r.dt_date FROM {$prefix}t_user u
             JOIN {$prefix}t_user_role r ON r.fk_i_user_id = u.pk_i_id
             WHERE u.pk_i_id = ? AND u.b_company = 1 AND u.b_active = 1 AND u.b_enabled = 1
             AND r.s_role = ? AND r.s_state = 'held'", [$id, Listings::EMPLOYER]
        );
    }
}
