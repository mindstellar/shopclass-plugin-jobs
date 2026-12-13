<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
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

function resume_check(bool $pass, string $why): void
{
    if (!$pass) {
        throw new RuntimeException($why);
    }
}

function resume_denied(callable $action, string $why): void
{
    try {
        $action();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException($why);
}

$prefix = DB_TABLE_PREFIX;
$users = Db::select("SELECT pk_i_id FROM {$prefix}t_user WHERE b_active = 1 AND b_enabled = 1 ORDER BY pk_i_id LIMIT 2");
resume_check(count($users) === 2, 'Seed two users first.');
[$owner, $other] = array_map('intval', array_column($users, 'pk_i_id'));
$table = $prefix . 't_jobs_resume';
resume_check(Db::beginTransaction(), 'Could not start a transaction.');
try {
    Db::execute("DELETE FROM $table WHERE fk_i_user_id = ?", [$owner]);
    $upload = static fn (int $number): array => [
        's_filename' => "resume-$number.pdf",
        'b_pdf' => "%PDF-1.5\n% $number\n%%EOF\n",
    ];

    $first = Db::insertGetId("INSERT INTO $table (fk_i_user_id, s_filename, b_pdf, dt_saved)
        VALUES (?, ?, ?, UTC_TIMESTAMP())", [$owner, 'legacy.pdf', $upload(0)['b_pdf']]);
    resume_check(Resume::saved($owner)['digest'] === hash('sha256', $upload(0)['b_pdf']), 'Original file unreadable.');
    $second = Resume::store($owner, 0, 'Engineering', $upload(2));
    resume_check((int) Resume::saved($owner)['pk_i_id'] === $first, 'Adding a file changed the default.');
    $choice = $second . ':' . hash('sha256', $upload(2)['b_pdf']);
    resume_check(Resume::selection($owner, $choice)['b_pdf'] === $upload(2)['b_pdf'], 'Wrong file selected.');
    resume_check(!Resume::saved($other, true, $second), 'Another user read a private file.');
    resume_denied(fn () => Resume::selection($other, $choice), 'Another user submitted a private file.');
    resume_denied(fn () => Resume::store($other, $second, '', $upload(3)), 'Another user replaced a file.');
    resume_denied(fn () => Resume::makeDefault($other, $second), 'Another user set the default.');
    resume_denied(fn () => Resume::remove($other, $second), 'Another user removed a file.');

    Resume::makeDefault($owner, $second);
    resume_check((int) Resume::saved($owner)['pk_i_id'] === $second, 'Default not updated.');
    Db::execute("UPDATE $table SET dt_saved = UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE pk_i_id = ?", [$second]);
    $date = Resume::saved($owner)['dt_saved'];
    Resume::store($owner, $second, 'Product', null);
    resume_check(Resume::saved($owner)['dt_saved'] === $date, 'Rename restarted retention.');
    resume_check(Resume::saved($owner)['s_label'] === 'Product', 'Rename ignored.');
    Resume::store($owner, $second, 'Sales', $upload(3));
    resume_denied(fn () => Resume::selection($owner, $choice), 'Replaced PDF silently submitted from stale form.');
    resume_check(Resume::saved($owner, true)['b_pdf'] === $upload(3)['b_pdf'], 'Wrong replacement PDF.');

    for ($i = 3; $i <= Resume::MAX_FILES; $i++) {
        Resume::store($owner, 0, "Role $i", $upload($i));
    }
    resume_denied(fn () => Resume::store($owner, 0, '', $upload(6)), 'Exceeded the library limit.');
    $export = ApplicationStore::export([], $owner)['data']['jobs_resume']['rows'];
    resume_check(count($export) === Resume::MAX_FILES && $export[0]['default'] && $export[0]['s_label'] === 'Sales', 'Incomplete export.');
    resume_check(!isset($export[0]['b_pdf']) && !isset($export[0]['digest']), 'Export included PDF or digest.');

    Preference::getInstance()->set('retention_days', '30', 'jobs');
    Db::execute("UPDATE $table SET dt_saved = UTC_TIMESTAMP() - INTERVAL 31 DAY WHERE pk_i_id = ?", [$second]);
    resume_check((int) Resume::saved($owner)['pk_i_id'] === $first, 'Expired default did not fall back.');
    resume_check(!Resume::saved($owner, true, $second), 'Expired PDF still available.');
    resume_denied(fn () => Resume::store($owner, $second, 'Sales', $upload(4)), 'Reused an expired file.');
    Resume::store($owner, 0, '', $upload(6));
    resume_check(count(Resume::library($owner)) === Resume::MAX_FILES, 'Expired PDF still consumed a slot.');
    Resume::remove($owner, $first);
    resume_check(!Resume::saved($owner, true, $first) && count(Resume::library($owner)) === Resume::MAX_FILES - 1, 'Wrong file removed.');
} finally {
    resume_check(Db::rollBack(), 'Rollback failed.');
}
echo "Resume library checks passed.\n";
