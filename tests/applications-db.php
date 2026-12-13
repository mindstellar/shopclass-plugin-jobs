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

use mindstellar\auth\Actor;
use mindstellar\container\Container;
use mindstellar\database\Db;
use mindstellar\user\role\RoleService;
use mindstellar\jobs\ApplicationStore as Store;
use mindstellar\jobs\Applications;
use mindstellar\jobs\Listings;
use mindstellar\jobs\Resume;

if (PHP_SAPI !== 'cli') {
    exit;
}

define('CLI', true);
require getcwd() . '/oc-load.php';
set_exception_handler(null);

function jobs_check(bool $pass, string $label): void
{
    if (!$pass) {
        throw new RuntimeException($label);
    }
}

osc_add_hook('register_user_roles', static function (): void {
    osc_register_user_role('jobs_test_other', ['label' => 'Other role']);
});

$prefix = DB_TABLE_PREFIX;
$case = Db::selectOne(
    "SELECT i.pk_i_id AS item, i.fk_i_user_id AS owner, u.pk_i_id AS candidate
     FROM {$prefix}t_item i JOIN {$prefix}t_user u ON u.pk_i_id <> i.fk_i_user_id
     JOIN {$prefix}t_jobs_listing j ON j.fk_i_item_id = i.pk_i_id
     JOIN {$prefix}t_user_role r ON r.fk_i_user_id = i.fk_i_user_id AND r.s_role = ? AND r.s_state = 'held'
     WHERE j.b_closed = 0 AND j.d_deadline >= CURRENT_DATE AND NOT EXISTS (SELECT 1 FROM {$prefix}t_jobs_application a
                       WHERE a.fk_i_candidate_id = u.pk_i_id AND a.fk_i_item_id = i.pk_i_id)
     AND NOT EXISTS (SELECT 1 FROM {$prefix}t_user_role c
                     WHERE c.fk_i_user_id = u.pk_i_id AND c.s_role = ? AND c.s_state = 'held')
     LIMIT 1", [Listings::EMPLOYER, Listings::EMPLOYER]
);
jobs_check((bool) $case, 'Install Jobs and seed users and jobs first.');
$item = (int) $case['item'];
$candidate = (int) $case['candidate'];
$owner = (int) $case['owner'];
$other = (int) Db::scalar(
    "SELECT fk_i_user_id FROM {$prefix}t_user_role WHERE fk_i_user_id <> ? AND s_role = ? AND s_state = 'held' LIMIT 1",
    [$owner, Listings::EMPLOYER]
);
jobs_check($other > 0, 'Two employers and a candidate are needed.');
$pdf = "%PDF-1.7\n%\xD0\xD4\xC5\xD8\n\0'\n%%EOF";
$submit = static fn () => Store::submit($item, $candidate, $owner, 'Operator', 'Company', 'Candidate', 'pipeline.case@example.test', 'Cover note', 'test.pdf', $pdf);
$before = Store::counts($owner, [$item])[$item] ?? 0;

jobs_check(Db::beginTransaction(), 'Could not start the transaction.');
try {
    Db::execute("DELETE FROM {$prefix}t_jobs_resume WHERE fk_i_user_id = ?", [$candidate]);
    Resume::save($candidate, 'test.pdf', $pdf);
    jobs_check(Resume::saved($candidate)['digest'] === hash('sha256', $pdf), 'Profile PDF bytes changed.');
    jobs_check(!Listings::setClosed($item, $other, true), 'Another employer could close a job.');
    jobs_check(Listings::setClosed($item, $owner, true) && !Listings::isOpen($item), 'Could not close job.');
    jobs_check(Listings::setClosed($item, $owner, false) && Listings::isOpen($item), 'Could not reopen job.');
    Preference::getInstance()->set('employers_apply', '0', 'jobs');
    jobs_check(!Applications::canApply($owner) && Applications::canApply($candidate), 'Wrong accounts blocked.');
    Preference::getInstance()->set('employers_apply', '1', 'jobs');
    jobs_check(Applications::canApply($owner), 'Employer could not apply.');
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
    $cards = Store::board($owner, $item, 'pipeline.case@');
    $revision = $cards['applied'][0]['revision'];
    jobs_check(!Store::board($other, $item, '') && !Store::move($id, $other, $revision, 'offer'), 'Another employer could use the board.');
    jobs_check(Store::review($id, $owner, 'applied', 'New notes'), 'Could not save notes.');
    jobs_check(Store::move($id, $owner, $revision, 'shortlisted'), 'Could not shortlist.');
    jobs_check(Store::find($id, $owner, true)['s_private_notes'] === 'New notes', 'Move lost notes.');
    jobs_check(!Store::move($id, $owner, $revision, 'offer'), 'Stale move accepted.');
    jobs_check(Store::totals($owner, true, $item, 'pipeline.case@') === ['shortlisted' => 1], 'Incorrect stage totals.');
    jobs_check(!Store::page($owner, true, $item, query: 'absent@example.test'), 'Search did not filter the list.');
    $revision = Store::board($owner, $item, 'Candidate')['shortlisted'][0]['revision'];
    jobs_check(Store::move($id, $owner, $revision, 'interview'), 'Could not open scheduler.');
    jobs_check(Store::find($id, $owner, true)['s_stage'] === 'shortlisted', 'Stage changed before scheduling.');
    $schedule = static fn (string $when) => Store::review(
        $id, $owner, 'interview', 'Confidential', $when, 'Call', zone: 'America/New_York', minutes: 45,
        meetingUrl: 'https://meet.google.com/abc-defg-hij'
    );
    $reminder = static fn () => Db::scalar("SELECT dt_remind_at FROM {$prefix}t_jobs_application WHERE pk_i_id = ?", [$id]);
    $now = time();
    $tomorrow = gmdate('Y-m-d H:i:s', $now + 86400);
    $later = gmdate('Y-m-d H:i:s', $now + 172800);
    jobs_check($schedule($later) && $reminder() === $tomorrow, 'Reminder was not set for the previous day.');
    $meeting = Store::find($id, $candidate, false);
    jobs_check($meeting['s_interview_zone'] === 'America/New_York' && (int) $meeting['i_interview_minutes'] === 45
        && $meeting['s_meeting_url'] === 'https://meet.google.com/abc-defg-hij', 'Interview details missing.');
    Db::execute("UPDATE {$prefix}t_jobs_application SET dt_remind_at = NULL WHERE pk_i_id = ?", [$id]);
    jobs_check($schedule($later) && !$reminder(), 'An unchanged interview queued a duplicate reminder.');
    jobs_check($schedule($tomorrow) && $reminder() === gmdate('Y-m-d H:i:s', $now), 'Rescheduling did not reset the reminder.');
    jobs_check(!Store::moderate($id, ' ') && !Store::moderate($id, str_repeat('x', 301)), 'Invalid hold accepted.');
    jobs_check(Store::moderate($id, 'Contact support'), 'Could not hide application.');
    jobs_check(!Store::find($id, $owner, true) && !Store::file($id, $owner), 'Hidden submission visible.');
    jobs_check(!Store::board($owner, $item, 'pipeline.case@'), 'Hidden submission visible on board.');
    jobs_check(!Store::review($id, $owner, 'offer', ''), 'Hidden submission could be edited.');
    jobs_check(Store::find($id, $candidate, false)['s_hold_reason'] === 'Contact support', 'Missing hold reason.');
    jobs_check(Store::file($id, $candidate)['b_pdf'] === $pdf, 'Candidate lost their hidden file.');
    jobs_check(Store::moderate($id, null), 'Could not release application.');
    $sent = Store::find($id, $candidate, false);
    jobs_check(!array_key_exists('s_private_notes', $sent) && $sent['s_interview_info'] === 'Call', 'Candidate data boundary.');
    jobs_check(Store::find($id, $owner, true)['s_private_notes'] === 'Confidential', 'Employer notes missing.');
    jobs_check(!str_contains(json_encode(Store::export([], $candidate), JSON_THROW_ON_ERROR), 'Confidential'), 'Private note in data export.');
    $admin = Actor::admin((int) Db::scalar("SELECT pk_i_id FROM {$prefix}t_admin WHERE b_moderator = 0 LIMIT 1"));
    $roles = Container::root()->get(RoleService::class);
    $roles->give($owner, 'jobs_test_other', $admin);
    jobs_check(Listings::isEmployer($owner) && osc_user_has_role('jobs_test_other', $owner), 'Second role replaced the first.');
    $roles->take($owner, Listings::EMPLOYER, $admin);
    jobs_check(!Listings::isEmployer($owner) && osc_user_has_role('jobs_test_other', $owner), 'Wrong role removed.');
    // The visibility cache is cleared after commit. Check the search query inside the rollback.
    [$open, $params] = Listings::openCondition('i.pk_i_id');
    $visible = static fn () => Db::scalar("SELECT 1 FROM {$prefix}t_item i WHERE i.pk_i_id = ? AND $open", [$item, ...$params]);
    jobs_check(!$visible(), 'Job stayed visible after revocation.');
    jobs_check(!Store::file($id, $owner) && !Store::find($id, $owner, true), 'Revoked employer retained applicant data.');
    jobs_check(!Store::page($owner, true) && !Store::totals($owner, true) && !Store::counts($owner, [$item]), 'Revoked employer retained results.');
    jobs_check(!Store::review($id, $owner, 'offer', '') && !Listings::setClosed($item, $owner, true), 'Revoked employer could manage a job.');
    jobs_check(Listings::validate('', ['idItem' => $item, 'userId' => $owner]) !== '', 'Revoked employer could edit a job.');
    jobs_check(Store::file($id, $candidate)['b_pdf'] === $pdf, 'Revocation removed candidate access.');
    $roles->give($owner, Listings::EMPLOYER, $admin);
    jobs_check((bool) $visible(), 'Grant did not restore the job.');
    jobs_check(Store::file($id, $owner)['b_pdf'] === $pdf, 'Grant did not restore employer access.');

    jobs_check(Store::moderate($id, 'Contact support'), 'Second hold failed.');
    jobs_check(Store::withdraw($id, $candidate), 'Withdrawal failed.');
    jobs_check(!Store::moderate($id, null), 'Released a withdrawn application.');
    jobs_check(!Store::review($id, $owner, 'offer', ''), 'Withdrawal reversed by employer.');
    jobs_check(!Store::find($id, $owner, true) && !Store::file($id, $owner), 'Employer retained access.');
    jobs_check(Store::file($id, $candidate)['b_pdf'] === $pdf, 'Candidate lost submission.');
    jobs_check((Store::counts($owner, [$item])[$item] ?? 0) === $before, 'Withdrawal still counted.');
    $history = json_decode(Store::find($id, $candidate, false)['s_history'], true, 512, JSON_THROW_ON_ERROR);
    jobs_check(array_column($history, 0) === ['applied', 'shortlisted', 'interview', 'withdrawn'], 'Incorrect application history.');
} finally {
    jobs_check(Db::rollBack(), 'Rollback failed.');
}
jobs_check(!Store::sent($candidate, $item), 'Test rollback failed.');
echo "Application storage checks passed.\n";
