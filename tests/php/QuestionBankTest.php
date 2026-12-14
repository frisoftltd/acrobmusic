<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Assessments\QuestionBank;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedAssessments;
use Tests\Support\SeedReader;

/**
 * The generated test questions. Answers are checked against an independent spelling routine written
 * here (letter arithmetic and a semitone table), not against the theory engine that produced them.
 */
final class QuestionBankTest extends TestCase
{
    private const SEEDS = 30;
    private const NATURAL = ['C' => 0, 'D' => 2, 'E' => 4, 'F' => 5, 'G' => 7, 'A' => 9, 'B' => 11];
    private const LETTERS = 'CDEFGAB';
    private const DEGREE_SEMIS = [1 => 0, 2 => 2, 3 => 4, 4 => 5, 5 => 7, 6 => 9, 7 => 11];
    private const OPEN = [1 => 64, 2 => 59, 3 => 55, 4 => 50, 5 => 45, 6 => 40];

    private static ?QuestionBank $bank = null;

    private static function bank(): QuestionBank
    {
        return self::$bank ??= new QuestionBank(SeedAssessments::reference());
    }

    // ---------------------------------------------------------------- an independent speller

    private static function ascii(string $s): string
    {
        return str_replace(['♭', '♯'], ['b', '#'], $s);
    }

    private static function pc(string $note): int
    {
        $note = self::ascii($note);
        $pc = self::NATURAL[$note[0]] + substr_count($note, '#') - substr_count($note, 'b', 1);
        return (($pc % 12) + 12) % 12;
    }

    /** Semitones and letter steps of an interval token, from first principles. @return array{0:int,1:int} */
    private static function token(string $token): array
    {
        preg_match('/^(b*|#*)(\d+)$/', self::ascii($token), $m);
        $deg = (int) $m[2];
        $semis = $deg <= 7 ? self::DEGREE_SEMIS[$deg] : self::DEGREE_SEMIS[$deg - 7] + 12;
        $semis += substr_count($m[1], '#') - substr_count($m[1], 'b');
        return [$semis, ($deg - 1) % 7];
    }

    private static function spellOne(string $root, string $token): string
    {
        [$semis, $steps] = self::token($token);
        $root = self::ascii($root);
        $letter = self::LETTERS[(strpos(self::LETTERS, $root[0]) + $steps) % 7];
        $diff = ((self::pc($root) + $semis - self::NATURAL[$letter]) % 12 + 12) % 12;
        if ($diff > 6) {
            $diff -= 12;
        }
        return $letter . ($diff > 0 ? str_repeat('#', $diff) : str_repeat('b', -$diff));
    }

    /** @return string[] */
    private static function spell(string $root, string $formula): array
    {
        return array_map(static fn (string $t): string => self::spellOne($root, $t), explode(' ', $formula));
    }

    // ---------------------------------------------------------------- helpers

    /** @return array<int,array<string,mixed>> every question of every seed for one skill */
    private static function questions(string $code): array
    {
        $skill = SeedAssessments::skills()[$code];
        $out = [];
        for ($seed = 1; $seed <= self::SEEDS; $seed++) {
            foreach (self::bank()->generate($skill, $seed * 104729) as $q) {
                $out[] = $q;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $q */
    private static function answer(array $q): string
    {
        foreach ($q['options'] as $o) {
            if ($o['key'] === $q['answer']) {
                return (string) $o['label'];
            }
        }
        self::fail('No answer option');
    }

    /** @param array<string,mixed> $q @return string[] */
    private static function wrong(array $q): array
    {
        $out = [];
        foreach ($q['options'] as $o) {
            if ($o['key'] !== $q['answer']) {
                $out[] = (string) $o['label'];
            }
        }
        return $out;
    }

    /** @return array<string,array<string,mixed>> */
    private static function chordTypes(): array
    {
        return SeedReader::chordTypes();
    }

    // ---------------------------------------------------------------- structure

    public function testWhichSkillsHaveWhichTest(): void
    {
        $kinds = ['quiz' => 0, 'ear' => 0, 'none' => 0];
        foreach (SeedAssessments::skills() as $s) {
            $kinds[QuestionBank::testKind($s) ?? 'none']++;
        }
        $this->assertSame(['quiz' => 94, 'ear' => 4, 'none' => 37], $kinds, '33 chords, 9 arpeggios, 28 scales and modes, 15 progressions, 9 fretboard; 4 ear');
    }

    public function testEveryTestIsSoundForManySeeds(): void
    {
        $n = 0;
        foreach (SeedAssessments::skills() as $code => $s) {
            if (QuestionBank::testKind($s) === null) {
                continue;
            }
            for ($seed = 1; $seed <= 12; $seed++) {
                $qs = self::bank()->generate($s, $seed);
                $this->assertSame([], QuestionBank::problems($qs), "{$code} seed {$seed}");
                $n++;
            }
        }
        $this->assertSame(98 * 12, $n);
    }

    public function testTheSameSeedGivesTheSameTest(): void
    {
        $skill = SeedAssessments::skills()['chord-maj7'];
        $a = self::bank()->generate($skill, 123);
        $b = self::bank()->generate($skill, 123);
        $c = self::bank()->generate($skill, 124);
        $this->assertSame($a, $b);
        $this->assertNotSame($a, $c);
    }

    public function testProblemsSpotsBrokenQuestions(): void
    {
        $q = ['prompt' => 'Q', 'explain' => 'E', 'audio' => null, 'answer' => 'z', 'options' => [['key' => 'a', 'label' => 'X'], ['key' => 'b', 'label' => 'X']]];
        $p = QuestionBank::problems([$q, $q], 2);
        $this->assertContains('question 1 has 2 options', $p);
        $this->assertContains('question 1 repeats an option', $p);
        $this->assertContains('question 1 has no answer among its options', $p);
        $this->assertContains('question 2 repeats an earlier question', $p);
    }

    public function testRespellingsAndParentRoots(): void
    {
        $this->assertSame(['G#'], QuestionBank::respellings('Ab'));
        $this->assertSame(['Gb'], QuestionBank::respellings('F#'), 'E## is left out: no double sharps for a note that has none');
        $this->assertSame(['E#'], QuestionBank::respellings('F'));
        $this->assertSame(['G'], QuestionBank::respellings('F##'));
        $this->assertSame(['A'], QuestionBank::alterations('Ab'), 'no Abb unless the note already has a double flat');
        $this->assertSame(['Fb', 'F#'], QuestionBank::alterations('F'));
        $major = '1 2 3 4 5 6 7';
        $this->assertSame('C', QuestionBank::parentRoot('E', $major, 3), 'E Phrygian is in C major');
        $this->assertSame('C', QuestionBank::parentRoot('A', $major, 6), 'A Aeolian is in C major');
        $this->assertSame('Bb', QuestionBank::parentRoot('F', $major, 5), 'F Mixolydian is in Bb major');
        $this->assertSame('B', QuestionBank::parentRoot('D#', $major, 3), 'D# Phrygian is in B major');
        $this->assertSame('G', QuestionBank::parentRoot('F#', $major, 7), 'F# Locrian is in G major');
        $this->assertSame('C', QuestionBank::parentRoot('B', '1 2 b3 4 5 6 7', 7), 'B altered is C melodic minor');
        $this->assertSame('A', QuestionBank::parentRoot('E', '1 2 b3 4 5 b6 7', 5), 'E Phrygian dominant is A harmonic minor');
    }

    // ---------------------------------------------------------------- answers, checked independently

    public function testChordSpellingAnswers(): void
    {
        $byName = [];
        foreach (self::chordTypes() as $c) {
            $byName[$c['name']] = $c;
        }
        $n = 0;
        foreach (['chord-maj7', 'chord-m7b5', 'chord-dim7', 'chord-7alt', 'chord-7#9', 'chord-maj', 'chord-13', 'arp-m7'] as $code) {
            foreach (self::questions($code) as $q) {
                if ($q['type'] !== 'chord-spell') {
                    continue;
                }
                $this->assertMatchesRegularExpression('/^Which notes spell (.+?) \((.+)\)\?$/u', $q['prompt']);
                preg_match('/^Which notes spell ([A-G][♭♯]*)\S* ?.*\((.+)\)\?$/u', $q['prompt'], $m);
                $type = $byName[$m[2]];
                $expected = implode(' ', self::spell($m[1], $type['formula']));
                $this->assertSame($expected, self::ascii(self::answer($q)), $q['prompt']);
                foreach (self::wrong($q) as $w) {
                    $this->assertNotSame($expected, self::ascii($w));
                }
                $n++;
            }
        }
        $this->assertGreaterThan(100, $n);
    }

    public function testChordToneAndScaleDegreeAnswers(): void
    {
        $n = 0;
        foreach (['chord-m7b5' => '1 b3 b5 b7', 'chord-7#9' => '1 3 5 b7 #9', 'chord-maj7#11' => '1 3 5 7 #11', 'scale-phrygian' => null, 'scale-altered' => null, 'scale-dorian' => null] as $code => $formula) {
            foreach (self::questions($code) as $q) {
                if ($q['type'] === 'chord-tone') {
                    preg_match('/^In ([A-G][♭♯]*).*, which note is the .+ \((.+)\)\?$/u', $q['prompt'], $m);
                } elseif ($q['type'] === 'scale-degree') {
                    preg_match('/^Which note is the (\S+) \(.+\) of ([A-G][♭♯]*) /u', $q['prompt'], $mm);
                    $m = [0, $mm[2], $mm[1]];
                } else {
                    continue;
                }
                $this->assertSame(self::spellOne($m[1], $m[2]), self::ascii(self::answer($q)), $q['prompt']);
                foreach (self::wrong($q) as $w) {
                    $this->assertNotSame(self::spellOne($m[1], $m[2]), self::ascii($w), $q['prompt']);
                }
                $n++;
            }
        }
        $this->assertGreaterThan(60, $n);
    }

    public function testScaleSpellingAnswers(): void
    {
        $byName = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $byName[str_replace(['bb', 'b2', 'b6', '#2', '#4', '#5', '#6'], ['♭♭', '♭2', '♭6', '♯2', '♯4', '♯5', '♯6'], $s['name'])] = $s;
        }
        $n = 0;
        foreach (['scale-major', 'scale-dorian', 'scale-locrian', 'scale-melodic_minor', 'scale-altered', 'scale-harmonic_minor', 'scale-minor_blues', 'scale-dim_whole_half'] as $code) {
            foreach (self::questions($code) as $q) {
                if ($q['type'] !== 'scale-spell') {
                    continue;
                }
                preg_match('/^Which notes spell ([A-G][♭♯]*) (.+)\?$/u', $q['prompt'], $m);
                $this->assertArrayHasKey($m[2], $byName, $q['prompt']);
                $expected = implode(' ', self::spell($m[1], $byName[$m[2]]['formula']));
                $this->assertSame($expected, self::ascii(self::answer($q)), $q['prompt']);
                $n++;
            }
        }
        $this->assertGreaterThan(60, $n);
    }

    public function testParentScaleAnswers(): void
    {
        $n = 0;
        foreach (['scale-phrygian' => [3, 'major'], 'scale-mixolydian' => [5, 'major'], 'scale-aeolian' => [6, 'major'], 'scale-lydian_dominant' => [4, 'melodic minor'], 'scale-phrygian_dominant' => [5, 'harmonic minor']] as $code => [$deg, $word]) {
            $parentFormula = ['major' => '1 2 3 4 5 6 7', 'melodic minor' => '1 2 b3 4 5 6 7', 'harmonic minor' => '1 2 b3 4 5 b6 7'][$word];
            foreach (self::questions($code) as $q) {
                if ($q['type'] !== 'scale-parent') {
                    continue;
                }
                preg_match('/^([A-G][♭♯]*) /u', $q['prompt'], $m);
                preg_match('/^([A-G][♭♯]*) ' . $word . '$/u', self::answer($q), $a);
                $this->assertNotEmpty($a, $q['prompt']);
                $this->assertSame(self::ascii($m[1]), self::spell($a[1], $parentFormula)[$deg - 1], $q['prompt'] . ' -> ' . self::answer($q));
                $n++;
            }
        }
        $this->assertGreaterThan(30, $n);
    }

    public function testProgressionAnswers(): void
    {
        $types = self::chordTypes();
        $n = 0;
        foreach (SeedReader::progressions() as $p) {
            foreach (self::questions('prog-' . $p['code']) as $q) {
                if ($q['type'] !== 'prog-chords') {
                    continue;
                }
                preg_match('/ (?:in|with) ([A-G][♭♯]*)(?: minor| as the tonic)?\?$/u', $q['prompt'], $m);
                $key = self::ascii($m[1]);
                $expected = implode(' – ', array_map(
                    static fn (array $st): string => self::spellOne($key, $st['deg']) . $types[$st['q']]['symbol'],
                    $p['steps']
                ));
                $this->assertSame($expected, self::ascii(self::answer($q)), $q['prompt']);
                $n++;
            }
        }
        $this->assertGreaterThan(200, $n);
    }

    public function testFretboardAnswers(): void
    {
        $names = [0 => 'C', 2 => 'D', 4 => 'E', 5 => 'F', 7 => 'G', 9 => 'A', 11 => 'B'];
        $intervals = [1 => 'minor 2nd', 2 => 'major 2nd', 3 => 'minor 3rd', 4 => 'major 3rd', 5 => 'perfect 4th', 6 => 'tritone', 7 => 'perfect 5th',
            8 => 'minor 6th', 9 => 'major 6th', 10 => 'minor 7th', 11 => 'major 7th', 12 => 'octave'];
        $spot = static function (string $s): int {
            preg_match('/string (\d), fret (\d+)/', $s, $m);
            return self::OPEN[(int) $m[1]] + (int) $m[2];
        };
        $counts = [];
        foreach (['fb-note-names', 'fb-octaves', 'fb-intervals', 'fb-caged', 'fb-triad-inversions', 'fb-chord-inversions', 'fb-arpeggio-positions'] as $code) {
            foreach (self::questions($code) as $q) {
                $counts[$q['type']] = ($counts[$q['type']] ?? 0) + 1;
                $answer = self::answer($q);
                switch ($q['type']) {
                    case 'fb-note':
                        preg_match('/string (\d) .* at fret (\d+)\?/', $q['prompt'], $m);
                        $pc = (self::OPEN[(int) $m[1]] + (int) $m[2]) % 12;
                        $first = explode(' / ', self::ascii($answer))[0];
                        $this->assertSame($pc, self::pc($first), $q['prompt']);
                        $this->assertSame(isset($names[$pc]), !str_contains($answer, '/'), 'naturals have one name, black keys two');
                        break;
                    case 'fb-find':
                        preg_match('/On string (\d) .* at which fret is (\S+) /u', $q['prompt'], $m);
                        $this->assertSame(self::pc($m[2]), (self::OPEN[(int) $m[1]] + (int) substr($answer, 5)) % 12, $q['prompt']);
                        break;
                    case 'fb-octave':
                        preg_match('/at (string \d, fret \d+)/', $q['prompt'], $m);
                        $this->assertSame($spot($m[1]) + 12, $spot($answer), $q['prompt']);
                        foreach (self::wrong($q) as $w) {
                            $this->assertNotSame($spot($m[1]) + 12, $spot($w), 'a wrong answer is not also the octave');
                        }
                        break;
                    case 'fb-interval':
                        preg_match('/From (string \d, fret \d+) up to (string \d, fret \d+)/', $q['prompt'], $m);
                        $this->assertSame($intervals[$spot($m[2]) - $spot($m[1])], $answer, $q['prompt']);
                        break;
                    case 'caged-root':
                        preg_match('/^For (\S+) major, the ([CAGED]) shape has its root on string (\d)/u', $q['prompt'], $m);
                        $this->assertSame(self::pc($m[1]), (self::OPEN[(int) $m[3]] + (int) substr($answer, 5)) % 12, $q['prompt']);
                        $this->assertSame(['C' => 5, 'A' => 5, 'G' => 6, 'E' => 6, 'D' => 4][$m[2]], (int) $m[3]);
                        break;
                    case 'caged-order':
                        preg_match('/after the ([CAGED]) shape/', $q['prompt'], $m);
                        $this->assertSame(['C' => 'A', 'A' => 'G', 'G' => 'E', 'E' => 'D', 'D' => 'C'][$m[1]] . ' shape', $answer);
                        break;
                    case 'inv-which':
                        preg_match('/^(.+) \(low to high\) is ([A-G][♭♯]*)/u', $q['prompt'], $m);
                        $bass = explode(' ', self::ascii($m[1]))[0];
                        // Distance in letters from the root to the bass: 0 root, 2 third, 4 fifth, 6 seventh.
                        $steps = (strpos(self::LETTERS, $bass[0]) - strpos(self::LETTERS, self::ascii($m[2])[0]) + 7) % 7;
                        $this->assertSame([0 => 'Root position', 2 => 'First inversion', 4 => 'Second inversion', 6 => 'Third inversion'][$steps], $answer, $q['prompt']);
                        break;
                    case 'arp-fret':
                        preg_match('/On string (\d) .* where is the (\S+) of ([A-G][♭♯]*)/u', $q['prompt'], $m);
                        $this->assertSame(self::pc(self::spellOne($m[3], $m[2])), (self::OPEN[(int) $m[1]] + (int) substr($answer, 5)) % 12, $q['prompt']);
                        break;
                }
            }
        }
        foreach (['fb-note', 'fb-find', 'fb-octave', 'fb-interval', 'caged-root', 'caged-order', 'inv-which', 'arp-fret'] as $t) {
            $this->assertGreaterThan(15, $counts[$t] ?? 0, $t);
        }
    }

    public function testEarAnswersMatchWhatIsPlayed(): void
    {
        $semitoneOf = [];
        foreach (\App\Modules\Practice\EarQuiz::INTERVALS as [$s, $name]) {
            $semitoneOf[$name] = $s;
        }
        $qualities = [];
        foreach (\App\Modules\Practice\EarQuiz::QUALITIES as $code) {
            $qualities[\App\Modules\Practice\EarQuiz::qualityName($code)] = array_map(static fn (string $t): int => self::token($t)[0], explode(' ', self::chordTypes()[$code]['formula']));
        }
        foreach (self::questions('ear-intervals') as $q) {
            $this->assertSame($semitoneOf[self::answer($q)], abs($q['audio']['notes'][1] - $q['audio']['notes'][0]));
            $this->assertSame(str_contains($q['prompt'], 'falling'), $q['audio']['notes'][1] < $q['audio']['notes'][0]);
        }
        foreach (self::questions('ear-chord-quality') as $q) {
            $root = $q['audio']['notes'][0];
            $this->assertSame($qualities[self::answer($q)], array_map(static fn (int $n): int => $n - $root, $q['audio']['notes']));
            $this->assertSame('chord_quality', $q['ear']['type']);
        }
        foreach (self::questions('ear-melody-notes') as $q) {
            preg_match('/^(\S+) /u', self::answer($q), $m);
            $this->assertSame(self::token($m[1])[0] % 12, ($q['audio']['note'] - $q['audio']['notes'][0]) % 12, $q['prompt']);
        }
        $progs = SeedReader::progressions();
        $byName = [];
        foreach ($progs as $p) {
            $byName[$p['name']] = $p;
        }
        foreach (self::questions('ear-progressions') as $q) {
            $p = $byName[self::answer($q)];
            $this->assertCount(count($p['steps']), $q['audio']['chords']);
            $first = $q['audio']['chords'][0]['bass'];
            foreach ($p['steps'] as $i => $st) {
                $c = $q['audio']['chords'][$i];
                // Each bass note sits at the step's degree above the first chord's root (the first step is the tonic or degree 2/3/4).
                $this->assertSame(
                    ((self::token($st['deg'])[0] - self::token($p['steps'][0]['deg'])[0]) % 12 + 12) % 12,
                    (($c['bass'] - $first) % 12 + 12) % 12,
                    $p['code']
                );
                $this->assertSame(
                    array_slice(array_map(static fn (string $t): int => self::token($t)[0], array_slice(explode(' ', self::chordTypes()[$st['q']]['formula']), 1)), 0, 4),
                    array_map(static fn (int $n): int => $n - $c['bass'] - 12, $c['upper'])
                );
            }
        }
    }
}
