# Lesson content

Lessons are Markdown files in this folder, imported with `php bin/import-content.php`
(`--dry-run` checks without writing). Tracks are listed in `tracks.json`. Files named `README.md`
or starting with `_` are skipped.

A lesson file is front matter, then exactly these eight `## ` sections in this order:
Concept, Theory, Fretboard, Practical exercise, Musical application, Backing track, Challenge,
Self-assessment. A lesson with a missing or empty section stays a draft. So does one whose Fretboard
section has no `[[fretboard]]` or `[[chord]]` widget, whose Backing track section has no
`[[backing]]` widget, or whose Self-assessment has fewer than three `- [ ] I can ...` statements.

```
---
slug: three-note-melodies
title: Three notes, real melodies
track: soloing-foundations
level: 1
minutes: 25
order: 10
summary: One sentence for the lesson list.
teaches: impro-level-1, solo-phrasing
practises: solo-rhythm
requires: other-lesson-slug
---
```

`teaches` skills move to Introduced (level 1) when the lesson is completed with its
self-assessment. `practises` skills are only listed.

Widgets (each alone on its line; checked against the theory engine on import):

- `[[fretboard root=A scale=minor_pentatonic position=pent-1 tones="1 b3 4" labels=notes]]`,
  or `chord=7` instead of `scale=`, and `frets=4-8` instead of `position=`.
- `[[chord root=A chord=m7 voicing=caged-e]]` (a stored voicing code; `fret=` picks another root fret).
- `[[phrase root=A scale=minor_pentatonic chords="Am7:4 D9:4" bpm=80 notes="3/5:1 3/7:1 | ..."]]`.
  A note is `string/fret:beats`. In front: `h`, `p` or `s` (hammer-on, pull-off, slide from the note
  before, on the same string). After the fret: `bN` (bend up to the pitch of fret N), `pbN` (pre-bend:
  bent before it is picked), and `r` after either (release back to the fretted pitch). Flags, before or
  after `:beats`: `~` vibrato, `m` palm mute, `*` chromatic. `string/x` is a dead (muted) note.
  Notes struck together are joined with `+`: `3/6+1/5:1` (a sixth), `4/7+2/10:1` (an octave).
  `r:beats` is a rest; `|` is only for reading. Every note that is not marked `*` must be in the scale
  or in the chord sounding at that moment (a released bend's lower note too), and the notes must last
  as long as the chords. `picking=alternate` or `picking=economy` marks a down or up stroke over every
  picked note (hammer-ons, pull-offs and slides are not picked). `feel=swing` plays eighth notes
  swung (write them as `:0.5`; the "and" lands two thirds of the way through the beat). `quiz=yes`
  hides frets, labels, chord names and the words list until the reader presses "Show the answer".
- `[[backing progression=blues-12-bar key=A tempo=80]]` (a curated progression code).

Inline Markdown: `**bold**`, `*italic*`, `` `code` ``, `[links](/path)`, lists, `> quotes`, tables,
`### ` sub-headings. HTML is never passed through.
