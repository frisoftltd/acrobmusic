<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

use App\Modules\Practice\EarQuiz;
use App\Theory\Formula;
use App\Theory\Harmony;
use App\Theory\Interval;
use App\Theory\Pitch;
use App\Theory\Positions;
use App\Theory\Roman;
use App\Theory\Speller;
use App\Theory\StepPattern;
use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Generates the questions of a theory or ear test from the theory engine, so every answer is calculated
 * and never typed by hand. A test is a seed: the same skill and seed always give the same questions.
 *
 * A question is an array:
 *   type     the template, e.g. "spell" or "fb-note"
 *   prompt   the question text
 *   options  [{key, label}], 3 or 4 of them, exactly one correct
 *   answer   the key of the correct option
 *   explain  why the answer is right
 *   audio    null, or what the page plays: {mode: melodic|chord|progression|melody, ...MIDI notes}
 *   ear      null, or {type, item} for ear_answers (exercise_type and item_key)
 */
final class QuestionBank
{
    public const COUNT = 10;

    /** Interval tokens a wrong answer may use. */
    private const COMMON_TOKENS = ['1', 'b2', '2', '#2', 'b3', '3', '4', '#4', 'b5', '5', '#5', 'b6', '6', 'bb7', 'b7', '7', 'b9', '9', '#9', '11', '#11', 'b13', '13'];

    /** A plausible wrong quality for each chord type in a progression. */
    private const QUALITY_SWAP = [
        'maj' => 'min', 'min' => 'maj', 'm7' => '7', '7' => 'maj7', 'maj7' => '7', 'm7b5' => 'm7', '7b9' => '7',
        'm6' => 'm7', '9' => 'm9', 'm9' => '9', 'maj9' => '9', '13' => 'maj13',
    ];

    private const FAMILY_WORD = ['major' => 'major', 'melodic_minor' => 'melodic minor', 'harmonic_minor' => 'harmonic minor'];

    /** Progressions the ear test plays (short loops that sound different from each other). */
    public const EAR_PROGRESSIONS = [
        'i-iv-v', 'pop-i-v-vi-iv', 'i-vi-ii-v', 'major-ii-v-i', 'minor-ii-v-i', 'ii-subv-i', 'andalusian', 'mixolydian-vamp', 'iii-vi-ii-v',
    ];

    private const CAGED_ORDER = ['C', 'A', 'G', 'E', 'D'];

    private Randomizer $rng;

    /** @var array<string,string[]> */
    private array $rootCache = [];

    /** @var array<string,array{code:string,name:string,family:string,formula:string,parent:?string,modeDegree:?int,isMode:bool}> scales with display names */
    private array $scales;

    public function __construct(private readonly Reference $ref)
    {
        $this->rng = new Randomizer(new Mt19937(1));
        $this->scales = array_map(static fn (array $s): array => ['name' => Pitch::display($s['name'])] + $s, $ref->scales);
    }

    /**
     * Which auto-graded test a skill has: "quiz" (theory), "ear", or null (a playing check only).
     *
     * @param array{code:string,kind:string} $skill
     */
    public static function testKind(array $skill): ?string
    {
        $kind = $skill['kind'];
        $code = $skill['code'];
        if (in_array($kind, ['chord', 'arpeggio', 'scale', 'mode', 'progression'], true)) {
            return 'quiz';
        }
        if ($kind === 'fretboard') {
            return $code === 'fb-connecting' ? null : 'quiz';
        }
        if ($kind === 'ear') {
            return in_array($code, ['ear-intervals', 'ear-chord-quality', 'ear-progressions', 'ear-melody-notes'], true) ? 'ear' : null;
        }
        return null;
    }

    /**
     * Structural problems in a generated test, in words (empty when sound): the number of questions, 3 or 4
     * distinct options each, exactly one answer among them, no repeated question.
     *
     * @param array<int,array<string,mixed>> $questions
     * @return string[]
     */
    public static function problems(array $questions, int $count = self::COUNT): array
    {
        $out = [];
        if (count($questions) !== $count) {
            $out[] = count($questions) . " questions instead of {$count}";
        }
        $seen = [];
        foreach ($questions as $i => $q) {
            $n = $i + 1;
            $labels = array_column($q['options'] ?? [], 'label');
            $keys = array_column($q['options'] ?? [], 'key');
            if (count($labels) < 3 || count($labels) > 4) {
                $out[] = "question {$n} has " . count($labels) . ' options';
            }
            if (count(array_unique($labels)) !== count($labels) || count(array_unique($keys)) !== count($keys)) {
                $out[] = "question {$n} repeats an option";
            }
            if (!in_array($q['answer'] ?? null, $keys, true)) {
                $out[] = "question {$n} has no answer among its options";
            }
            if (trim((string) ($q['prompt'] ?? '')) === '' || trim((string) ($q['explain'] ?? '')) === '') {
                $out[] = "question {$n} has no prompt or explanation";
            }
            $sig = self::signature($q);
            if (isset($seen[$sig])) {
                $out[] = "question {$n} repeats an earlier question";
            }
            $seen[$sig] = true;
        }
        return $out;
    }

    /**
     * The questions of one test.
     *
     * @param array{code:string,kind:string,chord_code?:?string,scale_code?:?string,progression_code?:?string} $skill
     * @return array<int,array<string,mixed>>
     */
    public function generate(array $skill, int $seed, int $count = self::COUNT): array
    {
        $this->rng = new Randomizer(new Mt19937($seed));
        $plan = $this->plan($skill);
        if ($plan === []) {
            throw new InvalidArgumentException("No test questions for skill {$skill['code']}");
        }
        // Expand the plan (template => how many) to $count slots, in a shuffled order.
        $slots = [];
        foreach ($plan as $template => $n) {
            for ($i = 0; $i < $n; $i++) {
                $slots[] = $template;
            }
        }
        while (count($slots) < $count) {
            $slots[] = array_keys($plan)[count($slots) % count($plan)];
        }
        $slots = array_slice($slots, 0, $count);
        $slots = $this->rng->shuffleArray($slots);

        $out = [];
        $seen = [];
        foreach ($slots as $template) {
            $q = null;
            for ($try = 0; $try < 40 && $q === null; $try++) {
                // After a few tries, any template of the plan may fill the slot (a template can run out of new prompts).
                $t = $try < 20 ? $template : array_keys($plan)[$this->rng->getInt(0, count($plan) - 1)];
                $cand = $this->make($t, $skill);
                if ($cand !== null && !isset($seen[self::signature($cand)])) {
                    $q = $cand;
                }
            }
            if ($q !== null) {
                $seen[self::signature($q)] = true;
                $out[] = $q;
            }
        }
        return $out;
    }

    /** What makes two questions the same: the prompt and, for ear questions, what is played. @param array<string,mixed> $q */
    private static function signature(array $q): string
    {
        return $q['prompt'] . ($q['audio'] === null ? '' : json_encode($q['audio']));
    }

    /**
     * Template => number of questions, by skill.
     *
     * @param array<string,mixed> $skill
     * @return array<string,int>
     */
    private function plan(array $skill): array
    {
        $code = (string) $skill['code'];
        return match ((string) $skill['kind']) {
            'chord', 'arpeggio' => ['chord-spell' => 3, 'chord-name' => 2, 'chord-tone' => 2, 'chord-which' => 2, 'chord-formula' => 1],
            'scale', 'mode' => $this->scalePlan($skill),
            'progression' => ['prog-chords' => 3, 'prog-step' => 3, 'prog-roman' => 2, 'prog-notes' => 2],
            'fretboard' => match ($code) {
                'fb-note-names' => ['fb-note' => 6, 'fb-find' => 4],
                'fb-octaves' => ['fb-octave' => 8, 'fb-note' => 2],
                'fb-intervals' => ['fb-interval' => 10],
                'fb-caged' => ['caged-root' => 4, 'caged-window' => 4, 'caged-order' => 2],
                'fb-pentatonic-positions' => ['pent-start' => 5, 'pent-degree' => 2, 'pent-relative' => 3],
                'fb-scale-positions' => ['nps-start' => 6, 'nps-mode' => 4],
                'fb-triad-inversions' => ['inv3-which' => 4, 'inv3-bass' => 3, 'inv3-name' => 3],
                'fb-chord-inversions' => ['inv4-which' => 4, 'inv4-bass' => 3, 'inv4-name' => 3],
                'fb-arpeggio-positions' => ['arp-fret' => 6, 'arp-odd' => 4],
                default => [],
            },
            'ear' => match ($code) {
                'ear-intervals' => ['ear-interval' => 10],
                'ear-chord-quality' => ['ear-quality' => 10],
                'ear-progressions' => ['ear-progression' => 10],
                'ear-melody-notes' => ['ear-melody' => 10],
                default => [],
            },
            default => [],
        };
    }

    /** @param array<string,mixed> $skill @return array<string,int> */
    private function scalePlan(array $skill): array
    {
        $scale = $this->scale($skill);
        $plan = ['scale-spell' => 3, 'scale-degree' => 2, 'scale-name' => 1, 'scale-formula' => 1, 'scale-steps' => 1, 'scale-outside' => 1];
        if ($scale['parent'] !== null && $scale['modeDegree'] !== null) {
            $plan['scale-parent'] = 1;
        } else {
            $plan['scale-degree'] = 3;
        }
        return $plan;
    }

    /** @param array<string,mixed> $skill @return array<string,mixed>|null */
    private function make(string $template, array $skill): ?array
    {
        return match ($template) {
            'chord-spell' => $this->chordSpell($this->chord($skill)),
            'chord-name' => $this->chordName($this->chord($skill)),
            'chord-tone' => $this->chordTone($this->chord($skill)),
            'chord-which' => $this->chordWhich($this->chord($skill)),
            'chord-formula' => $this->chordFormula($this->chord($skill)),
            'scale-spell' => $this->scaleSpell($this->scale($skill)),
            'scale-degree' => $this->scaleDegree($this->scale($skill)),
            'scale-name' => $this->scaleName($this->scale($skill)),
            'scale-formula' => $this->scaleFormula($this->scale($skill)),
            'scale-steps' => $this->scaleSteps($this->scale($skill)),
            'scale-outside' => $this->scaleOutside($this->scale($skill)),
            'scale-parent' => $this->scaleParent($this->scale($skill)),
            'prog-chords' => $this->progChords($this->progression($skill)),
            'prog-step' => $this->progStep($this->progression($skill)),
            'prog-roman' => $this->progRoman($this->progression($skill)),
            'prog-notes' => $this->progNotes($this->progression($skill)),
            'fb-note' => $this->fbNote(),
            'fb-find' => $this->fbFind(),
            'fb-octave' => $this->fbOctave(),
            'fb-interval' => $this->fbInterval(),
            'caged-root' => $this->cagedRoot(),
            'caged-window' => $this->cagedWindow(),
            'caged-order' => $this->cagedOrder(),
            'pent-start' => $this->pentStart(),
            'pent-degree' => $this->pentDegree(),
            'pent-relative' => $this->pentRelative(),
            'nps-start' => $this->npsStart(),
            'nps-mode' => $this->npsMode(),
            'inv3-which' => $this->inversionWhich(['maj', 'min', 'dim']),
            'inv3-bass' => $this->inversionBass(['maj', 'min', 'dim']),
            'inv3-name' => $this->inversionName(['maj', 'min', 'dim']),
            'inv4-which' => $this->inversionWhich(['maj7', 'm7', '7', 'm7b5']),
            'inv4-bass' => $this->inversionBass(['maj7', 'm7', '7', 'm7b5']),
            'inv4-name' => $this->inversionName(['maj7', 'm7', '7', 'm7b5']),
            'arp-fret' => $this->arpFret(),
            'arp-odd' => $this->arpOdd(),
            'ear-interval' => $this->earInterval(),
            'ear-quality' => $this->earQuality(),
            'ear-progression' => $this->earProgression(),
            'ear-melody' => $this->earMelody(),
            default => throw new InvalidArgumentException("Unknown question template {$template}"),
        };
    }

    // ------------------------------------------------------------------ reference lookups

    /** @param array<string,mixed> $skill @return array{code:string,name:string,symbol:string,family:string,formula:string} */
    private function chord(array $skill): array
    {
        $c = $this->ref->chords[(string) ($skill['chord_code'] ?? '')] ?? null;
        if ($c === null) {
            throw new InvalidArgumentException("Skill {$skill['code']} has no chord type");
        }
        return $c;
    }

    /** @param array<string,mixed> $skill @return array{code:string,name:string,family:string,formula:string,parent:?string,modeDegree:?int,isMode:bool} */
    private function scale(array $skill): array
    {
        $s = $this->scales[(string) ($skill['scale_code'] ?? '')] ?? null;
        if ($s === null) {
            throw new InvalidArgumentException("Skill {$skill['code']} has no scale type");
        }
        return $s;
    }

    /** @param array<string,mixed> $skill @return array{code:string,name:string,tonality:string,steps:array<int,array{deg:string,q:string,beats:int}>} */
    private function progression(array $skill): array
    {
        $p = $this->ref->progressions[(string) ($skill['progression_code'] ?? '')] ?? null;
        if ($p === null) {
            throw new InvalidArgumentException("Skill {$skill['code']} has no progression");
        }
        return $p;
    }

    // ------------------------------------------------------------------ helpers

    /** @template T @param T[] $items @return T */
    private function pick(array $items): mixed
    {
        $items = array_values($items);
        return $items[$this->rng->getInt(0, count($items) - 1)];
    }

    /** Roots whose spelling of the formula is the practical one: no avoidable double sharps or flats, and of two enharmonic roots the one with fewer accidentals (both on a tie). @return string[] */
    private function roots(string $formula): array
    {
        if (!isset($this->rootCache[$formula])) {
            $count = static function (string $root) use ($formula): ?int {
                try {
                    $notes = Speller::notes($root, $formula);
                } catch (InvalidArgumentException) {
                    return null;
                }
                return array_sum(array_map(static fn (string $n): int => abs(Pitch::parse($n)['accidental']), $notes));
            };
            $out = [];
            foreach (Pitch::ROOTS as $r) {
                $mine = $count($r);
                if ($mine === null || Speller::enharmonicSuggestion($r, $formula) !== null) {
                    continue;
                }
                $other = isset(Pitch::ENHARMONIC[$r]) ? $count(Pitch::ENHARMONIC[$r]) : null;
                if ($other === null || $mine <= $other) {
                    $out[] = $r;
                }
            }
            $this->rootCache[$formula] = $out;
        }
        return $this->rootCache[$formula];
    }

    /** The same pitch with the letter above or below (double sharps or flats only where the note has one). @return string[] */
    public static function respellings(string $note): array
    {
        $n = Pitch::parse($note);
        $out = [];
        foreach ([-1, 1] as $d) {
            $letter = ($n['letter'] + $d + 7) % 7;
            $acc = Pitch::mod12($n['pc'] - Pitch::naturalPc($letter));
            if ($acc > 6) {
                $acc -= 12;
            }
            if (abs($acc) <= max(1, abs($n['accidental']))) {
                $out[] = Pitch::name($letter, $acc);
            }
        }
        return $out;
    }

    /** The same letter a half step higher or lower. @return string[] */
    public static function alterations(string $note): array
    {
        $n = Pitch::parse($note);
        $out = [];
        foreach ([-1, 1] as $d) {
            if (abs($n['accidental'] + $d) <= max(1, abs($n['accidental']))) {
                $out[] = Pitch::name($n['letter'], $n['accidental'] + $d);
            }
        }
        return $out;
    }

    /** Sorted distinct semitones of a formula, as a string key. */
    private static function setKey(string $formula): string
    {
        $s = Positions::semitoneSet($formula);
        sort($s);
        return implode(',', $s);
    }

    /**
     * Picks up to three wrong labels: one from each group in order, then any left over. Labels equal to the
     * correct one or to each other are dropped.
     *
     * @param array<int,string[]> $groups
     * @return string[]
     */
    private function pickWrong(array $groups, string $correct, int $n = 3): array
    {
        $chosen = [];
        $rest = [];
        foreach ($groups as $g) {
            $g = array_values(array_diff(array_unique($g), [$correct], $chosen));
            if ($g === []) {
                continue;
            }
            $g = $this->rng->shuffleArray($g);
            if (count($chosen) < $n) {
                $chosen[] = array_shift($g);
            }
            $rest = array_merge($rest, $g);
        }
        $rest = array_values(array_diff(array_unique($rest), $chosen));
        if ($rest !== []) {
            $rest = $this->rng->shuffleArray($rest);
        }
        while (count($chosen) < $n && $rest !== []) {
            $chosen[] = array_shift($rest);
        }
        return $chosen;
    }

    /**
     * A multiple-choice question; null when fewer than two wrong answers are left.
     *
     * @param array<int,string[]> $wrongGroups
     * @param array<string,mixed>|null $audio
     * @param array{type:string,item:string}|null $ear
     * @return array<string,mixed>|null
     */
    private function mc(string $type, string $prompt, string $correct, array $wrongGroups, string $explain, ?array $audio = null, ?array $ear = null): ?array
    {
        $wrong = $this->pickWrong($wrongGroups, $correct);
        if (count($wrong) < 2) {
            return null;
        }
        $labels = $this->rng->shuffleArray(array_merge([$correct], $wrong));
        $options = [];
        $answer = '';
        foreach ($labels as $i => $label) {
            $key = chr(ord('a') + $i);
            $options[] = ['key' => $key, 'label' => $label];
            if ($label === $correct) {
                $answer = $key;
            }
        }
        return [
            'type' => $type, 'prompt' => $prompt, 'options' => $options, 'answer' => $answer,
            'explain' => $explain, 'audio' => $audio, 'ear' => $ear,
        ];
    }

    /**
     * Wrong spellings of a note list: one tone respelled (same sound, wrong letter), one tone a half step off,
     * and the notes of other chords or scales on the same root.
     *
     * @param string[] $notes
     * @param string[] $otherFormulas
     * @return array<int,string[]>
     */
    private function noteListWrong(string $root, array $notes, array $otherFormulas): array
    {
        $respelled = [];
        $altered = [];
        foreach ($notes as $i => $n) {
            if ($i === 0) {
                continue;
            }
            foreach (self::respellings($n) as $r) {
                $copy = $notes;
                $copy[$i] = $r;
                $respelled[] = Fmt::notes($copy);
            }
            foreach (self::alterations($n) as $a) {
                $copy = $notes;
                $copy[$i] = $a;
                $altered[] = Fmt::notes($copy);
            }
        }
        $others = [];
        foreach ($otherFormulas as $f) {
            try {
                $others[] = Fmt::notes(Speller::notes($root, $f));
            } catch (InvalidArgumentException) {
                continue;
            }
        }
        return [$respelled, $altered, $others];
    }

    private static function spellingNote(): string
    {
        return 'Each tone takes the letter of its degree (root letter, then every other letter for 3, 5 and 7), and the sharp or flat makes the pitch right.';
    }

    // ------------------------------------------------------------------ chords and arpeggios

    /** @param array{code:string,name:string,symbol:string,family:string,formula:string} $c */
    private function chordLabel(string $root, array $c): string
    {
        return Fmt::chord($root, $c['symbol']) . ($c['symbol'] === '' ? ' major' : '');
    }

    /** Other chord types with a similar size and a different sound. @return array<string,array<string,string>> */
    private function similarChords(array $c, bool $sameFamily): array
    {
        $size = count(Formula::parse($c['formula']));
        $key = self::setKey($c['formula']);
        $out = [];
        foreach ($this->ref->chords as $code => $o) {
            if ($code === $c['code'] || self::setKey($o['formula']) === $key) {
                continue;
            }
            $oSize = count(Formula::parse($o['formula']));
            if ($sameFamily ? $o['family'] === $c['family'] : abs($oSize - $size) <= 1) {
                $out[$code] = $o;
            }
        }
        return $out;
    }

    /** @param array{code:string,name:string,symbol:string,family:string,formula:string} $c */
    private function chordSpell(array $c): ?array
    {
        $root = $this->pick($this->roots($c['formula']));
        $notes = Speller::notes($root, $c['formula']);
        $size = count($notes);
        $others = array_column(array_filter($this->similarChords($c, false), static fn (array $o): bool => count(Formula::parse($o['formula'])) === $size), 'formula');
        return $this->mc(
            'chord-spell',
            'Which notes spell ' . $this->chordLabel($root, $c) . ' (' . $c['name'] . ')?',
            Fmt::notes($notes),
            $this->noteListWrong($root, $notes, $others),
            $this->chordLabel($root, $c) . ' is ' . Fmt::formula($c['formula']) . ' from ' . Fmt::note($root) . ': ' . Fmt::notes($notes) . '. ' . self::spellingNote()
        );
    }

    private function chordName(array $c): ?array
    {
        $root = $this->pick($this->roots($c['formula']));
        $notes = Speller::notes($root, $c['formula']);
        $label = fn (array $o): string => Fmt::chord($root, $o['symbol']) . ' (' . $o['name'] . ')';
        $groups = [
            array_map($label, array_values($this->similarChords($c, true))),
            array_map($label, array_values($this->similarChords($c, false))),
        ];
        return $this->mc(
            'chord-name',
            'Which chord has the notes ' . Fmt::notes($notes) . ' (root first)?',
            $label($c),
            $groups,
            'From the root ' . Fmt::note($root) . ' the notes are ' . Fmt::formula($c['formula']) . ', the formula of ' . $c['name'] . '.'
        );
    }

    private function chordTone(array $c): ?array
    {
        $root = $this->pick($this->roots($c['formula']));
        $spelled = array_slice(Speller::spell($root, $c['formula']), 1);
        $t = $this->pick($spelled);
        $otherNotes = array_column(array_filter($spelled, static fn (array $x): bool => $x['note'] !== $t['note']), 'note');
        $groups = [
            array_map([Fmt::class, 'note'], self::respellings($t['note'])),
            array_map([Fmt::class, 'note'], self::alterations($t['note'])),
            array_map([Fmt::class, 'note'], array_merge([$root], $otherNotes)),
        ];
        return $this->mc(
            'chord-tone',
            'In ' . $this->chordLabel($root, $c) . ', which note is the ' . $t['name'] . ' (' . Pitch::display($t['token']) . ')?',
            Fmt::note($t['note']),
            $groups,
            'The ' . $t['name'] . ' above ' . Fmt::note($root) . ' is ' . Fmt::note($t['note']) . ' (' . $t['semitones'] . ' semitones up). ' . self::spellingNote()
        );
    }

    /** Wrong names for an interval token: the same sound under another degree, other tones, a half step off. @param string[] $chordTokens @return array<int,string[]> */
    private static function tokenWrong(string $token, array $chordTokens): array
    {
        $iv = Interval::parse($token);
        $same = [];
        $near = [];
        foreach (self::COMMON_TOKENS as $t) {
            $o = Interval::parse($t);
            if ($t === $token) {
                continue;
            }
            if (Pitch::mod12($o->semitones()) === Pitch::mod12($iv->semitones()) && ($o->degree - 1) % 7 !== ($iv->degree - 1) % 7) {
                $same[] = Fmt::token($t);
            } elseif ($o->degree === $iv->degree) {
                $near[] = Fmt::token($t);
            }
        }
        $others = array_map([Fmt::class, 'token'], array_values(array_filter($chordTokens, static fn (string $t): bool => $t !== $token)));
        return [$same, $others, $near];
    }

    private function chordWhich(array $c): ?array
    {
        $root = $this->pick($this->roots($c['formula']));
        $spelled = Speller::spell($root, $c['formula']);
        $t = $this->pick(array_slice($spelled, 1));
        return $this->mc(
            'chord-which',
            'In ' . $this->chordLabel($root, $c) . ', which chord tone is ' . Fmt::note($t['note']) . '?',
            Fmt::token($t['token']),
            self::tokenWrong($t['token'], array_column($spelled, 'token')),
            Fmt::note($t['note']) . ' is ' . $t['semitones'] . ' semitones above ' . Fmt::note($root) . ' and its letter is degree ' . Pitch::display($t['token']) . ' counted from the root letter, so it is the ' . $t['name'] . '.'
        );
    }

    private function chordFormula(array $c): ?array
    {
        $groups = [
            array_map(static fn (array $o): string => Fmt::formula($o['formula']), array_values($this->similarChords($c, true))),
            array_map(static fn (array $o): string => Fmt::formula($o['formula']), array_values($this->similarChords($c, false))),
        ];
        return $this->mc(
            'chord-formula',
            'Which formula is the ' . $c['name'] . ' chord' . ($c['symbol'] === '' ? '' : ' (' . Pitch::display($c['symbol']) . ')') . '?',
            Fmt::formula($c['formula']),
            $groups,
            $c['name'] . ' = ' . Fmt::formula($c['formula']) . '.'
        );
    }

    // ------------------------------------------------------------------ scales and modes

    /** Other scales with the same number of notes and a different sound. @return array<string,array<string,mixed>> */
    private function similarScales(array $s, bool $sameFamily): array
    {
        $size = count(Formula::parse($s['formula']));
        $key = self::setKey($s['formula']);
        $out = [];
        foreach ($this->scales as $code => $o) {
            if ($code === $s['code'] || self::setKey($o['formula']) === $key || count(Formula::parse($o['formula'])) !== $size) {
                continue;
            }
            if (!$sameFamily || $o['family'] === $s['family']) {
                $out[$code] = $o;
            }
        }
        return $out;
    }

    private function scaleSpell(array $s): ?array
    {
        $root = $this->pick($this->roots($s['formula']));
        $notes = Speller::notes($root, $s['formula']);
        $others = array_column($this->similarScales($s, false), 'formula');
        return $this->mc(
            'scale-spell',
            'Which notes spell ' . Fmt::note($root) . ' ' . $s['name'] . '?',
            Fmt::notes($notes),
            $this->noteListWrong($root, $notes, $others),
            Fmt::note($root) . ' ' . $s['name'] . ' is ' . Fmt::formula($s['formula']) . ': ' . Fmt::notes($notes) . '. In a seven-note scale every letter is used once.'
        );
    }

    private function scaleDegree(array $s): ?array
    {
        $root = $this->pick($this->roots($s['formula']));
        $spelled = Speller::spell($root, $s['formula']);
        $t = $this->pick(array_slice($spelled, 1));
        $otherNotes = array_column(array_filter($spelled, static fn (array $x): bool => $x['note'] !== $t['note']), 'note');
        return $this->mc(
            'scale-degree',
            'Which note is the ' . Fmt::token($t['token']) . ' of ' . Fmt::note($root) . ' ' . $s['name'] . '?',
            Fmt::note($t['note']),
            [
                array_map([Fmt::class, 'note'], self::respellings($t['note'])),
                array_map([Fmt::class, 'note'], self::alterations($t['note'])),
                array_map([Fmt::class, 'note'], $otherNotes),
            ],
            'The ' . $t['name'] . ' above ' . Fmt::note($root) . ' is ' . Fmt::note($t['note']) . '. ' . Fmt::note($root) . ' ' . $s['name'] . ': ' . Fmt::notes(array_column($spelled, 'note')) . '.'
        );
    }

    private function scaleName(array $s): ?array
    {
        $root = $this->pick($this->roots($s['formula']));
        $notes = Speller::notes($root, $s['formula']);
        $label = static fn (array $o): string => Fmt::note($root) . ' ' . $o['name'];
        return $this->mc(
            'scale-name',
            'Which scale is ' . Fmt::notes($notes) . ' (from its root)?',
            $label($s),
            [array_map($label, array_values($this->similarScales($s, true))), array_map($label, array_values($this->similarScales($s, false)))],
            'From ' . Fmt::note($root) . ' the notes are ' . Fmt::formula($s['formula']) . ', the formula of ' . $s['name'] . '.'
        );
    }

    private function scaleFormula(array $s): ?array
    {
        $f = static fn (array $o): string => Fmt::formula($o['formula']);
        return $this->mc(
            'scale-formula',
            'Which formula is ' . $s['name'] . '?',
            Fmt::formula($s['formula']),
            [array_map($f, array_values($this->similarScales($s, true))), array_map($f, array_values($this->similarScales($s, false)))],
            $s['name'] . ' = ' . Fmt::formula($s['formula']) . '.'
        );
    }

    private function scaleSteps(array $s): ?array
    {
        $p = static fn (array $o): string => implode(' ', StepPattern::names($o['formula']));
        return $this->mc(
            'scale-steps',
            'Which step pattern is ' . $s['name'] . '? (W = whole step, H = half step, W+H = three half steps)',
            $p($s),
            [array_map($p, array_values($this->similarScales($s, true))), array_map($p, array_values($this->similarScales($s, false)))],
            $s['name'] . ' (' . Fmt::formula($s['formula']) . ') climbs ' . $p($s) . ' back to the root.'
        );
    }

    private function scaleOutside(array $s): ?array
    {
        $root = $this->pick($this->roots($s['formula']));
        $notes = Speller::notes($root, $s['formula']);
        $pcs = array_map(static fn (string $n): int => Pitch::parse($n)['pc'], $notes);
        $outside = array_values(array_diff(range(0, 11), $pcs));
        if ($outside === []) {
            return null;
        }
        $flats = str_contains(implode('', array_slice($notes, 0)), 'b') || str_contains($root, 'b') || $root === 'F';
        $odd = Pitch::pcName($this->pick($outside), $flats);
        $inside = array_map([Fmt::class, 'note'], array_slice($notes, 1));
        return $this->mc(
            'scale-outside',
            'Which note is not in ' . Fmt::note($root) . ' ' . $s['name'] . '?',
            Fmt::note($odd),
            [$inside, $inside, $inside],
            Fmt::note($root) . ' ' . $s['name'] . ' is ' . Fmt::notes($notes) . ', so ' . Fmt::note($odd) . ' is not in it.'
        );
    }

    /** The root of the parent scale whose degree $deg is $root, or null when it would need a double sharp or flat. */
    public static function parentRoot(string $root, string $parentFormula, int $deg): ?string
    {
        $tokens = Formula::parse($parentFormula);
        $r = Pitch::parse($root);
        $letter = ($r['letter'] - ($deg - 1) + 14) % 7;
        $pc = Pitch::mod12($r['pc'] - $tokens[$deg - 1]->semitones());
        $acc = Pitch::mod12($pc - Pitch::naturalPc($letter));
        if ($acc > 6) {
            $acc -= 12;
        }
        if (abs($acc) > 1) {
            return null;
        }
        $parent = Pitch::name($letter, $acc);
        return Speller::notes($parent, $parentFormula)[$deg - 1] === $root ? $parent : null;
    }

    private function scaleParent(array $s): ?array
    {
        $parent = $this->scales[(string) $s['parent']] ?? null;
        $deg = (int) $s['modeDegree'];
        if ($parent === null || $deg < 2) {
            return null;
        }
        $root = $this->pick($this->roots($s['formula']));
        $pr = self::parentRoot($root, $parent['formula'], $deg);
        if ($pr === null) {
            return null;
        }
        $word = self::FAMILY_WORD[$parent['family']] ?? strtolower($parent['name']);
        $wrong = [];
        $prPc = Pitch::parse($pr)['pc'];
        foreach ([$root, Harmony::degreeNote($pr, '4'), Harmony::degreeNote($pr, '5'), Harmony::degreeNote($pr, 'b2'), Harmony::degreeNote($pr, '2')] as $n) {
            $p = Pitch::parse($n);
            if ($p['pc'] !== $prPc && abs($p['accidental']) <= 1) {
                $wrong[] = Fmt::note($n) . ' ' . $word;
            }
        }
        return $this->mc(
            'scale-parent',
            Fmt::note($root) . ' ' . $s['name'] . ' has the same notes as which ' . $word . ' scale?',
            Fmt::note($pr) . ' ' . $word,
            [$wrong],
            $s['name'] . ' is mode ' . $deg . ' of ' . $parent['name'] . ': ' . Fmt::note($root) . ' is degree ' . $deg . ' of ' . Fmt::note($pr) . ' ' . $word
                . ' (' . Fmt::notes(Speller::notes($pr, $parent['formula'])) . ').'
        );
    }

    // ------------------------------------------------------------------ progressions

    /** Keys the progression spells in with no double sharps or flats. @return string[] */
    private function progKeys(array $p): array
    {
        $types = $this->ref->chordFormulas();
        return array_values(array_filter(Pitch::ROOTS, static fn (string $k): bool => Harmony::doubleCount($k, $p['steps'], $types) === 0));
    }

    private static function keyPhrase(string $key, string $tonality): string
    {
        return match ($tonality) {
            'minor' => 'in ' . Fmt::note($key) . ' minor',
            'modal' => 'with ' . Fmt::note($key) . ' as the tonic',
            default => 'in ' . Fmt::note($key),
        };
    }

    /** @param array<int,array<string,mixed>> $steps @return string|null */
    private function progLabel(string $key, array $steps): ?string
    {
        try {
            $chords = Harmony::realize($key, $steps, $this->ref->chordFormulas());
        } catch (InvalidArgumentException) {
            return null;
        }
        foreach ($chords as $c) {
            foreach (array_merge([$c['root']], $c['notes']) as $n) {
                if (abs(Pitch::parse($n)['accidental']) === 2) {
                    return null;
                }
            }
        }
        return implode(' – ', array_map(fn (array $c): string => Fmt::chord($c['root'], (string) $this->ref->chords[$c['q']]['symbol']), $chords));
    }

    private function progChords(array $p): ?array
    {
        $key = $this->pick($this->progKeys($p));
        $correct = $this->progLabel($key, $p['steps']);
        if ($correct === null) {
            return null;
        }
        $swapped = [];
        $moved = [];
        foreach ($p['steps'] as $i => $st) {
            $q = self::QUALITY_SWAP[$st['q']] ?? null;
            if ($q !== null && isset($this->ref->chords[$q])) {
                $steps = $p['steps'];
                $steps[$i]['q'] = $q;
                $swapped[] = $this->progLabel($key, $steps);
            }
            $deg = Interval::parse((string) $st['deg']);
            foreach ([-1, 1] as $d) {
                $nd = (($deg->degree - 1 + $d + 7) % 7) + 1;
                $steps = $p['steps'];
                $steps[$i]['deg'] = (string) $nd;
                $moved[] = $this->progLabel($key, $steps);
            }
        }
        $otherKey = [];
        foreach (['4', '5'] as $dg) {
            $otherKey[] = $this->progLabel(Harmony::degreeNote($key, $dg), $p['steps']);
        }
        $clean = static fn (array $a): array => array_values(array_filter($a, static fn (?string $x): bool => $x !== null));
        return $this->mc(
            'prog-chords',
            'Which chords make the ' . $p['name'] . ' ' . self::keyPhrase($key, $p['tonality']) . '?',
            $correct,
            [$clean($swapped), $clean($moved), $clean($otherKey)],
            'Step by step from ' . Fmt::note($key) . ': ' . $this->romanLine($key, $p) . '.'
        );
    }

    private function romanLine(string $key, array $p): string
    {
        $chords = Harmony::realize($key, $p['steps'], $this->ref->chordFormulas());
        return implode(', ', array_map(fn (array $c): string => $c['roman'] . ' = ' . Fmt::chord($c['root'], (string) $this->ref->chords[$c['q']]['symbol']), $chords));
    }

    private function progStep(array $p): ?array
    {
        $key = $this->pick($this->progKeys($p));
        $chords = Harmony::realize($key, $p['steps'], $this->ref->chordFormulas());
        $i = $this->rng->getInt(0, count($chords) - 1);
        $c = $chords[$i];
        $symbol = (string) $this->ref->chords[$c['q']]['symbol'];
        $wrong = [[], [], []];
        $swap = self::QUALITY_SWAP[$c['q']] ?? null;
        if ($swap !== null && isset($this->ref->chords[$swap])) {
            $wrong[0][] = Fmt::chord($c['root'], (string) $this->ref->chords[$swap]['symbol']);
        }
        foreach (self::respellings($c['root']) as $r) {
            $wrong[1][] = Fmt::chord($r, $symbol);
        }
        $deg = Interval::parse($c['deg']);
        foreach ([-1, 1] as $d) {
            $nd = (($deg->degree - 1 + $d + 7) % 7) + 1;
            $wrong[2][] = Fmt::chord(Harmony::degreeNote($key, (string) $nd), $symbol);
        }
        return $this->mc(
            'prog-step',
            'In the ' . $p['name'] . ' ' . self::keyPhrase($key, $p['tonality']) . ', which chord is the ' . $c['roman'] . ' (chord ' . ($i + 1) . ')?',
            Fmt::chord($c['root'], $symbol),
            $wrong,
            'The ' . $c['roman'] . ' has its root on degree ' . Pitch::display($c['deg']) . ' above the tonic ' . Fmt::note($key) . ', which is ' . Fmt::note($c['root'])
                . ', and the progression makes it ' . $this->ref->chords[$c['q']]['name'] . ': ' . Fmt::chord($c['root'], $symbol) . '.'
        );
    }

    private function progRoman(array $p): ?array
    {
        $key = $this->pick($this->progKeys($p));
        $chords = Harmony::realize($key, $p['steps'], $this->ref->chordFormulas());
        $c = $this->pick($chords);
        $formula = (string) $this->ref->chords[$c['q']]['formula'];
        $minor = Roman::isMinorQuality($formula);
        $flip = $minor ? strtoupper(str_replace(['♭', '♯'], '', $c['roman'])) : strtolower(str_replace(['♭', '♯'], '', $c['roman']));
        $prefix = str_starts_with($c['roman'], '♭') ? '♭' : (str_starts_with($c['roman'], '♯') ? '♯' : '');
        $others = [];
        $deg = Interval::parse($c['deg']);
        foreach ([1, 2, 3, 4, 5, 6, 7] as $d) {
            if ($d !== $deg->degree) {
                $others[] = Roman::numeral((string) $d, $formula);
            }
        }
        $accVariant = $prefix === '' ? [] : [Roman::numeral((string) $deg->degree, $formula)];
        return $this->mc(
            'prog-roman',
            'In the ' . $p['name'] . ' ' . self::keyPhrase($key, $p['tonality']) . ', ' . Fmt::chord($c['root'], (string) $this->ref->chords[$c['q']]['symbol']) . ' is which Roman numeral?',
            $c['roman'],
            [[$prefix . $flip], $accVariant, $others],
            Fmt::note($c['root']) . ' is degree ' . Pitch::display($c['deg']) . ' above the tonic ' . Fmt::note($key) . ' (degrees count along the major scale of the tonic), and the chord is '
                . ($minor ? 'minor in quality (it has a ♭3), so the numeral is lower case' : 'major in quality (it has a major 3rd or no 3rd), so the numeral is upper case') . ': ' . $c['roman'] . '.'
        );
    }

    private function progNotes(array $p): ?array
    {
        $key = $this->pick($this->progKeys($p));
        $chords = Harmony::realize($key, $p['steps'], $this->ref->chordFormulas());
        $c = $this->pick($chords);
        $type = $this->ref->chords[$c['q']];
        $size = count($c['notes']);
        $others = array_column(array_filter($this->similarChords($type, false), static fn (array $o): bool => count(Formula::parse($o['formula'])) === $size), 'formula');
        return $this->mc(
            'prog-notes',
            'Which notes spell ' . Fmt::chord($c['root'], $type['symbol']) . ', the ' . $c['roman'] . ' of the ' . $p['name'] . ' ' . self::keyPhrase($key, $p['tonality']) . '?',
            Fmt::notes($c['notes']),
            $this->noteListWrong($c['root'], $c['notes'], $others),
            Fmt::chord($c['root'], $type['symbol']) . ' is ' . Fmt::formula($type['formula']) . ' from ' . Fmt::note($c['root']) . ': ' . Fmt::notes($c['notes']) . '.'
        );
    }

    // ------------------------------------------------------------------ fretboard (standard tuning)

    private function midi(int $string, int $fret): int
    {
        return $this->ref->tuning[count($this->ref->tuning) - $string] + $fret;
    }

    private function fbNote(): ?array
    {
        $s = $this->rng->getInt(1, 6);
        $f = $this->rng->getInt(1, 12);
        $pc = Pitch::mod12($this->midi($s, $f));
        $wrong = [];
        foreach ([-2, -1, 1, 2] as $d) {
            $wrong[] = Fmt::pitchClass($pc + $d);
        }
        return $this->mc(
            'fb-note',
            'Which note is on ' . Fmt::string($s) . ' at fret ' . $f . '?',
            Fmt::pitchClass($pc),
            [[$wrong[1], $wrong[2]], [$wrong[0], $wrong[3]]],
            'The open ' . Fmt::string($s) . ' is ' . Pitch::pcName($this->midi($s, 0), false) . '; ' . $f . ' half steps up is ' . Fmt::pitchClass($pc) . '.'
        );
    }

    private function fbFind(): ?array
    {
        $s = $this->rng->getInt(1, 6);
        $pc = $this->rng->getInt(0, 11);
        $f = Pitch::mod12($pc - $this->midi($s, 0));
        $f = $f === 0 ? 12 : $f;
        $name = Pitch::pcName($pc, $this->rng->getInt(0, 1) === 1);
        $wrong = [];
        foreach ([-2, -1, 1, 2, 5, -5] as $d) {
            $w = $f + $d;
            if ($w >= 1 && $w <= 12) {
                $wrong[] = 'Fret ' . $w;
            }
        }
        return $this->mc(
            'fb-find',
            'On ' . Fmt::string($s) . ', at which fret is ' . Fmt::note($name) . ' (between frets 1 and 12)?',
            'Fret ' . $f,
            [array_slice($wrong, 0, 4), array_slice($wrong, 4)],
            'The open string is ' . Pitch::pcName($this->midi($s, 0), false) . ', and ' . Fmt::note($name) . ' is ' . $f . ' half steps above it.'
        );
    }

    private function fbOctave(): ?array
    {
        $s = $this->rng->getInt(3, 6);
        $f = $this->rng->getInt(0, 9);
        $t = $s - 2;
        $midi = $this->midi($s, $f);
        $target = $midi + 12;
        $tf = $target - $this->midi($t, 0);
        $wrong = [[], []];
        foreach ([[$t, $tf - 1], [$t, $tf + 1]] as [$ws, $wf]) {
            $wrong[0][] = Fmt::spot($ws, $wf);
        }
        foreach ([[$t, $tf + 2], [$t, $tf - 2], [$s - 1, $f + 2], [$s - 1, $f + 5], [$s, $f + 7]] as [$ws, $wf]) {
            if ($wf >= 0 && $this->midi($ws, $wf) !== $target) {
                $wrong[1][] = Fmt::spot($ws, $wf);
            }
        }
        $crosses = $t <= 2;
        return $this->mc(
            'fb-octave',
            'The note at ' . Fmt::spot($s, $f) . ' is ' . Fmt::pitchClass(Pitch::mod12($midi)) . '. Where is the same note one octave higher, two strings up?',
            Fmt::spot($t, $tf),
            $wrong,
            'Two strings up and ' . ($tf - $f) . ' frets higher: ' . ($crosses
                ? 'the shape moves one fret further because the G to B string is a major 3rd, not a 4th.'
                : 'two strings up is a minor 7th higher, and 2 more frets make the octave.')
        );
    }

    private function fbInterval(): ?array
    {
        $s1 = $this->rng->getInt(2, 6);
        $s2 = $this->rng->getInt(0, 2) === 0 ? $s1 : $s1 - 1;
        $f1 = $this->rng->getInt(1, 9);
        $base = $this->midi($s1, $f1);
        $semi = $this->rng->getInt(1, 12);
        $f2 = $base + $semi - $this->midi($s2, 0);
        if ($f2 < 0 || $f2 > 15 || ($s2 === $s1 && $semi > 5)) {
            return null;
        }
        $names = [];
        foreach (EarQuiz::INTERVALS as [$sem, $name]) {
            $names[$sem] = $name;
        }
        $near = [];
        foreach ([-1, 1] as $d) {
            if (isset($names[$semi + $d])) {
                $near[] = $names[$semi + $d];
            }
        }
        $others = array_values(array_diff($names, [$names[$semi]]));
        return $this->mc(
            'fb-interval',
            'From ' . Fmt::spot($s1, $f1) . ' up to ' . Fmt::spot($s2, $f2) . ', what is the interval?',
            $names[$semi],
            [$near, $others],
            'The second note is ' . $semi . ' half steps higher (' . ($s2 === $s1 ? 'same string' : ($s2 === 2 ? 'the B string is a major 3rd above G' : 'the next string is a 4th higher')) . '), a ' . $names[$semi] . '.'
        );
    }

    private function cagedRoot(): ?array
    {
        $root = $this->pick(['C', 'D', 'E', 'F', 'G', 'A', 'B', 'Bb', 'Eb', 'Ab', 'Db', 'F#']);
        $windows = Positions::cagedWindows($this->ref->tuning, $root);
        $w = $this->pick($windows);
        $wrong = [];
        foreach ($windows as $o) {
            if ($o['rootFret'] !== $w['rootFret']) {
                $wrong[] = 'Fret ' . $o['rootFret'];
            }
        }
        foreach ([-1, 1, 2] as $d) {
            if ($w['rootFret'] + $d >= 0) {
                $wrong[] = 'Fret ' . ($w['rootFret'] + $d);
            }
        }
        return $this->mc(
            'caged-root',
            'For ' . Fmt::note($root) . ' major, the ' . $w['shape'] . ' shape has its root on ' . Fmt::string($w['rootString']) . '. At which fret?',
            'Fret ' . $w['rootFret'],
            [$wrong],
            Fmt::note($root) . ' on ' . Fmt::string($w['rootString']) . ' is at fret ' . $w['rootFret'] . ', so the ' . $w['shape'] . ' shape covers frets ' . $w['from'] . ' to ' . $w['to'] . '.'
        );
    }

    private function cagedWindow(): ?array
    {
        $root = $this->pick(['C', 'D', 'E', 'F', 'G', 'A', 'B', 'Bb', 'Eb', 'Ab', 'Db', 'F#']);
        $windows = Positions::cagedWindows($this->ref->tuning, $root);
        $w = $this->pick($windows);
        $wrong = array_map(static fn (string $s): string => $s . ' shape', array_values(array_diff(self::CAGED_ORDER, [$w['shape']])));
        return $this->mc(
            'caged-window',
            'Which CAGED shape of ' . Fmt::note($root) . ' major sits between frets ' . $w['from'] . ' and ' . $w['to'] . '?',
            $w['shape'] . ' shape',
            [$wrong],
            'The ' . $w['shape'] . ' shape has its root on ' . Fmt::string($w['rootString']) . ' at fret ' . $w['rootFret'] . ' for ' . Fmt::note($root) . ' major.'
        );
    }

    private function cagedOrder(): ?array
    {
        $i = $this->rng->getInt(0, 4);
        $shape = self::CAGED_ORDER[$i];
        $next = self::CAGED_ORDER[($i + 1) % 5];
        $wrong = array_map(static fn (string $s): string => $s . ' shape', array_values(array_diff(self::CAGED_ORDER, [$shape, $next])));
        return $this->mc(
            'caged-order',
            'Moving up the neck for the same major chord, which shape comes right after the ' . $shape . ' shape?',
            $next . ' shape',
            [$wrong],
            'The shapes follow each other up the neck in the order C, A, G, E, D, then back to C an octave higher.'
        );
    }

    /** @return array<int,array<string,mixed>> pentatonic or 3NPS entries from Positions::forShape */
    private function scalePositions(string $root, string $scaleCode, string $system): array
    {
        $formula = (string) $this->scales[$scaleCode]['formula'];
        return array_values(array_filter(
            Positions::forShape($this->ref->tuning, $root, $formula, 'scale'),
            static fn (array $e): bool => $e['system'] === $system
        ));
    }

    /** @param array<string,mixed> $entry */
    private static function lowStringFret(array $entry): int
    {
        $frets = [];
        foreach ($entry['cells'] as $c) {
            if ((int) $c['string'] === 6) {
                $frets[] = (int) $c['fret'];
            }
        }
        return min($frets);
    }

    private function pentStart(): ?array
    {
        $root = $this->pick(['E', 'F', 'F#', 'G', 'G#', 'A', 'Bb', 'B', 'C', 'C#', 'D', 'Eb']);
        $entries = $this->scalePositions($root, 'minor_pentatonic', 'pent');
        $i = $this->rng->getInt(0, count($entries) - 1);
        $fret = self::lowStringFret($entries[$i]);
        $wrong = [];
        foreach ($entries as $j => $e) {
            if ($j !== $i) {
                $wrong[] = 'Fret ' . self::lowStringFret($e);
            }
        }
        return $this->mc(
            'pent-start',
            'Position ' . ($i + 1) . ' of ' . Fmt::note($root) . ' minor pentatonic starts at which fret on string 6?',
            'Fret ' . $fret,
            [$wrong],
            'The five positions start on the scale notes in order (1, ♭3, 4, 5, ♭7). Position ' . ($i + 1) . ' starts on the '
                . Pitch::display(['1', 'b3', '4', '5', 'b7'][$i]) . ', ' . Fmt::note(Speller::notes($root, (string) $this->scales['minor_pentatonic']['formula'])[$i])
                . ', at fret ' . $fret . ' on string 6.'
        );
    }

    private function pentDegree(): ?array
    {
        $entries = $this->scalePositions('A', 'minor_pentatonic', 'pent');
        $i = $this->rng->getInt(0, count($entries) - 1);
        $tokens = ['1', 'b3', '4', '5', 'b7'];
        $wrong = array_map([Pitch::class, 'display'], array_values(array_diff($tokens, [$tokens[$i]])));
        return $this->mc(
            'pent-degree',
            'On string 6, position ' . ($i + 1) . ' of the minor pentatonic starts on which scale degree?',
            Pitch::display($tokens[$i]),
            [$wrong],
            'The five positions start on the five notes of the scale in order: 1, ♭3, 4, 5, ♭7. Position ' . ($i + 1) . ' starts on the ' . Pitch::display($tokens[$i]) . '.'
        );
    }

    private function pentRelative(): ?array
    {
        $root = $this->pick(['E', 'F', 'F#', 'G', 'A', 'Bb', 'B', 'C', 'C#', 'D']);
        $relative = Harmony::degreeNote($root, 'b3');
        $minor = $this->scalePositions($root, 'minor_pentatonic', 'pent');
        $major = $this->scalePositions($relative, 'major_pentatonic', 'pent');
        $i = $this->rng->getInt(0, count($minor) - 1);
        $start = Pitch::mod12(self::lowStringFret($minor[$i]));
        $match = null;
        foreach ($major as $j => $e) {
            if (Pitch::mod12(self::lowStringFret($e)) === $start) {
                $match = $j;
            }
        }
        if ($match === null) {
            return null;
        }
        $wrong = [];
        for ($j = 0; $j < 5; $j++) {
            if ($j !== $match) {
                $wrong[] = 'Position ' . ($j + 1);
            }
        }
        return $this->mc(
            'pent-relative',
            'Position ' . ($i + 1) . ' of ' . Fmt::note($root) . ' minor pentatonic is the same box as which position of ' . Fmt::note($relative) . ' major pentatonic?',
            'Position ' . ($match + 1),
            [$wrong],
            Fmt::note($relative) . ' major pentatonic has the same notes as ' . Fmt::note($root) . ' minor pentatonic (a minor 3rd up), so the boxes are the same; the numbering starts from a different root.'
        );
    }

    private function npsStart(): ?array
    {
        $root = $this->pick(['E', 'F', 'G', 'A', 'Bb', 'B', 'C', 'D', 'Eb', 'Ab']);
        $scale = $this->pick(['major', 'aeolian']);
        $entries = $this->scalePositions($root, $scale, '3nps');
        $i = $this->rng->getInt(0, count($entries) - 1);
        $tokens = array_map(static fn (Interval $iv): string => $iv->token(), Formula::parse((string) $this->scales[$scale]['formula']));
        $fret = self::lowStringFret($entries[$i]);
        $wrong = [];
        foreach ($entries as $j => $e) {
            if ($j !== $i) {
                $wrong[] = 'Fret ' . self::lowStringFret($e);
            }
        }
        return $this->mc(
            'nps-start',
            'The 3-notes-per-string pattern of ' . Fmt::note($root) . ' ' . ($scale === 'major' ? 'major' : 'natural minor') . ' that starts on the ' . Pitch::display($tokens[$i]) . ' on string 6: at which fret does it start?',
            'Fret ' . $fret,
            [$wrong],
            'The ' . Pitch::display($tokens[$i]) . ' of ' . Fmt::note($root) . ' is ' . Fmt::note(Speller::notes($root, (string) $this->scales[$scale]['formula'])[$i]) . ', at fret ' . $fret . ' on string 6.'
        );
    }

    private function npsMode(): ?array
    {
        $modes = ['major' => 'Ionian', 'dorian' => 'Dorian', 'phrygian' => 'Phrygian', 'lydian' => 'Lydian', 'mixolydian' => 'Mixolydian', 'aeolian' => 'Aeolian', 'locrian' => 'Locrian'];
        $tokens = ['1', '2', '3', '4', '5', '6', '7'];
        $i = $this->rng->getInt(0, 6);
        $names = array_values($modes);
        return $this->mc(
            'nps-mode',
            'A 3-notes-per-string pattern of the major scale that starts on degree ' . $tokens[$i] . ' on string 6 is the fingering of which mode?',
            $names[$i],
            [array_values(array_diff($names, [$names[$i]]))],
            'Starting the major scale on its degree ' . $tokens[$i] . ' gives mode ' . ($i + 1) . ', ' . $names[$i] . '.'
        );
    }

    private const INVERSIONS = ['Root position', 'First inversion', 'Second inversion', 'Third inversion'];

    /** @param string[] $codes @return array{0:string,1:array<string,string>,2:string[],3:int}|null root, chord type, notes low to high, inversion */
    private function inverted(array $codes): ?array
    {
        $c = $this->ref->chords[$this->pick($codes)] ?? null;
        if ($c === null) {
            return null;
        }
        $root = $this->pick($this->roots($c['formula']));
        $notes = Speller::notes($root, $c['formula']);
        $inv = $this->rng->getInt(0, count($notes) - 1);
        $voiced = array_merge(array_slice($notes, $inv), array_slice($notes, 0, $inv));
        return [$root, $c, $voiced, $inv];
    }

    private function inversionWhich(array $codes): ?array
    {
        $x = $this->inverted($codes);
        if ($x === null) {
            return null;
        }
        [$root, $c, $voiced, $inv] = $x;
        $choices = array_slice(self::INVERSIONS, 0, count($voiced));
        return $this->mc(
            'inv-which',
            Fmt::notes($voiced) . ' (low to high) is ' . $this->chordLabel($root, $c) . ' in which inversion?',
            self::INVERSIONS[$inv],
            [array_values(array_diff($choices, [self::INVERSIONS[$inv]]))],
            'The bass note ' . Fmt::note($voiced[0]) . ' is the ' . Speller::spell($root, $c['formula'])[$inv]['name'] . ' of the chord: '
                . ['root in the bass is root position', '3rd in the bass is first inversion', '5th in the bass is second inversion', '7th in the bass is third inversion'][$inv] . '.'
        );
    }

    private function inversionBass(array $codes): ?array
    {
        $x = $this->inverted($codes);
        if ($x === null) {
            return null;
        }
        [$root, $c, $voiced, $inv] = $x;
        $notes = Speller::notes($root, $c['formula']);
        $bass = $voiced[0];
        return $this->mc(
            'inv-bass',
            'Which note is in the bass of ' . $this->chordLabel($root, $c) . ' in ' . strtolower(self::INVERSIONS[$inv]) . '?',
            Fmt::note($bass),
            [
                array_map([Fmt::class, 'note'], array_values(array_diff($notes, [$bass]))),
                array_map([Fmt::class, 'note'], self::respellings($bass)),
            ],
            self::INVERSIONS[$inv] . ' puts the ' . ['root', '3rd', '5th', '7th'][$inv] . ' in the bass: ' . Fmt::notes($voiced) . '.'
        );
    }

    private function inversionName(array $codes): ?array
    {
        $x = $this->inverted($codes);
        if ($x === null) {
            return null;
        }
        [$root, $c, $voiced, $inv] = $x;
        $slash = static fn (string $r, string $sym, string $bass): string => Fmt::chord($r, $sym) . ($bass === $r ? '' : '/' . Fmt::note($bass));
        $correct = $slash($root, $c['symbol'], $voiced[0]);
        $mySet = self::pcSet($voiced);
        $wrong = [];
        // Other chords built on the notes, with the same bass: none of them may contain exactly these notes.
        foreach ($voiced as $r) {
            foreach ($codes as $code) {
                $o = $this->ref->chords[$code];
                try {
                    $oNotes = Speller::notes($r, $o['formula']);
                } catch (InvalidArgumentException) {
                    continue;
                }
                if (self::pcSet($oNotes) === $mySet) {
                    continue;
                }
                $wrong[] = $slash($r, $o['symbol'], $voiced[0]);
            }
        }
        return $this->mc(
            'inv-name',
            'Name the chord: ' . Fmt::notes($voiced) . ' (low to high).',
            $correct,
            [$wrong],
            'Stacked in thirds the notes are ' . Fmt::notes(Speller::notes($root, $c['formula'])) . ', ' . $this->chordLabel($root, $c) . ', with ' . Fmt::note($voiced[0]) . ' in the bass'
                . ($inv === 0 ? ' (root position).' : ', so it is written with a slash.')
        );
    }

    /** @param string[] $notes */
    private static function pcSet(array $notes): string
    {
        $pcs = array_unique(array_map(static fn (string $n): int => Pitch::parse($n)['pc'], $notes));
        sort($pcs);
        return implode(',', $pcs);
    }

    /** @return array{0:string,1:array<string,string>,2:array<int,array<string,mixed>>} */
    private function arpChord(): array
    {
        $c = $this->ref->chords[$this->pick(['maj', 'min', 'maj7', 'm7', '7', 'm7b5'])];
        $root = $this->pick(array_intersect(['C', 'D', 'E', 'F', 'G', 'A', 'B', 'Bb', 'Eb', 'Ab', 'F#', 'C#'], $this->roots($c['formula'])));
        return [$root, $c, Speller::spell($root, $c['formula'])];
    }

    private function arpFret(): ?array
    {
        [$root, $c, $spelled] = $this->arpChord();
        $t = $this->pick($spelled);
        $s = $this->rng->getInt(1, 6);
        $f = Pitch::mod12($t['pc'] - $this->midi($s, 0)) + 12 * $this->rng->getInt(0, 1);
        if ($f < 1 || $f > 15) {
            return null;
        }
        $lo = max(0, $f - $this->rng->getInt(0, 3));
        $hi = $lo + 4;
        $wrong = [];
        for ($x = $lo; $x <= $hi; $x++) {
            if ($x !== $f) {
                $wrong[] = 'Fret ' . $x;
            }
        }
        return $this->mc(
            'arp-fret',
            'On ' . Fmt::string($s) . ', between frets ' . $lo . ' and ' . $hi . ', where is the ' . Pitch::display($t['token']) . ' of ' . $this->chordLabel($root, $c) . '?',
            'Fret ' . $f,
            [$wrong],
            'The ' . Pitch::display($t['token']) . ' of ' . $this->chordLabel($root, $c) . ' is ' . Fmt::note($t['note']) . ', at fret ' . $f . ' on ' . Fmt::string($s) . '.'
        );
    }

    private function arpOdd(): ?array
    {
        [$root, $c, $spelled] = $this->arpChord();
        $pcs = array_column($spelled, 'pc');
        $lo = $this->rng->getInt(0, 8);
        $in = [];
        $out = [];
        for ($s = 1; $s <= 6; $s++) {
            for ($f = $lo; $f <= $lo + 4; $f++) {
                $pc = Pitch::mod12($this->midi($s, $f));
                if (in_array($pc, $pcs, true)) {
                    $in[] = Fmt::spot($s, $f);
                } else {
                    $out[] = [$s, $f];
                }
            }
        }
        if ($out === [] || count($in) < 3) {
            return null;
        }
        [$os, $of] = $this->pick($out);
        return $this->mc(
            'arp-odd',
            'Between frets ' . $lo . ' and ' . ($lo + 4) . ', which of these is not a note of the ' . $this->chordLabel($root, $c) . ' arpeggio?',
            Fmt::spot($os, $of),
            [$in],
            $this->chordLabel($root, $c) . ' is ' . Fmt::notes(array_column($spelled, 'note')) . '; ' . Fmt::spot($os, $of) . ' is ' . Fmt::pitchClass(Pitch::mod12($this->midi($os, $of))) . '.'
        );
    }

    // ------------------------------------------------------------------ ear training

    private function earInterval(): ?array
    {
        $codes = array_keys(EarQuiz::INTERVALS);
        $code = $this->pick($codes);
        [$semi, $name] = EarQuiz::INTERVALS[$code];
        $down = $this->rng->getInt(0, 2) === 0;
        $low = $this->rng->getInt(48, 62);
        $notes = $down ? [$low + $semi, $low] : [$low, $low + $semi];
        $near = [];
        $rest = [];
        foreach (EarQuiz::INTERVALS as $c => [$s, $n]) {
            if ($c !== $code) {
                if (abs($s - $semi) <= 2) {
                    $near[] = $n;
                } else {
                    $rest[] = $n;
                }
            }
        }
        $dir = $down ? 'desc' : 'asc';
        return $this->mc(
            'ear-interval',
            'Play it, then name the interval (' . ($down ? 'falling' : 'rising') . ').',
            $name,
            [$near, $near, $rest],
            'It was a ' . $name . ' (' . $semi . ' half steps), ' . ($down ? 'falling' : 'rising') . '.',
            ['mode' => 'melodic', 'notes' => $notes],
            ['type' => 'interval', 'item' => 'interval:' . $code . ':' . $dir]
        );
    }

    private function earQuality(): ?array
    {
        $code = $this->pick(EarQuiz::QUALITIES);
        $c = $this->ref->chords[$code] ?? null;
        if ($c === null) {
            return null;
        }
        $root = $this->rng->getInt(48, 58);
        $notes = array_map(static fn (Interval $i): int => $root + $i->semitones(), Formula::parse($c['formula']));
        $size = count($notes);
        $same = [];
        $rest = [];
        foreach (EarQuiz::QUALITIES as $q) {
            if ($q === $code || !isset($this->ref->chords[$q])) {
                continue;
            }
            if (count(Formula::parse($this->ref->chords[$q]['formula'])) === $size) {
                $same[] = EarQuiz::qualityName($q);
            } else {
                $rest[] = EarQuiz::qualityName($q);
            }
        }
        return $this->mc(
            'ear-quality',
            'Play it, then name the chord quality.',
            EarQuiz::qualityName($code),
            [$same, $same, $rest],
            'It was ' . EarQuiz::qualityName($code) . ': ' . Fmt::formula($c['formula']) . '.',
            ['mode' => 'chord', 'notes' => $notes],
            ['type' => 'chord_quality', 'item' => 'quality:' . $code]
        );
    }

    private function earProgression(): ?array
    {
        $codes = array_values(array_filter(self::EAR_PROGRESSIONS, fn (string $c): bool => isset($this->ref->progressions[$c])));
        if (count($codes) < 4) {
            return null;
        }
        $code = $this->pick($codes);
        $p = $this->ref->progressions[$code];
        $key = $this->pick($this->progKeys($p));
        $chords = Harmony::realize($key, $p['steps'], $this->ref->chordFormulas());
        $keyPc = Pitch::parse($key)['pc'];
        $play = [];
        foreach ($chords as $i => $c) {
            $rootSemi = Interval::parse($c['deg'])->semitones();
            $bass = 36 + Pitch::mod12($keyPc + $rootSemi);
            if ($bass < 40) {
                $bass += 12;
            }
            $type = $this->ref->chords[$c['q']];
            $upper = [];
            foreach (Formula::parse($type['formula']) as $iv) {
                if ($iv->token() !== '1' && count($upper) < 4) {
                    $upper[] = $bass + 12 + $iv->semitones();
                }
            }
            $play[] = ['bass' => $bass, 'upper' => $upper, 'beats' => min(4, (int) $c['beats'])];
        }
        $label = static fn (array $q): string => $q['name'];
        $wrong = [];
        foreach ($codes as $c) {
            if ($c !== $code) {
                $wrong[] = $label($this->ref->progressions[$c]);
            }
        }
        return $this->mc(
            'ear-progression',
            'Play it, then name the progression.',
            $label($p),
            [$wrong],
            'It was the ' . $p['name'] . ' ' . self::keyPhrase($key, $p['tonality']) . ': ' . $this->romanLine($key, $p) . '.',
            ['mode' => 'progression', 'chords' => $play],
            ['type' => 'progression', 'item' => 'prog:' . $code]
        );
    }

    private function earMelody(): ?array
    {
        $code = $this->pick(['maj', 'min', 'maj7', 'm7', '7']);
        $c = $this->ref->chords[$code];
        $formula = $c['formula'] . ' 9';
        $tokens = array_map(static fn (Interval $i): string => $i->token(), Formula::parse($formula));
        $token = $this->pick($tokens);
        $root = $this->rng->getInt(45, 55);
        $chord = array_map(static fn (Interval $i): int => $root + $i->semitones(), Formula::parse($c['formula']));
        $note = $root + 12 + Interval::parse($token)->semitones();
        $label = static fn (string $t): string => Fmt::token($t);
        return $this->mc(
            'ear-melody',
            'A ' . EarQuiz::qualityName($code) . ' chord, then one note. Which degree of the chord is the note?',
            $label($token),
            [array_map($label, array_values(array_diff($tokens, [$token])))],
            'The note was the ' . Interval::parse($token)->name() . ' of the chord.',
            ['mode' => 'melody', 'notes' => $chord, 'note' => $note],
            ['type' => 'melody_note', 'item' => 'melody:' . $code . ':' . $token]
        );
    }
}
