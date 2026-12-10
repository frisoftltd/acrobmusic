# Acrob Music: Guitar Mastery

A personal guitar-learning platform focused on melodic soloing, improvisation and advanced harmony.
Stack: PHP 8.2+, MySQL 8 / MariaDB 10.6+, vanilla JavaScript (ES modules), HTML and CSS. No framework, no build step.

## Status

| Step | Module | Status |
| --- | --- | --- |
| 1 | Application architecture | Done ([docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)) |
| 2 | Database schema | Done (`database/`) |
| 3 | Learning dashboard | Not started |
| 4 | Interactive fretboard | Not started |
| 5 | Chord and scale visualization | Not started |
| 6 | Lesson engine | Not started |
| 7 | Practice tracking | Not started |
| 8 | AI tutor | Not started |
| 9 | Full test pass of musical calculations | Not started |

## Database

```
mysql -u <user> -p <database> < database/schema.sql
mysql -u <user> -p <database> < database/seed_reference.sql
```

`seed_reference.sql` holds verified theory reference data only (tunings, 33 chord types, 28 scales and modes,
chord-to-scale options, 15 progressions, pillars and skills). It contains no lessons or placeholder content.

## Theory checks

```
node tests/check_seed.mjs
```

Checks formulas, mode rotations, chord-scale compatibility, note spelling in awkward keys, progression lengths and tunings.
