<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use mindstellar\database\Connection;
use mindstellar\migration\MigrationInterface;
use mindstellar\migration\SchemaProbes;

/** @title Jobs: interview scheduling and reminders */
return new class implements MigrationInterface {
    use SchemaProbes;

    public function up(Connection $conn): void
    {
        $table = DB_TABLE_PREFIX . 't_jobs_application';
        $columns = [
            's_interview_zone' => 'VARCHAR(64) NULL',
            'i_interview_minutes' => 'SMALLINT UNSIGNED NOT NULL DEFAULT 30',
            's_meeting_url' => 'VARCHAR(2048) NULL',
            'i_interview_revision' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'dt_remind_at' => 'DATETIME NULL',
        ];
        $changes = [];
        foreach ($columns as $column => $definition) {
            if (!$this->columnExists($conn, $table, $column)) {
                $changes[] = "ADD COLUMN $column $definition";
            }
        }
        if (!$this->indexExists($conn, $table, 'idx_jobs_interviews')) {
            $changes[] = 'ADD INDEX idx_jobs_interviews (s_stage, dt_interview, dt_remind_at)';
        }
        if ($changes) {
            $conn->execute("ALTER TABLE $table " . implode(', ', $changes));
        }
        $conn->execute("UPDATE $table SET dt_remind_at = DATE_SUB(dt_interview, INTERVAL 1 DAY), i_interview_revision = 1
                        WHERE s_stage = 'interview' AND dt_interview > UTC_TIMESTAMP() AND i_interview_revision = 0
                          AND dt_remind_at IS NULL");
    }
};
