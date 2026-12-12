CREATE TABLE IF NOT EXISTS /*TABLE_PREFIX*/t_jobs_listing (
    fk_i_item_id INT UNSIGNED NOT NULL PRIMARY KEY,
    s_mode VARCHAR(16) NOT NULL,
    s_type VARCHAR(16) NOT NULL,
    s_unit VARCHAR(8) NOT NULL,
    s_currency CHAR(3) NOT NULL,
    i_low BIGINT UNSIGNED NOT NULL,
    i_high BIGINT UNSIGNED NOT NULL,
    d_deadline DATE NOT NULL,
    b_closed BOOLEAN NOT NULL DEFAULT 0,
    s_tasks TEXT NOT NULL,
    s_skills TEXT NOT NULL,
    KEY idx_jobs_mode (s_mode, d_deadline),
    KEY idx_jobs_type (s_type, d_deadline),
    KEY idx_jobs_pay (s_currency, s_unit, i_low),
    FOREIGN KEY (fk_i_item_id) REFERENCES /*TABLE_PREFIX*/t_item(pk_i_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
