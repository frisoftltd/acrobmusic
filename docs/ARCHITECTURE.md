# Guitar Mastery: architecture and database design

Living version (with the request-flow diagram): https://claude.ai/artifact/CPSWgHhKztNCJCpmwyu5hr
This file is a copy as of 2026-12-10.

## Overview

Guitar Mastery is a server-rendered PHP 8.2 app on MySQL with plain JavaScript modules in the browser, with no framework and no build step, so it runs on ordinary cPanel hosting. Music theory is calculated, never typed by hand: chord and scale formulas live once in the database, and a theory engine spells every note from them. Lessons are written as files in the repository, checked by an import script, and only lessons with all eight sections can be published.

Design rules:

- **One source for theory facts.** Chord formulas, scale formulas, tunings and chord-to-scale options are seeded reference tables. The fretboard, lessons, quizzes and AI tutor all read the same rows.
- **Theory is tested, not trusted.** The engine is checked against hand-verified fixtures, and every stored chord voicing is checked against its formula on import.
- **Content is separate from code.** A new lesson, style track or challenge is a content file plus an import run. A new feature area is a new module folder.
- **Activity is separate from mastery.** Opening or finishing a lesson is logged, but skill levels only rise through practice logs and passed assessments.
- **Nothing pretends.** Draft lessons are hidden. AI-generated material is labelled and never counted as curriculum. Where the app cannot hear you play, it asks for a measurable self-report (tempo, clean repetitions).

| Layer | Choice |
| --- | --- |
| Server | PHP 8.2+, PDO, own small router; Composer only for the Anthropic PHP SDK and PHPUnit |
| Database | MySQL 8.0.16+ or MariaDB 10.6+ (InnoDB, utf8mb4, JSON, CHECK constraints) |
| Browser | ES modules, SVG fretboard, Web Audio for sound |
| Styling | One CSS file with custom properties, mobile first |
| AI tutor | Claude Messages API, called from PHP only |
| Tests | `node --test` for JavaScript, PHPUnit for PHP, shared theory fixtures |

## Folder layout and modules

```
public/                    web root: index.php front controller, assets/css, assets/js
  assets/js/core/          api.js (fetch + CSRF), dom.js, store.js
  assets/js/theory/        pitch, interval, speller, chord, scale, progression
  assets/js/fretboard/     fretboard.js (SVG), positions.js (CAGED, pentatonic, 3NPS)
  assets/js/audio/         synth, metronome, progression-player
  assets/js/modules/       one entry per page
src/Core/                  Router, Request, Response, Db, Auth, Csrf, Config, View, Module
src/Theory/                PHP twin of the theory core
src/Modules/               Library, Lessons, Practice, Progress, EarTraining, Tutor, Dashboard
templates/                 layout + page templates per module
content/                   lesson and challenge Markdown files
database/                  schema.sql, seed_reference.sql, migrations/
bin/                       import-content.php, create-user.php
tests/                     fixtures/theory, js, php, check_seed.mjs
config/                    config.php (.env), modules.php
```

Each module has a `module.php` returning its routes, templates, nav entry and services; `config/modules.php` lists enabled modules. Modules talk only through services. Musical styles are content tracks, not code modules.

Pages are rendered by PHP with their data embedded as JSON; each page's JS module draws the interactive parts and calls `/api/` to save results.

## Theory engine

- Formulas are interval tokens (`1 b3 5 b7 9`). Semitones = major-scale value of the degree plus the accidental.
- Spelling: letter = root letter + (degree - 1); accidental makes the pitch match. Db maj7 = Db F Ab C; C dim7 = C Eb Gb Bbb.
- 17 root spellings offered; impractical keys flagged with their enharmonic equivalent.
- Fret pitch = string MIDI number + fret; labels come from the spelled set.
- Tone roles (root, third, fifth, seventh, extension) each get their own colour and shape.
- Positions: CAGED windows (standard tuning only), five pentatonic positions, three-notes-per-string and CAGED-window patterns for seven-note scales.
- Progressions are stored as degree + quality (`{"deg":"b7","q":"7"}`), so they work in every key; Roman numerals are derived.
- Web Audio provides interval/chord playback, a metronome and a progression player (pad, bass, click).

## Lessons, exercises and challenges

Pillar > Track > Lesson. A lesson file has front matter and exactly eight sections: concept, theory, fretboard diagram, practical exercise, musical application, backing-track exercise, challenge, self-assessment. Missing sections = draft. Widget tags such as `[[fretboard chord=m7b5 root=F# voicing=drop2-root5]]` are validated on import. Exercises have a practice category, a measure (BPM, accuracy, checklist, minutes) and a target. Improvisation challenges (levels 1-6) carry a progression, key, tempo, target-note rule and measurable goals. AI-generated lessons are always drafts.

## Practice, progress and mastery

| Level | Name | Earned by |
| --- | --- | --- |
| 0 | Not started | Default |
| 1 | Introduced | Lesson for the skill completed, with self-assessment |
| 2 | Practising | 3+ practice items on 2+ different days |
| 3 | Proficient | One mastery assessment passed |
| 4 | Mastered | Second pass 7+ days later, one of them applied (performance or challenge) |

Self-ratings never lift a skill above level 2. Mastered skills are reviewed after 30 days; failing drops to level 3.

Practice minutes per session:

| Part | 30 | 45 | 60 | 90 |
| --- | --- | --- | --- | --- |
| Technique | 4 | 5 | 6 | 9 |
| Chords and harmony | 7 | 10 | 13 | 19 |
| Fretboard | 4 | 6 | 8 | 12 |
| Improvisation | 9 | 14 | 19 | 28 |
| Ear training | 4 | 6 | 8 | 12 |
| Learning by ear | 2 | 4 | 6 | 10 |

Items are chosen by a visible rule-based score (low level, overdue review, ear-training errors, pillar priority), and each stores its reason.

## Tutor

Module `src/Modules/Tutor`, pages under `/tutor`. Two engines behind one `TutorClient` interface, chosen by `TUTOR_ENGINE`:

- **`local` (default): the built-in coach** (`LocalCoach`). No AI model and no outside calls. `CoachParser` reads the question (chord symbols, note lists, scales and modes, named or written progressions, keys, follow-ups like "and in F?", and questions about progress, practice, recent sessions and lessons) and asks for the same tools a model would; `CoachWriter` writes the answer from the tool results, with widgets checked before use and a short hand-checked glossary of common ideas. `PracticeAnalysis` (tool `practice_analysis`) turns the last four weeks of the learner's own data into findings and suggestions that quote their numbers. `PracticeMethod` covers how-to-practise questions (efficiency, routine, speed, plateaus, motivation, focus, memory, goals, warming up and strain, recording yourself, improvising, learning by ear, timing, the fretboard, expression, muting, chord changes, theory, modes, playing with others, overwhelm, expectations, the instrument, tab and notation), chosen from questions guitarists commonly ask; matching allows small spelling mistakes, and each topic adds the learner's own data that bears on it. Questions it cannot read get a list of what it understands. No usage is recorded.

The coach panel (`templates/partials/coach_panel.php`, `coach-panel.js`, `coach-panel.css`) puts the same conversations on lesson and practice session pages: docked on the right from 72rem, a drawer or full-screen sheet behind a floating button below that, hidden without JavaScript (the page's "Ask the coach" link opens `/tutor` instead). `GET /tutor/panel?context=&ref=[&c=]` returns the newest conversation started from that page as HTML plus its widget models, numbered from `TutorService::PANEL_WIDGETS` (1000) so they never clash with the page's own; `lesson-page.js` draws them on a `gm:widgets` event. `POST /tutor/panel/ask` starts or continues a conversation and the panel then runs the usual `/tutor/c/{id}/step` loop. Conversations from a session carry its id in the system text, and the `practice_session` tool returns its blocks, why each was chosen and what was logged, so "what do I do in this session?" or "explain this lesson" get an answer about the page.
- **`claude`**: Claude via the official Anthropic PHP SDK (`anthropic-ai/sdk`), model `claude-opus-5-5` by default (`ANTHROPIC_MODEL`), effort `medium` (`TUTOR_EFFORT`), server-side refusal fallback enabled. The key lives only in the server's `.env`.

- **Theory always from tools.** `chord_notes`, `scale_notes`, `identify_chord`, `analyze_progression` run `TheoryTools` over the seeded chord, scale, chord-scale and progression tables. The system prompt tells the model never to state note names or spellings it did not get from a tool. `check_widgets` validates every `[[fretboard]]`, `[[chord]]`, `[[phrase]]` or `[[backing]]` line with the lesson engine's own validator before it is shown.
- **Knows the learner.** `learner_profile` (levels per pillar, reviews due, lessons done, practice plan and this week), `recent_practice`, `practice_analysis`, `find_lessons`. A conversation started from a lesson or practice session carries that context.
- **Draft lessons.** `lesson_authoring_guide` and `save_draft_lesson`: the Markdown goes through `LessonFile::parse` (same checks as `bin/import-content.php`); valid drafts are stored as `lessons` rows with `source='ai'`, `status='draft'` (a DB constraint) plus `tutor_drafts`. They appear only under `/tutor/drafts` until you copy them into `content/` and import.
- **Step loop.** Each `POST /tutor/c/{id}/step` makes one API call and, if the model asked for tools, runs them and stores the results; the page's script repeats until the answer is done (at most 10 calls per answer). Without JavaScript, Continue runs the whole loop in one request. History is append-only and thinking blocks are sent back unchanged; the stable system prompt and tools are cached.
- **Spend guard.** `UsageGuard` estimates cost from each response's usage (cache reads and writes included) into `tutor_usage`, refuses new calls once the month's spend (UTC, all users) reaches `TUTOR_MONTHLY_BUDGET_USD` (default $20) or a user passes `TUTOR_DAILY_TOKEN_LIMIT` tokens today (default 2,000,000). Set a spend limit in the Anthropic Console too.
- Check on a server: `php bin/check-tutor.php <user> [--ping]`.

## Database

31 tables in eight groups (users; theory reference; curriculum; skills and mastery; practice; ear training; AI tutor; security: the sign-in throttle table `login_attempts`). See `database/schema.sql`. Constraints enforce: AI lessons are drafts, completed lessons have all eight sections, sessions are 30/45/60/90 minutes, practice items come from exactly one exercise or challenge, skills reference the right kind of item, levels 0-4.

Tested on MariaDB 10.11; not yet run on MySQL 8.

## Dashboard

The dashboard (`GET /dashboard`, module `src/Modules/Dashboard`) is read-only: it never changes a skill level. It needs a signed-in user (email and password, PHP session, CSRF token on every POST; five failed sign-ins from one IP in 15 minutes lock that IP out). Panels, in order:

- Practice: current streak, sessions and minutes in the last 7 days.
- Skills by pillar: a stacked bar of levels 0-4 with a text legend, skills at Proficient or above, lessons completed of published.
- Continue learning: up to three lessons in progress, with sections done out of eight.
- Reviews due: mastered skills whose review date has come.
- Recent assessments: the last five finished attempts.
- Ear training: accuracy per exercise type over the last 30 days.
- Reference library: counts of chord types, scales and modes, curated progressions and built-in tunings.

Each panel shows real query results or an honest empty state that names the build step that will fill it. "Today" and the streak use the user's time zone; the database session runs in UTC.

The page is a dark "night stage" design: a hero with three stat tiles over a decorative CSS fretboard, a "next up in your top pillar" card, and one card per pillar with an SVG mastery ring (sum of levels divided by four times the skill count) and the level bar. Bars and rings are inline SVG with attributes, because the Content-Security-Policy forbids inline styles. Colours are CSS custom properties in `public/assets/css/app.css`; `CssContrastTest` parses that file and fails if a text/background pair drops below WCAG AA.

### Pillar and skill pages (module `src/Modules/Library`)

Both need a signed-in user and answer an unknown code with a styled 404.

- `GET /pillars/{code}`: the pillar's skills grouped by kind in a fixed order (improvisation, technique, chord, arpeggio, progression, scale, mode, fretboard, ear, style), each group with an anchor (`#chord`) and each skill showing its level, linking to its page.
- `GET /skills/{code}`: breadcrumb back to the pillar, the user's level, the mastery ladder with the current level marked, the lessons that teach or practise the skill, and a detail block by kind: chord or arpeggio (formula as tone chips with semitones and role, scales that fit), scale or mode (formula, step pattern, related modes, chords that fit), progression (a timeline of Roman numerals sized by beats), otherwise a concept note.
- Skill codes can contain `#` (`chord-7#5`), so links use `rawurlencode`; the router decodes the path.
- `LibraryRepository` (PDO implementation `PdoLibraryRepository`) holds the queries; `LibraryService` builds the page models. Both pages are read-only.

### Theory helpers (`src/Theory`)

Pure functions, no database, all unit-tested (and checked against every formula in the seed):

- `Interval`: parse a token, semitones (major-scale value, plus 12 for degrees 8 to 13, plus the accidental) and its name ("minor 3rd", "perfect 11th").
- `Formula`: parse a formula into tokens and describe each (semitones, role, name).
- `ToneRole`: root, third, fifth, seventh or extension for a degree.
- `StepPattern`: gaps between scale tones and their names (H, W, W+H, or "n st"); throws unless the gaps are positive and sum to 12.
- `Roman`: Roman numeral for a degree and chord quality; lowercase when the chord has a b3 and no 3.

`php bin/check-dashboard.php <email>` runs the dashboard queries, builds every pillar page and every skill page against the real database, and prints one sample per kind with its derived Roman numerals and step patterns.

## Interactive fretboard (build step 4, module `src/Modules/Fretboard`)

`GET /fretboard` (signed-in users, nav entry "Fretboard") draws the neck as SVG with `public/assets/js/modules/fretboard-page.js`.

- Choose a root (17 spellings), any of the 33 chord types or 28 scales and modes (grouped Chords / Scales / Modes like the skills), and a tuning (built-in plus the user's own). Every position from fret 0 to 12, 15 or 24 lights up, spelled for the key and coloured by tone role. Shape also carries the role: square = root, solid circle = 3, 5, 6, 7, ring = 2, 4, 9, 11, 13 and other colour tones. With no shape it shows every note (sharps or flats).
- Labels: note names, intervals or none. Left-handed mirrors the neck. Below 48rem wide the neck turns vertical (nut on top, low string on the left) so frets stay big enough to tap.
- Tapping a fret plays it (Web Audio, two oscillators, exact equal-tempered pitch) and names it with its octave, interval and role. "Play" runs the chord tones or the scale upward from the root between C3 and B3.
- When a spelling needs double sharps or flats and the other spelling of the root needs fewer (D♯ major, G♭ dim7), the page offers the enharmonic root.
- Find the note drill: a random pitch (black keys named as a sharp or a flat), tap every place it appears from fret 0 to 12. Score for the visit only; saving arrives with practice tracking (step 7).
- Keyboard: one tab stop on the neck, arrow keys move the way they point, Enter or Space plays.
- Settings: tuning, fret count, label mode and left-handed are saved to the `users` row (`default_tuning_id`, `fret_count`, `label_mode`, `left_handed`) through `POST /fretboard/settings` (CSRF checked). Root, shape, sound, black-key spelling and "no labels" stay in localStorage. A link's `root`, `shape` and `tuning` override both.
- Chord, arpeggio, scale and mode skill pages link to `/fretboard?shape=chord:<code>` or `scale:<code>`; the note-names skill links to `/fretboard?drill=1`; the dashboard's tuning count links here.
- The page data is a `<script type="application/json">` block (never executed, so the CSP holds). The server checks every formula spells in all 17 roots without triple accidentals before rendering.

Theory engine: `theory/interval.js`, `pitch.js`, `speller.js` and `fretboard/model.js`, `drill.js` are pure and tested with `node --test`; `src/Theory/Pitch.php`, `Speller.php`, `FretPositions.php` are the PHP twin. Both read `tests/fixtures/theory/fretboard.json`.

Caching: `asset()` adds `?v=<content hash>` to stylesheet and script URLs. ES modules imported by the page script cannot carry that version, so the server must send `Cache-Control: no-cache` for `.js` files (see briefing 04).

## Chord and scale visualization (build step 5)

Theory (pure, tested with `node --test` and PHPUnit against `tests/fixtures/theory/positions.json`, hand-checked):

- `theory/positions.js` / `src/Theory/Positions.php`. Positions are offered only when the six strings are spaced like standard tuning (standard, half step down).
  - CAGED windows: four frets around each of the five CAGED shapes, anchored on the root. C and G shapes: root fret r on string 5 / 6, frets r-3 to r. A and E shapes: root on string 5 / 6, frets r-1 to r+2. D shape: root on string 4, frets r to r+3. r is the lowest root fret where the chord shape fits above the nut. Offered for every chord (arpeggio positions) and scale. C major: C 0-3, A 2-5, G 5-8, E 7-10, D 10-13.
  - Pentatonic positions (5): start on each scale note on string 6, two notes per string, moving up in pitch, at the lowest fret with no note below the nut. A minor position 1 = frets 5 to 8.
  - Blues scales: the pentatonic box they contain plus each added note on the string whose range holds it (A blues position 1 adds 5/6 and 3/8).
  - Three notes per string (7 patterns) for every seven-note scale. Eight-note scales get CAGED windows only.
- `theory/voicing.js` / `src/Theory/Voicing.php`: parses a `chord_voicings` row, checks it (every note in the formula, every essential tone present, root on root_string, bass matches the inversion, fingers 1-4 rise with the fret, one finger per fret, stretch at most 4 frets, open strings only in open shapes, three or more strings), and places movable shapes at a root (fretted notes from fret 1 to 15).
- `theory/harmony.js` / `src/Theory/Harmony.php`: progression steps spelled in a key, Roman numerals, diatonic triads and 7th chords of a seven-note scale (matched to chord types by semitones), and (JS only) voice-leading choice of shapes.

Data: `database/migrations/003_chord_voicings.sql` seeds 124 voicings for standard tuning covering all 33 chord types (open, CAGED barre, triad inversions on strings 3-2-1 and 4-3-2, shells, drop 2, drop 3, extended and altered shapes). `php bin/verify-voicings.php` checks every row and sets `verified_at`. The pages run the same check and leave out any failing row.

Pages:

- `/fretboard` gains a Position picker (whole neck, CAGED shapes, pentatonic positions, 3 notes per string; `?position=` in links) and, for chords, a "Chord shapes" card of SVG chord diagrams (`fretboard/diagram.js`): fingers in the dots, root as a square, x / o above, intervals below. Tapping one strums it and shows only that shape on the neck.
- `/progressions` (module `src/Modules/Progressions`, nav "Progressions"): a curated progression in any of the 17 keys, spelled with Roman numerals (enharmonic key suggested when it needs fewer double accidentals), a chord shape per chord chosen to keep the hand near the chosen area ("Play around": open position, fret 5, fret 8), playback with tempo and loop, and "Chords in <key> <scale>" for major, Dorian, Mixolydian, natural, harmonic and melodic minor. Chord names link to the fretboard.
- Skill pages: progressions link to "Play it in any key"; CAGED, pentatonic positions, scale positions, triad inversions and arpeggio positions skills link to the matching fretboard view.

## Lesson engine (build step 6, module `src/Modules/Lessons`)

Authoring guide: `content/README.md`. Tracks live in `content/tracks.json`; lessons are `content/<pillar>/*.md` (files starting with `_` and README.md are skipped).

- `LessonFile` parses front matter (slug, title, track, level 1-6, minutes, order, summary, teaches, practises, requires, status) and the eight `##` sections in fixed order. Errors (unknown keys or sections, wrong order, broken widgets, unknown skills or tracks) stop the import of every file. A missing or empty section, a Fretboard section without a fretboard or chord widget, a Backing track section without a backing widget, fewer than 3 self-assessment checklist items, or `status: draft` make the lesson a draft.
- `Markdown` renders a safe subset (escape first; headings, lists, quotes, tables, code, bold, italic, local or https links). A line `[[name key=value ...]]` is a widget.
- `Widgets` checks each widget against the reference data (`Catalog`) and the theory engine: `fretboard` (chord or scale, optional position), `chord` (a verified voicing at a root), `phrase` (tab notes `S/F`, bends `b`, hammer/pull/slide, rests, durations in beats; every note must be in the scale or the current chord unless marked `*` as chromatic, and the beats must fill the chords), `backing` (a seeded progression in a key). Labels are interval tokens against the current chord root.
- `LessonImporter` (`php bin/import-content.php [--dry-run] [--force]`) upserts tracks, lessons, sections, lesson_skills and prerequisites in one transaction; unchanged files are skipped; published lessons whose files disappear become drafts.
- Pages: `/lessons` (published lessons by pillar priority and track), `/lessons/{slug}`. Each section can be marked done (`lesson_progress.sections_done` bitmask). The self-assessment needs every checklist item ticked, a 1-5 rating and sections 1-7 done; then the lesson is completed and each taught skill goes to at least level 1 (Introduced). Self-ratings never lift a skill further. `lesson-page.js` draws the widgets and plays phrases (count-in, optional chords) and looped backing tracks with Web Audio.
- No schema change: the step uses the tables from step 2.
- Step 6b (technique): phrase notes gained double stops (`4/7+2/10`), dead notes (`3/x`), palm mute (`m`), pre-bend and release (`7pb9r`), and `picking=alternate|economy` (down/up strokes computed per picked note; economy keeps the direction on a string change). The phrase player has Loop and Click. Migration `005_technique_and_style_skills.sql` adds tech-trills, tech-muting, tech-alternate-picking, tech-economy-picking and five style skills (style-blues-rock, style-latin, style-jazz, style-rnb, style-pop-fusion); it only inserts, so it is safe to rerun.
- Step 6e (styles and ear training): phrases take `feel=swing` (off-beat eighths land at 2/3 of the beat in playback; the tab shows "swing") and `quiz=yes` (answers hidden on the page until "Show the answer"; the model still validates and labels every note).

## Practice planner and tracking (build step 7, module `src/Modules/Practice`)

`GET /practice` (nav "Practice") shows today's sessions, the week, the plan and the history; `GET /practice/session/{id}` is one session.

- **Plan** (`practice_plans`, migration 004): 3 to 5 practice days (`days_mask`, bit 0 = Monday), three 30-minute sessions a day. `POST /practice/plan`.
- **Week** (`WeekPlan`, pure): sessions per week are shared out by weight (soloing 0.30, harmony 0.22, scales 0.16, fretboard 0.12, ear 0.10, styles 0.10), at least one each, by largest remainder: 9 sessions = 3/2/1/1/1/1, 12 = 4/3/2/1/1/1, 15 = 5/3/2/2/2/1. They are laid out in priority order down the columns, so no pillar repeats on a day and session 1 is always soloing. Each session has one focus pillar.
- **Flexible weeks** (`practice_weeks`, migration 006, `POST /practice/week`): one week (this or next) can have its own days, any number from 0 (a week off) to 7, without changing the usual days. Removing a day drops its sessions that were never started. The week's share per pillar comes from the number of days that week.
- **Rebalancing** (`WeekPlan::rebalance`, pure): the focus of each practice day still to come is worked out from what is owed: the week's share minus sessions done, or made for today or later. A session missed on an earlier day is still owed, so it moves to the days left; every owed pillar gets a turn before any gets a second, a pillar is never planned more often than there are days left (no repeats on a day), and spare sessions go to the pillar furthest behind. At the start of a week this is exactly the layout above. "Practise anyway" takes the three most owed.
- **Day**: the first visit on a practice day creates its three `practice_sessions` (slot, focus, key of the day) and their `practice_items`; "Practise anyway" does the same on a rest day. The key of the day goes round the cycle of fourths (C F B♭ E♭ A♭ D♭ G♭ B E A D G), one step per practice day.
- **Blocks** (`Drills`): warm-up and technique 5 min, main focus 12, apply it over a backing track 9, review 4. `Planner` (pure) picks a skill per block: technique skills for the warm-up; the focus pillar for the main block (harmony alternates chords and progressions, scales alternates scales/modes and arpeggios, every third soloing main block is technique); a soloing skill over the main block's backing for "apply it" (the same skill when the focus is soloing); a review due, an ear quiz (odd sessions) or the in-progress skill longest unpractised (3+ days) for the review. No skill twice in a day, except quizzes.
- **Scoring** (`Planner::score`, the reason is stored on the item): review due 100; lesson in progress 95; on its way to Practising 90; Introduced 85; a new lesson 70; a new skill in curriculum order (`Drills::ORDER`) 60; Practising 40 + days since; Proficient 25 + days since/2; Mastered 5.
- **Content**: a skill taught by a published lesson is practised from it: "Start/Continue the lesson" in a main block, its Practical exercise once opened, its Backing track (first `[[backing]]` tag) for "apply it". Otherwise a built-in drill: from reference data for chords, arpeggios, scales and modes, progressions; written out for the six seeded technique skills, the fb-*, ear-* and solo-/impro- skills. A skill with neither (a new technique code before its lesson) is never scheduled; style skills without lessons fall back to a groove on a style-tagged progression. New lessons are picked up on the next planned day with no code change.
- **Backings** (`Backing`): a curated progression or a one-chord vamp on the scale's first-choice chord (`chord_scale_options`), spelled in the key with the spelling that needs fewer double accidentals (minor keys prefer C♯, F♯, G♯). Chords use the lesson engine's comping voicing.
- **Exercises**: every item points at an `exercises` row (code `drill:<block>:<skill>`, `lesson:<slug>:<block>:<skill>`, `style:...`, with `@<progression>` for apply blocks), upserted when the day is planned; `params` holds the steps, links, backing and quiz. `{key}` in text and links is filled with the session's key when shown.
- **Session page** (`practice-page.js`): a block timer (start, pause, next, chime at block end, state kept in localStorage, screen kept awake, sticky on wider screens), a metronome, looped backing tracks, and ear quizzes (intervals m2 to octave ascending; chord qualities maj, min, dim, aug, maj7, m7, 7, m7♭5, dim7) whose answers are checked on the server and saved to `ear_answers` (`POST /practice/ear`). Minutes and quiz accuracy fill the log fields.
- **Logging** (`POST /practice/session/{id}/finish`): per block done, minutes, result (BPM or %), optional 1-5 feel rating and notes, plus a reflection. In one transaction the session becomes `done` and each practised skill's `user_skills` row is recounted from the evidence (completed items in done sessions, distinct dates); `MasteryRules::afterPractice` lifts it to Practising at 3 items on 2 days and never further. "I already play it well" (`/known`) is a self-report, so it lifts to Practising at most.
- **History and dashboard**: streak by planned days (`PlanStreak`: rest days, days before the plan and days taken out of a week never break it), sessions and minutes this week against the plan, minutes per pillar over 30 days, recent sessions with results. The dashboard uses the same streak once a plan exists and links to the practice page.

`php bin/check-practice.php <email or username>` checks migrations 004 and 006, plans a sample day without saving it and spells every backing in all twelve keys.

## Build order

1. Architecture  2. Database schema  3. Dashboard  4. Interactive fretboard  5. Chord and scale visualization  6. Lesson engine  7. Practice tracking  8. AI tutor  9. Full test pass of musical calculations

### Tests (module `src/Modules/Assessments`, build step 9)

- Pages: `/tests` (overview by pillar, skills ready for a test, recent results), `/tests/{code}` (what the test checks, history, next step to the next level), `POST /tests/{code}/start` (starts or resumes an attempt), `/tests/attempt/{id}` (questions, or the marked result with every answer explained). Skill pages list their tests; the dashboard links to them.
- `AssessmentCatalog` decides the tests of each skill and `bin/sync-assessments.php` writes them as `assessments` rows: `theory-<skill>` (kind quiz, 10 questions, pass 80%) for chord, arpeggio, scale, mode, progression and fretboard skills (not fb-connecting), `listen-<skill>` (kind ear) for ear-intervals, ear-chord-quality, ear-progressions and ear-melody-notes, and `play-<skill>` (kind performance, `is_applied` 1) for every skill. 94 + 4 + 135 = 233 tests. Codes never change, so attempts stay attached.
- `QuestionBank` generates questions from the theory engine with a seeded RNG: spelling chords and scales, naming them from notes, chord tones and degrees, formulas, step patterns, parent scales, progressions in keys and Roman numerals, fretboard notes, octaves, intervals, CAGED windows, pentatonic and 3NPS positions, inversions, arpeggio tones, and ear questions with what to play. Wrong options are near misses (a respelled note, a half step off, a related chord or scale). The questions with their answers are stored in `assessment_attempts.details`, so a result shows exactly what was asked; the page never receives the answers before marking. Ear answers go to `ear_answers` with the attempt id.
- `PlayingChecks` holds the applied check of every skill: a task, measured targets (tempo, clean passes, choruses) and statements to tick. All targets must be met.
- `MasteryRules::afterAssessments` replays a skill's finished attempts: a pass gives Proficient; a pass 7+ days after an earlier one, one of them applied, gives Mastered with a review 30 days later; later passes move the review on; a failed attempt while Mastered drops the skill to Proficient and clears the passes that counted. The level never drops below what lessons and practice gave (at most Practising). Stored in `user_skills` (first/last passed, mastered_at, next_review_at), which the planner already uses for reviews.
- `php bin/check-tests.php [user]` checks every test exists and generates sound questions for 25 seeds per test. PHPUnit checks the answers against an independent speller written in the test.
- No schema change.
