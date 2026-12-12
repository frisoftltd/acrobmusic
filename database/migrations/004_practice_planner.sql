-- Practice planner (build step 7): the weekly plan and the slot, focus and key of each planned session.
-- Run once on an existing database. Fresh installs get the same from schema.sql.

CREATE TABLE practice_plans (
  user_id          INT UNSIGNED NOT NULL,
  days_mask        TINYINT UNSIGNED NOT NULL COMMENT 'Practice days: bit 0 = Monday ... bit 6 = Sunday; 3 to 5 days',
  sessions_per_day TINYINT UNSIGNED NOT NULL DEFAULT 3,
  session_minutes  SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_pp_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT ck_pp_days CHECK (days_mask BETWEEN 1 AND 127 AND BIT_COUNT(days_mask) BETWEEN 3 AND 5),
  CONSTRAINT ck_pp_sessions CHECK (sessions_per_day BETWEEN 1 AND 3),
  CONSTRAINT ck_pp_minutes CHECK (session_minutes IN (30, 45, 60, 90))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE practice_sessions
  ADD COLUMN slot TINYINT UNSIGNED NULL COMMENT 'Session of the day, 1 to 3, for planned sessions' AFTER session_date,
  ADD COLUMN focus_pillar_id TINYINT UNSIGNED NULL COMMENT 'Pillar of the main block' AFTER slot,
  ADD COLUMN key_root VARCHAR(3) NULL COMMENT 'Key of the day, e.g. Bb' AFTER focus_pillar_id,
  ADD UNIQUE KEY uq_ps_slot (user_id, session_date, slot),
  ADD CONSTRAINT fk_ps_focus FOREIGN KEY (focus_pillar_id) REFERENCES pillars (id);
