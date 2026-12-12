CREATE TABLE IF NOT EXISTS /*TABLE_PREFIX*/t_jobs_resume (
    fk_i_user_id INT UNSIGNED NOT NULL PRIMARY KEY,
    s_filename VARCHAR(160) NOT NULL,
    b_pdf MEDIUMBLOB NOT NULL,
    FOREIGN KEY (fk_i_user_id) REFERENCES /*TABLE_PREFIX*/t_user(pk_i_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS /*TABLE_PREFIX*/t_jobs_application (
    pk_i_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fk_i_item_id INT UNSIGNED NOT NULL,
    fk_i_candidate_id INT UNSIGNED NOT NULL,
    fk_i_employer_id INT UNSIGNED NOT NULL,
    s_title VARCHAR(255) NOT NULL,
    s_company VARCHAR(150) NOT NULL,
    s_name VARCHAR(100) NOT NULL,
    s_email VARCHAR(254) NOT NULL,
    s_note TEXT NOT NULL,
    s_filename VARCHAR(160) NOT NULL,
    b_pdf MEDIUMBLOB NOT NULL,
    s_stage VARCHAR(16) NOT NULL DEFAULT 'applied',
    s_history MEDIUMTEXT NOT NULL,
    s_private_notes TEXT NULL,
    dt_applied DATETIME NOT NULL,
    dt_interview DATETIME NULL,
    s_interview_info TEXT NULL,
    PRIMARY KEY (pk_i_id),
    UNIQUE KEY candidate_job (fk_i_candidate_id, fk_i_item_id),
    KEY candidate_date (fk_i_candidate_id, dt_applied),
    KEY employer_date (fk_i_employer_id, dt_applied),
    KEY employer_stage (fk_i_employer_id, s_stage),
    KEY job_stage (fk_i_item_id, s_stage),
    FOREIGN KEY (fk_i_item_id) REFERENCES /*TABLE_PREFIX*/t_item(pk_i_id) ON DELETE CASCADE,
    FOREIGN KEY (fk_i_candidate_id) REFERENCES /*TABLE_PREFIX*/t_user(pk_i_id) ON DELETE CASCADE,
    FOREIGN KEY (fk_i_employer_id) REFERENCES /*TABLE_PREFIX*/t_user(pk_i_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
