<?php

declare(strict_types=1);

namespace App\Modules\Practice;

/**
 * What to play for a skill in each block of a session. Pure functions, no database.
 *
 * A skill with a published lesson is practised from that lesson (its Practical exercise, and its
 * Backing track for the "apply it" block). Skills without a lesson get a built-in drill only when the
 * drill can be written from the reference data (chords, arpeggios, scales, progressions) or is listed
 * here by code (the seeded technique, fretboard, ear and soloing skills). Anything else waits for its
 * lesson, so the planner never invents content.
 *
 * Text may hold "{key}" (the key of the day, displayed) and links "{key}" (the root, URL-encoded);
 * PracticeService fills both in when the session is shown.
 */
final class Drills
{
    public const BLOCKS = ['warmup', 'main', 'apply', 'review'];
    public const BLOCK_NAMES = [
        'warmup' => 'Warm-up and technique',
        'main' => 'Main focus',
        'apply' => 'Apply it over a backing track',
        'review' => 'Review',
    ];
    /** Minutes of each block in a 30-minute session. */
    public const MINUTES = ['warmup' => 5, 'main' => 12, 'apply' => 9, 'review' => 4];

    public const MEASURE_LABELS = [
        'bpm' => 'Fastest clean tempo (BPM)',
        'accuracy' => 'Accuracy (%)',
        'checklist' => 'Done',
        'minutes' => 'Minutes',
    ];

    /** Curriculum order inside each kind: earlier codes are scheduled first when nothing else decides. */
    public const ORDER = [
        'chord' => ['maj', 'min', '7', 'maj7', 'm7', 'sus4', 'sus2', 'm7b5', 'dim7', '6', 'm6', 'add9', '9', 'm9', 'maj9', '7sus4',
            'dim', 'aug', '13', '7b9', '7#9', 'mMaj7', '11', 'm11', 'maj7#11', '7#5', '7b5', '7#11', 'maj13', 'madd9', 'maj11', 'maj7#5', '7alt'],
        'arpeggio' => ['maj', 'min', 'm7', '7', 'maj7', 'm7b5', 'dim7', 'dim', 'aug'],
        'scale' => ['minor_pentatonic', 'major_pentatonic', 'minor_blues', 'major', 'aeolian', 'dorian', 'mixolydian', 'major_blues',
            'lydian', 'phrygian', 'harmonic_minor', 'melodic_minor', 'locrian', 'phrygian_dominant', 'lydian_dominant', 'altered',
            'dim_half_whole', 'whole_tone', 'dim_whole_half', 'locrian_sharp2', 'mixolydian_b6', 'dorian_b2', 'lydian_augmented',
            'locrian_sharp6', 'ionian_sharp5', 'dorian_sharp4', 'lydian_sharp2', 'altered_bb7'],
        'progression' => ['i-iv-v', 'blues-12-bar', 'pop-i-v-vi-iv', 'major-ii-v-i', 'blues-minor', 'dorian-vamp', 'mixolydian-vamp',
            'i-vi-ii-v', 'minor-ii-v-i', 'latin-montuno-i-iv-v-iv', 'andalusian', 'iii-vi-ii-v', 'rnb-iv-iii-vi', 'ii-subv-i', 'rnb-ii9-v13-imaj9'],
        'improvisation' => ['solo-phrasing', 'impro-level-1', 'solo-call-response', 'solo-rhythm', 'solo-space-dynamics', 'impro-level-2',
            'solo-motif', 'solo-repetition-variation', 'impro-level-3', 'solo-chord-tones', 'solo-connecting-changes', 'solo-passing-tones',
            'impro-level-4', 'solo-chromatic-approach', 'solo-enclosures', 'solo-tension-resolution', 'impro-level-5', 'impro-level-6'],
        'technique' => ['tech-slides', 'tech-legato', 'tech-bends', 'tech-vibrato', 'tech-double-stops', 'tech-octaves'],
        'fretboard' => ['fb-note-names', 'fb-octaves', 'fb-intervals', 'fb-pentatonic-positions', 'fb-caged', 'fb-triad-inversions',
            'fb-scale-positions', 'fb-arpeggio-positions', 'fb-chord-inversions', 'fb-connecting'],
        'ear' => ['ear-intervals', 'ear-chord-quality', 'ear-singing-scales', 'ear-sing-then-play', 'ear-melody-notes', 'ear-progressions', 'ear-transcription'],
    ];

    /** Lead-technique warm-ups for the seeded technique skills (string 1 = high E). */
    private const TECHNIQUE = [
        'tech-bends' => ['checklist', null, [
            'Pitch first: on the G string play fret 11 (F♯) and listen, then bend fret 9 (E) up until it matches. That is a whole-step bend.',
            'Bend with three fingers on the string (1, 2 and 3 behind each other) and turn the wrist; the fingertip alone goes flat.',
            'Same on the B string: fret 12 (B) as the target, bend fret 10 (A). Then a half-step bend on the G string: fret 9 (E) up to the pitch of fret 10 (F).',
            'One bend per beat at 60 BPM: bend, hold the target pitch steady for the beat, release in time. Tick done when every bend reaches the target pitch.',
        ]],
        'tech-vibrato' => ['bpm', 70.0, [
            'Fret the B string at fret 8 (G) with the third finger, fingers 1 and 2 behind it, and rock the string a little up and back with the wrist.',
            'With the metronome: two even pulses per beat (eighth notes), then three (triplets), then four (sixteenth notes). Keep the width the same.',
            'Repeat with the first finger on the G string, fret 7 (D), where vibrato is hardest.',
            'Log the tempo where four pulses per beat stay even and in tune.',
        ]],
        'tech-slides' => ['bpm', 80.0, [
            'On the G string slide with the third finger from fret 7 (D) to fret 9 (E) and back, keeping pressure so the note never stops.',
            'Slide into targets: from one fret below (8 to 9), then from two frets below (7 to 9), landing exactly on the beat.',
            'Shift positions: play up A minor pentatonic in position 1 (frets 5 to 8); on the G string slide from fret 7 to 9 and carry on up in position 2 (frets 7 to 10). Come back down the same way.',
            'Eighth notes with the metronome. Log the fastest tempo where the slide lands in time.',
        ]],
        'tech-legato' => ['bpm', 100.0, [
            'A minor pentatonic, position 1 (frets 5 to 8): pick the first note on each string and hammer on the second (5 to 8 on strings 6 and 1 and on string 2, 5 to 7 on strings 5, 4 and 3).',
            'Coming down: pick the higher note and pull off to the lower one. Pull slightly sideways so the lower note is as loud as the picked one.',
            'Trill on the G string, 5 to 7 to 5, in sixteenth notes (four notes per click) for a bar at a time.',
            'Eighth notes with the metronome. Log the fastest tempo where picked and legato notes sound equally loud.',
        ]],
        'tech-double-stops' => ['bpm', 90.0, [
            'G and B strings together: fret 5 on both (C and E, a major 3rd), then G 7 with B 8 (D and G, a 4th), then G 9 with B 10 (E and A, a 4th).',
            'Pick both strings as one sound; mute strings 1, 4, 5 and 6 with the side of the picking hand and the spare fretting fingers.',
            'Play the three pairs up and down in eighth notes, then add a quarter-step bend on the G-string note of each pair.',
            'Log the fastest tempo where both notes ring and nothing else does.',
        ]],
        'tech-octaves' => ['bpm', 80.0, [
            'Octave shapes: string 6 with string 4 two frets higher, string 5 with string 3 two frets higher; string 4 with string 2 and string 3 with string 1 three frets higher (the B string shifts it).',
            'Fret with fingers 1 and 3 (or 4), let the underside of finger 1 mute the string in between, and strum all three strings.',
            'Play the {key} major scale up and down one octave as octaves on strings 5 and 3, then on strings 6 and 4.',
            'Quarter notes, then eighth notes. Log the fastest clean tempo.',
        ]],
    ];

    /** Fretboard skills: [measure, target, steps, link href, link label]. */
    private const FRETBOARD = [
        'fb-note-names' => ['accuracy', 90.0, [
            'Open the Find the note drill and play ten rounds, saying each note name out loud as you tap it.',
            'Then name every note on strings 6 and 5 from fret 0 to 12, up and down, without looking it up.',
            'Log your accuracy from the drill.',
        ], '/fretboard?drill=1', 'Find the note drill'],
        'fb-octaves' => ['checklist', null, [
            'Find every {key} from fret 0 to 12 using octave shapes: two strings and two frets up from string 6 or 5, three frets up from string 4 or 3.',
            'Play them low to high, then high to low, saying the string name each time.',
            'Do the same for the 5th of {key}. Tick done when you can find both without hesitation.',
        ], '/fretboard?root={key}&shape=chord%3Amaj', 'Show the {key} major chord tones'],
        'fb-intervals' => ['checklist', null, [
            'From a {key} root on string 6 and on string 5, play each interval up to the next string and name it: minor 3rd, major 3rd, perfect 4th, perfect 5th, octave.',
            'Move the root to string 3 and play the same intervals onto the B string: every shape moves up one fret.',
            'Tick done when you can play any of the five intervals from any string on request.',
        ], '/fretboard?root={key}&shape=scale%3Amajor', 'Show {key} major with intervals'],
        'fb-caged' => ['checklist', null, [
            'Play the {key} major chord in the five CAGED shapes up the neck, in the order the page shows them, naming the shape each time.',
            'For each shape, play the major scale inside its window, root to root.',
            'Tick done when you can move between the five shapes without stopping.',
        ], '/fretboard?root={key}&shape=scale%3Amajor&position=caged-E', 'CAGED windows for {key} major'],
        'fb-pentatonic-positions' => ['bpm', 100.0, [
            'Play {key} minor pentatonic in all five positions, one after the other up the neck, in eighth notes.',
            'Connect each position to the next with a slide on the G string.',
            'Log the fastest tempo you can play all five without a pause.',
        ], '/fretboard?root={key}&shape=scale%3Aminor_pentatonic&position=pent-1', '{key} minor pentatonic positions'],
        'fb-scale-positions' => ['bpm', 100.0, [
            'Play {key} major in the seven three-notes-per-string patterns, one after the other, in eighth notes.',
            'Start each pattern on its lowest note and say which scale degree it is.',
            'Log the fastest tempo you can play every pattern cleanly.',
        ], '/fretboard?root={key}&shape=scale%3Amajor&position=3nps-1', '{key} major, three notes per string'],
        'fb-triad-inversions' => ['bpm', 70.0, [
            'Play {key} major triads on strings 3, 2 and 1: root position, first inversion and second inversion, moving up the neck.',
            'Do the same on strings 4, 3 and 2, then for {key} minor.',
            'Switch shapes every 2 beats. Log the fastest clean tempo.',
        ], '/fretboard?root={key}&shape=chord%3Amaj#voicings', '{key} major triad shapes'],
        'fb-chord-inversions' => ['bpm', 60.0, [
            'Play {key}maj7 as drop 2 shapes on strings 4 to 1 in each inversion, moving up the neck.',
            'Then {key}7 and {key}m7, keeping the hand in the same area and moving only the notes that change.',
            'Switch every 4 beats, then every 2. Log the fastest clean tempo.',
        ], '/fretboard?root={key}&shape=chord%3Amaj7#voicings', '{key}maj7 shapes'],
        'fb-arpeggio-positions' => ['bpm', 90.0, [
            'Play the {key}m7 arpeggio in each of the five CAGED windows, root to root and back, in eighth notes.',
            'Then {key}7 and {key}maj7 in the same windows, and hear the one or two notes that change.',
            'Log the fastest clean tempo.',
        ], '/fretboard?root={key}&shape=chord%3Am7&position=caged-E', '{key}m7 arpeggio positions'],
        'fb-connecting' => ['checklist', null, [
            'Play {key} major from the lowest note on string 6 to the highest note on string 1 in one run, shifting up a position every two strings.',
            'Come back down shifting the other way, so you end on a different fret than you started.',
            'Tick done when you can do it without stopping at the shifts.',
        ], '/fretboard?root={key}&shape=scale%3Amajor', '{key} major on the whole neck'],
    ];

    /** Ear skills with a built-in drill: [measure, target, steps, quiz or null]. */
    private const EAR = [
        'ear-intervals' => ['accuracy', 85.0, [
            'Press Start quiz: two notes play, the lower one first. Name the interval before you look at the choices.',
            'Sing both notes back before answering when you can.',
            'Answer at least 15. Your accuracy fills in by itself.',
        ], 'interval'],
        'ear-chord-quality' => ['accuracy', 85.0, [
            'Press Start quiz: a chord plays, low note to high and then together. Name its quality.',
            'Listen for the 3rd first (major or minor), then the 5th and 7th.',
            'Answer at least 15. Your accuracy fills in by itself.',
        ], 'chord_quality'],
        'ear-singing-scales' => ['checklist', null, [
            'Play {key} on the guitar and sing the major scale up and back down on "la", one note per beat at 60 BPM.',
            'Every other note, check yourself by playing it. Then sing the minor pentatonic from the same root.',
            'Tick done when the checked notes are in tune.',
        ], null],
        'ear-sing-then-play' => ['checklist', null, [
            'Sing a short phrase of three to five notes over the backing below, then find and play it on the guitar.',
            'Start in the key of the backing, staying near the root. Ten phrases.',
            'Tick done when you found most of them on the first try.',
        ], null],
        'ear-melody-notes' => ['checklist', null, [
            'Loop the backing below. Hold one note at a time over it and say what it is against each chord: root, 3rd, 5th, 7th or a tension.',
            'Then do it the other way round: decide first (say, "the 3rd of the next chord") and play it when the chord arrives.',
            'Tick done when you named most of them right.',
        ], null],
        'ear-transcription' => ['minutes', null, [
            'Choose a solo you love and work out two bars of it by ear, without tab.',
            'Loop the passage, sing it, then find the first note and build from there.',
            'Write the notes down as tab and log how long you spent.',
        ], null],
    ];

    /** What each soloing skill asks you to do over a backing track. */
    private const SOLO = [
        'solo-phrasing' => 'Play two-bar phrases with two bars of rest after each. Give every phrase a clear start and end it on a chord tone.',
        'solo-call-response' => 'Play a one-bar question that ends on an unresolved note (the 2nd, 4th or 6th), then a one-bar answer that ends on the root or 3rd.',
        'solo-motif' => 'Make a motif of three to five notes and develop it: repeat it, change its rhythm, start it on another scale note, then turn it upside down.',
        'solo-repetition-variation' => 'Play one phrase three times, changing one thing each time (the last note, the rhythm or the octave); the fourth time play something new.',
        'solo-chord-tones' => 'Land on the 3rd or 7th of each chord on beat 1 of its bar. Fill the rest of the bar freely.',
        'solo-connecting-changes' => 'When the chord changes, move to the nearest note of the new chord, by step or by holding a common tone; no jumps at the change.',
        'solo-chromatic-approach' => 'Approach chord tones from a half step below (or above) on the off-beat just before them, so the chord tone lands on the beat.',
        'solo-enclosures' => 'Surround a chord tone before landing on it: the scale note above, the note a half step below, then the target on the beat.',
        'solo-passing-tones' => 'Play eighth-note lines with chord tones on the beats and scale or chromatic passing notes on the off-beats between them.',
        'solo-tension-resolution' => 'Hold a tension note (the 9th, 11th, or the ♭9 over a dominant) and resolve it by step to a chord tone.',
        'solo-rhythm' => 'One rhythm per time through the progression: quarter notes, then eighth notes, then triplets, then phrases that start on the "and" of a beat.',
        'solo-space-dynamics' => 'Leave at least as many beats of rest as you play. Play softly for four bars, then louder for four, and end quietly.',
        'impro-level-1' => 'Improvise with three notes only (the root, the ♭3 and the 4th). Make melodies with rhythm and rests.',
        'impro-level-2' => 'Improvise with the five pentatonic notes in one position. Two-bar phrases, each ending on the root or the ♭3.',
        'impro-level-3' => 'Make your melody show the chord changes: on each new chord play a note that belongs to it.',
        'impro-level-4' => 'Target a chord tone on beat 1 of every chord: the 3rd the first time through, the 7th the second.',
        'impro-level-5' => 'Outline each chord with its arpeggio for one phrase, then answer it with a phrase from the mode that fits the chord.',
        'impro-level-6' => 'Play a complete solo: start simple, build in range and rhythm toward a peak, and end with a clear final phrase.',
    ];

    /** The backing each soloing skill uses when nothing else chooses one. */
    private const SOLO_BACKING = [
        'solo-chord-tones' => 'major-ii-v-i', 'solo-connecting-changes' => 'major-ii-v-i', 'solo-chromatic-approach' => 'major-ii-v-i',
        'solo-enclosures' => 'major-ii-v-i', 'solo-passing-tones' => 'i-vi-ii-v', 'solo-tension-resolution' => 'minor-ii-v-i',
        'impro-level-1' => 'dorian-vamp', 'impro-level-2' => 'blues-minor', 'impro-level-3' => 'blues-12-bar',
        'impro-level-4' => 'major-ii-v-i', 'impro-level-5' => 'minor-ii-v-i', 'impro-level-6' => 'blues-12-bar',
        'solo-call-response' => 'blues-12-bar', 'solo-motif' => 'dorian-vamp', 'solo-rhythm' => 'blues-minor',
    ];
    private const DEFAULT_SOLO_BACKING = 'dorian-vamp';

    /** The notes to reach for over each curated progression. */
    public const NOTES_FOR = [
        'major-ii-v-i' => 'the major scale of the key, aiming at each chord\'s 3rd and 7th',
        'minor-ii-v-i' => 'Locrian ♮2 or the chord tones over ii, Phrygian dominant over V, melodic minor over i',
        'i-vi-ii-v' => 'the major scale of the key, with the chord tones on the beats',
        'iii-vi-ii-v' => 'the major scale of the key; over VI7 raise the root of the key (its 3rd)',
        'ii-subv-i' => 'the major scale of the key; over ♭II7 use Lydian dominant from its root',
        'i-iv-v' => 'the major pentatonic and the major scale of the key',
        'pop-i-v-vi-iv' => 'the major pentatonic of the key',
        'blues-12-bar' => 'minor pentatonic and blues scale of the key, mixed with the 3rd of each chord',
        'blues-minor' => 'minor pentatonic and blues scale of the key; over ♭VI7 and V7 follow their chord tones',
        'latin-montuno-i-iv-v-iv' => 'the major scale of the key, with chord tones on the downbeats',
        'andalusian' => 'natural minor of the key over the first three chords, and harmonic minor (Phrygian dominant from the root of V) over the V chord',
        'dorian-vamp' => 'Dorian of the key, or minor pentatonic with the natural 6th added',
        'mixolydian-vamp' => 'Mixolydian of the key, or major pentatonic with the ♭7 added',
        'rnb-iv-iii-vi' => 'the major scale of the key; follow the chord tones of III7 (its 3rd is the raised 5th of the key)',
        'rnb-ii9-v13-imaj9' => 'the major scale of the key with the 9ths of the chords',
    ];

    /** How to play each style over its progressions. */
    public const STYLE_FEEL = [
        'latin' => 'Think in two-bar phrases. Play each chord short on beat 1, then on the "and" of 2 and the "and" of 4, anticipating the next bar. Then play a montuno-style pattern: chord tones in steady eighth notes with the top note moving by step.',
        'jazz' => 'Swing the eighth notes (long-short). Comp short chords on beats 2 and 4, then try the Charleston rhythm: beat 1 and the "and" of 2.',
        'blues_rock' => 'Shuffle feel: swung eighth notes. Play the low-string boogie pattern, root with 5th then root with 6th, two of each per beat pair, moving with the chords.',
        'rnb_soul' => 'Straight sixteenth-note feel. Play small three- and four-note voicings on the top strings as short stabs, and slide into some chords from a half step below.',
        'pop_fusion' => 'Straight eighth notes. Strum down-up with accents on 2 and 4, then arpeggiate each chord, keeping a common top note where you can.',
    ];
    public const STYLE_NAMES = [
        'latin' => 'Latin', 'jazz' => 'Jazz', 'blues_rock' => 'Blues and rock', 'rnb_soul' => 'R&B and soul', 'pop_fusion' => 'Pop and fusion',
    ];

    /** Rank of a skill in the curriculum order of its kind (lower = sooner). */
    public static function rank(array $skill): int
    {
        $kind = (string) $skill['kind'];
        $list = self::ORDER[$kind === 'mode' ? 'scale' : $kind] ?? [];
        $id = match ($kind) {
            'chord', 'arpeggio' => (string) ($skill['chord']['code'] ?? ''),
            'scale', 'mode' => (string) ($skill['scale']['code'] ?? ''),
            'progression' => (string) ($skill['progression']['code'] ?? ''),
            default => (string) $skill['code'],
        };
        $i = array_search($id, $list, true);
        return $i === false ? 1000 + (int) ($skill['sort_order'] ?? 0) : (int) $i;
    }

    /** True when the skill can be practised in this block (from a lesson or a built-in drill). */
    public static function available(array $skill, string $block): bool
    {
        return self::build($skill, $block) !== null;
    }

    /**
     * The item for a skill in a block, or null when there is nothing honest to practise.
     *
     * @param array<string,mixed> $skill planner candidate (see Planner)
     * @param array<string,mixed>|null $backing backing chosen by the main block, for "apply"
     * @return array<string,mixed>|null
     */
    public static function build(array $skill, string $block, ?array $backing = null): ?array
    {
        $lesson = $skill['lesson'] ?? null;
        if (is_array($lesson)) {
            // An unopened lesson is started in a main block; elsewhere its skill uses the built-in drill,
            // and a skill with no drill (a new technique) warms up with the lesson's practical exercise.
            if (($lesson['status'] ?? null) !== null || $block === 'main') {
                return self::fromLesson($skill, $lesson, $block, $backing);
            }
            $drill = self::builtIn($skill, $block, $backing);
            return $drill ?? ($block === 'warmup' ? self::fromLesson($skill, $lesson, $block, $backing) : null);
        }
        return self::builtIn($skill, $block, $backing);
    }

    private static function builtIn(array $skill, string $block, ?array $backing): ?array
    {
        $code = (string) $skill['code'];
        $kind = (string) $skill['kind'];
        return match (true) {
            $block === 'apply' => self::solo($skill, $backing),
            $kind === 'technique' => self::technique($skill, $block),
            $kind === 'improvisation' => self::solo($skill, $backing, $block),
            $kind === 'chord' => self::chord($skill, $block),
            $kind === 'arpeggio' => self::arpeggio($skill, $block),
            $kind === 'scale' || $kind === 'mode' => self::scale($skill, $block),
            $kind === 'progression' => self::progression($skill, $block),
            $kind === 'fretboard' && isset(self::FRETBOARD[$code]) => self::fretboard($skill, $block),
            $kind === 'ear' && isset(self::EAR[$code]) => self::ear($skill, $block),
            default => null,
        };
    }

    /** The quiz the review block can run for an ear skill, or null. */
    public static function quiz(string $code): ?string
    {
        return self::EAR[$code][3] ?? null;
    }

    private static function item(array $skill, string $block, string $source, string $title, string $category, string $measure, ?float $target, array $steps, array $links = [], ?array $backing = null, ?string $quiz = null, ?string $lessonSlug = null): array
    {
        if ($block === 'review' && $quiz === null) {
            array_unshift($steps, 'Quick review: play it through once from memory before you look at the steps, then fix what was shaky.');
        }
        return [
            'code' => $source . ':' . $block . ':' . $skill['code'] . ($backing !== null && $block === 'apply' ? '@' . ($backing['progression'] ?? $backing['vamp'] ?? '') : ''),
            'block' => $block,
            'skill_id' => (int) $skill['id'],
            'skill_code' => (string) $skill['code'],
            'skill_name' => (string) $skill['name'],
            'title' => $title,
            'category' => $category,
            'measure' => $measure,
            'target' => $target,
            'steps' => array_values($steps),
            'links' => $links,
            'backing' => $backing,
            'quiz' => $quiz,
            'lesson_slug' => $lessonSlug,
        ];
    }

    private static function category(array $skill, string $block): string
    {
        if ($block === 'warmup') {
            return 'technique';
        }
        if ($block === 'apply') {
            return 'improvisation';
        }
        return match ((string) $skill['kind']) {
            'technique' => 'technique',
            'improvisation', 'style' => 'improvisation',
            'chord', 'progression' => 'harmony',
            'ear' => (string) $skill['code'] === 'ear-transcription' ? 'by_ear' : 'ear',
            default => 'fretboard',
        };
    }

    // ---------- from a lesson ----------

    private static function fromLesson(array $skill, array $lesson, string $block, ?array $backing): ?array
    {
        $slug = (string) $lesson['slug'];
        $title = (string) $lesson['title'];
        $href = '/lessons/' . rawurlencode($slug);
        $own = $block === 'warmup' ? null : ($lesson['backing'] ?? null);
        $status = $lesson['status'] ?? null;
        $cat = self::category($skill, $block);
        if ($block === 'apply') {
            $use = $own ?? $backing;
            if ($use === null) {
                return null;
            }
            return self::item($skill, $block, 'lesson:' . $slug, $title . ': play it over the backing', 'improvisation', 'checklist', null, [
                'Loop the backing track and use what the lesson "' . $title . '" teaches in every phrase.',
                'Follow the lesson\'s Backing track section if it gives a plan; otherwise alternate four bars of playing with four bars of listening.',
                'Tick done when you kept it going for the whole block.',
            ], [['href' => $href . '#s-backing-track', 'label' => 'Lesson: backing track section']], $use, null, $slug);
        }
        if ($status !== 'completed' && $block === 'main') {
            return self::item($skill, $block, 'lesson:' . $slug, ($status === 'in_progress' ? 'Continue the lesson: ' : 'Start the lesson: ') . $title, $cat, 'minutes', null, [
                $status === 'in_progress'
                    ? 'Pick up where you left off and mark each section done as you finish it.'
                    : 'Work through the lesson from the Concept section, marking each section done as you finish it.',
                'Spend the block on the Theory, Fretboard and Practical exercise sections; the backing-track and challenge sections can wait for the next session.',
                'When every section is done, tick the self-assessment honestly: that moves the skill to Introduced.',
            ], [['href' => $href, 'label' => 'Open the lesson']], $own, null, $slug);
        }
        $first = $status === 'completed' ? [] : ['If you have not read it yet, read the lesson\'s Concept section first (two minutes).'];
        return self::item($skill, $block, 'lesson:' . $slug, $title . ': practical exercise', $cat, 'bpm', null, [
            ...$first,
            'Play the lesson\'s Practical exercise with the metronome, starting slow enough to play it perfectly.',
            'Raise the tempo by 5 BPM after each clean run. Stop raising when a mistake creeps in, and finish two runs at the last clean tempo.',
            'Log that tempo.',
        ], [['href' => $href . '#s-exercise', 'label' => 'Lesson: practical exercise']], $own, null, $slug);
    }

    // ---------- built-in drills ----------

    private static function technique(array $skill, string $block): ?array
    {
        $d = self::TECHNIQUE[(string) $skill['code']] ?? null;
        if ($d === null) {
            return null;
        }
        return self::item($skill, $block, 'drill', (string) $skill['name'], 'technique', $d[0], $d[1], $d[2]);
    }

    private static function solo(array $skill, ?array $backing, string $block = 'apply'): ?array
    {
        $code = (string) $skill['code'];
        $prompt = self::SOLO[$code] ?? null;
        if ($prompt === null || (string) $skill['kind'] !== 'improvisation') {
            return null;
        }
        $backing ??= ['progression' => self::SOLO_BACKING[$code] ?? self::DEFAULT_SOLO_BACKING, 'key' => '{key}', 'tempo' => 80];
        $steps = [$prompt];
        if (isset($backing['progression'], self::NOTES_FOR[$backing['progression']])) {
            $steps[] = 'Notes to use: ' . self::NOTES_FOR[$backing['progression']] . '.';
        } elseif (isset($backing['scale_name'])) {
            $steps[] = 'Notes to use: ' . $backing['scale_name'] . ' from the root of the vamp.';
        }
        $steps[] = $block === 'main'
            ? 'Loop the backing. Two minutes of playing, then one of listening back in your head: what worked? Repeat.'
            : 'Loop the backing and keep going for the whole block.';
        $steps[] = 'Tick done when you kept the idea going through the whole progression several times.';
        return self::item($skill, $block, 'drill', (string) $skill['name'] . ' over a backing track', 'improvisation', 'checklist', null, $steps, [], $backing);
    }

    private static function chord(array $skill, string $block): ?array
    {
        $c = $skill['chord'] ?? null;
        if (!is_array($c)) {
            return null;
        }
        $sym = '{key}' . $c['symbol'];
        return self::item($skill, $block, 'drill', (string) $skill['name'] . ' in {key}', 'harmony', 'bpm', 80.0, [
            'Open the ' . $sym . ' chord shapes and play each one slowly, naming every note\'s interval (turn the labels to intervals).',
            'Choose two shapes in different parts of the neck and switch between them: 4 beats each at 60 BPM, then 2 beats each.',
            'Play each shape as an arpeggio, low string to high, so every note rings.',
            'Log the fastest tempo where the 2-beat switches stay clean.',
        ], [['href' => '/fretboard?root={key}&shape=chord%3A' . rawurlencode((string) $c['code']) . '#voicings', 'label' => $sym . ' shapes']]);
    }

    private static function arpeggio(array $skill, string $block): ?array
    {
        $c = $skill['chord'] ?? null;
        if (!is_array($c)) {
            return null;
        }
        return self::item($skill, $block, 'drill', (string) $skill['name'] . ' from {key}', 'fretboard', 'bpm', 90.0, [
            'Play the {key}' . $c['symbol'] . ' arpeggio in the E-shape window, root to root and back, in eighth notes, saying the interval of each note.',
            'Move through the other CAGED windows, then join two windows in one run up the neck.',
            'Log the fastest clean tempo.',
        ], [['href' => '/fretboard?root={key}&shape=chord%3A' . rawurlencode((string) $c['code']) . '&position=caged-E', 'label' => '{key}' . $c['symbol'] . ' arpeggio positions']]);
    }

    private static function scale(array $skill, string $block): ?array
    {
        $s = $skill['scale'] ?? null;
        if (!is_array($s)) {
            return null;
        }
        $code = (string) $s['code'];
        $notes = count(preg_split('/\s+/', trim((string) $s['formula'])) ?: []);
        [$position, $where] = match (true) {
            in_array($code, ['minor_pentatonic', 'major_pentatonic', 'minor_blues'], true) => ['pent-1', 'position 1, then position 2'],
            $notes === 7 => ['3nps-1', 'the first three-notes-per-string pattern, then the second'],
            default => ['caged-E', 'the E-shape window, then the A-shape window'],
        };
        return self::item($skill, $block, 'drill', '{key} ' . $s['name'], 'fretboard', 'bpm', 100.0, [
            'Play {key} ' . $s['name'] . ' in ' . $where . ', up and down in eighth notes with the metronome, saying the degree you start on.',
            'Play it in diatonic 3rds (1-3, 2-4, 3-5 and so on) up and back down.',
            'Make a short melody with it over the backing below, ending on the root.',
            'Log the fastest clean tempo for the eighth notes.',
        ], [['href' => '/fretboard?root={key}&shape=scale%3A' . rawurlencode($code) . '&position=' . $position, 'label' => '{key} ' . $s['name'] . ' on the fretboard']]);
    }

    private static function progression(array $skill, string $block, ?string $style = null): ?array
    {
        $p = $skill['progression'] ?? null;
        if (!is_array($p)) {
            return null;
        }
        $style ??= (string) ($skill['style'] ?? '');
        $feel = self::STYLE_FEEL[$style] ?? null;
        $steps = [
            'Open the progression in {key}, choose "Play around fret 5" and loop it at 70 BPM, playing each chord on beat 1.',
            'Play it again with the shapes near fret 8 (or open position), saying each chord\'s Roman numeral as it arrives.',
        ];
        if ($feel !== null) {
            $steps[] = (self::STYLE_NAMES[$style] ?? 'Style') . ' feel: ' . $feel;
        } else {
            $steps[] = 'Strum each chord in steady eighth notes, then play only the bass note on 1 and the chord on 2 and 4.';
        }
        $steps[] = 'Log the fastest tempo where every change lands on time.';
        $title = $feel !== null
            ? (self::STYLE_NAMES[$style] ?? '') . ' groove: ' . $p['name'] . ' in {key}'
            : $p['name'] . ' in {key}';
        return self::item($skill, $block, $feel !== null && ($skill['style_focus'] ?? false) ? 'style' : 'drill', $title, 'harmony', 'bpm', 90.0, $steps,
            [['href' => '/progressions?p=' . rawurlencode((string) $p['code']) . '&key={key}', 'label' => $p['name'] . ' in {key}']],
            ['progression' => (string) $p['code'], 'key' => '{key}', 'tempo' => 80]);
    }

    private static function fretboard(array $skill, string $block): array
    {
        $d = self::FRETBOARD[(string) $skill['code']];
        return self::item($skill, $block, 'drill', (string) $skill['name'], 'fretboard', $d[0], $d[1], $d[2], [['href' => $d[3], 'label' => $d[4]]]);
    }

    private static function ear(array $skill, string $block): array
    {
        $code = (string) $skill['code'];
        $d = self::EAR[$code];
        $backing = in_array($code, ['ear-sing-then-play', 'ear-melody-notes'], true)
            ? ['progression' => $code === 'ear-melody-notes' ? 'major-ii-v-i' : 'dorian-vamp', 'key' => '{key}', 'tempo' => 70]
            : null;
        $links = $code === 'ear-singing-scales' ? [['href' => '/fretboard?root={key}&shape=scale%3Amajor', 'label' => '{key} major on the fretboard']] : [];
        return self::item($skill, $block, 'drill', (string) $skill['name'], $code === 'ear-transcription' ? 'by_ear' : 'ear', $d[0], $d[1], $d[2], $links, $backing, $d[3]);
    }

    /** A style-feel item for a progression when the styles pillar has no lesson to give. */
    public static function styleFallback(array $progressionSkill): ?array
    {
        $style = (string) ($progressionSkill['progression']['style'] ?? '');
        if (!isset(self::STYLE_FEEL[$style])) {
            return null;
        }
        return self::progression($progressionSkill + ['style_focus' => true], 'main', $style);
    }
}
