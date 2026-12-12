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
use mindstellar\jobs\ApplicationStore as Store;
use mindstellar\jobs\Listings;
use mindstellar\jobs\Resume;

if (PHP_SAPI !== 'cli') {
    exit;
}

define('CLI', true);
require getcwd() . '/oc-load.php';

function jobs_check(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException($label);
    }
}

$prefix = DB_TABLE_PREFIX;
$case = Db::selectOne(
    "SELECT i.pk_i_id AS item, i.fk_i_user_id AS owner, u.pk_i_id AS candidate
     FROM {$prefix}t_item i JOIN {$prefix}t_user u ON u.pk_i_id <> i.fk_i_user_id
     JOIN {$prefix}t_jobs_listing j ON j.fk_i_item_id = i.pk_i_id
     WHERE j.b_closed = 0 AND j.d_deadline >= CURRENT_DATE AND NOT EXISTS (SELECT 1 FROM {$prefix}t_jobs_application a
                       WHERE a.fk_i_candidate_id = u.pk_i_id AND a.fk_i_item_id = i.pk_i_id)
     LIMIT 1"
);
jobs_check((bool) $case, 'Install Jobs and seed users and jobs first.');
$item = (int) $case['item'];
$candidate = (int) $case['candidate'];
$owner = (int) $case['owner'];
$other = (int) Db::scalar("SELECT pk_i_id FROM {$prefix}t_user WHERE pk_i_id NOT IN (?, ?) LIMIT 1", [$candidate, $owner]);
jobs_check($other > 0, 'Three accounts are needed.');
$pdf = "%PDF-1.7\n%\xD0\xD4\xC5\xD8\n\0'\n%%EOF";
$submit = static fn () => Store::submit($item, $candidate, $owner, 'Operator', 'Company', 'Candidate', 'user@example.test', 'Cover note', 'test.pdf', $pdf);
$before = Store::counts($owner, [$item])[$item] ?? 0;

jobs_check(Db::beginTransaction(), 'Could not start the transaction.');
try {
    Resume::save($candidate, 'test.pdf', $pdf);
    jobs_check(Resume::saved($candidate)['digest'] === hash('sha256', $pdf), 'Profile PDF bytes changed.');
    jobs_check(!Listings::setClosed($item, $other, true), 'Another employer could close a job.');
    jobs_check(Listings::setClosed($item, $owner, true) && !Listings::isOpen($item), 'Could not close job.');
    jobs_check(Listings::setClosed($item, $owner, false) && Listings::isOpen($item), 'Could not reopen job.');
    $id = $submit();
    Resume::remove($candidate);
    jobs_check(!Resume::saved($candidate), 'Profile file not removed.');
    jobs_check($id === Store::sent($candidate, $item), 'Missing submission.');
    try {
        $submit();
        throw new RuntimeException('Accepted duplicate application.');
    } catch (DomainException) {
    }
    jobs_check((Store::counts($owner, [$item])[$item] ?? 0) === $before + 1, 'Employer count did not increase.');
    jobs_check(Store::counts($other, [$item]) === [], 'Leaked counts.');
    jobs_check(!Store::find($id, $other, true) && !Store::find($id, $owner, false), 'Role check failed.');
    jobs_check(!Store::file($id, $other) && Store::file($id, $owner)['b_pdf'] === $pdf, 'File access failed.');
    jobs_check(!Store::review($id, $other, 'offer', ''), 'Another employer could review.');
    jobs_check(!Store::review($id, $owner, 'withdrawn', ''), 'Employer could withdraw.');
    jobs_check(!Store::withdraw($id, $owner), 'Employer could withdraw as candidate.');
    jobs_check(Store::review($id, $owner, 'interview', 'Confidential', '2030-01-02 16:30:00', 'Call'), 'Could not review.');
    $sent = Store::find($id, $candidate, false);
    jobs_check(!array_key_exists('s_private_notes', $sent) && $sent['s_interview_info'] === 'Call', 'Candidate data boundary.');
    jobs_check(Store::find($id, $owner, true)['s_private_notes'] === 'Confidential', 'Employer notes missing.');
    jobs_check(!str_contains(json_encode(Store::export([], $candidate), JSON_THROW_ON_ERROR), 'Confidential'), 'Private note in data export.');
    jobs_check(Store::withdraw($id, $candidate), 'Withdrawal failed.');
    jobs_check(!Store::review($id, $owner, 'offer', ''), 'Withdrawal reversed by employer.');
    jobs_check(!Store::find($id, $owner, true) && !Store::file($id, $owner), 'Employer retained access.');
    jobs_check(Store::file($id, $candidate)['b_pdf'] === $pdf, 'Candidate lost submission.');
    jobs_check((Store::counts($owner, [$item])[$item] ?? 0) === $before, 'Withdrawal still counted.');
    $history = json_decode(Store::find($id, $candidate, false)['s_history'], true, 512, JSON_THROW_ON_ERROR);
    jobs_check(array_column($history, 0) === ['applied', 'interview', 'withdrawn'], 'Incorrect application history.');
} finally {
    jobs_check(Db::rollBack(), 'Rollback failed.');
}
jobs_check(!Store::sent($candidate, $item), 'Test rollback failed.');
echo "Application storage checks passed.\n";
