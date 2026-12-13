-- Practice planner, flexible weeks (build step 7b): practice days for one particular week,
-- overriding the usual days in practice_plans. Run once on an existing database (safe to re-run).
-- Fresh installs get the same from schema.sql.

CREATE TABLE IF NOT EXISTS practice_weeks (
  user_id     INT UNSIGNED NOT NULL,
  week_start  DATE NOT NULL COMMENT 'Monday of the week, in the user''s time zone',
  days_mask   TINYINT UNSIGNED NOT NULL COMMENT 'Practice days that week: bit 0 = Monday ... bit 6 = Sunday; 0 = a week off',
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, week_start),
  CONSTRAINT fk_pw_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT ck_pw_days CHECK (days_mask <= 127)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
