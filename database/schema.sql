-- Guitar Mastery: database schema
-- Target: MySQL 8.0.16+ or MariaDB 10.6+, InnoDB, utf8mb4.
-- Load order: schema.sql, then seed_reference.sql.
--
-- Groups:
--   1. Users
--   2. Theory reference (seeded, read-only at runtime)
--   3. Curriculum (imported from content/ files)
--   4. Skills and mastery
--   5. Practice
--   6. Ear training
--   7. AI tutor

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- 1. Users
-- ---------------------------------------------------------------------------

CREATE TABLE users (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email             VARCHAR(190) NOT NULL,
  username          VARCHAR(40)  NULL COMMENT 'Optional sign-in name; 3-40 of A-Z a-z 0-9 . _ - ; stored lowercase; never contains @',
  password_hash     VARCHAR(255) NOT NULL,
  display_name      VARCHAR(100) NOT NULL,
  timezone          VARCHAR(64)  NOT NULL DEFAULT 'Africa/Kigali',
  default_tuning_id SMALLINT UNSIGNED NULL,
  fret_count        TINYINT UNSIGNED NOT NULL DEFAULT 15,
  label_mode        ENUM('note','interval') NOT NULL DEFAULT 'note',
  left_handed       TINYINT(1) NOT NULL DEFAULT 0,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at     DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_username (username),
  CONSTRAINT ck_users_frets CHECK (fret_count BETWEEN 12 AND 24),
  CONSTRAINT fk_users_tuning FOREIGN KEY (default_tuning_id) REFERENCES tunings (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. Theory reference
-- Formulas are space-separated interval tokens: an optional accidental
-- (b, bb, #, ##) followed by a degree 1-13. Example: '1 b3 5 b7 9'.
-- ---------------------------------------------------------------------------

CREATE TABLE tunings (
  id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(40)  NOT NULL,
  name        VARCHAR(80)  NOT NULL,
  strings     VARCHAR(60)  NOT NULL COMMENT 'MIDI note numbers, low string to high, space-separated',
  is_standard TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'CAGED positions are offered only when 1',
  user_id     INT UNSIGNED NULL COMMENT 'NULL = built-in tuning',
  PRIMARY KEY (id),
  UNIQUE KEY uq_tunings_code (code),
  CONSTRAINT fk_tunings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chord_types (
  id              SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code            VARCHAR(20)  NOT NULL COMMENT 'Stable id used in content tags, e.g. m7b5',
  name            VARCHAR(80)  NOT NULL,
  symbol          VARCHAR(20)  NOT NULL COMMENT 'Printed after the root: "" for major, "m7", "7(b9)"',
  family          ENUM('triad','sixth','seventh','extended','suspended','added','altered') NOT NULL,
  formula         VARCHAR(60)  NOT NULL,
  essential_tones VARCHAR(60)  NOT NULL COMMENT 'Tones every voicing must contain',
  notes           TEXT         NULL COMMENT 'Short usage note shown with the formula',
  sort_order      SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_chord_types_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE scale_types (
  id              SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code            VARCHAR(30)  NOT NULL,
  name            VARCHAR(80)  NOT NULL,
  family          ENUM('major','melodic_minor','harmonic_minor','pentatonic','blues','symmetric') NOT NULL,
  formula         VARCHAR(60)  NOT NULL,
  parent_scale_id SMALLINT UNSIGNED NULL COMMENT 'For modes: the scale this is a rotation of',
  mode_degree     TINYINT UNSIGNED NULL COMMENT 'Which degree of the parent the mode starts on',
  is_mode         TINYINT(1)   NOT NULL DEFAULT 0,
  notes           TEXT         NULL,
  sort_order      SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_scale_types_code (code),
  KEY ix_scale_types_parent (parent_scale_id),
  CONSTRAINT fk_scale_types_parent FOREIGN KEY (parent_scale_id) REFERENCES scale_types (id),
  CONSTRAINT ck_scale_types_mode CHECK (mode_degree IS NULL OR mode_degree BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which scales fit a chord quality, and in what situation.
CREATE TABLE chord_scale_options (
  chord_type_id SMALLINT UNSIGNED NOT NULL,
  scale_type_id SMALLINT UNSIGNED NOT NULL,
  preference    TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = first choice',
  context       VARCHAR(255) NOT NULL COMMENT 'When this choice applies, e.g. "ii chord in a major key"',
  PRIMARY KEY (chord_type_id, scale_type_id),
  CONSTRAINT fk_cso_chord FOREIGN KEY (chord_type_id) REFERENCES chord_types (id) ON DELETE CASCADE,
  CONSTRAINT fk_cso_scale FOREIGN KEY (scale_type_id) REFERENCES scale_types (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fingered chord shapes. Movable shapes store frets relative to the root fret
-- on root_string; open shapes store absolute frets and a fixed root.
-- Every row is checked against chord_types.formula and essential_tones on import.
CREATE TABLE chord_voicings (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  chord_type_id  SMALLINT UNSIGNED NOT NULL,
  code           VARCHAR(60)  NOT NULL COMMENT 'e.g. drop2-root5; used in content tags',
  name           VARCHAR(120) NOT NULL,
  tuning_id      SMALLINT UNSIGNED NOT NULL,
  voicing_system ENUM('caged','drop2','drop3','shell','triad','rootless','open','other') NOT NULL,
  caged_shape    ENUM('C','A','G','E','D') NULL,
  inversion      TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 root position, 1 first, 2 second, 3 third',
  root_string    TINYINT UNSIGNED NOT NULL COMMENT '6 = low E string, 1 = high E string',
  is_movable     TINYINT(1)   NOT NULL DEFAULT 1,
  fixed_root     VARCHAR(3)   NULL COMMENT 'Only for open shapes, e.g. C',
  frets          VARCHAR(40)  NOT NULL COMMENT 'Six values low to high: x = muted; offsets if movable',
  fingers        VARCHAR(40)  NOT NULL COMMENT 'Six values: x, 0 (open), 1-4, T (thumb)',
  difficulty     TINYINT UNSIGNED NOT NULL DEFAULT 2,
  verified_at    DATETIME     NULL COMMENT 'Set by the importer when the shape passes the theory check',
  PRIMARY KEY (id),
  UNIQUE KEY uq_chord_voicings_code (chord_type_id, code),
  KEY ix_chord_voicings_tuning (tuning_id),
  CONSTRAINT fk_cv_chord  FOREIGN KEY (chord_type_id) REFERENCES chord_types (id) ON DELETE CASCADE,
  CONSTRAINT fk_cv_tuning FOREIGN KEY (tuning_id) REFERENCES tunings (id),
  CONSTRAINT ck_cv_root_string CHECK (root_string BETWEEN 1 AND 6),
  CONSTRAINT ck_cv_inversion CHECK (inversion BETWEEN 0 AND 3),
  CONSTRAINT ck_cv_difficulty CHECK (difficulty BETWEEN 1 AND 5),
  CONSTRAINT ck_cv_fixed_root CHECK ((is_movable = 1 AND fixed_root IS NULL) OR (is_movable = 0 AND fixed_root IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Progressions are stored key-independently.
-- steps: JSON array of {"deg": "2", "q": "m7", "beats": 4, "bass": null}
--   deg  = root as an interval token above the tonic of the MAJOR scale ("b7", "#4")
--   q    = chord_types.code
--   bass = optional interval token above the tonic for slash chords
CREATE TABLE progressions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(60)  NOT NULL,
  name        VARCHAR(120) NOT NULL,
  tonality    ENUM('major','minor','modal','blues') NOT NULL,
  style       ENUM('general','jazz','latin','blues_rock','rnb_soul','pop_fusion') NOT NULL DEFAULT 'general',
  steps       JSON         NOT NULL,
  meter       VARCHAR(5)   NOT NULL DEFAULT '4/4',
  notes       TEXT         NULL COMMENT 'Why it works: the harmonic idea',
  source      ENUM('curated','user','ai') NOT NULL DEFAULT 'curated',
  user_id     INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_progressions_code (code),
  CONSTRAINT fk_progressions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT ck_progressions_steps CHECK (JSON_VALID(steps))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. Curriculum
-- ---------------------------------------------------------------------------

CREATE TABLE pillars (
  id         TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code       VARCHAR(30)  NOT NULL,
  name       VARCHAR(80)  NOT NULL,
  priority   TINYINT UNSIGNED NOT NULL COMMENT '1 = highest; drives practice weighting',
  sort_order TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pillars_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tracks (
  id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pillar_id   TINYINT UNSIGNED NOT NULL,
  code        VARCHAR(60)  NOT NULL,
  name        VARCHAR(120) NOT NULL,
  description TEXT         NULL,
  sort_order  SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tracks_code (code),
  CONSTRAINT fk_tracks_pillar FOREIGN KEY (pillar_id) REFERENCES pillars (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lessons (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  track_id          SMALLINT UNSIGNED NOT NULL,
  slug              VARCHAR(120) NOT NULL,
  title             VARCHAR(200) NOT NULL,
  summary           VARCHAR(500) NULL,
  level             TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1-6, progressive difficulty',
  estimated_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  sort_order        SMALLINT NOT NULL DEFAULT 0,
  status            ENUM('draft','published') NOT NULL DEFAULT 'draft',
  source            ENUM('curriculum','ai') NOT NULL DEFAULT 'curriculum',
  source_path       VARCHAR(255) NULL COMMENT 'content/ file this was imported from',
  content_hash      CHAR(64) NULL COMMENT 'SHA-256 of the source file; skip unchanged files on import',
  user_id           INT UNSIGNED NULL COMMENT 'Owner of AI-generated lessons',
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lessons_slug (slug),
  KEY ix_lessons_track (track_id, status, sort_order),
  CONSTRAINT fk_lessons_track FOREIGN KEY (track_id) REFERENCES tracks (id),
  CONSTRAINT fk_lessons_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT ck_lessons_level CHECK (level BETWEEN 1 AND 6),
  CONSTRAINT ck_lessons_ai_draft CHECK (source = 'curriculum' OR status = 'draft')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The eight required sections. The importer publishes a lesson only when all eight exist.
CREATE TABLE lesson_sections (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lesson_id INT UNSIGNED NOT NULL,
  kind      ENUM('concept','theory','diagram','exercise','application','backing_track','challenge','self_assessment') NOT NULL,
  position  TINYINT UNSIGNED NOT NULL,
  body_md   MEDIUMTEXT NOT NULL COMMENT 'Markdown; may contain [[fretboard ...]] style widget tags',
  PRIMARY KEY (id),
  UNIQUE KEY uq_lesson_sections_kind (lesson_id, kind),
  UNIQUE KEY uq_lesson_sections_pos (lesson_id, position),
  CONSTRAINT fk_ls_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE,
  CONSTRAINT ck_ls_position CHECK (position BETWEEN 1 AND 8)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lesson_prerequisites (
  lesson_id          INT UNSIGNED NOT NULL,
  requires_lesson_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (lesson_id, requires_lesson_id),
  CONSTRAINT fk_lp_lesson   FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE,
  CONSTRAINT fk_lp_requires FOREIGN KEY (requires_lesson_id) REFERENCES lessons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE song_examples (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lesson_id  INT UNSIGNED NOT NULL,
  title      VARCHAR(200) NOT NULL,
  artist     VARCHAR(200) NOT NULL,
  listen_for VARCHAR(500) NOT NULL COMMENT 'What to notice, e.g. "the maj7 on the first chord"',
  url        VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY ix_song_examples_lesson (lesson_id),
  CONSTRAINT fk_se_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. Skills and mastery
-- ---------------------------------------------------------------------------

CREATE TABLE skills (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pillar_id      TINYINT UNSIGNED NOT NULL,
  kind           ENUM('chord','scale','mode','arpeggio','progression','fretboard','technique','improvisation','ear','style') NOT NULL,
  code           VARCHAR(80)  NOT NULL,
  name           VARCHAR(150) NOT NULL,
  chord_type_id  SMALLINT UNSIGNED NULL COMMENT 'Set for kind chord and arpeggio',
  scale_type_id  SMALLINT UNSIGNED NULL COMMENT 'Set for kind scale and mode',
  progression_id INT UNSIGNED NULL COMMENT 'Set for kind progression',
  sort_order     SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_skills_code (code),
  KEY ix_skills_pillar (pillar_id, kind),
  CONSTRAINT fk_skills_pillar FOREIGN KEY (pillar_id) REFERENCES pillars (id),
  CONSTRAINT fk_skills_chord  FOREIGN KEY (chord_type_id) REFERENCES chord_types (id),
  CONSTRAINT fk_skills_scale  FOREIGN KEY (scale_type_id) REFERENCES scale_types (id),
  CONSTRAINT fk_skills_prog   FOREIGN KEY (progression_id) REFERENCES progressions (id),
  CONSTRAINT ck_skills_refs CHECK (
    (kind IN ('chord','arpeggio') AND chord_type_id IS NOT NULL AND scale_type_id IS NULL AND progression_id IS NULL) OR
    (kind IN ('scale','mode')     AND scale_type_id IS NOT NULL AND chord_type_id IS NULL AND progression_id IS NULL) OR
    (kind = 'progression'         AND progression_id IS NOT NULL AND chord_type_id IS NULL AND scale_type_id IS NULL) OR
    (kind IN ('fretboard','technique','improvisation','ear','style') AND chord_type_id IS NULL AND scale_type_id IS NULL AND progression_id IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lesson_skills (
  lesson_id INT UNSIGNED NOT NULL,
  skill_id  INT UNSIGNED NOT NULL,
  role      ENUM('teaches','practises') NOT NULL DEFAULT 'teaches',
  PRIMARY KEY (lesson_id, skill_id),
  KEY ix_lesson_skills_skill (skill_id),
  CONSTRAINT fk_lsk_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE,
  CONSTRAINT fk_lsk_skill  FOREIGN KEY (skill_id) REFERENCES skills (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exercises are reusable by the practice planner outside their lesson.
CREATE TABLE exercises (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code            VARCHAR(120) NOT NULL,
  lesson_id       INT UNSIGNED NULL,
  skill_id        INT UNSIGNED NOT NULL,
  title           VARCHAR(200) NOT NULL,
  category        ENUM('technique','harmony','fretboard','improvisation','ear','by_ear') NOT NULL,
  instructions_md TEXT NOT NULL,
  params          JSON NULL COMMENT 'Engine inputs: keys, progression code, voicing codes, strings',
  measure         ENUM('bpm','accuracy','checklist','minutes') NOT NULL,
  target_value    DECIMAL(6,1) NULL COMMENT 'e.g. 80 (BPM) or 90 (percent)',
  min_minutes     TINYINT UNSIGNED NOT NULL DEFAULT 3,
  difficulty      TINYINT UNSIGNED NOT NULL DEFAULT 2,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exercises_code (code),
  KEY ix_exercises_skill (skill_id),
  KEY ix_exercises_category (category, difficulty),
  CONSTRAINT fk_ex_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE SET NULL,
  CONSTRAINT fk_ex_skill  FOREIGN KEY (skill_id) REFERENCES skills (id),
  CONSTRAINT ck_ex_params CHECK (params IS NULL OR JSON_VALID(params)),
  CONSTRAINT ck_ex_difficulty CHECK (difficulty BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Improvisation challenges, levels 1-6.
CREATE TABLE challenges (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code            VARCHAR(120) NOT NULL,
  level           TINYINT UNSIGNED NOT NULL,
  skill_id        INT UNSIGNED NOT NULL COMMENT 'The improvisation-level skill it counts toward',
  title           VARCHAR(200) NOT NULL,
  brief_md        TEXT NOT NULL,
  progression_id  INT UNSIGNED NOT NULL,
  key_root        VARCHAR(3)   NOT NULL COMMENT 'e.g. A, Bb, F#',
  tempo_bpm       SMALLINT UNSIGNED NOT NULL,
  target_rule     JSON NOT NULL COMMENT 'e.g. {"type":"chord_tones","tones":["3","b7"],"beat":1}',
  goals           JSON NOT NULL COMMENT 'Array of measurable goals: [{"id":"g1","text":"..."}]',
  backing_notes   TEXT NULL COMMENT 'Groove and feel; the built-in player always plays the progression',
  backing_url     VARCHAR(500) NULL COMMENT 'Optional external backing track',
  PRIMARY KEY (id),
  UNIQUE KEY uq_challenges_code (code),
  KEY ix_challenges_level (level),
  CONSTRAINT fk_ch_skill FOREIGN KEY (skill_id) REFERENCES skills (id),
  CONSTRAINT fk_ch_prog  FOREIGN KEY (progression_id) REFERENCES progressions (id),
  CONSTRAINT ck_ch_level CHECK (level BETWEEN 1 AND 6),
  CONSTRAINT ck_ch_json CHECK (JSON_VALID(target_rule) AND JSON_VALID(goals))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assessments (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code         VARCHAR(120) NOT NULL,
  skill_id     INT UNSIGNED NOT NULL,
  title        VARCHAR(200) NOT NULL,
  kind         ENUM('quiz','ear','performance') NOT NULL COMMENT 'quiz and ear are auto-graded; performance is self-reported against a target',
  is_applied   TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 for performance checks; needed for level 4',
  config       JSON NOT NULL COMMENT 'Question generator settings or performance target',
  pass_score   TINYINT UNSIGNED NOT NULL DEFAULT 85,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assessments_code (code),
  KEY ix_assessments_skill (skill_id),
  CONSTRAINT fk_as_skill FOREIGN KEY (skill_id) REFERENCES skills (id),
  CONSTRAINT ck_as_config CHECK (JSON_VALID(config)),
  CONSTRAINT ck_as_pass CHECK (pass_score BETWEEN 1 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assessment_attempts (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  assessment_id INT UNSIGNED NOT NULL,
  started_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at   DATETIME NULL,
  score         TINYINT UNSIGNED NULL,
  passed        TINYINT(1) NULL,
  details       JSON NULL COMMENT 'Per-question answers, or the reported tempo and repetitions',
  PRIMARY KEY (id),
  KEY ix_aa_user_assessment (user_id, assessment_id, finished_at),
  CONSTRAINT fk_aa_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_aa_assessment FOREIGN KEY (assessment_id) REFERENCES assessments (id),
  CONSTRAINT ck_aa_score CHECK (score IS NULL OR score <= 100),
  CONSTRAINT ck_aa_details CHECK (details IS NULL OR JSON_VALID(details))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Current level per skill, recalculated by MasteryService from the evidence tables.
CREATE TABLE user_skills (
  user_id            INT UNSIGNED NOT NULL,
  skill_id           INT UNSIGNED NOT NULL,
  level              TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 not started, 1 introduced, 2 practising, 3 proficient, 4 mastered',
  practice_count     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  practice_days      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  self_rating        TINYINT UNSIGNED NULL COMMENT '1-5; never lifts level above 2',
  first_passed_at    DATETIME NULL,
  last_passed_at     DATETIME NULL,
  last_practised_at  DATETIME NULL,
  mastered_at        DATETIME NULL,
  next_review_at     DATE NULL,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, skill_id),
  KEY ix_us_level (user_id, level),
  KEY ix_us_review (user_id, next_review_at),
  CONSTRAINT fk_us_user  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_us_skill FOREIGN KEY (skill_id) REFERENCES skills (id) ON DELETE CASCADE,
  CONSTRAINT ck_us_level CHECK (level BETWEEN 0 AND 4),
  CONSTRAINT ck_us_rating CHECK (self_rating IS NULL OR self_rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lesson_progress (
  user_id          INT UNSIGNED NOT NULL,
  lesson_id        INT UNSIGNED NOT NULL,
  status           ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',
  sections_done    TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Bit mask of the eight sections',
  self_rating      TINYINT UNSIGNED NULL,
  self_assessment  JSON NULL COMMENT 'Answers to the lesson''s self-assessment questions',
  first_opened_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at     DATETIME NULL,
  PRIMARY KEY (user_id, lesson_id),
  KEY ix_lp_lesson (lesson_id),
  CONSTRAINT fk_lpr_user   FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_lpr_lesson FOREIGN KEY (lesson_id) REFERENCES lessons (id) ON DELETE CASCADE,
  CONSTRAINT ck_lpr_rating CHECK (self_rating IS NULL OR self_rating BETWEEN 1 AND 5),
  CONSTRAINT ck_lpr_done CHECK (status <> 'completed' OR sections_done = 255),
  CONSTRAINT ck_lpr_json CHECK (self_assessment IS NULL OR JSON_VALID(self_assessment))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. Practice
-- ---------------------------------------------------------------------------

-- The weekly plan: which days, how many sessions a day and how long (build step 7).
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

CREATE TABLE practice_weeks (
  user_id     INT UNSIGNED NOT NULL,
  week_start  DATE NOT NULL COMMENT 'Monday of the week, in the user''s time zone',
  days_mask   TINYINT UNSIGNED NOT NULL COMMENT 'Practice days that week: bit 0 = Monday ... bit 6 = Sunday; 0 = a week off',
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, week_start),
  CONSTRAINT fk_pw_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT ck_pw_days CHECK (days_mask <= 127)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE practice_sessions (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  session_date    DATE NOT NULL COMMENT 'Local date in the user''s timezone; used for streaks',
  slot            TINYINT UNSIGNED NULL COMMENT 'Session of the day, 1 to 3, for planned sessions',
  focus_pillar_id TINYINT UNSIGNED NULL COMMENT 'Pillar of the main block',
  key_root        VARCHAR(3) NULL COMMENT 'Key of the day, e.g. Bb',
  planned_minutes SMALLINT UNSIGNED NOT NULL,
  actual_minutes  SMALLINT UNSIGNED NULL,
  status          ENUM('planned','active','done','abandoned') NOT NULL DEFAULT 'planned',
  reflection_md   TEXT NULL,
  started_at      DATETIME NULL,
  ended_at        DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_ps_user_date (user_id, session_date),
  UNIQUE KEY uq_ps_slot (user_id, session_date, slot),
  CONSTRAINT fk_ps_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ps_focus FOREIGN KEY (focus_pillar_id) REFERENCES pillars (id),
  CONSTRAINT ck_ps_planned CHECK (planned_minutes IN (30, 45, 60, 90))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE practice_items (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id      INT UNSIGNED NOT NULL,
  position        TINYINT UNSIGNED NOT NULL,
  category        ENUM('technique','harmony','fretboard','improvisation','ear','by_ear') NOT NULL,
  exercise_id     INT UNSIGNED NULL,
  challenge_id    INT UNSIGNED NULL,
  skill_id        INT UNSIGNED NOT NULL COMMENT 'Copied from the exercise or challenge for fast mastery queries',
  reason          VARCHAR(255) NOT NULL COMMENT 'Why the planner chose it',
  planned_minutes TINYINT UNSIGNED NOT NULL,
  actual_minutes  TINYINT UNSIGNED NULL,
  completed       TINYINT(1) NOT NULL DEFAULT 0,
  result_value    DECIMAL(6,1) NULL COMMENT 'Measured result in the exercise''s measure (BPM, %)',
  goals_met       JSON NULL COMMENT 'For challenges: ids of the goals met',
  notes           VARCHAR(1000) NULL,
  completed_at    DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pi_position (session_id, position),
  KEY ix_pi_skill (skill_id, completed_at),
  KEY ix_pi_challenge (challenge_id),
  CONSTRAINT fk_pi_session   FOREIGN KEY (session_id) REFERENCES practice_sessions (id) ON DELETE CASCADE,
  CONSTRAINT fk_pi_exercise  FOREIGN KEY (exercise_id) REFERENCES exercises (id),
  CONSTRAINT fk_pi_challenge FOREIGN KEY (challenge_id) REFERENCES challenges (id),
  CONSTRAINT fk_pi_skill     FOREIGN KEY (skill_id) REFERENCES skills (id),
  CONSTRAINT ck_pi_source CHECK ((exercise_id IS NULL) <> (challenge_id IS NULL)),
  CONSTRAINT ck_pi_goals CHECK (goals_met IS NULL OR JSON_VALID(goals_met))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 6. Ear training
-- ---------------------------------------------------------------------------

CREATE TABLE ear_answers (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id               INT UNSIGNED NOT NULL,
  assessment_attempt_id BIGINT UNSIGNED NULL COMMENT 'Set when the answer was part of an assessment',
  exercise_type         ENUM('interval','chord_quality','progression','melody_note','scale_degree','sing_check') NOT NULL,
  item_key              VARCHAR(60) NOT NULL COMMENT 'e.g. interval:m6:desc, quality:m7b5, prog:ii-V-I',
  prompt                JSON NOT NULL COMMENT 'What was played: root, notes, direction, tempo',
  answer                VARCHAR(60) NOT NULL,
  correct               TINYINT(1) NOT NULL,
  response_ms           INT UNSIGNED NULL,
  answered_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_ea_user_item (user_id, exercise_type, item_key, answered_at),
  CONSTRAINT fk_ea_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ea_attempt FOREIGN KEY (assessment_attempt_id) REFERENCES assessment_attempts (id) ON DELETE SET NULL,
  CONSTRAINT ck_ea_prompt CHECK (JSON_VALID(prompt))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 7. AI tutor
-- ---------------------------------------------------------------------------

CREATE TABLE tutor_conversations (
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

-- Messages are stored as the API's content blocks so tool calls can be replayed exactly.
CREATE TABLE tutor_messages (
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
CREATE TABLE tutor_usage (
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
CREATE TABLE tutor_drafts (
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

-- ---------------------------------------------------------------------------
-- 8. Security (also available as database/migrations/001_login_attempts.sql)
-- ---------------------------------------------------------------------------

CREATE TABLE login_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip           VARCHAR(45)  NOT NULL,
  email        VARCHAR(190) NULL,
  succeeded    TINYINT(1)   NOT NULL,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_la_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
