<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

/**
 * How to practise, for the built-in coach: topics such as efficient practice, routine, speed, plateaus,
 * motivation, focus, memory, goals, warming up, recording yourself, improvising, learning by ear and short
 * on time. Each topic is general, well-established practice advice (no studies or numbers are quoted),
 * and names the kinds of the learner's own data that bear on it, so the coach can add their numbers.
 *
 * Matching is forgiving: word stems, phrases, and small spelling mistakes ("efficent", "practise").
 */
final class PracticeMethod
{
    /**
     * id => title, keys (stems or phrases, lower case), advice (Markdown bullets), data (PracticeAnalysis
     * suggestion tags that bear on it).
     */
    public const TOPICS = [
        'efficiency' => [
            'title' => 'Getting more from each practice session',
            'keys' => ['efficien', 'effective', 'productiv', 'smarter', 'better practice', 'practice better', 'make the most', 'most out of', 'more out of', 'waste', 'wasting', 'optimi', 'improve faster', 'learn faster', 'progress faster', 'quality practice', 'good practice', 'deliberate', 'how to practice', 'how should i practice', 'how do i practice', 'best way to practice', 'best way to learn'],
            'advice' => [
                '**One clear goal per block.** "Clean whole-step bends at 72 BPM" works better than "practise bends". Each block of your session already has one item; say its goal before you start and write the result in the log.',
                '**Work at the edge of what you can do.** If it feels easy you are only reviewing; if it falls apart, slow it down or play a shorter piece of it. Most of the time should go to the part you cannot play yet, not the part you can.',
                '**Stop repeating mistakes.** When the same mistake comes back three times, stop, slow down, and fix that one spot before playing the whole thing again.',
                '**Short and often beats long and rare.** Three focused 30-minute sessions spread over the week teach more than one long one; your hands and memory consolidate between sessions, including during sleep.',
                '**Test yourself instead of rereading.** Play it from memory before you look, name the notes out loud, and take the skill\'s test on [Tests](/tests) when you think you know it.',
                '**Always finish with music.** Use what you practised over the backing track in the apply block, so the exercise turns into playing.',
            ],
            'data' => ['plan', 'none', 'unfinished', 'trend', 'reviews', 'balance'],
        ],
        'routine' => [
            'title' => 'A routine you can keep',
            'keys' => ['routine', 'schedule', 'how long', 'how much time', 'how many hours', 'how many minutes', 'how often', 'every day', 'daily', 'structure', 'organi', 'plan my practice', 'time management', 'session plan'],
            'advice' => [
                '**Fixed days, fixed time.** Practising at the same time on your plan days makes starting automatic. Keep the guitar on a stand, out of its case.',
                '**Use the session shape.** Every session in the app is warm-up and technique (5 minutes), main focus (12), apply it over a backing track (9) and review (4). Do the blocks in that order: the hardest thinking comes while you are fresh.',
                '**Rest days count.** Days off let what you practised settle; a plan you can keep for months beats a heavy plan you drop after two weeks.',
                '**A busy week gets its own days.** Change only that week on [Practice](/practice); the sessions you miss move to the days you have left.',
            ],
            'data' => ['plan', 'balance'],
        ],
        'speed' => [
            'title' => 'Building speed and clean technique',
            'keys' => ['speed', 'faster', 'fast', 'tempo', 'metronome', 'bpm', 'slow practice', 'slowly', 'sloppy', 'clean', 'accura', 'precision', 'shred', 'velocity', 'picking', 'alternate picking'],
            'advice' => [
                '**Find your clean tempo:** the fastest tempo at which you can play it cleanly three times in a row. Practise just under it, then raise the metronome by about 4 BPM. When it gets sloppy, go back down.',
                '**Slow means relaxed, not careful-and-tense.** Watch your grip, thumb and shoulders, and keep fingers close to the strings. Tension, not your fingers, is what usually stops speed.',
                '**Chunk it.** Play groups of two to four notes at the target tempo with a short pause between them, then join the groups.',
                '**Speed is a by-product of accuracy.** Measure it the same way every time and log it, so you can see the trend.',
            ],
            'data' => ['trend'],
        ],
        'plateau' => [
            'title' => 'When you feel stuck',
            'keys' => ['plateau', 'stuck', 'not improving', 'intermediate', 'next level', 'same things', 'same licks', 'rut', 'no progress', 'not progressing', 'not getting better', 'same level', 'frustrat', 'hit a wall', 'stagnat', 'going nowhere', 'not learning'],
            'advice' => [
                '**Plateaus are normal.** Skills often improve in steps: a flat stretch is frequently followed by a jump, especially after rest.',
                '**Check that you are not only repeating what you already play well.** Move the difficulty: a new key, another position, a different rhythm, a faster or slower tempo, or the same idea over a different chord.',
                '**Find the exact gap.** A test shows what you know and what you do not; [Tests](/tests) tells you which skill is holding the level back.',
                '**Go back one step.** A short return to the basics under it (the arpeggio under a lick, the chord tones under a line) often unlocks the harder thing.',
            ],
            'data' => ['trend', 'assess', 'unfinished'],
        ],
        'motivation' => [
            'title' => 'Motivation and keeping the habit',
            'keys' => ['motivat', 'discipline', 'lazy', 'consisten', 'habit', 'don\'t feel like', 'dont feel like', 'bored', 'boring', 'give up', 'giving up', 'quit', 'keep going', 'stay on track', 'procrastinat', 'enjoy', 'burnout', 'burned out', 'burnt out', 'stale', 'lost interest', 'fun'],
            'advice' => [
                '**Make starting tiny.** Promise yourself only the first block. Once the guitar is in your hands, you usually keep going.',
                '**Play music you love in every session.** The apply block is there for that; pick backing tracks and lessons in the styles you want to play.',
                '**Watch your progress, not your mood.** Your logged tempos, accuracy and test results show improvement that day-to-day feeling misses.',
                '**A missed day is not a failure.** Do not double the next session; just do the next planned one. The planner moves the missed sessions for you.',
            ],
            'data' => ['plan', 'none', 'trend'],
        ],
        'focus' => [
            'title' => 'Staying focused',
            'keys' => ['concentrat', 'distract', 'attention', 'mind wander', 'zone out', 'stay focused', 'lose focus', 'losing focus', 'can\'t focus', 'cannot focus', 'phone'],
            'advice' => [
                '**Phone away, one thing per block.** The app\'s timer runs each block; do only that item until it ends.',
                '**Say the goal out loud before each block,** and judge the result when it ends. A clear question keeps attention on the playing.',
                '**Notice when you are only moving your fingers.** Stop, breathe, and play it once with full attention instead of five times without.',
                '**Practise when you are fresh** if you can, and put the hardest block first.',
            ],
            'data' => ['unfinished'],
        ],
        'memory' => [
            'title' => 'Remembering what you learn',
            'keys' => ['forget', 'remember', 'memori', 'memory', 'retain', 'retention', 'keep forgetting', 'stick'],
            'advice' => [
                '**Review on a schedule.** The app brings skills back for review after a gap; doing those reviews when they are due is what makes things last.',
                '**Recall before you look.** Try to play or name it from memory first, then check. The effort of recalling is what strengthens memory.',
                '**Mix topics** once you know the basics: alternating scales, chords and licks feels harder than repeating one, but it sticks better.',
                '**Tie it to sound and to songs.** Sing the line, and connect each scale or interval to a song you know.',
            ],
            'data' => ['reviews', 'assess'],
        ],
        'goals' => [
            'title' => 'Setting goals',
            'keys' => ['goal', 'objective', 'milestone', 'measure my progress', 'track my progress', 'practice journal', 'journal', 'set targets'],
            'advice' => [
                '**Make goals measurable:** a tempo, an accuracy, or "solo over a 12-bar blues in three keys landing on the 3rd of each chord".',
                '**One goal for four weeks, small steps each week.** Your exercises already have targets; the trend in your log says whether you are on the way.',
                '**Let tests confirm it.** A skill moves to Proficient and Mastered through its tests and playing checks on [Tests](/tests), not through time spent.',
            ],
            'data' => ['trend', 'assess'],
        ],
        'warmup' => [
            'title' => 'Warming up and playing without strain',
            'keys' => ['warm up', 'warmup', 'warm-up', 'pain', 'hurt', 'injur', 'tension', 'tense', 'stiff', 'cramp', 'wrist', 'tendon', 'finger pain', 'sore'],
            'advice' => [
                '**Start gently.** The first block is short and easy for a reason: slow, relaxed playing across the neck before anything fast or stretchy.',
                '**Use the least pressure that gives a clean note,** just behind the fret. Check your thumb, shoulders and jaw for tension now and then.',
                '**Take breaks.** Shake out your hands between blocks; a 30-minute session is a good length.',
                '**Pain is a signal to stop.** Sharp pain, numbness, tingling or pain that lasts after playing is a reason to rest and see a doctor or physiotherapist, not to push through.',
            ],
            'data' => [],
        ],
        'recording' => [
            'title' => 'Listening back to yourself',
            'keys' => ['record', 'recording', 'listen back', 'feedback', 'hear myself', 'how do i sound', 'evaluate my playing'],
            'advice' => [
                '**Record one minute over a backing track once a week** and listen the next day. You hear timing, note endings, bends that are flat and phrases that all sound alike much better than while playing.',
                '**Keep the recordings.** Comparing this month with last month is the clearest proof of progress.',
                '**Pick one thing to fix** from each recording and make it the goal of next week\'s main blocks.',
            ],
            'data' => ['trend'],
        ],
        'improvisation' => [
            'title' => 'Practising improvisation',
            'keys' => ['improvi', 'soloing', 'lead guitar', 'licks', 'sound musical', 'run out of ideas', 'running scales', 'running up and down', 'noodl', 'creative', 'start soloing', 'how to solo', 'make a solo', 'my solos'],
            'advice' => [
                '**Limit your choices.** Solo with three notes, or on one string, or in one position. Limits force melody instead of running up and down the scale.',
                '**Rhythm first.** Play one note with an interesting rhythm; then two. A good rhythm on few notes sounds more musical than many notes.',
                '**Aim for chord tones.** Land on the 3rd or 7th of each chord on beat 1; ask me for any progression to see its guide tones.',
                '**Develop one idea.** Play a short motif and repeat it with one change at a time: rhythm, starting note, ending.',
                '**Sing, then play.** Sing a short phrase over the backing and find it on the guitar; it trains your ear to lead your fingers.',
            ],
            'data' => ['balance', 'lesson'],
        ],
        'ear' => [
            'title' => 'Learning by ear',
            'keys' => ['by ear', 'ear training', 'transcri', 'figure out', 'work out songs', 'learn songs', 'learn a song', 'hear', 'recogni', 'intervals'],
            'advice' => [
                '**A few minutes every day beats an hour once a week.** The review block is the place for the interval and chord quizzes.',
                '**Sing it first.** If you can sing a phrase, you can find it; start from its first note, then follow up or down.',
                '**Short pieces, slowed down.** Work out two or three notes at a time, and slow the recording down rather than guessing at speed.',
                '**Link sounds to songs.** Remember each interval by the start of a song you know.',
            ],
            'data' => ['ear'],
        ],
        'time' => [
            'title' => 'When you are short on time',
            'keys' => ['no time', 'busy', 'little time', 'short on time', 'only have', 'minutes a day', 'not enough time', 'quick practice', 'limited time', 'work and'],
            'advice' => [
                '**Ten minutes still counts.** Do only the main-focus block of the first session; keeping the habit matters more than the length.',
                '**Choose fewer days rather than missing many.** Three days you keep beat five you miss; a busy week can have its own days on [Practice](/practice).',
                '**Use spare minutes away from the guitar:** name the notes of a chord, sing an interval, or picture a scale shape.',
            ],
            'data' => ['plan'],
        ],

        'timing' => [
            'title' => 'Timing and rhythm',
            'keys' => ['timing', 'in time', 'rhythm', 'groove', 'rushing', 'dragging', 'off beat', 'offbeat', 'subdivision', 'swing', 'feel the beat', 'count'],
            'advice' => [
                '**Rhythm matters more than the notes.** A wrong note played in time sounds like a choice; a right note out of time sounds like a mistake.',
                '**Practise with the click on different beats:** first on every beat, then only on 2 and 4, then once a bar. The less help the click gives, the more your own time has to carry.',
                '**Count and subdivide.** Say "1 and 2 and" or "1 e and a" while you play, and practise the same line as eighths, triplets and sixteenths.',
                '**Play along with records and backing tracks,** and record yourself: rushing and dragging are easy to hear on playback and hard to notice while playing.',
            ],
            'data' => ['trend'],
        ],
        'fretboard' => [
            'title' => 'Knowing the fretboard',
            'keys' => ['fretboard', 'notes on the neck', 'neck', 'stuck in the box', 'box shape', 'boxes', 'positions', 'note names', 'where the notes are', 'whole neck', 'caged'],
            'advice' => [
                '**Learn the notes on the 6th and 5th strings first,** then find the same note on other strings with octave shapes. Say the note names out loud as you play.',
                '**One note at a time, everywhere:** pick a note (say C) and find it on every string, up and down the neck, for a minute a day. The "Find the note" drill on [Fretboard](/fretboard) does exactly this.',
                '**Connect shapes instead of collecting them.** Learn where each pentatonic or CAGED shape joins the next, and slide between them while you improvise. [Fretboard](/fretboard) shows every position for any scale or chord.',
                '**Know the chord tones in each shape:** where the root, 3rd and 5th sit. That is what lets you target them in a solo.',
            ],
            'data' => ['balance'],
        ],
        'expression' => [
            'title' => 'Playing with feeling',
            'keys' => ['feeling', 'emotion', 'express', 'dynamics', 'sound boring', 'sounds boring', 'robotic', 'mechanical', 'soulful', 'sing on the guitar', 'play with soul'],
            'advice' => [
                '**Vibrato and bends in tune** carry more feeling than speed. Check bends against the fretted target note, and practise vibrato at different widths and speeds on purpose.',
                '**Dynamics:** play the same phrase softly, then hard, then with a crescendo. Change how hard and where you pick.',
                '**Leave space.** Rests let a phrase breathe; try answering every phrase with an equally long silence.',
                '**Fewer notes, held longer.** Hold the important note (often a chord tone) and make it sing instead of filling every beat.',
            ],
            'data' => ['trend'],
        ],
        'muting' => [
            'title' => 'Muting and string noise',
            'keys' => ['muting', 'mute', 'string noise', 'unwanted noise', 'noise', 'ringing strings', 'strings ring', 'buzz', 'buzzing', 'sloppy sound'],
            'advice' => [
                '**Both hands mute.** The picking hand rests lightly on the lower strings (palm or side of the hand); the fretting hand\'s spare fingers touch the higher strings.',
                '**When you bend, the free fingers of the fretting hand rest on the strings above,** so they do not ring when the bend moves.',
                '**Buzzing fretted notes:** press just behind the fret, with the fingertip, and only as hard as needed. If a note buzzes everywhere, the guitar may need a setup.',
                '**Practise it slowly with distortion on,** which shows every bit of noise, then keep the habit at speed.',
            ],
            'data' => [],
        ],
        'chords' => [
            'title' => 'Chords and chord changes',
            'keys' => ['chord changes', 'change chords', 'changing chords', 'switch chords', 'switching chords', 'barre', 'bar chord', 'voicing', 'chord vocabulary', 'rhythm guitar', 'strumming', 'comping', 'triads', 'inversions', 'shell'],
            'advice' => [
                '**Change chords before the beat.** Practise just the change between two chords, slowly, for a minute: lift all fingers together and look for a finger that can stay or slide.',
                '**Barre chords:** the barre finger needs less pressure than you think; roll it slightly onto its bony side and let the arm\'s weight help instead of squeezing with the thumb.',
                '**Grow your chord vocabulary with shapes in one area of the neck:** shells (root, 3rd, 7th), then drop 2 voicings. The [Progressions](/progressions) page shows any progression in any key, and [Fretboard](/fretboard) shows the stored chord shapes.',
                '**Rhythm playing is most of the job.** Comping well, in time, with clean changes, also makes your soloing better: you learn where the chord tones are.',
            ],
            'data' => ['balance'],
        ],
        'theory' => [
            'title' => 'How much theory you need',
            'keys' => ['theory', 'do i need theory', 'learn theory', 'understand music', 'music theory', 'why learn'],
            'advice' => [
                '**Theory names what you hear,** so you can find it again in any key. Learn it with the guitar in your hands, not only on paper.',
                '**The parts that pay off most for soloing:** how chords are built (1 3 5 7), the major scale and its chords with Roman numerals, guide tones, and which scale fits which chord.',
                '**Use it straight away.** Every time you learn an idea, play it over a backing track the same day. Ask me about any chord, scale or progression to see it spelled out and on the fretboard.',
            ],
            'data' => ['balance', 'lesson'],
        ],
        'modes' => [
            'title' => 'Making sense of modes',
            'keys' => ['modes', 'modal', 'mode confus', 'understand modes', 'how to use modes', 'when to use'],
            'advice' => [
                '**Think of each mode against its own root, not its parent scale.** D Dorian is a minor scale with a major 6th; G Mixolydian is a major scale with a minor 7th.',
                '**Learn each mode by its colour note:** the one that differs from plain major or minor (the 6 in Dorian, the b2 in Phrygian, the #4 in Lydian, the b7 in Mixolydian).',
                '**Hear it over a drone or a vamp,** not over changing chords: a mode only sounds like itself when its root feels like home. The Dorian and Mixolydian vamps on [Progressions](/progressions) are made for this.',
                '**Ask me to compare two,** for example "Dorian or Aeolian?", to see the notes that differ side by side.',
            ],
            'data' => [],
        ],
        'jamming' => [
            'title' => 'Playing with other people',
            'keys' => ['jam', 'jamming', 'band', 'play with others', 'other musicians', 'open mic', 'gig', 'live', 'perform', 'stage', 'nervous', 'nerves', 'stage fright', 'audience'],
            'advice' => [
                '**Backing tracks are rehearsal, people are the real test.** Playing with others trains time, listening and leaving space in a way practising alone cannot.',
                '**Listen more than you play.** In a jam, answer what you hear: copy a rhythm, leave space for the singer, play less when others solo.',
                '**For nerves, rehearse the performance, not only the music:** play the piece start to finish without stopping, record it, play it for one friend, then a few.',
                '**Prepare one thing you can always play well** (a groove, a solo over a blues), so you have something solid to fall back on.',
            ],
            'data' => [],
        ],
        'overwhelm' => [
            'title' => 'Too much to learn',
            'keys' => ['overwhelm', 'too much', 'too many', 'where to start', 'so many', 'everything at once', 'what to learn first', 'lost', 'confused', 'scattered'],
            'advice' => [
                '**One main thing at a time.** Your plan gives most sessions to melodic soloing, then harmony; the other pillars get smaller shares so nothing is forgotten.',
                '**Follow the lesson order.** Lessons build on each other; finish one, practise it in the next sessions, then move on.',
                '**Depth beats breadth.** Being able to really use one scale over a blues is worth more than knowing ten shapes you cannot use.',
            ],
            'data' => ['lesson', 'balance'],
        ],
        'expectations' => [
            'title' => 'How long it takes',
            'keys' => ['how long will it take', 'how long does it take', 'too old', 'age', 'talent', 'natural', 'get good', 'ever be good', 'how fast can i'],
            'advice' => [
                '**It depends on what "good" means to you and on regular practice,** much more than on talent or age. Adults learn well; they usually just have less time.',
                '**Measure against yourself four weeks ago,** not against players online. Your logged results and test levels in the app are the honest measure.',
                '**Steady practice adds up:** three short, focused sessions a few days a week, kept up for months, is how progress happens.',
            ],
            'data' => ['plan', 'trend'],
        ],
        'instrument' => [
            'title' => 'When the guitar itself is the problem',
            'keys' => ['strings', 'setup', 'set up', 'action', 'intonation', 'out of tune', 'tuning', 'fret buzz', 'guitar sounds bad', 'hard to play', 'string gauge'],
            'advice' => [
                '**Old strings sound dull and do not stay in tune;** change them regularly, more often if you play a lot or your hands sweat.',
                '**A professional setup** (string height, neck relief, intonation) can make a guitar much easier to play, and fixes many buzz and tuning problems.',
                '**Tune before every session,** and check that the 12th-fret note matches the open string an octave up; if it does not, the intonation needs adjusting.',
            ],
            'data' => [],
        ],
        'reading' => [
            'title' => 'Tab and notation',
            'keys' => ['tab', 'tabs', 'tablature', 'read music', 'reading music', 'notation', 'sheet music', 'sight read'],
            'advice' => [
                '**Tab shows where to play;** each line is a string (low E at the bottom) and each number a fret. The phrases in the lessons are written in tab and you can hear them.',
                '**Tab rarely shows rhythm well,** so listen to the music too, or learn rhythm notation for the rhythms.',
                '**Standard notation is worth learning if you want to read jazz charts or work with other musicians;** start with rhythms, then notes in one position.',
            ],
            'data' => [],
        ],
    ];

    /** Words that make a question about practising in general when no topic matches exactly. */
    private const GENERAL = ['practice', 'practise', 'practicing', 'practising', 'learn', 'learning', 'improve', 'improving', 'better', 'progress', 'get good', 'level up', 'advice', 'tips', 'method', 'technique'];

    /**
     * Topics the text is about, best first (at most two), with at least $min points (a word 1, a phrase 2).
     *
     * @return string[] topic ids
     */
    public static function topics(string $text, int $min = 1): array
    {
        $t = self::normalize($text);
        $words = preg_split('/[^a-z\']+/', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $scores = [];
        foreach (self::TOPICS as $id => $topic) {
            $score = 0;
            foreach ($topic['keys'] as $key) {
                if (str_contains($key, ' ')) {
                    $score += str_contains($t, $key) ? 2 : 0;
                    continue;
                }
                foreach ($words as $w) {
                    if (str_starts_with($w, $key) || self::near($w, $key)) {
                        $score += 1;
                        break;
                    }
                }
            }
            if ($score >= $min) {
                $scores[$id] = $score;
            }
        }
        arsort($scores);
        // A second topic only when it is as clearly meant as the first.
        $top = reset($scores);
        return array_slice(array_keys(array_filter($scores, static fn (int $v): bool => $v === $top)), 0, 2);
    }

    /** True when the text is about practising or learning in general. */
    public static function isGeneral(string $text): bool
    {
        $t = self::normalize($text);
        foreach (self::GENERAL as $g) {
            if (preg_match('/\b' . preg_quote($g, '/') . '/', $t) === 1) {
                return true;
            }
        }
        return false;
    }

    /** Lower case, one spelling of practise/practice, typographic quotes undone. */
    public static function normalize(string $text): string
    {
        $t = mb_strtolower(str_replace(['’', '‘'], "'", $text));
        return str_replace(['practis', 'practiz'], 'practic', $t);
    }

    /** A small spelling mistake: one letter off for keys of 6 or 7 letters, two for longer ones. */
    private static function near(string $word, string $key): bool
    {
        $n = strlen($key);
        if ($n < 6 || abs(strlen($word) - $n) > 2) {
            return false;
        }
        // Compare against the start of the word, so a stem ("efficien") matches a misspelt full word ("eficient").
        $head = substr($word, 0, $n);
        return levenshtein($head, $key) <= ($n >= 8 ? 2 : 1) || levenshtein($word, $key) <= ($n >= 8 ? 2 : 1);
    }
}
