<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Lessons\Catalog;
use App\Theory\Harmony;
use InvalidArgumentException;

/**
 * Reads a learner's message for the built-in coach and decides which tools to run. It recognises
 * chord symbols, note lists, scales and modes, named or written-out progressions, keys, and questions
 * about progress, practice, recent sessions and lessons. It never guesses theory: anything it cannot
 * read exactly is left for the help answer.
 */
final class CoachParser
{
    private const NOTE = '[A-G](?:bb|b|##|#)?';

    /** Named progressions (lower case) => curated progression code. Longest are matched first. */
    private const PROGRESSIONS = [
        'ii-v-i' => 'major-ii-v-i', 'ii v i' => 'major-ii-v-i', '2-5-1' => 'major-ii-v-i', '2 5 1' => 'major-ii-v-i', 'two five one' => 'major-ii-v-i', 'two-five-one' => 'major-ii-v-i',
        'minor ii-v-i' => 'minor-ii-v-i', 'minor ii v i' => 'minor-ii-v-i', 'minor 2-5-1' => 'minor-ii-v-i', 'minor two five one' => 'minor-ii-v-i', 'ii-v-i minor' => 'minor-ii-v-i',
        'i-vi-ii-v' => 'i-vi-ii-v', '1-6-2-5' => 'i-vi-ii-v', 'turnaround' => 'i-vi-ii-v',
        'iii-vi-ii-v' => 'iii-vi-ii-v', '3-6-2-5' => 'iii-vi-ii-v',
        'tritone substitution' => 'ii-subv-i', 'tritone sub' => 'ii-subv-i',
        'i-iv-v' => 'i-iv-v', '1-4-5' => 'i-iv-v', 'one four five' => 'i-iv-v',
        'i-v-vi-iv' => 'pop-i-v-vi-iv', '1-5-6-4' => 'pop-i-v-vi-iv', 'pop progression' => 'pop-i-v-vi-iv', 'axis progression' => 'pop-i-v-vi-iv',
        '12-bar blues' => 'blues-12-bar', '12 bar blues' => 'blues-12-bar', 'twelve bar blues' => 'blues-12-bar', 'twelve-bar blues' => 'blues-12-bar', 'blues progression' => 'blues-12-bar', 'blues changes' => 'blues-12-bar',
        'minor blues' => 'blues-minor',
        'montuno' => 'latin-montuno-i-iv-v-iv', 'i-iv-v-iv' => 'latin-montuno-i-iv-v-iv',
        'andalusian' => 'andalusian',
        'dorian vamp' => 'dorian-vamp', 'mixolydian vamp' => 'mixolydian-vamp',
        'ii9-v13-imaj9' => 'rnb-ii9-v13-imaj9', 'ii9 v13 imaj9' => 'rnb-ii9-v13-imaj9',
    ];

    /** Extra names for scales (lower case) => scale code, on top of the names in the reference data. */
    private const SCALES = [
        'major scale' => 'major', 'ionian' => 'major', 'minor scale' => 'aeolian', 'natural minor' => 'aeolian', 'aeolian' => 'aeolian',
        'pentatonic minor' => 'minor_pentatonic', 'minor pent' => 'minor_pentatonic', 'pentatonic major' => 'major_pentatonic', 'major pent' => 'major_pentatonic',
        'blues scale' => 'minor_blues', 'minor blues scale' => 'minor_blues', 'major blues scale' => 'major_blues',
        'super locrian' => 'altered', 'altered scale' => 'altered', 'whole-tone' => 'whole_tone', 'whole tone' => 'whole_tone',
        'half-whole' => 'dim_half_whole', 'half whole' => 'dim_half_whole', 'whole-half' => 'dim_whole_half', 'whole half' => 'dim_whole_half',
        'diminished scale' => 'dim_half_whole', 'spanish phrygian' => 'phrygian_dominant',
    ];

    private const PROGRESS = '/\b(progress|how am i doing|how\'?s my|how is my|performance|analy[sz]e|analysis|stats|statistics|weak(ness|nesses|est)?|strength|consisten\w*|report|my results|my data|improv(ed|ing|ement)|getting better|am i improving|overview|summary of my)\b/';
    private const ADVICE = '/\b(what should i|what do i|what to (practi[cs]e|work on|study|learn)|work on next|practi[cs]e next|next step|next lesson|today\'?s (plan|session)|what next|where (should|do) i (start|go)|recommend|suggest|plan for (today|this week)|focus on)\b/';
    private const RECENT = '/\b((last|latest|recent|previous|this) (practice )?(session|sessions|practice)|how did (i|it|this|that) go|how did i do|what did i (practi[cs]e|log))\b/';
    private const LESSON = '/\b(lessons?|teach me|tutorial|course|where can i learn|is there a lesson)\b/';
    private const IDENTIFY = '/\b(what chord|which chord|name (of )?(this|the|that) chord|what is this chord|identify|what do (these|the) notes (make|form|spell)|notes make|chord (is|are) (these|this|that))\b/';
    private const SOLO = '/\b(scales?|play over|solo over|solo on|improvi[sz]e|soloing|what (do|can|should) i play|which notes)\b/';
    /** A question about the page it was asked from: "what do I do in this step?", "what is this lesson about?". */
    private const HERE = '/\\b(this|the|today\'?s|current|my) (session|step|block|lesson|exercise|page|one)\\b|\\bwhat (do|should|am) i (do|doing|play|practi[cs]e|supposed to do)( now| here| first| next| today)?\\s*\\??$|\\bwhat is (this|it) about\\b|\\bhow did (it|this|that) go\\b|^\\s*(explain( it| this)?|summari[sz]e( it| this)?|help( me)?|what now|where do i start|i don\'?t understand|i am lost|i\'?m lost)[\\s?!.]*$/';
    private const THANKS = '/^(thanks?( you)?|thank you( so much)?|ok(ay)?|great|cool|nice|got it|perfect|awesome|merci|hello|hi|hey)[\s!.,]*$/i';

    private const MINOR = ['min', 'm7', 'm6', 'm9', 'm11', 'mMaj7', 'madd9'];
    private const DOMINANT = ['7', '9', '11', '13', '7b9', '7#9', '7alt', '7#5', '7b5', '7#11', '7sus4'];

    public function __construct(private readonly Catalog $catalog)
    {
    }

    /**
     * @param array<int,array{name:string,input:array<string,mixed>}> $previous the theory calls of the last answer, for "and in F?"
     * @param string|null $context "lesson" or "practice_session" when the conversation was started from one
     * @param int|null $sessionId the practice session the conversation was started from
     * @return array{intent:string,calls:array<int,array{name:string,input:array<string,mixed>}>,notes:string[]}
     */
    public function read(string $text, array $previous = [], ?string $context = null, ?int $sessionId = null): array
    {
        $t = trim(str_replace(['♭', '♯', '–', '—', '’', 'Δ'], ['b', '#', '-', '-', "'", 'maj'], $text));
        $lower = mb_strtolower($t);
        $notes = [];

        if (preg_match(self::THANKS, $t) === 1) {
            return ['intent' => 'thanks', 'calls' => [], 'notes' => []];
        }

        // Questions about the learner come first: they mention no chords or scales.
        $key = $this->key($t);
        $chords = $this->chords($key !== null ? str_replace($key['text'], ' ', $t) : $t);
        $progression = $this->progression($lower);
        $scales = $this->scales($t, $key);
        $theory = $chords !== [] || $progression !== null || $scales !== [];

        // Asked from a practice session or a lesson about that page: answer about it.
        if (!$theory && $context !== null && preg_match(self::HERE, $lower) === 1 && !CoachWriter::explains($t)) {
            if ($context === 'practice_session' && $sessionId !== null) {
                return ['intent' => 'session', 'calls' => [self::call('practice_session', ['session_id' => $sessionId])], 'notes' => []];
            }
            if ($context === 'lesson') {
                return ['intent' => 'thislesson', 'calls' => [self::call('find_lessons')], 'notes' => []];
            }
        }

        if (!$theory && preg_match(self::PROGRESS, $lower) === 1) {
            return ['intent' => 'progress', 'calls' => [self::call('practice_analysis'), self::call('learner_profile')], 'notes' => []];
        }
        if (!$theory && (preg_match(self::RECENT, $lower) === 1 || ($context === 'practice_session' && preg_match('/\b(this session|how did|went|go)\b/', $lower) === 1))) {
            return ['intent' => 'recent', 'calls' => [self::call('recent_practice', ['limit' => 3])], 'notes' => []];
        }
        // How to practise: efficiency, routine, speed, plateaus, motivation, timing, fretboard, technique...
        // An idea the glossary explains ("what is a guide tone?") needs a clear practice phrase to count as a practice question.
        // "How do I practise slides?" is about slides: explained, with practice tips and lessons (intent other).
        $topics = PracticeMethod::topics($t, CoachWriter::explains($t) ? 2 : 1);
        if (!$theory && preg_match(self::LESSON, $lower) !== 1 && $topics !== [] && !(CoachWriter::explains($t) && $topics === ['efficiency'])) {
            return ['intent' => 'method', 'calls' => [self::call('practice_analysis'), self::call('learner_profile')], 'notes' => []];
        }
        if (!$theory && preg_match(self::ADVICE, $lower) === 1) {
            return ['intent' => 'advice', 'calls' => [self::call('practice_analysis'), self::call('learner_profile')], 'notes' => []];
        }

        // "And in F?" after a theory answer: the same question in another key.
        if (!$theory && $previous !== [] && preg_match('/^(and|what about|how about|now|same|also)?\s*(in|for|on)?\s*(the key of\s+)?(' . self::NOTE . ')\s*(major|minor|m)?\s*(instead|please)?\s*\??$/i', $t, $m) === 1) {
            return ['intent' => 'transpose', 'calls' => self::transpose($previous, $m[4], strtolower($m[5] ?? '')), 'notes' => []];
        }

        // Notes to name: "what chord is C E G Bb".
        $bare = $this->bareNotes($t);
        if (count($bare) >= 2 && (preg_match(self::IDENTIFY, $lower) === 1 || $this->onlyNotes($t))) {
            $input = ['notes' => array_values(array_slice($bare, 0, 8))];
            if (preg_match('/\b(?:bass|over|with)\s+(?:an?\s+)?(' . self::NOTE . ')\s+(?:in the bass|bass)\b|\bbass\s+(?:note\s+)?(?:is\s+)?(' . self::NOTE . ')\b/', $t, $b) === 1) {
                $input['bass'] = $b[1] !== '' ? $b[1] : $b[2];
            }
            return ['intent' => 'identify', 'calls' => [self::call('identify_chord', $input)], 'notes' => []];
        }

        if ($progression !== null) {
            $code = $progression;
            if ($code === 'major-ii-v-i' && (($key['tonality'] ?? '') === 'minor' || str_contains($lower, 'minor'))) {
                $code = 'minor-ii-v-i';
            }
            $p = $this->catalog->progressions[$code] ?? null;
            if ($p !== null) {
                $tonality = $p['tonality'] === 'minor' || ($p['tonality'] === 'modal' && str_starts_with($code, 'dorian')) ? 'minor' : 'major';
                $root = $key['root'] ?? ($p['tonality'] === 'blues' || $tonality === 'minor' ? 'A' : 'C');
                if ($key === null) {
                    $notes[] = "in {$root}; add \"in Bb\" (or any key) to your question for another key";
                }
                return ['intent' => 'progression', 'calls' => [self::call('analyze_progression', ['key' => $root, 'tonality' => $tonality, 'progression' => $code])], 'notes' => $notes];
            }
        }

        if (count($chords) >= 2) {
            [$home, $why] = self::guessTonic($chords);
            $root = $key['root'] ?? $home['root'];
            $tonality = $key['tonality'] ?? (in_array($home['code'], self::MINOR, true) ? 'minor' : 'major');
            if ($key === null) {
                $notes[] = "read in {$root} {$tonality} ({$why}); add \"in G\" (or any key) to your question to choose the key";
            }
            return ['intent' => 'progression', 'calls' => [self::call('analyze_progression', [
                'key' => $root, 'tonality' => $tonality, 'chords' => array_map(static fn (array $c): string => $c['symbol'], array_slice($chords, 0, 16)),
            ])], 'notes' => $notes];
        }

        if ($scales !== []) {
            $calls = [];
            $root = $scales[0]['root'] ?? ($chords[0]['root'] ?? ($key['root'] ?? null));
            if ($root === null) {
                $root = 'A';
                $notes[] = 'shown from A; add a root note ("D dorian") for another one';
            }
            foreach (array_slice($scales, 0, 3) as $s) {
                $calls[] = self::call('scale_notes', ['root' => $s['root'] ?? $root, 'scale' => $s['code']]);
            }
            if (count($chords) === 1) {
                array_unshift($calls, self::call('chord_notes', ['root' => $chords[0]['root'], 'chord' => $chords[0]['code']]));
            }
            return ['intent' => count($calls) > 1 && count($scales) > 1 ? 'compare' : 'scale', 'calls' => $calls, 'notes' => $notes];
        }

        if (count($chords) === 1) {
            $c = $chords[0];
            return ['intent' => preg_match(self::SOLO, $lower) === 1 ? 'solo' : 'chord', 'calls' => [self::call('chord_notes', ['root' => $c['root'], 'chord' => $c['code']])], 'notes' => []];
        }

        // A key alone ("what notes are in E minor?") is its scale.
        if ($key !== null && preg_match('/\b(notes?|scale|key)\b/', $lower) === 1) {
            return ['intent' => 'scale', 'calls' => [self::call('scale_notes', ['root' => $key['root'], 'scale' => $key['tonality'] === 'minor' ? 'aeolian' : 'major'])], 'notes' => []];
        }

        if (preg_match('/^\s*(?:the\s+)?(' . self::NOTE . ')\s+(major|minor)(?:\s+(?:scale|key))?\s*\??$/i', $t, $m) === 1) {
            return ['intent' => 'scale', 'calls' => [self::call('scale_notes', ['root' => $m[1], 'scale' => strtolower($m[2]) === 'minor' ? 'aeolian' : 'major'])], 'notes' => []];
        }
        if (preg_match(self::LESSON, $lower) === 1) {
            return ['intent' => 'lessons', 'calls' => [self::call('find_lessons')], 'notes' => []];
        }
        // A general question about practising or learning ("how do I get better?") gets practice advice with the learner's data.
        if (PracticeMethod::isGeneral($t) && !CoachWriter::explains($t)) {
            return ['intent' => 'method', 'calls' => [self::call('practice_analysis'), self::call('learner_profile')], 'notes' => []];
        }
        // Anything else: look for lessons and explanations that match its words.
        return ['intent' => 'other', 'calls' => [self::call('find_lessons')], 'notes' => []];
    }

    /**
     * A key named in the text: "in Bb", "in E minor", "in Am", "key of G".
     *
     * @return array{root:string,tonality:string,text:string}|null
     */
    public function key(string $t): ?array
    {
        if (preg_match('/\b(?:in|key of)\s+(' . self::NOTE . ')(?:\s+(major|minor)\b|(m)(?![A-Za-z0-9(#+]))?(?![A-Za-z0-9(#+°ø-])/', $t, $m) !== 1) {
            return null;
        }
        $minor = strtolower($m[2] ?? '') === 'minor' || ($m[3] ?? '') === 'm';
        return ['root' => $m[1], 'tonality' => $minor ? 'minor' : 'major', 'text' => $m[0]];
    }

    /**
     * Chord symbols in the text, in order. A bare note ("C") counts as a major chord only next to other
     * chords in a written progression, never on its own.
     *
     * @return array<int,array{root:string,code:string,symbol:string}>
     */
    public function chords(string $t): array
    {
        // Spoken qualities: "C minor 7", "G dominant seventh", "F# half diminished".
        $spoken = [
            '/\b(' . self::NOTE . ')\s+(?:minor|min)\s*(?:7|7th|seventh)\b/' => 'm7',
            '/\b(' . self::NOTE . ')\s+(?:major|maj)\s*(?:7|7th|seventh)\b/' => 'maj7',
            '/\b(' . self::NOTE . ')\s+dominant(?:\s*(?:7|7th|seventh))?\b/' => '7',
            '/\b(' . self::NOTE . ')\s+half[- ]diminished\b/' => 'm7b5',
            '/\b(' . self::NOTE . ')\s+diminished\s*(?:7|7th|seventh)\b/' => 'dim7',
            '/\b(' . self::NOTE . ')\s+(?:minor|min)\s+(?:chord|triad)\b/' => 'min',
            '/\b(' . self::NOTE . ')\s+(?:major|maj)\s+(?:chord|triad)\b/' => 'maj',
            '/\b(' . self::NOTE . ')\s+diminished\s+(?:chord|triad)\b/' => 'dim',
            '/\b(' . self::NOTE . ')\s+augmented\s+(?:chord|triad)\b/' => 'aug',
        ];
        foreach ($spoken as $re => $code) {
            if (preg_match($re, $t, $m) === 1 && isset($this->catalog->chords[$code])) {
                return [['root' => $m[1], 'code' => $code, 'symbol' => $m[1] . str_replace(['(', ')'], '', (string) $this->catalog->chords[$code]['symbol'])]];
            }
        }

        $tokens = preg_split('/[\s,|;]+/', $t) ?: [];
        $out = [];
        $bareCount = 0;
        foreach ($tokens as $i => $raw) {
            $tok = trim($raw, " \t\"'?!.:;");
            if ($tok === '' || preg_match('/^' . self::NOTE . '/', $tok) !== 1) {
                continue;
            }
            if ($tok === 'Am' && strtolower(trim($tokens[$i + 1] ?? '', '?!.,')) === 'i') {
                continue; // "Am I ...?"
            }
            $parts = [$tok];
            if (str_contains($tok, '-')) {
                $split = array_values(array_filter(explode('-', $tok), static fn (string $s): bool => $s !== ''));
                if (count($split) > 1 && array_filter($split, fn (string $s): bool => $this->parse($s) === null) === []) {
                    $parts = $split;
                }
            }
            foreach ($parts as $p) {
                $c = $this->parse($p);
                if ($c !== null) {
                    $c['bare'] = preg_match('/^' . self::NOTE . '$/', $p) === 1;
                    $bareCount += $c['bare'] ? 1 : 0;
                    $out[] = $c;
                }
            }
        }
        $qualified = count($out) - $bareCount;
        if ($qualified === 0) {
            return [];
        }
        if ($qualified < 2 && count($out) < 3) {
            // "A dorian over Dm7": a lone note next to one chord is not part of a progression.
            $out = array_values(array_filter($out, static fn (array $c): bool => !$c['bare']));
        }
        return array_map(static fn (array $c): array => ['root' => $c['root'], 'code' => $c['code'], 'symbol' => $c['symbol']], $out);
    }

    /** @return array{root:string,code:string,symbol:string}|null */
    private function parse(string $symbol): ?array
    {
        try {
            $c = ChordSymbol::parse($symbol, $this->catalog);
        } catch (InvalidArgumentException) {
            return null;
        }
        return ['root' => $c['root'], 'code' => $c['code'], 'symbol' => $c['root'] . str_replace(['(', ')'], '', $c['symbol'])];
    }

    /** Single note names (no chord quality) in the text, in order, without repeats. @return string[] */
    private function bareNotes(string $t): array
    {
        preg_match_all('/(?<![A-Za-z#])(' . self::NOTE . ')(?![A-Za-z0-9#(+°ø-])/', $t, $m);
        $notes = [];
        foreach ($m[1] as $n) {
            if (!in_array($n, $notes, true)) {
                $notes[] = $n;
            }
        }
        return $notes;
    }

    /** True when the message is little more than a list of notes. */
    private function onlyNotes(string $t): bool
    {
        $rest = preg_replace('/(?<![A-Za-z#])' . self::NOTE . '(?![A-Za-z0-9#])/', '', $t);
        return trim((string) preg_replace('/[\s,\-?!.:]+/', '', (string) $rest)) === '';
    }

    /** The named progression in the text, or null. */
    private function progression(string $lower): ?string
    {
        $names = self::PROGRESSIONS;
        foreach ($this->catalog->progressions as $code => $p) {
            $names[mb_strtolower((string) $p['name'])] = $code;
        }
        uksort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($names as $name => $code) {
            if (isset($this->catalog->progressions[$code]) && preg_match('/(?<![a-z0-9-])' . preg_quote($name, '/') . '(?![a-z0-9-])(?!\s*scale)/', $lower) === 1) {
                return $code;
            }
        }
        return null;
    }

    /**
     * Scales named in the text with the root written before them ("A dorian") or after ("dorian in A").
     *
     * @param array{root:string,tonality:string,text:string}|null $key
     * @return array<int,array{code:string,root:?string}>
     */
    private function scales(string $t, ?array $key): array
    {
        $names = self::SCALES;
        foreach ($this->catalog->scales as $code => $s) {
            $name = mb_strtolower((string) $s['name']);
            $names[trim((string) preg_replace('/\s*\(.*\)$/', '', $name))] = $code;
            if (preg_match('/\((.+)\)/', $name, $m) === 1) {
                $names[$m[1]] = $code;
            }
            $names[str_replace('_', ' ', (string) $code)] = $code;
        }
        // Words that are scales only together with "scale" or a root, never alone.
        unset($names['major'], $names['minor'], $names['blues'], $names['minor blues'], $names['diminished'], $names['altered']);
        $names['altered scale'] = 'altered';
        uksort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        $text = $key !== null && preg_match('/\b(scale|mode)\b/i', $t) !== 1 ? str_replace($key['text'], ' ', $t) : $t;
        $found = [];
        $taken = [];
        foreach ($names as $name => $code) {
            if (!isset($this->catalog->scales[$code])) {
                continue;
            }
            $re = '/(?:(?<root>' . self::NOTE . ')\s+)?(?<![a-z0-9-])(?<name>' . preg_quote($name, '/') . ')(?![a-z0-9-])(?:(?:\s+(?:scale|mode))?\s+(?:in|on|from|starting on)\s+(?<after>' . self::NOTE . ')\b)?/i';
            if (preg_match_all($re, $text, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }
            foreach ($ms as $m) {
                $at = $m['name'][1];
                foreach ($taken as [$from, $to]) {
                    if ($at >= $from && $at < $to) {
                        continue 2;
                    }
                }
                $root = ($m['root'][0] ?? '') !== '' && preg_match('/^' . self::NOTE . '$/', $m['root'][0]) === 1 ? $m['root'][0] : (($m['after'][0] ?? '') !== '' ? $m['after'][0] : null);
                $taken[] = [$at, $at + strlen($m['name'][0])];
                $found[$at] = ['code' => $code, 'root' => $root];
            }
        }
        // "C major scale", "A minor scale": the bare words with "scale" and a root.
        if (preg_match_all('/(' . self::NOTE . ')\s+(major|minor)\s+scale\b/i', $text, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach ($ms as $m) {
                $found[$m[2][1]] = ['code' => strtolower($m[2][0]) === 'minor' ? 'aeolian' : 'major', 'root' => $m[1][0]];
            }
        }
        ksort($found);
        $out = [];
        foreach ($found as $f) {
            if (!in_array($f, $out, true)) {
                $out[] = $f;
            }
        }
        return $out;
    }

    /**
     * @param array<int,array{name:string,input:array<string,mixed>}> $previous
     * @return array<int,array{name:string,input:array<string,mixed>}>
     */
    private static function transpose(array $previous, string $root, string $quality): array
    {
        $out = [];
        foreach ($previous as $c) {
            $in = $c['input'];
            if ($c['name'] === 'analyze_progression') {
                $in['key'] = $root;
                if ($quality !== '') {
                    $in['tonality'] = $quality === 'major' ? 'major' : 'minor';
                }
                if (isset($in['chords'])) {
                    // Chord symbols are fixed notes: move them by the distance between the keys.
                    $in['chords'] = self::moveChords($in['chords'], (string) $c['input']['key'], $root);
                }
            } elseif (in_array($c['name'], ['chord_notes', 'scale_notes'], true)) {
                $in['root'] = $root;
            } else {
                continue;
            }
            $out[] = ['name' => $c['name'], 'input' => $in];
        }
        return $out;
    }

    /**
     * The likely home chord of a written progression: the last chord when a dominant a 5th above
     * resolves to it (Dm7 G7 Cmaj7 is in C), otherwise the first chord.
     *
     * @param array<int,array{root:string,code:string,symbol:string}> $chords
     * @return array{0:array{root:string,code:string,symbol:string},1:string}
     */
    private static function guessTonic(array $chords): array
    {
        $last = $chords[count($chords) - 1];
        $prev = $chords[count($chords) - 2];
        try {
            if (in_array($prev['code'], self::DOMINANT, true) && !in_array($last['code'], self::DOMINANT, true) && TheoryTools::degreeToken($last['root'], $prev['root']) === '5') {
                return [$last, 'the last chord, which its dominant resolves to'];
            }
        } catch (\Throwable) {
        }
        return [$chords[0], 'the key of the first chord'];
    }

    /**
     * Moves chord symbols from one key to another by scale degree, so the spelling follows the new key
     * (Dm7 G7 Cmaj7 in C becomes Gm7 C7 Fmaj7 in F).
     *
     * @param mixed[] $chords
     * @return string[]
     */
    private static function moveChords(array $chords, string $from, string $to): array
    {
        $out = [];
        foreach ($chords as $sym) {
            if (!is_string($sym) || preg_match('/^(' . self::NOTE . ')(.*)$/', $sym, $m) !== 1) {
                return array_values(array_filter($chords, 'is_string'));
            }
            try {
                $out[] = Harmony::degreeNote($to, TheoryTools::degreeToken($from, $m[1])) . $m[2];
            } catch (\Throwable) {
                return array_values(array_filter($chords, 'is_string'));
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $input @return array{name:string,input:array<string,mixed>} */
    private static function call(string $name, array $input = []): array
    {
        return ['name' => $name, 'input' => $input];
    }
}
