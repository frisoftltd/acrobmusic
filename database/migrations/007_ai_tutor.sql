-- AI tutor (build step 8): usage records for the spend guard and the tutor's draft lessons.
-- Run once on an existing database; safe to run again (every statement is CREATE TABLE IF NOT EXISTS).
-- Fresh installs get the same from schema.sql.
-- tutor_conversations and tutor_messages have been in schema.sql since step 2; they are repeated here
-- so a database created without them gets them too.

CREATE TABLE IF NOT EXISTS tutor_conversations (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  title        VARCHAR(200) NOT NULL,
  context_type ENUM('general','lesson','practice_session','progression','challenge') NOT NULL DEFAULT 'general',
  context_id   INT UNSIGNED NULL COMMENT 'Id in the table named by context_type',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_tc_user (user_id, updated_at),
  CONSTRAINT fk_tc_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tutor_messages (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id INT UNSIGNED NOT NULL,
  role            ENUM('user','assistant') NOT NULL,
  content         JSON NOT NULL COMMENT 'Array of content blocks (text, tool_use, tool_result, thinking)',
  model           VARCHAR(60) NULL,
  stop_reason     VARCHAR(30) NULL,
  input_tokens    INT UNSIGNED NULL,
  output_tokens   INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_tm_conversation (conversation_id, id),
  KEY ix_tm_created (created_at),
  CONSTRAINT fk_tm_conversation FOREIGN KEY (conversation_id) REFERENCES tutor_conversations (id) ON DELETE CASCADE,
  CONSTRAINT ck_tm_content CHECK (JSON_VALID(content))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per user per day (UTC). The monthly budget adds up cost_microusd over the calendar month for
-- every user, because the API bill is for the whole app.
CREATE TABLE IF NOT EXISTS tutor_usage (
  user_id            INT UNSIGNED NOT NULL,
  usage_date         DATE NOT NULL COMMENT 'UTC date',
  requests           INT UNSIGNED NOT NULL DEFAULT 0,
  input_tokens       BIGINT UNSIGNED NOT NULL DEFAULT 0,
  output_tokens      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cache_read_tokens  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cache_write_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cost_microusd      BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Estimated cost in millionths of a US dollar',
  PRIMARY KEY (user_id, usage_date),
  KEY ix_tu_date (usage_date),
  CONSTRAINT fk_tu_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A lesson the tutor wrote. The lesson itself is a lessons row with source = 'ai', which the
-- ck_lessons_ai_draft constraint keeps a draft forever; this row keeps the complete lesson file so it
-- can be reviewed and, by a person, copied into content/.
CREATE TABLE IF NOT EXISTS tutor_drafts (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  lesson_id       INT UNSIGNED NOT NULL,
  conversation_id INT UNSIGNED NULL,
  file_slug       VARCHAR(120) NOT NULL COMMENT 'The slug in the lesson file (the lessons row has an ai- prefix)',
  source_md       MEDIUMTEXT NOT NULL COMMENT 'The complete lesson file: front matter and eight sections',
  draft_reasons   TEXT NULL COMMENT 'Why the file would still import as a draft, one reason per line',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_td_lesson (lesson_id),
  KEY ix_td_user (user_id, created_at),
  CONSTRAINT fk_td_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_td_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE,
  CONSTRAINT fk_td_conversation FOREIGN KEY (conversation_id) REFERENCES tutor_conversations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
