<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use mindstellar\database\Connection;
use mindstellar\migration\MigrationInterface;
use mindstellar\migration\SchemaProbes;

/** @title Jobs: saved resume library */
return new class implements MigrationInterface {
    use SchemaProbes;

    public function up(Connection $conn): void
    {
        $table = DB_TABLE_PREFIX . 't_jobs_resume';
        // The user foreign key needs a supporting index before the old primary key can change.
        if (!$this->indexExists($conn, $table, 'idx_jobs_resume_owner')) {
            $conn->execute("ALTER TABLE $table ADD INDEX idx_jobs_resume_owner (fk_i_user_id)");
        }
        if (!$this->columnExists($conn, $table, 'pk_i_id')) {
            $conn->execute("ALTER TABLE $table DROP PRIMARY KEY,
                ADD COLUMN pk_i_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                ADD COLUMN s_label VARCHAR(80) NOT NULL DEFAULT '',
                ADD COLUMN s_digest CHAR(64) NULL,
                ADD COLUMN b_default TINYINT(1) NOT NULL DEFAULT 0");
        }
    }
};
