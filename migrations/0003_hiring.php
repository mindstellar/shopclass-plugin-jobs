<?php
/*
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use mindstellar\database\Connection;
use mindstellar\migration\MigrationInterface;
use mindstellar\migration\SchemaProbes;

/** @title Jobs: external applications, moderation and resume retention */
return new class implements MigrationInterface {
    use SchemaProbes;

    public function up(Connection $conn): void
    {
        $columns = [
            't_jobs_listing' => ['s_apply_url', "VARCHAR(2048) NOT NULL DEFAULT ''"],
            't_jobs_application' => ['s_hold_reason', 'VARCHAR(300) NULL'],
            't_jobs_resume' => ['dt_saved', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'],
        ];
        foreach ($columns as $table => [$column, $definition]) {
            $name = DB_TABLE_PREFIX . $table;
            if (!$this->columnExists($conn, $name, $column)) {
                $conn->execute("ALTER TABLE $name ADD COLUMN $column $definition");
            }
        }
        foreach (['t_jobs_resume' => 'dt_saved', 't_jobs_application' => 'dt_applied'] as $table => $column) {
            $name = DB_TABLE_PREFIX . $table;
            if (!$this->indexExists($conn, $name, 'idx_jobs_retention')) {
                $conn->execute("ALTER TABLE $name ADD INDEX idx_jobs_retention ($column)");
            }
        }
    }
};
