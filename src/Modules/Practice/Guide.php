<?php

declare(strict_types=1);

namespace App\Modules\Practice;

/**
 * Plain-words help for a practice block: what the block is for, what the skill is, what it should
 * sound like and the usual mistakes, and what each log field means. Pure, no database.
 */
final class Guide
{
    /** What each block is for and how to use its time. */
    public const BLOCK_HOW = [
        'warmup' => 'Five minutes to wake up your hands with one technique. Play slowly and relaxed: clean, controlled movement matters more than speed. Press Play on the tab to hear it first, then copy it with the metronome.',
        'main' => 'Twelve minutes on today\'s main skill. This is where the new learning happens: look at the diagrams, listen, play slowly, repeat the hard part and check your hand position.',
        'apply' => 'Nine minutes of making music with it. Press Play backing track and play over it using the notes on the diagram. Wrong notes are fine here: keep going with the music instead of stopping.',
        'review' => 'Four minutes to bring back something from earlier so you keep it. Play it once from memory before you read the steps. For an ear quiz, press Start quiz and answer by listening.',
    ];

    /** Technique skills: [what it is, what it should sound like, common mistakes]. */
    private const TECHNIQUE = [
        'tech-slides' => [
            'A slide: pick one note, then move the same finger along the string to another fret without lifting it. Only the first note is picked; you hear the pitch glide to the second.',
            'One smooth glide, the second note as clear as the first, arriving exactly on the click.',
            ['Easing off the pressure during the slide, so the note dies before it arrives.', 'Overshooting or stopping short: watch the fret you are going to, not the one you leave.', 'Picking the second note again: the slide itself sounds it.'],
        ],
        'tech-legato' => [
            'Legato means notes without picking. A hammer-on sounds a higher note by tapping a finger down hard on the string. A pull-off sounds a lower note by flicking the finger off the string, slightly toward the floor, so it plucks the string.',
            'Every note equally loud, picked or not, in an even rhythm.',
            ['Hammering too softly, so the hammered note is much quieter.', 'Lifting straight up on a pull-off instead of flicking down, so the lower note barely sounds.', 'Placing the lower finger late: it must already be on its fret before you pull off.'],
        ],
        'tech-bends' => [
            'A bend raises a note by pushing the string across the fretboard while it rings. A whole-step bend raises it by the distance of two frets, a half-step bend by one fret.',
            'The bent note arrives exactly at the pitch of the target fret and stays there, then comes back down smoothly.',
            ['Bending out of tune, usually not far enough: play the target fret first and match it.', 'Bending with one finger alone: put the fingers behind it on the string to help push.', 'Pushing with the fingers instead of turning the wrist, like turning a door handle.'],
        ],
        'tech-vibrato' => [
            'Vibrato is a small bend and release repeated on a held note, so the pitch wavers just above the note and back.',
            'Even, regular pulses, all the same width and speed, back in tune at the bottom of each one.',
            ['Uneven pulses: lock them to the metronome.', 'Starting too wide or too fast: begin narrow and slow.', 'Shaking the fingertip alone: the motion comes from the wrist, as in a bend.'],
        ],
        'tech-double-stops' => [
            'A double stop is two notes played together on neighbouring strings: a small slice of a chord used in a solo.',
            'Both notes at the same volume, with no other string ringing.',
            ['Catching a third string: mute the others with spare fingers and the side of the picking hand.', 'One note quieter because a fingertip leans on the next string.'],
        ],
        'tech-octaves' => [
            'Octaves: the same note name on two strings at once, one an octave higher, with the string between them muted. It makes a melody sound bigger.',
            'One thick note made of two, with the middle string silent.',
            ['The middle string ringing: let the underside of the first finger touch it.', 'Forgetting that the shape is one fret wider when the higher note is on the B string.'],
        ],
        'tech-trills' => [
            'A trill is fast, even switching between two notes on one string using only hammer-ons and pull-offs after the first picked note.',
            'A continuous shimmer of two pitches, both equally loud.',
            ['Squeezing too hard: tension slows you down.', 'The lower finger lifting off: it stays down the whole time.'],
        ],
        'tech-muting' => [
            'Muting stops the strings you are not playing from ringing: spare fretting fingers rest lightly on strings, and the side of the picking hand rests on the low strings.',
            'Only the notes you mean, with silence where you want it. A fully muted strum gives a short percussive "chk".',
            ['Resting so hard that the muted strings sound notes.', 'Forgetting the low strings when you play on the high ones.'],
        ],
        'tech-alternate-picking' => [
            'Alternate picking is strict down, up, down, up: every downstroke is followed by an upstroke, even when you change strings.',
            'Down and up strokes equally loud and evenly spaced, like a clock.',
            ['Big pick movements: keep them small, just past the string.', 'Gripping the pick tightly or tensing the arm.', 'Changing string out of step with the pick.'],
        ],
        'tech-economy-picking' => [
            'Economy picking alternates on one string, but when you move to the next string in the direction the pick is already going, it keeps going in one stroke instead of turning round.',
            'An even line with no bump at the string changes.',
            ['Turning the one-way stroke into a strum: it is two separate notes in time.', 'Rushing the string change.'],
        ],
    ];

    /** Skill kinds: [what it is, what to listen for, common mistakes]. */
    private const KIND = [
        'chord' => [
            'A chord is three or more notes played together. The diagram shows where each finger goes: the number is the finger (1 index to 4 little finger), x means do not play that string, 0 means play it open.',
            'Every note ringing clearly when you strum, and the change to the next shape landing on time.',
            ['Buzzing or muted strings: press just behind the fret with the fingertip, fingers arched.', 'Strings marked x ringing: mute them.', 'Stopping to find the next shape: look ahead and move on the last beat.'],
        ],
        'arpeggio' => [
            'An arpeggio is a chord played one note at a time. Soloing with arpeggios makes your line match the chord exactly.',
            'Each note separate and even, not ringing into the next like a strummed chord.',
            ['Letting notes ring together: lift each finger as you move on.', 'Losing track of the root: say "root" each time you pass a square on the diagram.'],
        ],
        'scale' => [
            'A scale is the set of notes you choose from for a melody or a solo. The diagram shows one position: squares are the root, and the labels tell you which degree each note is.',
            'Every note even and clear with the click, the same volume going up and coming down.',
            ['Playing faster than you can play cleanly.', 'Always starting on the lowest note: start on other notes too.', 'Running up and down without listening: sing a note now and then before you play it.'],
        ],
        'progression' => [
            'A progression is the order of chords in a song. The Roman numerals name each chord by its place in the key, so the same progression works in every key.',
            'Each chord change landing on beat 1 with no gap, and you can feel which chord is home.',
            ['Stopping at the change: move your hand during the last beat of the chord before.', 'Strumming harder to cover a late change: slow the tempo instead.'],
        ],
        'improvisation' => [
            'Improvising means making up melodies on the spot over the backing. Use the notes on the diagram and the idea in the steps, and treat it like singing: short phrases with breaths between them.',
            'Phrases with a clear start and end, rests between them, and endings that sound finished.',
            ['Playing non-stop: leave rests.', 'Running the scale up and down instead of making melodies.', 'Stopping after a wrong note: slide to the next fret and keep going.'],
        ],
        'fretboard' => [
            'Fretboard work is about knowing where the notes are, so you can find any note, chord or scale without thinking.',
            'No hesitation: you find each note before the next click.',
            ['Guessing instead of working it out from a note you know.', 'Staying in one part of the neck: use the whole range on the diagram.'],
        ],
        'ear' => [
            'Ear training connects what you hear to what you play. Listen first, decide, then check.',
            'You can name or sing the answer before you look at the choices.',
            ['Answering by guessing too fast: listen twice.', 'Only listening: sing the notes too.'],
        ],
        'style' => [
            'A style is a way of playing rhythm and chords that makes music sound like a genre. The rhythm matters more than the notes here.',
            'A steady groove you could dance to, the same every time round.',
            ['Rushing or dragging: play along with the click.', 'Playing every chord long: short, crisp chords often groove more.'],
        ],
    ];

    /** Lesson-based items. */
    private const LESSON = 'This block comes from a lesson. The tab and diagrams below are the lesson\'s practical exercise: press Play to hear them, then play along. Open the lesson for the full explanation.';

    /**
     * @return array{how:string,what:?string,short:?string,listen:?string,mistakes:string[],lesson:?string}
     */
    public static function forItem(string $block, string $skillCode, string $kind, string $exerciseCode): array
    {
        $t = self::TECHNIQUE[$skillCode] ?? null;
        $k = self::KIND[$kind === 'mode' ? 'scale' : $kind] ?? null;
        if ($block === 'apply' && $t === null) {
            $k = self::KIND['improvisation'];
        }
        $src = $t ?? $k;
        return [
            'how' => self::BLOCK_HOW[$block] ?? '',
            'what' => $src[0] ?? null,
            'short' => isset($src[0]) ? self::firstSentence((string) $src[0]) : null,
            'listen' => $src[1] ?? null,
            'mistakes' => $src[2] ?? [],
            'lesson' => str_starts_with($exerciseCode, 'lesson:') && $block !== 'apply' ? self::LESSON : null,
        ];
    }

    /** The first sentence of a text, for the one-line description of a block. */
    public static function firstSentence(string $text): string
    {
        return preg_match('/^.+?[.!?](?=\s|$)/u', trim($text), $m) === 1 ? $m[0] : trim($text);
    }

    /**
     * What each log field means for this block.
     *
     * @return string[]
     */
    public static function logHelp(string $measure, ?float $target): array
    {
        $out = [
            '"I practised this": tick it when you spent the block on it, even if it was not perfect. Only ticked blocks count toward the skill.',
            'Minutes: how long you actually played. The timer fills it in.',
        ];
        if ($measure === 'bpm') {
            $out[] = 'Fastest clean tempo: the metronome speed (BPM, clicks per minute) of your last run with every note clear and in time. Start slow, go up 5 BPM after each good run, and log the last clean one, not the fastest you tried. "Eighth notes" means two notes per click.';
            if ($target !== null) {
                $out[] = 'Target: a tempo that counts as solid for this drill. It is a goal for the coming weeks, not a pass mark for today.';
            }
        } elseif ($measure === 'accuracy') {
            $out[] = 'Accuracy: the share of answers you got right. The quiz fills it in by itself.';
        } elseif ($measure === 'checklist') {
            $out[] = 'No number to log here: tick "I practised this" when you did the steps.';
        }
        $out[] = 'How did it feel: 1 = a real struggle, 3 = OK with effort, 5 = easy. It is for you, to see the change over the weeks.';
        $out[] = 'Notes: one thing to fix next time. You will see it in your history.';
        $out[] = '"I already play this well": only if it is already comfortable. It moves the skill to Practising so the plan gives it short refreshers instead. Higher levels come from the tests.';
        return $out;
    }
}
