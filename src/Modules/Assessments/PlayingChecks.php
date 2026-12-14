<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

/**
 * Playing checks: the applied assessment of every skill. The app cannot hear you, so you report what you
 * played against measurable targets (tempo, clean passes, choruses) and tick statements that are either
 * true or not. Every target must be met to pass. A playing check counts as the applied pass that
 * Mastered needs.
 *
 * A check is: task (what to play, as sentences), measures [{id, label, unit, target}], checks (statements).
 */
final class PlayingChecks
{
    private const BPM = 'BPM';

    /**
     * @param array{code:string,kind:string,name:string} $skill
     * @return array{task:string[],measures:array<int,array{id:string,label:string,unit:string,target:int}>,checks:string[]}
     */
    public static function for(array $skill): array
    {
        $name = $skill['name'];
        $own = self::BY_CODE[$skill['code']] ?? null;
        if ($own !== null) {
            return self::build($own);
        }
        return self::build(match ($skill['kind']) {
            'chord' => [
                ['Play ' . $name . ' from at least 3 different roots, with 2 different shapes for each root (the fretboard page shows the shapes).',
                    'Then loop the three chords with a metronome, 2 beats each, until every change is clean.'],
                [['bpm', 'Metronome tempo of the loop, 2 beats a chord', self::BPM, 70], ['passes', 'Clean times through the loop in a row', '', 4]],
                ['Every string of each shape rang clearly when I picked the notes one by one.', 'I could name the chord tones (root, 3rd, 7th and any tensions) in at least one shape per root.'],
            ],
            'arpeggio' => [
                ['Play the ' . $name . ' from 3 roots in 2 positions each, over two octaves where the neck allows, up and down in eighth notes.',
                    'Start once from the root and once from the 3rd.'],
                [['bpm', 'Metronome tempo, eighth notes', self::BPM, 80], ['passes', 'Clean passes in a row', '', 3]],
                ['I knew which chord tone (1, 3, 5, 7) each note was while I played it.'],
            ],
            'scale', 'mode' => [
                ['Play ' . $name . ' in 3 positions (CAGED shapes or 3 notes per string) over two octaves, up and down in eighth notes.',
                    'Then improvise for 2 minutes over a drone or vamp that fits it (the skill page lists the chords that fit), using only this scale.'],
                [['bpm', 'Metronome tempo, eighth notes', self::BPM, 90], ['passes', 'Clean passes in a row', '', 3]],
                ['My improvisation used every note of the scale.', 'I ended phrases on chord tones of the vamp on purpose.'],
            ],
            'progression' => [
                ['Comp the ' . $name . ' over a backing track or metronome in 3 keys, with chord shapes that move as little as possible from chord to chord.',
                    'Then improvise twice through it in one key, landing on the 3rd or 7th of each new chord as it arrives.'],
                [['bpm', 'Tempo', self::BPM, 80], ['keys', 'Keys comped without stopping', '', 3], ['passes', 'Times through the solo with every change marked', '', 2]],
                ['I knew the Roman numeral of each chord as I played it.'],
            ],
            default => [
                ['Play the material of ' . $name . ' from its lesson over a backing track until it is clean at the target tempo.'],
                [['bpm', 'Tempo', self::BPM, 80], ['passes', 'Clean passes in a row', '', 4]],
                ['I played it without looking at the lesson.'],
            ],
        });
    }

    /**
     * @param array{0:string[],1:array<int,array{0:string,1:string,2:string,3:int}>,2:string[]} $spec
     * @return array{task:string[],measures:array<int,array{id:string,label:string,unit:string,target:int}>,checks:string[]}
     */
    private static function build(array $spec): array
    {
        return [
            'task' => $spec[0],
            'measures' => array_map(static fn (array $m): array => ['id' => $m[0], 'label' => $m[1], 'unit' => $m[2], 'target' => $m[3]], $spec[1]),
            'checks' => $spec[2],
        ];
    }

    /**
     * Grades a report: every measure at or over its target and every statement ticked. The score is the share
     * of targets met (a measure counts in proportion, up to its target).
     *
     * @param array{measures:array<int,array{id:string,target:int}>,checks:string[]} $check
     * @param array<string,mixed> $values measure id => number reported
     * @param int[] $ticked indexes of the ticked statements
     * @return array{score:int,passed:bool,values:array<string,int>,ticked:int[]}
     */
    public static function grade(array $check, array $values, array $ticked): array
    {
        $clean = [];
        $sum = 0.0;
        $allMet = true;
        foreach ($check['measures'] as $m) {
            $v = $values[$m['id']] ?? null;
            $v = is_numeric($v) ? max(0, min(999, (int) $v)) : 0;
            $clean[$m['id']] = $v;
            $sum += min(1.0, $v / max(1, $m['target']));
            $allMet = $allMet && $v >= $m['target'];
        }
        $ticks = array_values(array_unique(array_filter(array_map('intval', $ticked), static fn (int $i): bool => $i >= 0 && $i < count($check['checks']))));
        sort($ticks);
        $sum += count($ticks);
        $parts = count($check['measures']) + count($check['checks']);
        $score = $parts === 0 ? 0 : (int) floor($sum / $parts * 100);
        $passed = $allMet && count($ticks) === count($check['checks']);
        return ['score' => $passed ? 100 : min(99, $score), 'passed' => $passed, 'values' => $clean, 'ticked' => $ticks];
    }

    /** Skill-specific checks: [task sentences, measures [id, label, unit, target], statements]. */
    private const BY_CODE = [
        // Fretboard
        'fb-note-names' => [
            ['Set a metronome to 40 BPM. Choose a note and play it on every string, one per beat, from string 6 to string 1 and back, between frets 0 and 12.', 'Do this for all 12 notes, in any order.'],
            [['notes', 'Notes done without missing a beat', '', 12]],
            ['I knew each spot without counting frets from the open string or a fret marker.'],
        ],
        'fb-octaves' => [
            ['Choose 6 notes. Play each on string 6 or 5, then find its octaves with the two-strings-up shape (two frets higher, three across the B string) and back down.'],
            [['notes', 'Notes whose octaves I found with no searching', '', 6], ['bpm', 'Tempo, one note per beat', self::BPM, 60]],
            ['I found the octaves across the B string without a mistake.'],
        ],
        'fb-intervals' => [
            ['From a note on string 6, 5 or 4, play every interval from a minor 2nd to an octave upward on the same or the next string, one per beat, naming each.', 'Do it from 3 different starting notes.'],
            [['roots', 'Starting notes done', '', 3], ['bpm', 'Tempo, one interval per beat', self::BPM, 50]],
            ['I used the right shape when the interval crossed from the G string to the B string.'],
        ],
        'fb-caged' => [
            ['Choose 3 major chords. For each, play the five CAGED shapes in order up the neck and back down, one shape per bar.'],
            [['chords', 'Chords done', '', 3], ['bpm', 'Tempo, 4 beats a shape', self::BPM, 60]],
            ['I could point to the root in every shape before playing it.'],
        ],
        'fb-pentatonic-positions' => [
            ['In 2 keys, play all five minor pentatonic positions up and down, going from each position into the next without stopping.'],
            [['keys', 'Keys done', '', 2], ['bpm', 'Tempo, eighth notes', self::BPM, 80]],
            ['I knew where the root was in every position.'],
        ],
        'fb-scale-positions' => [
            ['In 2 keys, play the major scale in all seven 3-notes-per-string patterns, up and down, then the natural minor in the same patterns from its own root.'],
            [['keys', 'Keys done', '', 2], ['bpm', 'Tempo, eighth notes', self::BPM, 80]],
            ['I knew the mode name of every pattern while I played it.'],
        ],
        'fb-triad-inversions' => [
            ['Play C, F and G major triads, then C, F and G minor, in all three inversions on strings 1-2-3 and 2-3-4.', 'Then play C-F-G-C moving each chord to the nearest inversion.'],
            [['sets', 'String sets done', '', 2], ['bpm', 'Tempo, one chord per bar', self::BPM, 60]],
            ['I could say which inversion each shape was.'],
        ],
        'fb-chord-inversions' => [
            ['For one root, play maj7, m7, 7 and m7♭5 drop 2 voicings in all four inversions on strings 1 to 4 and 2 to 5.', 'Then play a ii-V-I moving each chord to the nearest voicing.'],
            [['types', 'Chord types done in all inversions', '', 4], ['bpm', 'Tempo, one chord per bar', self::BPM, 60]],
            ['I knew which chord tone was on top of every voicing.'],
        ],
        'fb-arpeggio-positions' => [
            ['Over a ii-V-I backing, play the arpeggio of each chord in one position (within 5 frets), switching on the chord change. Then do it in two more positions.'],
            [['positions', 'Positions done', '', 3], ['bpm', 'Tempo, eighth notes', self::BPM, 80]],
            ['I switched arpeggio exactly on the chord change.'],
        ],
        'fb-connecting' => [
            ['Over a one-chord vamp, play a scale line or improvise from the lowest position up to the 12th fret and back without stopping, moving between positions with slides and shifts.', 'Do it in 2 keys.'],
            [['minutes', 'Minutes without stopping', 'min', 2], ['keys', 'Keys done', '', 2]],
            ['I used at least three positions.', 'Each shift happened on a slide or a shared note, not a jump into silence.'],
        ],
        // Lead technique
        'tech-bends' => [
            ['Bend half steps and whole steps on strings 3, 2 and 1 between frets 7 and 12. Check each bend against the target note fretted.'],
            [['bends', 'Bends in tune in a row', '', 10]],
            ['Each bend reached the target pitch, not under it.', 'The other strings stayed quiet while I bent.'],
        ],
        'tech-vibrato' => [
            ['Hold notes for 2 beats on strings 3, 2 and 1 and add vibrato in time with the metronome: 2 wobbles per beat, then 3.'],
            [['bpm', 'Tempo', self::BPM, 70], ['notes', 'Notes in a row with even, in-time vibrato', '', 8]],
            ['My vibrato on bent notes stayed in tune (it came back to the target pitch).'],
        ],
        'tech-slides' => [
            ['Play a melody that slides into target notes from two frets below and moves between positions with shift slides, on two strings.'],
            [['bpm', 'Tempo', self::BPM, 80], ['passes', 'Clean passes in a row', '', 5]],
            ['Each slide arrived exactly on time and in tune.'],
        ],
        'tech-legato' => [
            ['Play hammer-on and pull-off triplets (fingers 1-2-4 and 1-3-4) on every string, picking only the first note of each string.'],
            [['bpm', 'Tempo, triplets', self::BPM, 90], ['passes', 'Clean passes in a row', '', 4]],
            ['Hammered and pulled notes were as loud as the picked ones.', 'No open strings rang during the pull-offs.'],
        ],
        'tech-double-stops' => [
            ['Play a major scale in 3rds on strings 2 and 3 and in 6ths on strings 1 and 3 (muting string 2), up and down.'],
            [['bpm', 'Tempo, quarter notes', self::BPM, 70], ['passes', 'Clean passes in a row', '', 4]],
            ['Both notes of every double stop rang equally.'],
        ],
        'tech-octaves' => [
            ['Play a melody in octaves on strings 6 and 4, then 5 and 3, strumming through the muted string between them.'],
            [['bpm', 'Tempo, eighth notes', self::BPM, 80], ['passes', 'Clean passes in a row', '', 4]],
            ['The muted string between the octave notes never rang.'],
        ],
        'tech-trills' => [
            ['Trill half steps and whole steps with fingers 1-2, 1-3 and 1-4, four beats each, in even sixteenth notes.'],
            [['bpm', 'Tempo, sixteenth notes', self::BPM, 80], ['passes', 'Clean passes in a row', '', 4]],
            ['The trill stayed even to the end of the four beats.'],
        ],
        'tech-muting' => [
            ['Play minor pentatonic licks with bends and string skips at a high volume or with distortion, muting with the palm and the fretting hand.'],
            [['bpm', 'Tempo, eighth notes', self::BPM, 90], ['passes', 'Passes in a row with no unwanted string noise', '', 3]],
            ['No open string rang at any point.'],
        ],
        'tech-alternate-picking' => [
            ['Play a scale in sixteenth notes with strict down-up picking, four notes per string and then three notes per string.'],
            [['bpm', 'Tempo, sixteenth notes', self::BPM, 90], ['passes', 'Clean passes in a row', '', 4]],
            ['I never broke the down-up pattern on a string change.'],
        ],
        'tech-economy-picking' => [
            ['Play 3-notes-per-string scales and three-string arpeggios with economy picking: keep the stroke direction when you move to the next string.'],
            [['bpm', 'Tempo, triplets', self::BPM, 90], ['passes', 'Clean passes in a row', '', 4]],
            ['Every note was separate (no strummed sound on the string changes).'],
        ],
        // Melodic soloing
        'solo-phrasing' => [
            ['Over a backing track, improvise 16 bars in 2-bar phrases with 2 bars of rest between them, like a singer taking breaths.'],
            [['choruses', 'Times through the 16 bars meeting the goal', '', 3]],
            ['Every phrase had a clear start and end.', 'I left the rests empty.'],
        ],
        'solo-call-response' => [
            ['Improvise 16 bars in which each 2-bar phrase (the call) is answered by a 2-bar phrase that sounds like a reply.'],
            [['choruses', 'Times through the 16 bars meeting the goal', '', 3]],
            ['Each reply kept something of the call (its rhythm or its first notes) and changed its ending.'],
        ],
        'solo-motif' => [
            ['Make a motif of 3 to 5 notes and develop it for 16 bars: repeat it, move it to fit each chord, change its rhythm, extend it and shorten it.'],
            [['choruses', 'Times through the 16 bars meeting the goal', '', 3]],
            ['A listener could recognise the motif from start to end.'],
        ],
        'solo-repetition-variation' => [
            ['Improvise 16 bars by playing a phrase three times with a small change each time (rhythm, last note or one added note), then a contrasting phrase.'],
            [['choruses', 'Times through the 16 bars meeting the goal', '', 3]],
            ['Each repeat was recognisably the same phrase.', 'The contrasting phrase was clearly different.'],
        ],
        'solo-chord-tones' => [
            ['Over a ii-V-I or 12-bar blues backing, land on a chord tone of the current chord (the 3rd or 7th by choice) on beat 1 of every bar.'],
            [['bpm', 'Tempo', self::BPM, 90], ['bars', 'Bars in a row with a chord tone on beat 1', '', 12]],
            ['I knew which chord tone I landed on each time.'],
        ],
        'solo-connecting-changes' => [
            ['Over a ii-V-I, play continuous eighth notes and move by a half or whole step into the nearest chord tone of each new chord on its beat 1.'],
            [['bpm', 'Tempo', self::BPM, 100], ['choruses', 'Times through without breaking the line', '', 4]],
            ['The line never jumped more than a step at a chord change.'],
        ],
        'solo-chromatic-approach' => [
            ['Over a backing track, approach the 3rd of each new chord from a half step below or above on the beat before the change.'],
            [['bpm', 'Tempo', self::BPM, 90], ['changes', 'Chord changes in a row approached this way', '', 8]],
            ['The chromatic note fell on a weak beat or off-beat and the target on the beat.'],
        ],
        'solo-enclosures' => [
            ['Over a ii-V-I, enclose a target chord tone on every chord change: the scale note above, the half step below, then the target on the beat.'],
            [['bpm', 'Tempo', self::BPM, 90], ['changes', 'Chord changes in a row with an enclosure', '', 8]],
            ['Every target landed on the beat.'],
        ],
        'solo-passing-tones' => [
            ['Improvise eighth-note lines over a ii-V-I with chromatic passing tones between scale notes, keeping chord tones on the downbeats.'],
            [['bpm', 'Tempo', self::BPM, 100], ['choruses', 'Choruses meeting the goal', '', 3]],
            ['Chord tones fell on beats 1 and 3.'],
        ],
        'solo-tension-resolution' => [
            ['Over a V7 to I backing, play a tension on the V7 (♭9, ♯9, ♯11 or ♭13) and resolve it by step to a chord tone of the I chord.'],
            [['bpm', 'Tempo', self::BPM, 90], ['resolutions', 'Resolutions in a row', '', 8]],
            ['I could hear each tension pull and settle.'],
        ],
        'solo-rhythm' => [
            ['Improvise 16 bars with one rhythm idea per 4 bars: quarter notes, then eighth notes, then triplets, then syncopated off-beats.'],
            [['bpm', 'Tempo', self::BPM, 90], ['choruses', 'Times through the 16 bars meeting the goal', '', 3]],
            ['Each 4-bar section stayed with its rhythm idea.'],
        ],
        'solo-space-dynamics' => [
            ['Improvise 32 bars with at least a quarter of the time silent, starting soft and building to the loudest, busiest playing near the end.'],
            [['choruses', 'Times through the 32 bars meeting the goal', '', 2]],
            ['At least a quarter of the bars were rests.', 'The build was clear when I listened back to a recording.'],
        ],
        'impro-level-1' => [
            ['Improvise for 2 minutes over a one-chord vamp using only three notes: the root, 3rd and 5th of the chord. Vary the rhythm, not the notes.'],
            [['minutes', 'Minutes without running out of ideas', 'min', 2], ['takes', 'Takes in a row meeting the goal', '', 2]],
            ['I used only the three notes.'],
        ],
        'impro-level-2' => [
            ['Improvise 3 choruses over a 12-bar blues or a minor vamp with the pentatonic scale, using two positions.'],
            [['choruses', 'Choruses meeting the goal', '', 3], ['positions', 'Positions used', '', 2]],
            ['My phrases had space between them.'],
        ],
        'impro-level-3' => [
            ['Improvise over a progression of at least three chords so that a listener can hear each chord change in your melody alone.'],
            [['choruses', 'Choruses meeting the goal', '', 3]],
            ['Played without the backing, my line still outlined the changes.'],
        ],
        'impro-level-4' => [
            ['Over a ii-V-I, land on the 3rd or 7th of every chord on beat 1 while keeping a melodic line.'],
            [['bpm', 'Tempo', self::BPM, 100], ['choruses', 'Choruses in a row meeting the goal', '', 4]],
            ['I knew every target note before I reached it.'],
        ],
        'impro-level-5' => [
            ['Over a jazz or fusion progression, play the arpeggio of each chord and its matching mode (the skill pages list the scales that fit), switching on the changes.'],
            [['bpm', 'Tempo', self::BPM, 100], ['choruses', 'Choruses meeting the goal', '', 3]],
            ['I changed scale exactly on each chord change.'],
        ],
        'impro-level-6' => [
            ['Play a complete solo of 3 choruses with a beginning, a build and an ending. Record it and listen back.'],
            [['choruses', 'Choruses', '', 3]],
            ['The solo had a motif that came back.', 'It used space, chord tones on strong beats and a clear high point.', 'I would play it for someone else.'],
        ],
        // Ear training
        'ear-intervals' => [
            ['Have the app play intervals (the ear test) or someone play them for you. Before answering, sing the second note and find it on the guitar.'],
            [['found', 'Intervals found on the guitar in a row', '', 10]],
            ['I found the note by ear before looking at the answer.'],
        ],
        'ear-chord-quality' => [
            ['Have the app or someone play chords of different qualities. Name each, then play it back on the guitar from a different root.'],
            [['found', 'Chords named and played back in a row', '', 10]],
            ['I named the quality before seeing the answer.'],
        ],
        'ear-progressions' => [
            ['Choose 3 songs whose chords you do not know. Work out each progression by ear, then check it against a reliable chart.'],
            [['songs', 'Progressions worked out correctly', '', 3]],
            ['I found the key and the bass line first, then the chord qualities.'],
        ],
        'ear-melody-notes' => [
            ['Over a held chord, sing a note, name which degree of the chord it is (1, 3, 5, 7 or 9), then play it to check.'],
            [['found', 'Notes named correctly in a row', '', 10]],
            ['I named the degree before playing it.'],
        ],
        'ear-singing-scales' => [
            ['Over a drone, sing the major scale, the natural minor and Dorian up and down, checking each note against the guitar.'],
            [['scales', 'Scales sung in tune all the way', '', 3]],
            ['I held the tonic and the 5th in tune against the drone.'],
        ],
        'ear-sing-then-play' => [
            ['Over a backing track, sing a 2-bar phrase, then play it straight back on the guitar.'],
            [['phrases', 'Phrases played back correctly in a row', '', 8]],
            ['I did not look for the notes; I played what I sang.'],
        ],
        'ear-transcription' => [
            ['Transcribe 8 bars of a recorded solo by ear, then play them along with the recording at full speed.'],
            [['bars', 'Bars transcribed', '', 8]],
            ['I played along with the recording at full speed without stopping.', 'I checked the notes against the recording, not a tab.'],
        ],
        // Styles
        'style-blues-rock' => [
            ['Play a 12-bar blues in A and in E: one chorus of shuffle rhythm part (boogie riff), then 2 choruses of lead with bends and vibrato.'],
            [['bpm', 'Shuffle tempo', self::BPM, 90], ['keys', 'Keys done', '', 2]],
            ['The shuffle feel stayed steady through the lead choruses.'],
        ],
        'style-latin' => [
            ['Play a salsa montuno over I-IV-V-IV locked to the clave, in 2-3 and 3-2 direction.'],
            [['bpm', 'Tempo', self::BPM, 90], ['cycles', 'Clean two-bar cycles in a row', '', 8]],
            ['I could clap the clave while singing the montuno.'],
        ],
        'style-jazz' => [
            ['Comp a 12-bar jazz blues or ii-V-I with shell voicings in swing feel, then improvise one chorus.'],
            [['bpm', 'Tempo', self::BPM, 120], ['choruses', 'Choruses comped and soloed without stopping', '', 2]],
            ['My eighth notes swung and the comping left space.'],
        ],
        'style-rnb' => [
            ['Play an R&B progression such as IVmaj7-III7-vi7 with 9ths and 13ths and hammer-on embellishments inside the voicings.'],
            [['bpm', 'Tempo', self::BPM, 75], ['passes', 'Clean times through in a row', '', 4]],
            ['The embellishments were in time and did not cut the chord short.'],
        ],
        'style-pop-fusion' => [
            ['Play a I-V-vi-IV rhythm part with sixteenth-note strumming and muted strums, then a fusion lead over a Dorian vamp.'],
            [['bpm', 'Tempo', self::BPM, 95], ['passes', 'Clean times through in a row', '', 4]],
            ['My strumming hand kept moving in sixteenths, even on the muted strums.'],
        ],
    ];
}
