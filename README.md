# Acrob Music: Guitar Mastery

A personal guitar-learning platform focused on melodic soloing, improvisation and advanced harmony.
Stack: PHP 8.2+, MySQL 8 / MariaDB 10.6+, vanilla JavaScript (ES modules), HTML and CSS. No framework, no build step.

## Status

| Step | Module | Status |
| --- | --- | --- |
| 1 | Application architecture | Done ([docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)) |
| 2 | Database schema | Done (`database/`) |
| 3 | Learning dashboard, pillar pages (`/pillars/{code}`) and skill pages (`/skills/{code}`) | Done |
| 4 | Interactive fretboard (`/fretboard`): any chord or scale in 17 roots and 5 tunings, sound, Find the note drill | Done |
| 5 | Chord and scale visualization: CAGED, pentatonic and 3-notes-per-string positions and chord shapes on `/fretboard`; progressions in any key on `/progressions` | Done |
| 6 | Lesson engine (`/lessons`): Markdown lessons in `content/` imported with `php bin/import-content.php`, embedded fretboards, chord shapes, playable phrases and backing tracks; completing a lesson moves its skills to Introduced. Lessons so far: 6 melodic soloing, 9 lead technique, 5 harmony, 3 scales and modes, 3 fretboard, 5 styles, 2 ear training | Done |
| 7 | Practice planner and tracking (`/practice`): 3 to 5 practice days, three 30-minute sessions a day in four timed blocks (warm-up and technique, main focus, apply it over a backing track, review), every pillar each week weighted to soloing then harmony, a timer, metronome and ear quizzes, logging that moves skills to Practising, plan-aware streak and history; any week can have its own days and missed sessions move to the days left | Done |
| 8 | Tutor (`/tutor`): by default a built-in coach that runs on the server with no outside AI. It spells chords, scales, modes and progressions with the theory engine (with fretboards, chord shapes and backing tracks), names chords from notes, explains common ideas and finds lessons, and analyses your last four weeks of practice (sessions against the plan, focus balance, tempo and accuracy trends, ear-training accuracy, reviews due) into suggestions. Lesson and practice session pages have the coach in a side panel (a floating button on phones) that knows the lesson or the session's steps. Optional `TUTOR_ENGINE=claude` uses Claude instead (needs `ANTHROPIC_API_KEY`, monthly budget and daily token limit). Migration 007, `php bin/check-tutor.php` | Done |
| 9 | Tests (`/tests`): a theory test for every chord, arpeggio, scale, mode, progression and fretboard skill (10 multiple-choice questions generated fresh from the theory engine each time, pass mark 80%), ear tests with sound for intervals, chord qualities, progressions and melody notes, and a playing check with measurable targets for all 135 skills. One pass makes a skill Proficient; a second pass 7+ days later, one of them a playing check, makes it Mastered (review every 30 days; a failed review drops it to Proficient). `php bin/sync-assessments.php`, `php bin/check-tests.php` | Done |

## Database

```
mysql -u <user> -p <database> < database/schema.sql
mysql -u <user> -p <database> < database/seed_reference.sql
mysql -u <user> -p <database> < database/migrations/003_chord_voicings.sql   # chord shapes (all installs)
php bin/verify-voicings.php                                                    # checks every chord shape
```

Existing databases from before step 7 also need `database/migrations/004_practice_planner.sql` once
(the `practice_plans` table and the slot, focus and key columns of `practice_sessions`; `schema.sql` already has them).
Flexible weeks (step 7b) need `database/migrations/006_practice_weeks.sql` once (the `practice_weeks` table; safe to re-run).
`php bin/check-practice.php <email or username>` checks both and plans a sample day without saving it.

`seed_reference.sql` holds verified theory reference data only (tunings, 33 chord types, 28 scales and modes,
chord-to-scale options, 15 progressions, pillars and skills). It contains no lessons or placeholder content.

## First login

The dashboard needs a signed-in user. A fresh install gets the `login_attempts` table from `schema.sql`. After loading the schema and seed:

```
# existing database only: add the sign-in throttle table once
mysql -u <user> -p <database> < database/migrations/001_login_attempts.sql

# existing database only: add the optional username column (sign in with a username or an email)
mysql -u <user> -p <database> < database/migrations/002_usernames.sql

# create your login (asks for email, display name and a password of 12+ characters)
php bin/create-user.php

# optional: run the dashboard, pillar and skill page queries against the real database
php bin/check-dashboard.php you@example.com
```

`php bin/create-user.php --reset` changes the password of an existing email, and `php bin/create-user.php --set-username <email>` sets or changes a username (3 to 40 letters, digits, dots, underscores or hyphens, no `@`; stored lowercase). The sign-in form accepts either the email or the username. The password prompt is hidden and needs a Linux terminal, so run it on the server.

PHP tests need no database: `composer install`, then `vendor/bin/phpunit`.

## Tests (step 9)

```
php bin/sync-assessments.php            # writes the tests to the assessments table (safe to re-run; run after adding skills)
php bin/check-tests.php you@example.com # every test is set up and generates sound questions from the real theory data
```

## Theory checks

```
npm test                     # JavaScript theory engine and fretboard (node --test, Node 20+, no packages)
node tests/check_seed.mjs    # the seed data on its own
php bin/check-fretboard.php you@example.com   # fretboard data and spellings against the real database
```

The JavaScript engine (`public/assets/js/theory`) and its PHP twin (`src/Theory`) are both tested against
`tests/fixtures/theory/fretboard.json`, a file of hand-checked answers.

Checks formulas, mode rotations, chord-scale compatibility, note spelling in awkward keys, progression lengths and tunings.
