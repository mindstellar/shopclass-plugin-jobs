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

use mindstellar\database\Db;
use mindstellar\jobs\ApplicationStore;
use mindstellar\jobs\Resume;

if (PHP_SAPI !== 'cli') {
    exit;
}

define('CLI', true);
require getcwd() . '/oc-load.php';
set_exception_handler(null);

function retention_check(bool $pass, string $message): void
{
    if (!$pass) {
        throw new RuntimeException($message);
    }
}

$prefix = DB_TABLE_PREFIX;
$application = Db::selectOne(
    "SELECT pk_i_id, fk_i_candidate_id, s_history FROM {$prefix}t_jobs_application WHERE s_filename <> '' LIMIT 1"
);
retention_check((bool) $application, 'Seed an application with a resume first.');
$id = (int) $application['pk_i_id'];
$user = (int) $application['fk_i_candidate_id'];
retention_check(Db::beginTransaction(), 'Could not start a transaction.');
try {
    $expired = gmdate('Y-m-d H:i:s', time() - 31 * 86400);
    Resume::save($user, 'old.pdf', 'test');
    Db::execute("UPDATE {$prefix}t_jobs_resume SET dt_saved = ? WHERE fk_i_user_id = ?", [$expired, $user]);
    Db::execute("UPDATE {$prefix}t_jobs_application SET dt_applied = ? WHERE pk_i_id = ?", [$expired, $id]);

    Preference::getInstance()->set('retention_days', '0', 'jobs');
    Resume::purge();
    retention_check(Resume::saved($user) && ApplicationStore::file($id, $user), 'Disabled retention removed a file.');

    Preference::getInstance()->set('retention_days', '30', 'jobs');
    retention_check(!Resume::saved($user) && !ApplicationStore::file($id, $user), 'Expired download was allowed.');
    retention_check(ApplicationStore::find($id, $user, false)['s_filename'] === '', 'Expired filename remained visible.');
    osc_apply_filter('admin_form_before_save', ['retention_days' => '365'], 'jobs');
    Preference::getInstance()->set('retention_days', '365', 'jobs');
    retention_check(!Resume::saved($user) && !ApplicationStore::file($id, $user), 'Longer policy restored expired files.');
    Preference::getInstance()->set('retention_days', '0', 'jobs');
    Resume::purge();
    $stored = Db::selectOne(
        "SELECT s_filename, LENGTH(b_pdf) AS bytes, s_history FROM {$prefix}t_jobs_application WHERE pk_i_id = ?", [$id]
    );
    retention_check($stored && $stored['s_filename'] === '' && (int) $stored['bytes'] === 0, 'Expired file data remained.');
    retention_check($stored['s_history'] === $application['s_history'], 'Purge changed application history.');
    retention_check(!Db::scalar("SELECT 1 FROM {$prefix}t_jobs_resume WHERE fk_i_user_id = ?", [$user]), 'Expired profile remained.');

    Resume::save($user, 'new.pdf', 'new');
    Resume::purge();
    retention_check(Resume::saved($user, true)['b_pdf'] === 'new', 'A fresh upload was purged.');
} finally {
    retention_check(Db::rollBack(), 'Rollback failed.');
}
echo "Resume retention checks passed.\n";
