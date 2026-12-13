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

use mindstellar\database\Db;
use mindstellar\database\DbException;
use mindstellar\listing\ListingStore;

final class ApplicationStore
{
    public const STAGES = ['applied', 'review', 'shortlisted', 'interview', 'offer', 'declined'];
    public const HOLD_LIMIT = 300;
    public const PER_PAGE = 20;

    private const TABLE = DB_TABLE_PREFIX . 't_jobs_application';
    private const LIST_COLUMNS = 'pk_i_id, fk_i_item_id, fk_i_employer_id, s_stage, s_title, s_company, s_name, dt_applied';
    private const REVISION = "SHA2(CONCAT_WS('|', pk_i_id, s_stage, s_history, i_interview_revision), 256)";
    private const EMPLOYER = "fk_i_employer_id = ? AND s_hold_reason IS NULL AND s_stage <> 'withdrawn' AND EXISTS
        (SELECT 1 FROM " . DB_TABLE_PREFIX . 't_item i WHERE i.pk_i_id = fk_i_item_id AND i.fk_i_user_id = fk_i_employer_id)';

    public static function submit(
        int $itemId,
        int $candidateId,
        int $employerId,
        string $title,
        string $company,
        string $name,
        string $email,
        string $note,
        string $filename,
        string $pdfBytes,
        ?int $timestamp = null
    ): int {
        if ($candidateId <= 0 || $employerId <= 0 || $candidateId === $employerId || !Applications::canApply($candidateId) || !Listings::isEmployer($employerId)) {
            throw new \DomainException(__('You cannot apply for this job.', 'jobs'));
        }
        $date = gmdate('Y-m-d H:i:s', $timestamp ?? time());
        try {
            return Db::insertGetId(
                'INSERT INTO ' . self::TABLE . ' (fk_i_item_id, fk_i_candidate_id, fk_i_employer_id, s_title, s_company, s_name,
                 s_email, s_note, s_filename, b_pdf, s_history, dt_applied) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$itemId, $candidateId, $employerId, mb_substr($title, 0, 255), mb_substr($company, 0, 150), $name, $email,
                    $note, $filename, $pdfBytes, json_encode([['applied', $date]], JSON_THROW_ON_ERROR), $date]
            );
        } catch (DbException $e) {
            if ((int) $e->getCode() !== 1062) {
                throw $e;
            }
            throw new \DomainException(__('You have already applied for this job.', 'jobs'));
        }
    }

    /** Application ids for one page of search results, keyed by job. */
    public static function sentForItems(int $candidate, array $ids): array
    {
        if (!$ids || $candidate < 1) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = Db::select(
            'SELECT fk_i_item_id, pk_i_id FROM ' . self::TABLE
            . " WHERE fk_i_candidate_id = ? AND fk_i_item_id IN ($marks)",
            [$candidate, ...array_values($ids)]
        );

        return array_column($rows, 'pk_i_id', 'fk_i_item_id');
    }

    public static function sent(int $candidateId, int $itemId): int
    {
        return (int) Db::scalar(
            'SELECT pk_i_id FROM ' . self::TABLE . ' WHERE fk_i_candidate_id = ? AND fk_i_item_id = ?',
            [$candidateId, $itemId]
        );
    }

    public static function find(int $id, int $userId, bool $employer): ?array
    {
        if ($employer && !Listings::isEmployer($userId)) {
            return null;
        }
        return Db::selectOne(
            'SELECT ' . self::LIST_COLUMNS . ", s_history, s_email, s_note, s_hold_reason,
             CASE WHEN dt_applied > ? THEN s_filename ELSE '' END AS s_filename, dt_interview, s_interview_info,
             s_interview_zone, i_interview_minutes, s_meeting_url, i_interview_revision"
            . ($employer ? ', s_private_notes' : '') . ' FROM ' . self::TABLE . ' WHERE pk_i_id = ? AND '
            . ($employer ? self::EMPLOYER : 'fk_i_candidate_id = ?'),
            [Resume::cutoff(), $id, $userId]
        );
    }

    public static function file(int $id, int $userId): ?array
    {
        return Db::selectOne(
            'SELECT s_filename, b_pdf FROM ' . self::TABLE . " WHERE pk_i_id = ? AND dt_applied > ?
             AND s_filename <> '' AND (fk_i_candidate_id = ? OR ("
            . self::EMPLOYER . '))',
            [$id, Resume::cutoff(), $userId, Listings::isEmployer($userId) ? $userId : 0]
        );
    }

    public static function upcoming(int $candidateId): ?array
    {
        return Db::selectOne(
            'SELECT pk_i_id, fk_i_employer_id, s_company, dt_interview FROM ' . self::TABLE
            . " WHERE fk_i_candidate_id = ? AND s_stage = 'interview' AND s_hold_reason IS NULL AND dt_interview >= ? ORDER BY dt_interview LIMIT 1",
            [$candidateId, gmdate('Y-m-d H:i:s')]
        );
    }

    public static function roles(int $employerId): array
    {
        if (!Listings::isEmployer($employerId)) {
            return [];
        }
        $rows = Db::select(
            'SELECT i.pk_i_id FROM ' . DB_TABLE_PREFIX . 't_item i JOIN ' . DB_TABLE_PREFIX
            . 't_jobs_listing j ON j.fk_i_item_id = i.pk_i_id WHERE i.fk_i_user_id = ? ORDER BY i.pk_i_id DESC',
            [$employerId]
        );
        $titles = ListingStore::titles(array_column($rows, 'pk_i_id'));
        natcasesort($titles);

        return $titles;
    }

    public static function counts(int $employerId, array $ids): array
    {
        if (!$ids || !Listings::isEmployer($employerId)) {
            return [];
        }
        $rows = Db::select(
            'SELECT fk_i_item_id, COUNT(*) AS total FROM ' . self::TABLE . ' WHERE ' . self::EMPLOYER
            . ' AND fk_i_item_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY fk_i_item_id',
            array_merge([$employerId], array_values(array_map('intval', $ids)))
        );

        return array_map('intval', array_column($rows, 'total', 'fk_i_item_id'));
    }

    private static function filters(int $user, bool $employer, int $job, string $query): array
    {
        $where = $employer ? self::EMPLOYER : 'fk_i_candidate_id = ?';
        $args = [$user];
        if ($job > 0) {
            $where .= ' AND fk_i_item_id = ?';
            $args[] = $job;
        }
        if ($employer && $query !== '') {
            $where .= ' AND (LOCATE(?, s_name) OR LOCATE(?, s_email))';
            array_push($args, $query, $query);
        }

        return [$where, $args];
    }

    public static function totals(int $user, bool $employer, int $job = 0, string $query = ''): array
    {
        if ($employer && !Listings::isEmployer($user)) {
            return [];
        }
        [$where, $args] = self::filters($user, $employer, $job, $query);
        $rows = Db::select(
            'SELECT s_stage, COUNT(*) AS total FROM ' . self::TABLE . " WHERE $where GROUP BY s_stage",
            $args
        );

        return array_map('intval', array_column($rows, 'total', 's_stage'));
    }

    public static function page(
        int $user,
        bool $employer,
        int $job = 0,
        string $stage = '',
        int $page = 1,
        int $limit = self::PER_PAGE,
        string $query = ''
    ): array {
        if ($employer && !Listings::isEmployer($user)) {
            return [];
        }
        [$where, $args] = self::filters($user, $employer, $job, $query);
        if ($stage !== '') {
            $where .= ' AND s_stage = ?';
            $args[] = $stage;
        }

        return Db::select(
            'SELECT ' . self::LIST_COLUMNS . ' FROM ' . self::TABLE . ' WHERE ' . $where
            . ' ORDER BY dt_applied DESC, pk_i_id DESC LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $args
        );
    }

    /** Bound each column separately so a busy stage cannot crowd out the others. */
    public static function board(int $user, int $job, string $query): array
    {
        if (!Listings::isEmployer($user)) {
            return [];
        }
        [$where, $args] = self::filters($user, true, $job, $query);
        $one = '(SELECT ' . self::LIST_COLUMNS . ', ' . self::REVISION . ' AS revision FROM ' . self::TABLE
            . " WHERE $where AND s_stage = ? ORDER BY dt_applied DESC, pk_i_id DESC LIMIT 5)";
        $params = [];
        foreach (self::STAGES as $stage) {
            array_push($params, ...$args);
            $params[] = $stage;
        }
        $sql = implode(' UNION ALL ', array_fill(0, count(self::STAGES), $one));
        $columns = [];
        foreach (Db::select($sql . ' ORDER BY dt_applied DESC, pk_i_id DESC', $params) as $row) {
            $columns[$row['s_stage']][] = $row;
        }

        return $columns;
    }

    public static function move(int $id, int $user, string $revision, string $stage): bool
    {
        if (!in_array($stage, self::STAGES, true) || !Listings::isEmployer($user)) {
            return false;
        }

        return Db::transaction(static function () use ($id, $user, $revision, $stage): bool {
            $row = Db::selectOne(
                'SELECT s_stage, s_private_notes, ' . self::REVISION . ' AS revision FROM ' . self::TABLE
                . ' WHERE pk_i_id = ? AND ' . self::EMPLOYER . ' FOR UPDATE',
                [$id, $user]
            );
            if (!$row || $row['s_stage'] === $stage || !hash_equals($row['revision'], $revision)) {
                return false;
            }

            // The scheduling form commits the interview only after the employer supplies the time.
            return $stage === 'interview' || self::review($id, $user, $stage, (string) $row['s_private_notes']);
        });
    }

    /** A hold never changes the hiring decision or allows a withdrawn application back in. */
    public static function moderate(int $id, ?string $reason): bool
    {
        if ($reason !== null && (trim($reason) === '' || mb_strlen($reason) > self::HOLD_LIMIT)) {
            return false;
        }
        $expected = $reason === null ? 'IS NOT NULL' : 'IS NULL';

        return Db::execute(
            'UPDATE ' . self::TABLE . " SET s_hold_reason = ? WHERE pk_i_id = ? AND s_stage <> 'withdrawn' AND s_hold_reason $expected",
            [$reason, $id]
        ) === 1;
    }

    public static function canWithdraw(string $stage): bool
    {
        return in_array($stage, ['applied', 'review', 'shortlisted', 'interview'], true);
    }

    public static function withdraw(int $id, int $candidateId): bool
    {
        return self::change($id, $candidateId, false, 'withdrawn', '', '', '', time());
    }

    public static function review(
        int $id,
        int $employerId,
        string $stage,
        string $privateNotes,
        string $interviewUtc = '',
        string $interviewInfo = '',
        ?int $timestamp = null,
        string $zone = '',
        int $minutes = 30,
        string $meetingUrl = ''
    ): bool {
        if (!in_array($stage, self::STAGES, true) || !Listings::isEmployer($employerId)) {
            return false;
        }

        return self::change(
            $id, $employerId, true, $stage, $privateNotes, $interviewUtc, $interviewInfo,
            $timestamp ?? time(), $zone, $minutes, $meetingUrl
        );
    }

    private static function change(
        int $id,
        int $user,
        bool $employer,
        string $stage,
        string $notes,
        string $when,
        string $info,
        int $time,
        string $zone = '',
        int $minutes = 30,
        string $meetingUrl = ''
    ): bool {
        return Db::transaction(static function () use (
            $id, $user, $employer, $stage, $notes, $when, $info, $time, $zone, $minutes, $meetingUrl
        ): bool {
            $row = Db::selectOne(
                'SELECT s_stage, s_history, dt_interview, s_meeting_url, i_interview_minutes, s_interview_info FROM ' . self::TABLE . ' WHERE pk_i_id = ? AND '
                . ($employer ? self::EMPLOYER : 'fk_i_candidate_id = ?') . ' FOR UPDATE',
                [$id, $user]
            );
            if (!$row || (!$employer && !self::canWithdraw($row['s_stage']))) {
                return false;
            }
            $history = json_decode($row['s_history'], true, 512, JSON_THROW_ON_ERROR);
            if ($stage !== $row['s_stage']) {
                $history[] = [$stage, gmdate('Y-m-d H:i:s', $time)];
            }
            $scheduled = $stage === 'interview' && $when !== '';
            $start = $scheduled ? $when : null;
            $rescheduled = $start !== $row['dt_interview'];
            if ($rescheduled && $start !== null && $start <= gmdate('Y-m-d H:i:s', $time)) {
                throw new \DomainException(__('Choose a future interview time.', 'jobs'));
            }
            $changed = $rescheduled || ($scheduled && ($minutes !== (int) $row['i_interview_minutes']
                || (string) $row['s_meeting_url'] !== $meetingUrl || (string) $row['s_interview_info'] !== $info));
            Db::execute(
                'UPDATE ' . self::TABLE . ' SET s_stage = ?, s_hold_reason = NULL, s_history = ?, s_private_notes = ?,
                 dt_interview = ?, s_interview_info = ?, s_interview_zone = ?, i_interview_minutes = ?, s_meeting_url = ?,
                 i_interview_revision = i_interview_revision + ?,
                 dt_remind_at = CASE WHEN ? = 1 THEN DATE_SUB(CAST(? AS DATETIME), INTERVAL 1 DAY) ELSE dt_remind_at END WHERE pk_i_id = ?',
                [$stage, json_encode($history, JSON_THROW_ON_ERROR), $notes, $start,
                    $stage === 'interview' ? $info : null, $scheduled ? ($zone ?: date_default_timezone_get()) : null,
                    $scheduled ? $minutes : 30, $scheduled && $meetingUrl !== '' ? $meetingUrl : null,
                    (int) $changed, (int) $rescheduled, $start, $id]
            );

            if ($employer && ($stage !== $row['s_stage'] || $changed)) {
                Db::afterCommit(static fn () => StatusMail::send($id, $stage));
            }

            return true;
        });
    }

    public static function export(mixed $out, mixed $userId = 0): mixed
    {
        if (!is_array($out) || !is_numeric($userId) || $userId < 1) {
            return $out;
        }
        $out['data']['jobs_applications'] = [
            'retention' => 'deleted',
            'why' => __('Your applications and uploaded resumes are removed when you delete your account.', 'jobs'),
            'rows' => Db::select(
                'SELECT ' . self::LIST_COLUMNS . ", s_email, s_note, s_hold_reason, CASE WHEN dt_applied > ? THEN s_filename ELSE '' END AS s_filename,
                 s_history, dt_interview, s_interview_info, s_interview_zone, i_interview_minutes FROM "
                . self::TABLE . ' WHERE fk_i_candidate_id = ?', [Resume::cutoff(), (int) $userId]
            ),
        ];
        if (osc_kv_get(Employers::GROUP, (string) $userId)) {
            $out['data']['jobs_employer'] = [
                'retention' => 'deleted',
                'why' => __('Your company verification is removed when you delete your account.', 'jobs'),
                'rows' => [['verified' => Employers::verified((int) $userId)]],
            ];
        }
        if ($files = Resume::library((int) $userId)) {
            $out['data']['jobs_resume'] = [
                'retention' => 'deleted',
                'why' => __('Download your saved PDFs from your profile.', 'jobs'),
                'rows' => array_map(static fn (array $file): array => [
                    's_filename' => $file['s_filename'],
                    's_label' => $file['s_label'],
                    'dt_saved' => $file['dt_saved'],
                    'default' => $file['pk_i_id'] === $files[0]['pk_i_id'],
                ], $files),
            ];
        }

        return $out;
    }
}
