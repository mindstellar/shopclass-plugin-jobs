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

/** A saved PDF is copied at submission. Changing the profile never changes a sent application. */
final class Resume
{
    private const LIMIT = 2097152;

    public static function valid(string $name, string $data): bool
    {
        return strlen($data) <= self::LIMIT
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
            && is_string($name) && mb_check_encoding($name, 'UTF-8') && filesize($tmp) <= self::LIMIT) {
            $data = file_get_contents($tmp);
            if ($data !== false && self::valid($name, $data)) {
                $base = preg_replace('/[^\pL\pN ._-]/u', '', pathinfo($name, PATHINFO_FILENAME));
                return ['s_filename' => (mb_substr(trim($base, '. '), 0, 150) ?: 'resume') . '.pdf', 'b_pdf' => $data];
            }
        }

        throw new \DomainException(__('Choose a PDF resume up to 2 MB.', 'jobs'));
    }

    public static function save(int $candidateId, string $filename, string $pdfBytes): void
    {
        Db::execute(
            'INSERT INTO ' . DB_TABLE_PREFIX . 't_jobs_resume (fk_i_user_id, s_filename, b_pdf) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE s_filename = VALUES(s_filename), b_pdf = VALUES(b_pdf)',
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
            'SELECT s_filename' . ($withData ? ', b_pdf' : ', SHA2(b_pdf, 256) AS digest') . ' FROM ' . DB_TABLE_PREFIX . 't_jobs_resume WHERE fk_i_user_id = ?',
            [$candidateId]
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
