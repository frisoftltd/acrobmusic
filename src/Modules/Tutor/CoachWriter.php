<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Lessons\Catalog;
use App\Modules\Lessons\Widgets;
use InvalidArgumentException;

/**
 * Writes the built-in coach's answers in Markdown from the tool results. Every note name, spelling,
 * scale choice and Roman numeral comes from those results (the app's theory engine); every number about
 * the learner comes from their own data. Widgets are checked against the theory engine before use.
 */
final class CoachWriter
{
    /**
     * Short explanations of common ideas: [pattern, title, text, words to find matching lessons].
     * The examples in them were checked by hand; they name no notes beyond the ones they spell out.
     */
    private const GLOSSARY = [
        ['/\bguide[- ]?tones?\b/', 'Guide tones', 'The guide tones of a chord are its 3rd and 7th. They say whether the chord is major, minor or dominant. From one chord to the next in a ii-V-I they either stay put or move by a half step (in C: the C of Dm7 falls to the B of G7, and the F stays as the 7th of G7). Landing on them on strong beats makes a solo outline the changes even without a band.', ['guide', 'target', 'chord tones', 'ii-v']],
        ['/\b(chord tones?|target(ing)? notes?|target(ing)?)\b/', 'Chord tones and targeting', 'Chord tones are the notes of the chord sounding at that moment: root, 3rd, 5th and 7th. Targeting means aiming a phrase so that a chord tone, usually the 3rd or 7th, falls on a strong beat just as the chord changes.', ['target', 'chord tone', 'guide']],
        ['/\b(approach notes?|enclosures?|chromatic approach)\b/', 'Approach notes and enclosures', 'An approach note leads into a target note from a half step below or from the scale step above. An enclosure surrounds the target: one note above it, one below it, then the target itself, often on the beat.', ['approach', 'enclos', 'chromatic']],
        ['/\b(motifs?|motives?|call and response|phrasing|melodic ideas?)\b/', 'Motifs and phrasing', 'A motif is a short idea of two to five notes with a clear rhythm that you repeat and vary: move it to other chord tones, change its rhythm, add or leave out a note. Call and response answers one phrase with another, with space in between, like a conversation. Leaving rests is part of the phrase.', ['motif', 'phras', 'call', 'melod', 'space']],
        ['/\bmodes?\b/', 'Modes', 'A mode is a scale started from another degree of a parent scale. D Dorian has the same notes as C major, but D is home, so it sounds minor with a major 6th. What makes each mode sound different is the interval between its root and each note, not the notes themselves.', ['mode', 'dorian', 'mixolydian', 'lydian']],
        ['/\barpeggios?\b/', 'Arpeggios', 'An arpeggio is a chord played one note at a time. Over a chord, its arpeggio gives you only chord tones, so every note sounds inside the harmony; scale notes between them then become passing notes.', ['arpeggio', 'chord tone']],
        ['/\bpentatonics?\b/', 'Pentatonic scales', 'A pentatonic scale has five notes. The minor pentatonic is 1 b3 4 5 b7 and the major pentatonic is 1 2 3 5 6. Neither has a half step, which is why they are a safe first choice for soloing.', ['pentatonic', 'box']],
        ['/\bcaged\b/', 'The CAGED system', 'CAGED links the five open-chord shapes, C, A, G, E and D, into five movable shapes that cover the whole neck for one chord. Each shape has its arpeggio and scale pattern around it, so you can find the chord tones anywhere.', ['caged', 'shape', 'position']],
        ['/\btritone sub(stitution)?s?\b/', 'Tritone substitution', 'A dominant 7th chord can be replaced by the dominant 7th a tritone away, such as Db7 for G7. Both chords share the same guide tones (B and F; in Db7 the B is written Cb), so the resolution to C still works, now with a bass line that falls by half steps: Dm7, Db7, Cmaj7.', ['tritone', 'substitut', 'sub']],
        ['/\bsecondary dominants?\b/', 'Secondary dominants', 'A secondary dominant is the V7 of a chord other than I. In C, A7 is V7 of ii and resolves to Dm7, and E7 is V7 of vi and resolves to Am.', ['secondary', 'dominant']],
        ['/\bvoice[- ]?leading\b/', 'Voice leading', 'Voice leading means moving each note of one chord to the nearest note of the next, by step or by staying put, instead of jumping to a new shape. On guitar that usually means changing chords within one area of the neck.', ['voice', 'leading', 'shell', 'drop']],
        ['/\bdiatonic\b/', 'Diatonic', 'Diatonic means made only from the notes of the key. In a major key the diatonic seventh chords are Imaj7, ii7, iii7, IVmaj7, V7, vi7 and viiø7.', ['diatonic', 'key']],
        ['/\b(hammer[- ]?ons?|pull[- ]?offs?|legato)\b/', 'Hammer-ons and pull-offs', 'A hammer-on sounds a higher note on the same string by bringing the fretting finger down hard, without picking. A pull-off is the reverse: pull the finger slightly sideways off the string so the lower fretted note sounds. Keep both notes even in volume and in time.', ['hammer', 'pull', 'legato', 'technique']],
        ['/\bslides?\b/', 'Slides', 'A slide moves the fretting finger along the string from one note to the next while it keeps ringing. Keep the pressure light enough to move but firm enough that the note does not die, and arrive in time.', ['slide', 'technique']],
        ['/\bbends?|bending\b/', 'Bends', 'A bend pushes or pulls the string across the fretboard to raise the pitch, usually by a half step or a whole step. Check the target by first playing the fretted note one or two frets higher, then bend until you match it; support the bending finger with the fingers behind it.', ['bend', 'technique', 'vibrato']],
        ['/\bvibrato\b/', 'Vibrato', 'Vibrato is a small, regular bend and release that makes a held note sing. Keep it even: the same width and speed, and in time with the music.', ['vibrato', 'bend', 'technique']],
        ['/\b(faster|speed|tempo|metronome|bpm)\b/', 'Building speed', 'Speed comes from clean repetitions. Find the tempo where you can play it cleanly three times in a row, practise just under it, then raise the metronome a few BPM. If it gets sloppy, go back down.', ['tempo', 'speed', 'metronome', 'technique']],
    ];

    private const STOP = ['what', 'when', 'where', 'which', 'should', 'would', 'could', 'about', 'there', 'their', 'with', 'from', 'that', 'this', 'have', 'does', 'into', 'your', 'some', 'more', 'play', 'want', 'learn', 'know', 'please', 'give', 'show', 'tell', 'explain', 'lesson', 'lessons', 'guitar', 'how', 'good', 'better', 'like', 'make', 'help'];

    public function __construct(private readonly Catalog $catalog)
    {
    }

    /**
     * @param array<int,array{name:string,input:array<string,mixed>}> $calls
     * @param array<int,mixed> $results decoded tool results in the same order (a string for a tool error)
     * @param string[] $notes
     * @param array{title:string,link:string}|null $lesson the lesson the conversation was started from
     */
    public function write(string $intent, string $question, array $calls, array $results, array $notes, ?array $lesson = null): string
    {
        $errors = [];
        foreach ($results as $i => $r) {
            if (is_string($r)) {
                $errors[] = $r;
                unset($results[$i]);
            }
        }
        $lower = mb_strtolower($question);
        $parts = match ($intent) {
            'thanks' => ['Glad to help. Ask me about any chord, scale or progression, "How am I doing?" for an analysis of your practice, or "What should I work on next?"'],
            'chord', 'solo' => $this->chordAnswers($calls, $results, $intent === 'solo'),
            'scale' => $this->scaleAnswer($calls, $results),
            'compare' => $this->compareAnswer($calls, $results),
            'identify' => $this->identifyAnswer($results),
            'progression' => $this->progressionAnswer($calls, $results),
            'transpose' => $this->transposeAnswer($calls, $results),
            'progress' => $this->progressAnswer($results),
            'advice' => $this->adviceAnswer($results),
            'method' => $this->methodAnswer($question, $results),
            'recent' => $this->recentAnswer($results),
            'session' => $this->sessionAnswer($results),
            'thislesson' => $this->thisLessonAnswer($results, $lesson),
            'lessons', 'other' => $this->lessonsAnswer($lower, $results, $intent, $lesson),
            default => [],
        };
        if (!in_array($intent, ['lessons', 'other', 'thanks', 'progress', 'advice', 'recent', 'method', 'session', 'thislesson'], true)) {
            foreach ($this->glossary($lower) as $g) {
                $parts[] = "**{$g[1]}.** {$g[2]}";
            }
            // A clear question about how to practise it gets the first tips too.
            foreach (PracticeMethod::topics($question, 2) as $id) {
                $topic = PracticeMethod::TOPICS[$id];
                $parts[] = "**{$topic['title']}:**\n" . implode("\n", array_map(static fn (string $a): string => '- ' . $a, array_slice($topic['advice'], 0, 3)));
            }
        }
        if ($notes !== []) {
            $parts[] = '*' . ucfirst(implode('. ', $notes)) . '.*';
        }
        if ($errors !== []) {
            $parts[] = 'I could not read part of that: ' . implode(' ', array_map(static fn (string $e): string => rtrim($e, '.') . '.', $errors));
        }
        if ($parts === []) {
            $parts[] = self::help();
        }
        return implode("\n\n", $parts);
    }

    // ---- theory -----------------------------------------------------------------------------------

    /**
     * @param array<int,array{name:string,input:array<string,mixed>}> $calls
     * @param array<int,mixed> $results
     * @return string[]
     */
    private function chordAnswers(array $calls, array $results, bool $solo): array
    {
        $out = [];
        foreach ($results as $i => $r) {
            if ($calls[$i]['name'] === 'chord_notes') {
                $out = array_merge($out, $this->chordAnswer($calls[$i]['input'], $r, $solo));
            }
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $in
     * @param array<string,mixed> $r chord_notes result
     * @return string[]
     */
    private function chordAnswer(array $in, array $r, bool $solo): array
    {
        $root = (string) $in['root'];
        $code = (string) $r['chord_type'];
        $tones = implode(', ', array_map(static fn (array $t): string => "{$t['note']} ({$t['interval_name']})", $r['tones']));
        $out = ["**{$r['chord']}** ({$r['name']}) is **" . implode(' ', array_column($r['tones'], 'note')) . "**: {$tones}. Formula {$r['formula']}."];
        if ($r['guide_tones'] !== []) {
            $out[] = 'Guide tones: **' . implode('** and **', $r['guide_tones']) . '**. Aim for them on strong beats.';
        }
        if (!$solo && ($v = array_key_first($r['stored_shapes'] ?? [])) !== null) {
            $out[] = $this->widget('chord', ['root' => $root, 'chord' => $code, 'voicing' => (string) $v]) ?? '';
        }
        if ($r['scale_choices'] !== []) {
            $lines = [];
            foreach (array_slice($r['scale_choices'], 0, $solo ? 5 : 3) as $s) {
                $lines[] = "- **{$s['scale']}** ({$s['notes']}): {$s['context']}";
            }
            $out[] = ($solo ? 'Scales for soloing over it, best first:' : 'To solo over it:') . "\n" . implode("\n", $lines);
            $best = $r['scale_choices'][0];
            $out[] = $solo
                ? ($this->widget('fretboard', ['root' => $root, 'scale' => (string) $best['scale_code']]) ?? '')
                : ($this->widget('fretboard', ['root' => $root, 'chord' => $code]) ?? '');
        }
        $out[] = $solo
            ? 'Try this: play the arpeggio first (' . implode(' ', array_column($r['tones'], 'note')) . '), then improvise with ' . ($r['scale_choices'][0]['scale'] ?? 'the scale') . ', ending each phrase on a chord tone.'
            : 'Try this: play the arpeggio up and down in one position and say each note\'s interval (' . implode(', ', array_map(static fn (array $t): string => strtolower((string) $t['interval_name']), $r['tones'])) . ') as you play it.';
        return array_values(array_filter($out, static fn (string $s): bool => $s !== ''));
    }

    /**
     * @param array<int,array{name:string,input:array<string,mixed>}> $calls
     * @param array<int,mixed> $results
     * @return string[]
     */
    private function scaleAnswer(array $calls, array $results): array
    {
        $out = [];
        foreach ($results as $i => $r) {
            if ($calls[$i]['name'] === 'chord_notes') {
                $out[] = "**{$r['chord']}** is " . implode(' ', array_column($r['tones'], 'note')) . '.';
                continue;
            }
            $out[] = "**{$r['scale']}**: **" . implode(' ', $r['notes']) . "**. Formula {$r['formula']}, steps {$r['steps']}"
                . (($r['mode_of'] ?? null) !== null ? ". {$r['mode_of']}" : '') . '.';
            if (($r['fits_chords'] ?? []) !== []) {
                $fits = array_slice($r['fits_chords'], 0, 4);
                $out[] = "Use it over:\n" . implode("\n", array_map(static fn (array $c): string => "- **{$c['chord']}**: {$c['context']}", $fits));
            }
            if (($r['diatonic_sevenths'] ?? []) !== []) {
                $out[] = 'Its seventh chords: ' . implode(' · ', $r['diatonic_sevenths']) . '.';
            }
            $out[] = $this->widget('fretboard', ['root' => (string) $calls[$i]['input']['root'], 'scale' => (string) $r['scale_code']]) ?? '';
        }
        if ($out !== []) {
            $out[] = 'Try this: play it in one position from the lowest note to the highest and back, then improvise slowly, starting and ending phrases on the root.';
        }
        return array_values(array_filter($out, static fn (string $s): bool => $s !== ''));
    }

    /**
     * Two or three scales side by side, with the degrees that differ.
     *
     * @param array<int,array{name:string,input:array<string,mixed>}> $calls
     * @param array<int,mixed> $results
     * @return string[]
     */
    private function compareAnswer(array $calls, array $results): array
    {
        $scales = [];
        $out = [];
        foreach ($results as $i => $r) {
            if ($calls[$i]['name'] === 'scale_notes') {
                $scales[] = $r;
            } else {
                $out[] = "**{$r['chord']}** is " . implode(' ', array_column($r['tones'], 'note')) . '.';
            }
        }
        if (count($scales) < 2) {
            return array_merge($out, $this->scaleAnswer($calls, $results));
        }
        $rows = ['| Scale | Notes | Formula |', '|---|---|---|'];
        foreach ($scales as $s) {
            $rows[] = "| {$s['scale']} | " . implode(' ', $s['notes']) . " | {$s['formula']} |";
        }
        $out[] = implode("\n", $rows);
        [$a, $b] = $scales;
        $fa = explode(' ', (string) $a['formula']);
        $fb = explode(' ', (string) $b['formula']);
        $onlyA = array_values(array_diff($fa, $fb));
        $onlyB = array_values(array_diff($fb, $fa));
        if ($onlyA !== [] || $onlyB !== []) {
            $out[] = "The difference: {$a['scale']} has **" . implode(', ', $onlyA) . "** where {$b['scale']} has **" . implode(', ', $onlyB) . '**. Everything else is the same, so those notes carry each one\'s sound.';
        }
        foreach ($scales as $s) {
            if (($s['fits_chords'][0] ?? null) !== null) {
                $out[] = "**{$s['scale']}** fits best: " . lcfirst((string) $s['fits_chords'][0]['context']) . '.';
            }
        }
        foreach ($scales as $i => $s) {
            $out[] = $this->widget('fretboard', ['root' => (string) $calls[array_keys(array_filter($calls, static fn (array $c): bool => $c['name'] === 'scale_notes'))[$i]]['input']['root'], 'scale' => (string) $s['scale_code']]) ?? '';
        }
        $out[] = 'Try this: over one minor chord, play a short phrase with the first scale, then the same phrase with the second, and listen for the notes that changed.';
        return array_values(array_filter($out, static fn (string $s): bool => $s !== ''));
    }

    /** @param array<int,mixed> $results @return string[] */
    private function identifyAnswer(array $results): array
    {
        $r = reset($results);
        if (!is_array($r)) {
            return [];
        }
        $notes = implode(' ', $r['notes']);
        $out = [];
        if ($r['exact_matches'] !== []) {
            $names = array_map(static fn (array $m): string => '**' . ($m['with_bass'] ?? $m['chord']) . '**', $r['exact_matches']);
            $out[] = "{$notes} " . (count($names) === 1 ? 'is ' . $names[0] : 'can be named ' . implode(' or ', $names)) . '.';
            foreach ($r['exact_matches'] as $m) {
                if (($m['spelling'] ?? null) !== null) {
                    $out[] = "*{$m['spelling']}*";
                }
            }
        } else {
            $out[] = "{$notes} is not a complete chord in the reference data.";
        }
        if ($r['contained_in'] !== []) {
            $lines = array_map(static fn (array $c): string => "- **{$c['chord']}** (" . implode(' ', $c['notes']) . '), without ' . implode(' and ', $c['left_out']), array_slice($r['contained_in'], 0, 5));
            $out[] = ($r['exact_matches'] !== [] ? 'The same notes are also part of:' : 'They are part of:') . "\n" . implode("\n", $lines);
        }
        if (($r['note'] ?? null) !== null) {
            $out[] = '*' . $r['note'] . '*';
        }
        return $out;
    }

    /**
     * @param array<int,array{name:string,input:array<string,mixed>}> $calls
     * @param array<int,mixed> $results
     * @return string[]
     */
    private function progressionAnswer(array $calls, array $results): array
    {
        $out = [];
        foreach ($results as $i => $r) {
            if ($calls[$i]['name'] !== 'analyze_progression') {
                continue;
            }
            $title = isset($r['progression']) ? "**{$r['progression']}** in {$r['key']}" : '**' . implode(' ', array_column($r['chords'], 'chord')) . "** in {$r['key']}";
            $out[] = "{$title}. Key scale: {$r['key_scale']}.";
            $rows = ['| Chord | Roman | Notes | Guide tones | Solo with |', '|---|---|---|---|---|'];
            foreach ($r['chords'] as $c) {
                $outside = ($c['notes_outside_key'] ?? []) !== [] ? ' (outside the key: ' . implode(' ', $c['notes_outside_key']) . ')' : '';
                $rows[] = "| {$c['chord']} | {$c['roman']} | " . implode(' ', $c['notes']) . $outside . ' | ' . implode(' ', $c['guide_tones']) . ' | ' . ($c['scale_choices'][0]['scale'] ?? '-') . ' |';
            }
            $out[] = implode("\n", $rows);
            $line = [];
            foreach ($r['chords'] as $c) {
                if (!in_array($c['chord'], array_column($line, 0), true) && $c['guide_tones'] !== []) {
                    $line[] = [$c['chord'], implode(' and ', $c['guide_tones'])];
                }
            }
            if (count($line) >= 2) {
                $out[] = 'Guide-tone line: ' . implode(', then ', array_map(static fn (array $l): string => "{$l[1]} over {$l[0]}", $line)) . '. Play one of them on beat 1 of each chord, moving to the nearest one each time, then join them with scale notes.';
            }
            $code = (string) ($calls[$i]['input']['progression'] ?? '');
            if ($code !== '') {
                $w = $this->widget('backing', ['progression' => $code, 'key' => (string) $calls[$i]['input']['key'], 'tempo' => '80']);
                if ($w !== null) {
                    $out[] = "Practise over it:\n\n" . $w;
                }
            }
            $first = $r['chords'][0] ?? null;
            if ($first !== null && ($first['scale_choices'][0] ?? null) !== null) {
                $root = preg_replace('/^([A-G](?:bb|b|##|#)?).*$/', '$1', (string) $first['chord']);
                $w = $this->widget('fretboard', ['root' => (string) $root, 'scale' => (string) $first['scale_choices'][0]['scale_code']]);
                if ($w !== null) {
                    $out[] = "{$first['scale_choices'][0]['scale']} for the first chord:\n\n" . $w;
                }
            }
            if (($r['note'] ?? null) !== null && ($calls[$i]['input']['tonality'] ?? '') === 'minor') {
                $out[] = '*' . $r['note'] . '*';
            }
        }
        return array_values(array_filter($out, static fn (string $s): bool => $s !== ''));
    }

    /**
     * @param array<int,array{name:string,input:array<string,mixed>}> $calls
     * @param array<int,mixed> $results
     * @return string[]
     */
    private function transposeAnswer(array $calls, array $results): array
    {
        $names = array_column($calls, 'name');
        if (in_array('analyze_progression', $names, true)) {
            return $this->progressionAnswer($calls, $results);
        }
        if (in_array('scale_notes', $names, true)) {
            return count(array_keys($names, 'scale_notes', true)) > 1 ? $this->compareAnswer($calls, $results) : $this->scaleAnswer($calls, $results);
        }
        return $this->chordAnswers($calls, $results, false);
    }

    // ---- the learner ------------------------------------------------------------------------------

    /** @param array<int,mixed> $results @return string[] */
    private function progressAnswer(array $results): array
    {
        $a = self::find($results, 'suggestions');
        if ($a === null) {
            return [];
        }
        $out = ["### Your last four weeks\n\nFrom " . self::date($a['period']['from']) . ' to ' . self::date($a['period']['to']) . '.'];
        $facts = ["- Sessions finished: **{$a['sessions_done']}**" . ($a['sessions_planned_so_far'] > 0 ? " of {$a['sessions_planned_so_far']} your plan asked for so far ({$a['plan_kept_percent']}%)" : '') . ", {$a['minutes']} minutes in all."];
        if ($a['reviews_due'] !== []) {
            $facts[] = '- Skills due for review: ' . count($a['reviews_due']) . '.';
        }
        $out[] = implode("\n", $facts);
        if ($a['sessions_done'] > 0) {
            $rows = ['| Week of | Plan days | Sessions done | Minutes |', '|---|---|---|---|'];
            foreach ($a['weeks'] as $w) {
                $rows[] = '| ' . self::date($w['week_of']) . " | {$w['practice_days']} | {$w['sessions_done']}" . ($w['sessions_planned_so_far'] > 0 ? " of {$w['sessions_planned_so_far']}" : '') . " | {$w['minutes']} |";
            }
            $out[] = implode("\n", $rows);
            $rows = ['| Pillar (main focus) | Sessions | Share | Plan |', '|---|---|---|---|'];
            foreach ($a['focus_balance'] as $b) {
                $rows[] = "| {$b['pillar']} | {$b['sessions']} | {$b['share_percent']}% | {$b['plan_percent']}% |";
            }
            $out[] = implode("\n", $rows);
        }
        if ($a['exercise_trends'] !== []) {
            $rows = ['| Exercise | Results | First | Latest | Best | Target | Trend |', '|---|---|---|---|---|---|---|'];
            foreach (array_slice($a['exercise_trends'], 0, 8) as $t) {
                $u = $t['measure'] === 'bpm' ? ' BPM' : '%';
                $f = static fn (?float $v): string => $v === null ? '-' : rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . $u;
                $rows[] = "| {$t['exercise']} | {$t['results']} | {$f($t['first'])} | {$f($t['latest'])} | {$f($t['best'])} | {$f($t['target'])} | {$t['trend']} |";
            }
            $out[] = "#### Exercise results\n\n" . implode("\n", $rows);
        }
        if ($a['ear_training'] !== []) {
            $ear = array_map(static fn (array $e): string => "{$e['item']} {$e['correct_percent']}% ({$e['answers']})", $a['ear_training']);
            $out[] = "#### Ear training\n\nCorrect answers, weakest first: " . implode(', ', array_slice($ear, 0, 8)) . '.';
        }
        $levels = [];
        foreach ($a['levels'] as $l) {
            $bits = [];
            foreach (['Mastered', 'Proficient', 'Practising', 'Introduced', 'Not started'] as $k) {
                if (($l[$k] ?? 0) > 0) {
                    $bits[] = "{$l[$k]} " . strtolower($k);
                }
            }
            $levels[] = "- **{$l['pillar']}**: " . implode(', ', $bits);
        }
        if ($levels !== []) {
            $out[] = "#### Skill levels\n\n" . implode("\n", $levels);
        }
        if ($a['suggestions'] !== []) {
            $out[] = "### What to do next\n\n" . implode("\n", array_map(static fn (string $s, int $i): string => ($i + 1) . '. ' . $s, $a['suggestions'], array_keys($a['suggestions'])));
        }
        return $out;
    }

    /** @param array<int,mixed> $results @return string[] */
    private function adviceAnswer(array $results): array
    {
        $a = self::find($results, 'suggestions');
        $p = self::find($results, 'pillars');
        if ($a === null) {
            return [];
        }
        $out = [];
        $plan = is_array($p['practice_plan'] ?? null) ? $p['practice_plan'] : null;
        if ($plan !== null) {
            $todayName = strtok((string) ($p['today'] ?? ''), ' ');
            $practiceDay = in_array($todayName, $plan['this_week_days'], true);
            $out[] = 'This week you practise on ' . self::list($plan['this_week_days']) . ", and you have finished {$plan['this_week_sessions_done']} sessions so far. "
                . ($practiceDay
                    ? 'Today is a practice day' . ($plan['key_of_the_day'] !== null ? " in the key of **{$plan['key_of_the_day']}**" : '') . ': your sessions are ready on [Practice](/practice).'
                    : 'Today is a rest day; you can still press "Practise anyway" on [Practice](/practice).');
        }
        $s = array_slice($a['suggestions'], 0, 5);
        if ($s !== []) {
            $out[] = "What I would do next, in this order:\n\n" . implode("\n", array_map(static fn (string $x, int $i): string => ($i + 1) . '. ' . $x, $s, array_keys($s)));
        }
        if (count($a['next_lessons']) > 1) {
            $out[] = 'Lessons up next: ' . implode(', ', array_map(static fn (array $l): string => "[{$l['title']}]({$l['link']})", $a['next_lessons'])) . '.';
        }
        $out[] = 'Ask "How am I doing?" for the full analysis of your last four weeks.';
        return $out;
    }

    /**
     * Advice on how to practise, for the topics in the question, followed by what the learner's own data says about them.
     *
     * @param array<int,mixed> $results
     * @return string[]
     */
    private function methodAnswer(string $question, array $results): array
    {
        $ids = PracticeMethod::topics($question) ?: ['efficiency'];
        $a = self::find($results, 'suggestions');
        $p = self::find($results, 'pillars');
        $out = [];
        $tags = [];
        foreach ($ids as $id) {
            $topic = PracticeMethod::TOPICS[$id];
            $out[] = "### {$topic['title']}\n\n" . implode("\n", array_map(static fn (string $x): string => '- ' . $x, $topic['advice']));
            $tags = array_merge($tags, $topic['data']);
        }
        $mine = [];
        $plan = is_array($p['practice_plan'] ?? null) ? $p['practice_plan'] : null;
        if ($plan !== null && array_intersect($tags, ['plan']) !== []) {
            $mine[] = 'Your plan: ' . count($plan['usual_days']) . ' days a week (' . self::list($plan['usual_days']) . "), {$plan['sessions_per_day']} sessions of {$plan['session_minutes']} minutes. This week you have finished {$plan['this_week_sessions_done']}.";
        }
        if ($a !== null) {
            foreach ($a['suggestions'] as $i => $text) {
                if (count($mine) < 4 && in_array($a['suggestion_tags'][$i] ?? '', $tags, true)) {
                    $mine[] = $text;
                }
            }
            if ($mine === [] && $a['sessions_done'] > 0) {
                $mine[] = "In the last four weeks you finished {$a['sessions_done']} sessions ({$a['minutes']} minutes)"
                    . ($a['plan_kept_percent'] !== null ? ", {$a['plan_kept_percent']}% of what your plan asked for" : '') . '.';
            }
        }
        if ($mine !== []) {
            $out[] = "### In your practice\n\n" . implode("\n", array_map(static fn (string $x): string => '- ' . $x, $mine));
        }
        $out[] = 'Ask "How am I doing?" for the full analysis of your last four weeks, or ask about any chord, scale or progression.';
        return $out;
    }

    /** @param array<int,mixed> $results @return string[] */
    private function recentAnswer(array $results): array
    {
        $r = self::find($results, 'sessions');
        if ($r === null) {
            return [];
        }
        if ($r['sessions'] === []) {
            return ['You have no finished practice sessions yet. Start one on [Practice](/practice), log what you played, and I can look at it with you.'];
        }
        $out = [];
        foreach ($r['sessions'] as $s) {
            $head = '**' . self::date((string) $s['date']) . '**' . (isset($s['focus']) ? ', focus ' . str_replace('_', ' ', (string) $s['focus']) : '') . (isset($s['key']) ? ", key of {$s['key']}" : '') . (isset($s['minutes']) ? ", {$s['minutes']} minutes" : '');
            $items = [];
            $open = 0;
            foreach ($s['items'] ?? [] as $i) {
                $open += ($i['done'] ?? false) ? 0 : 1;
                $items[] = '- ' . ($i['done'] ?? false ? '' : '(not finished) ') . $i['exercise'] . (isset($i['result']) ? ": {$i['result']}" : '') . (isset($i['notes']) ? " ({$i['notes']})" : '');
            }
            $out[] = $head . ($items !== [] ? "\n" . implode("\n", $items) : '') . (isset($s['reflection']) ? "\n\nYour note: *" . trim((string) $s['reflection']) . '*' : '');
            if ($open > 0) {
                $out[] = "{$open} item" . ($open === 1 ? ' was' : 's were') . ' not finished in that session. If they were too long or too hard, play a shorter part slower next time.';
            }
        }
        $out[] = 'Ask "How am I doing?" for trends across your last four weeks.';
        return $out;
    }

    /**
     * The practice session the question was asked from: its blocks in order, why each was chosen, and
     * what was logged.
     *
     * @param array<int,mixed> $results
     * @return string[]
     */
    private function sessionAnswer(array $results): array
    {
        $s = self::find($results, 'blocks');
        if ($s === null) {
            return [];
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $s['session_date']);
        $head = '### This session' . ($date !== false ? ': ' . $date->format('l j F') : '');
        $line = [];
        if ($s['main_focus'] !== null) {
            $line[] = "Main focus: {$s['main_focus']}.";
        }
        if ($s['key_of_the_day'] !== null) {
            $line[] = "Key of the day: {$s['key_of_the_day']}.";
        }
        $line[] = match ($s['status']) {
            'done' => 'You logged it.',
            'active' => 'You have started it.',
            default => 'Press Start, play each step for its minutes, then press Next.',
        };
        $rows = [];
        foreach ($s['blocks'] as $i => $b) {
            $row = ($i + 1) . ". **{$b['block']}** ({$b['minutes']} min): {$b['item']}. *{$b['why']}*";
            if ($b['done'] && $b['result'] !== null) {
                $row .= " Logged: {$b['result']}" . ($b['target'] !== null ? " (target {$b['target']})" : '') . '.';
            } elseif ($b['done']) {
                $row .= ' Done.';
            } elseif ($b['target'] !== null && $s['status'] !== 'done') {
                $row .= " Target: {$b['target']}.";
            }
            $rows[] = $row;
        }
        $out = [$head . "\n\n" . implode(' ', $line), implode("\n", $rows)];
        if ($s['status'] !== 'done') {
            $out[] = "**How to get the most from it:**\n"
                . "- Say each step's goal before you start, and play it a little slower than feels comfortable.\n"
                . "- When the same mistake comes back three times, stop and fix that one spot.\n"
                . '- Write the result in the log at the end, so I can follow your progress.';
        }
        $first = $s['blocks'][0]['item'] ?? null;
        $out[] = 'Ask me about any step' . ($first !== null ? ', for example "How do I practise ' . self::lowerFirst((string) $first) . '?"' : '') . ', or about any chord or scale in it.';
        return $out;
    }

    /**
     * The lesson the question was asked from: what it is about, where it sits, and what to ask next.
     *
     * @param array<int,mixed> $results
     * @param array{title:string,link:string}|null $lesson
     * @return string[]
     */
    private function thisLessonAnswer(array $results, ?array $lesson): array
    {
        if ($lesson === null) {
            return [];
        }
        $all = self::find($results, 'lessons')['lessons'] ?? [];
        $here = null;
        $next = null;
        foreach ($all as $i => $l) {
            if ($l['link'] === $lesson['link']) {
                $here = $l;
                foreach (array_slice($all, $i + 1) as $n) {
                    if ($n['track'] === $l['track']) {
                        $next = $n;
                        break;
                    }
                }
                break;
            }
        }
        $out = ["### {$lesson['title']}"];
        if ($here !== null && ($here['summary'] ?? '') !== '') {
            $out[] = (string) $here['summary'];
        }
        $out[] = "**How to work through it:**\n"
            . "- Read the idea, then play every example slowly with the Play button before you speed up.\n"
            . "- Do the exercise section with a metronome; it is done when you can play it cleanly three times in a row.\n"
            . '- Finish with the backing track: use the idea in your own short phrases, not only as an exercise.';
        $status = $here['learner_status'] ?? null;
        if ($status !== null) {
            $out[] = 'You have ' . match ($status) {
                'completed' => 'finished this lesson',
                'in_progress' => 'started this lesson',
                default => 'not started this lesson yet',
            } . '.' . ($next !== null ? " Next in its track: [{$next['title']}]({$next['link']})." : '');
        }
        $out[] = 'Ask me about any chord, scale or progression in it and I will spell it out and draw it, or about a technique such as "How do I practise slides?"';
        return $out;
    }

    private static function lowerFirst(string $s): string
    {
        return preg_match('/^[A-Z][a-z]/', $s) === 1 ? mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1) : $s;
    }

    /**
     * @param array<int,mixed> $results
     * @param array{title:string,link:string}|null $lesson
     * @return string[]
     */
    private function lessonsAnswer(string $lower, array $results, string $intent, ?array $lesson): array
    {
        $out = [];
        $hits = $this->glossary($lower);
        foreach ($hits as $g) {
            $out[] = "**{$g[1]}.** {$g[2]}";
        }
        $r = self::find($results, 'lessons');
        $words = [];
        foreach ($hits as $g) {
            $words = array_merge($words, $g[3]);
        }
        preg_match_all('/[a-z][a-z#-]{3,}/', $lower, $m);
        foreach ($m[0] as $w) {
            if (!in_array($w, self::STOP, true)) {
                $words[] = rtrim($w, 's');
            }
        }
        $matches = [];
        foreach ($r['lessons'] ?? [] as $l) {
            $hay = mb_strtolower($l['title'] . ' ' . ($l['summary'] ?? '') . ' ' . str_replace('-', ' ', (string) $l['teaches']));
            $score = 0;
            foreach (array_unique($words) as $w) {
                $score += str_contains($hay, $w) ? 1 : 0;
            }
            if ($score > 0) {
                $matches[] = [$score, $l];
            }
        }
        usort($matches, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
        foreach (PracticeMethod::topics($lower) as $id) {
            $topic = PracticeMethod::TOPICS[$id];
            $out[] = "**{$topic['title']}:**\n" . implode("\n", array_map(static fn (string $a): string => '- ' . $a, array_slice($topic['advice'], 0, 3)));
        }
        if ($matches !== []) {
            $out[] = 'Lessons on this:' . "\n" . implode("\n", array_map(static fn (array $x): string => "- [{$x[1]['title']}]({$x[1]['link']}) ({$x[1]['learner_status']}): {$x[1]['summary']}", array_slice($matches, 0, 4)));
        } elseif ($intent === 'lessons' && isset($r['lessons'])) {
            $out[] = 'I found no lesson that matches those words. All lessons are on [Lessons](/lessons).';
        }
        if ($out === [] && $lesson !== null) {
            $out[] = "This conversation is about the lesson [{$lesson['title']}]({$lesson['link']}). Ask me about any chord, scale or progression in it and I will spell it out and draw it.";
        }
        if ($out === []) {
            $out[] = self::help();
        }
        return $out;
    }

    // ---- helpers ----------------------------------------------------------------------------------

    /** True when the text asks about one of the explained ideas (guide tones, modes, bends...). */
    public static function explains(string $text): bool
    {
        foreach (self::GLOSSARY as $g) {
            if (preg_match($g[0], mb_strtolower($text)) === 1) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int,array{0:string,1:string,2:string,3:string[]}> */
    private function glossary(string $lower): array
    {
        $out = [];
        foreach (self::GLOSSARY as $g) {
            if (preg_match($g[0], $lower) === 1) {
                $out[] = $g;
            }
        }
        return array_slice($out, 0, 3);
    }

    /** A widget tag if the theory engine accepts it, else null. @param array<string,string> $attrs */
    private function widget(string $name, array $attrs): ?string
    {
        try {
            Widgets::build($name, $attrs, $this->catalog);
        } catch (InvalidArgumentException) {
            return null;
        }
        $parts = [];
        foreach ($attrs as $k => $v) {
            $parts[] = $k . '=' . (preg_match('/[\s"]/', $v) === 1 ? '"' . str_replace('"', '', $v) . '"' : $v);
        }
        return "[[{$name} " . implode(' ', $parts) . ']]';
    }

    /** @param array<int,mixed> $results @return array<string,mixed>|null the first result that has this key */
    private static function find(array $results, string $key): ?array
    {
        foreach ($results as $r) {
            if (is_array($r) && array_key_exists($key, $r)) {
                return $r;
            }
        }
        return null;
    }

    private static function date(string $ymd): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
        return $d === false ? $ymd : $d->format('D j M');
    }

    /** @param string[] $items */
    private static function list(array $items): string
    {
        if (count($items) <= 1) {
            return implode('', $items);
        }
        return implode(', ', array_slice($items, 0, -1)) . ' and ' . $items[count($items) - 1];
    }

    public static function help(): string
    {
        return "I am the app's built-in coach. I answer from the app's own theory engine, lessons and your practice data, with no outside AI, so I understand these kinds of questions:\n\n"
            . "- **Chords**: \"What notes are in F#m7b5?\", \"What should I play over G7?\"\n"
            . "- **Scales and modes**: \"A dorian\", \"Dorian or Aeolian?\", \"Notes in Eb major\"\n"
            . "- **Naming notes**: \"What chord is C E G Bb?\"\n"
            . "- **Progressions**: \"ii-V-I in Bb\", \"12-bar blues in A\", \"Analyse Dm7 G7 Cmaj7 in C\", then \"and in F?\"\n"
            . "- **Your progress**: \"How am I doing?\", \"What should I work on next?\", \"How did my last session go?\"\n"
            . "- **How to practise**: \"How can I practise more efficiently?\", \"I feel stuck\", \"How do I play faster?\", \"How do I learn the fretboard?\", \"My solos sound like scales\", \"I keep losing motivation\"\n"
            . "- **Ideas and lessons**: \"What are guide tones?\", \"Is there a lesson on bends?\"";
    }
}
