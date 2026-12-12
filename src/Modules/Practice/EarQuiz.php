<?php

declare(strict_types=1);

namespace App\Modules\Practice;

/**
 * The two built-in ear quizzes of the review block. The page plays the question and sends the answer;
 * the server checks the answer against the question it was given before saving it to ear_answers.
 */
final class EarQuiz
{
    /** Interval choices: code => [semitones, name]. Played ascending, lower note first. */
    public const INTERVALS = [
        'm2' => [1, 'minor 2nd'], 'M2' => [2, 'major 2nd'], 'm3' => [3, 'minor 3rd'], 'M3' => [4, 'major 3rd'],
        'P4' => [5, 'perfect 4th'], 'TT' => [6, 'tritone'], 'P5' => [7, 'perfect 5th'], 'm6' => [8, 'minor 6th'],
        'M6' => [9, 'major 6th'], 'm7' => [10, 'minor 7th'], 'M7' => [11, 'major 7th'], 'P8' => [12, 'octave'],
    ];

    /** Chord-quality choices (chord type codes), played arpeggiated then together. */
    public const QUALITIES = ['maj', 'min', 'dim', 'aug', 'maj7', 'm7', '7', 'm7b5', 'dim7'];

    /**
     * The quiz model for the page: choices and, for chords, the semitones of each formula.
     *
     * @param array<string,array{code:string,symbol:string,formula:string}> $chordTypes by code
     * @param callable(string):int[] $semitones formula => semitones above the root
     * @return array<string,mixed>
     */
    public static function model(string $type, array $chordTypes, callable $semitones): array
    {
        if ($type === 'interval') {
            $choices = [];
            foreach (self::INTERVALS as $code => [$semi, $name]) {
                $choices[] = ['code' => $code, 'label' => $name, 'semitones' => [0, $semi]];
            }
            return ['type' => 'interval', 'choices' => $choices];
        }
        $choices = [];
        foreach (self::QUALITIES as $code) {
            if (!isset($chordTypes[$code])) {
                continue;
            }
            $choices[] = ['code' => $code, 'label' => self::qualityName($code), 'semitones' => $semitones((string) $chordTypes[$code]['formula'])];
        }
        return ['type' => 'chord_quality', 'choices' => $choices];
    }

    public static function qualityName(string $code): string
    {
        return [
            'maj' => 'major', 'min' => 'minor', 'dim' => 'diminished', 'aug' => 'augmented', 'maj7' => 'major 7',
            'm7' => 'minor 7', '7' => 'dominant 7', 'm7b5' => 'half-diminished (m7♭5)', 'dim7' => 'diminished 7',
        ][$code] ?? $code;
    }

    /**
     * Checks an answer. Returns [exercise_type, item_key, correct] or null when the input is not a valid question.
     *
     * @return array{0:string,1:string,2:bool}|null
     */
    public static function check(string $type, string $asked, string $answer, int $rootMidi): ?array
    {
        if ($rootMidi < 36 || $rootMidi > 84) {
            return null;
        }
        if ($type === 'interval') {
            if (!isset(self::INTERVALS[$asked], self::INTERVALS[$answer])) {
                return null;
            }
            return ['interval', 'interval:' . $asked . ':asc', $asked === $answer];
        }
        if ($type === 'chord_quality') {
            if (!in_array($asked, self::QUALITIES, true) || !in_array($answer, self::QUALITIES, true)) {
                return null;
            }
            return ['chord_quality', 'quality:' . $asked, $asked === $answer];
        }
        return null;
    }
}
