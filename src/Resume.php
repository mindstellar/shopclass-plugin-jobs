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
use mindstellar\utility\Formatting;

/** A saved PDF is copied at submission. Changing the profile never changes a sent application. */
final class Resume
{
    private const BATCH = 25;
    private const KEEP_ALL = '1000-01-01 00:00:00';

    public static function limit(): int
    {
        $mb = (int) (osc_settings_value('jobs', 'resume_mb') ?? 2);
        $upload = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $post = ini_parse_quantity((string) ini_get('post_max_size'));
        // Leave room for a 5,000-character note and multipart fields.
        return min(
            max(1, min(10, $mb)) * 1048576,
            $upload > 0 ? $upload : PHP_INT_MAX,
            $post > 0 ? max(0, $post - 32768) : PHP_INT_MAX
        );
    }

    public static function label(bool $replace = false): string
    {
        $limit = self::limit();
        $size = $limit % 1048576 ? sprintf(__('%d KB', 'jobs'), intdiv($limit, 1024)) : Formatting::bytes($limit);

        return sprintf(
            $replace ? __('Use a different PDF for this application (up to %s)', 'jobs') : __('Choose a PDF up to %s', 'jobs'),
            $size
        );
    }

    public static function retentionOptions(): array
    {
        return [
            '0' => __('No automatic deletion', 'jobs'),
            '30' => __('30 days', 'jobs'),
            '90' => __('90 days', 'jobs'),
            '180' => __('180 days', 'jobs'),
            '365' => __('365 days', 'jobs'),
        ];
    }

    public static function days(): int
    {
        $days = (int) osc_settings_value('jobs', 'retention_days');

        return isset(self::retentionOptions()[$days]) ? $days : 0;
    }

    public static function cutoff(?int $now = null): string
    {
        $days = self::days();

        $cutoff = $days ? gmdate('Y-m-d H:i:s', ($now ?? time()) - $days * 86400) : self::KEEP_ALL;

        return max($cutoff, (string) osc_get_preference('expired_before', 'jobs'));
    }

    /** Changing the policy must not restore access to files awaiting deletion. */
    public static function preserveCutoff(): void
    {
        if (self::days()) {
            osc_set_preference('expired_before', self::cutoff(), 'jobs');
        }
    }

    /** Also run on shared hosts where the hourly task may be disabled. */
    public static function maybePurge(): void
    {
        if (self::cutoff() === self::KEEP_ALL) {
            return;
        }
        try {
            if (!osc_kv_get('jobs', 'resume_clean') && osc_kv_claim('jobs', 'resume_purge', 60)) {
                self::purge();
            }
        } catch (DbException $error) {
            error_log('Jobs resume cleanup failed (' . $error->getCode() . ').');
        }
    }

    public static function purge(): void
    {
        $cutoff = self::cutoff();
        if ($cutoff === self::KEEP_ALL) {
            return;
        }
        $profiles = Db::execute(
            'DELETE FROM ' . DB_TABLE_PREFIX . 't_jobs_resume WHERE dt_saved <= ? ORDER BY dt_saved LIMIT ' . self::BATCH,
            [$cutoff]
        );
        $applications = Db::execute(
            'UPDATE ' . DB_TABLE_PREFIX . "t_jobs_application SET b_pdf = '', s_filename = ''
             WHERE dt_applied <= ? AND s_filename <> '' ORDER BY dt_applied DESC LIMIT " . self::BATCH,
            [$cutoff]
        );
        osc_kv_set('jobs', 'resume_clean', true, max($profiles, $applications) === self::BATCH ? 60 : 3600);
    }

    public static function valid(string $name, string $data): bool
    {
        return strlen($data) <= self::limit()
            && strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf'
            && preg_match('/^%PDF-(?:1\.[0-7]|2\.0)\s/', $data) === 1
            && str_ends_with(rtrim($data), '%%EOF')
            && (new \finfo(FILEINFO_MIME_TYPE))->buffer($data) === 'application/pdf';
    }

    public static function upload(): ?array
    {
        $file = \Params::getFiles('resume');
        if (!$file || ($file['error'] ?? -1) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $tmp = $file['tmp_name'] ?? '';
        $name = $file['name'] ?? '';
        if (($file['error'] ?? -1) === UPLOAD_ERR_OK && is_string($tmp) && is_uploaded_file($tmp)
            && is_string($name) && mb_check_encoding($name, 'UTF-8') && filesize($tmp) <= self::limit()) {
            $data = file_get_contents($tmp);
            if ($data !== false && self::valid($name, $data)) {
                $base = preg_replace('/[^\pL\pN ._-]/u', '', pathinfo($name, PATHINFO_FILENAME));
                return ['s_filename' => (mb_substr(trim($base, '. '), 0, 150) ?: 'resume') . '.pdf', 'b_pdf' => $data];
            }
        }

        throw new \DomainException(self::label());
    }

    public static function save(int $candidateId, string $filename, string $pdfBytes): void
    {
        Db::execute(
            'INSERT INTO ' . DB_TABLE_PREFIX . 't_jobs_resume (fk_i_user_id, s_filename, b_pdf, dt_saved) VALUES (?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE s_filename = VALUES(s_filename), b_pdf = VALUES(b_pdf), dt_saved = VALUES(dt_saved)',
            [$candidateId, $filename, $pdfBytes]
        );
    }

    public static function remove(int $candidateId): void
    {
        Db::execute('DELETE FROM ' . DB_TABLE_PREFIX . 't_jobs_resume WHERE fk_i_user_id = ?', [$candidateId]);
    }

    public static function saved(int $candidateId, bool $withData = false): ?array
    {
        return Db::selectOne(
            'SELECT s_filename, OCTET_LENGTH(b_pdf) AS bytes, ' . ($withData ? 'b_pdf' : 'SHA2(b_pdf, 256) AS digest') .
            ' FROM ' . DB_TABLE_PREFIX . 't_jobs_resume WHERE fk_i_user_id = ? AND dt_saved > ?',
            [$candidateId, self::cutoff()]
        );
    }

    public static function download(int $id, int $userId): never
    {
        $file = $id > 0 ? ApplicationStore::file($id, $userId) : self::saved($userId, true);
        if (!$file) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="resume.pdf"; filename*=UTF-8\'\'' . rawurlencode($file['s_filename']));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Content-Length: ' . strlen($file['b_pdf']));
        echo $file['b_pdf'];
        exit;
    }
}
