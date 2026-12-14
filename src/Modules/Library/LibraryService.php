<?php

declare(strict_types=1);

namespace App\Modules\Library;

use App\Modules\Assessments\AssessmentCatalog;
use App\Modules\Fretboard\FretboardService;
use App\Modules\Progressions\ProgressionsService;
use App\Modules\Progress\MasteryLevel;
use App\Modules\Progress\MasteryStats;
use App\Theory\Formula;
use App\Theory\Roman;
use App\Theory\StepPattern;
use RuntimeException;
use UnexpectedValueException;

/**
 * Builds the pillar and skill page models from reference data and the user's levels.
 * Pure PHP: no SQL, no HTML. Everything shown is stored data or derived by the tested Theory helpers.
 */
final class LibraryService
{
    /** Order of the skill groups on a pillar page. */
    public const KIND_ORDER = [
        'improvisation', 'technique', 'chord', 'arpeggio', 'progression', 'scale', 'mode', 'fretboard', 'ear', 'style',
    ];

    public const KIND_HEADINGS = [
        'improvisation' => 'Improvisation', 'technique' => 'Technique', 'chord' => 'Chords', 'arpeggio' => 'Arpeggios',
        'progression' => 'Progressions', 'scale' => 'Scales', 'mode' => 'Modes', 'fretboard' => 'Fretboard',
        'ear' => 'Ear training', 'style' => 'Styles',
    ];

    public const KIND_LABELS = [
        'improvisation' => 'Improvisation', 'technique' => 'Technique', 'chord' => 'Chord', 'arpeggio' => 'Arpeggio',
        'progression' => 'Progression', 'scale' => 'Scale', 'mode' => 'Mode', 'fretboard' => 'Fretboard',
        'ear' => 'Ear training', 'style' => 'Style',
    ];

    public const BEATS_CLASSES = [2 => 'beats-2', 4 => 'beats-4', 8 => 'beats-8', 16 => 'beats-16'];

    public const NO_SKILLS = 'No skills are defined for this pillar yet. Style skills arrive with the style tracks.';
    public const NO_LESSONS = 'No published lesson teaches this skill yet.';
    public const CONCEPT_NOTE = 'Your practice plan schedules this skill when it is due.';

    /** Concept skills that already have a tool on the fretboard page. */
    public const FRETBOARD_TOOLS = [
        'fb-note-names' => ['href' => '/fretboard?drill=1', 'label' => 'Practise with the Find the note drill'],
        'fb-caged' => ['href' => '/fretboard?root=C&shape=scale%3Amajor&position=caged-C', 'label' => 'Explore the five CAGED shapes on the fretboard'],
        'fb-pentatonic-positions' => ['href' => '/fretboard?root=A&shape=scale%3Aminor_pentatonic&position=pent-1', 'label' => 'Explore the five pentatonic positions'],
        'fb-scale-positions' => ['href' => '/fretboard?root=G&shape=scale%3Amajor&position=3nps-1', 'label' => 'Explore major scale positions (CAGED and 3 notes per string)'],
        'fb-triad-inversions' => ['href' => '/fretboard?root=C&shape=chord%3Amaj#voicings', 'label' => 'See triad inversions as chord shapes'],
        'fb-arpeggio-positions' => ['href' => '/fretboard?root=A&shape=chord%3Am7&position=caged-E', 'label' => 'Explore arpeggio positions'],
    ];

    public function __construct(private readonly LibraryRepository $repo)
    {
    }

    public static function pillarHref(string $code): string
    {
        return '/pillars/' . rawurlencode($code);
    }

    public static function skillHref(string $code): string
    {
        return '/skills/' . rawurlencode($code);
    }

    /** @return array<string,mixed>|null null when the pillar code is unknown */
    public function pillarPage(int $userId, string $code): ?array
    {
        $pillar = $this->repo->pillarByCode($code);
        if ($pillar === null) {
            return null;
        }
        $skills = $this->repo->pillarSkills($userId, (int) $pillar['id']);
        $counts = MasteryStats::counts(array_map(static fn (array $s): int => (int) $s['level'], $skills));

        $byKind = [];
        foreach ($skills as $s) {
            $byKind[(string) $s['kind']][] = $s;
        }
        $kinds = array_merge(
            array_values(array_intersect(self::KIND_ORDER, array_keys($byKind))),
            array_values(array_diff(array_keys($byKind), self::KIND_ORDER))
        );

        $groups = [];
        foreach ($kinds as $kind) {
            $rows = $byKind[$kind];
            usort(
                $rows,
                static fn (array $a, array $b): int => [(int) $a['sort_order'], (string) $a['code']] <=> [(int) $b['sort_order'], (string) $b['code']]
            );
            $groups[] = [
                'kind' => $kind,
                'heading' => self::KIND_HEADINGS[$kind] ?? ucfirst($kind),
                'skills' => array_map(fn (array $s): array => $this->skillRow($s), $rows),
            ];
        }

        $total = MasteryStats::total($counts);
        return [
            'pillar' => [
                'code' => (string) $pillar['code'],
                'name' => (string) $pillar['name'],
                'priority' => (int) $pillar['priority'],
            ],
            'skillTotal' => $total,
            'ringPercent' => MasteryStats::ringPercent($counts),
            'levels' => MasteryStats::bar($counts),
            'groups' => $groups,
            'emptyMessage' => $total === 0 ? self::NO_SKILLS : null,
        ];
    }

    /**
     * @param array<string,mixed> $s
     * @return array<string,mixed>
     */
    private function skillRow(array $s): array
    {
        $level = MasteryLevel::from((int) $s['level']);
        $formula = $s['chord_formula'] ?? $s['scale_formula'] ?? null;
        $chips = [];
        if ($formula !== null && $formula !== '') {
            foreach (Formula::describe((string) $formula) as $c) {
                $chips[] = ['token' => $c['token'], 'role' => $c['role'], 'title' => $c['name']];
            }
        }
        return [
            'code' => (string) $s['code'],
            'href' => self::skillHref((string) $s['code']),
            'name' => (string) $s['name'],
            'level' => $level->value,
            'levelLabel' => $level->label(),
            'chips' => $chips,
        ];
    }

    /** @return array<string,mixed>|null null when the skill code is unknown */
    public function skillPage(int $userId, string $code): ?array
    {
        $skill = $this->repo->skillByCode($userId, $code);
        if ($skill === null) {
            return null;
        }
        $level = MasteryLevel::from((int) $skill['level']);
        $kind = (string) $skill['kind'];

        $lessons = array_map(static fn (array $l): array => [
            'title' => (string) $l['title'],
            'href' => isset($l['slug']) ? '/lessons/' . rawurlencode((string) $l['slug']) : null,
            'summary' => $l['summary'] === null ? null : (string) $l['summary'],
            'role' => (string) $l['role'] === 'practises' ? 'Practises this skill' : 'Teaches this skill',
        ], $this->repo->lessonsForSkill((int) $skill['id']));

        if ($skill['chord_type_id'] !== null) {
            $detail = $this->chordDetail((int) $skill['chord_type_id']);
        } elseif ($skill['scale_type_id'] !== null) {
            $detail = $this->scaleDetail((int) $skill['scale_type_id']);
        } elseif ($skill['progression_id'] !== null) {
            $detail = $this->progressionDetail((int) $skill['progression_id']);
        } else {
            $detail = ['type' => 'concept', 'note' => self::CONCEPT_NOTE, 'tool' => self::FRETBOARD_TOOLS[(string) $skill['code']] ?? null];
        }

        return [
            'skill' => [
                'code' => (string) $skill['code'],
                'name' => (string) $skill['name'],
                'kind' => $kind,
                'kindLabel' => self::KIND_LABELS[$kind] ?? ucfirst($kind),
                'level' => $level->value,
                'levelLabel' => $level->label(),
            ],
            'pillar' => [
                'name' => (string) $skill['pillar_name'],
                'href' => self::pillarHref((string) $skill['pillar_code']),
            ],
            'ladder' => MasteryLevel::ladder($level),
            'ladderNote' => MasteryLevel::LADDER_NOTE,
            'lessons' => $lessons,
            'lessonsMessage' => $lessons === [] ? self::NO_LESSONS : null,
            'tests' => array_map(static fn (array $t): array => [
                'label' => AssessmentCatalog::kindLabel($t['kind']),
                'href' => '/tests/' . rawurlencode($t['code']),
                'result' => $t['passes'] > 0 ? 'Passed' . ($t['passes'] > 1 ? ' ' . $t['passes'] . ' times' : '')
                    : ($t['attempts'] > 0 ? 'Best ' . (int) $t['best'] . '% so far' : 'Not taken yet'),
                'passed' => $t['passes'] > 0,
            ], $this->repo->testsForSkill($userId, (int) $skill['id'])),
            'detail' => $detail,
        ];
    }

    /** @return array<string,mixed> */
    private function chordDetail(int $id): array
    {
        $chord = $this->repo->chordType($id);
        if ($chord === null) {
            throw new RuntimeException("Chord type {$id} is missing");
        }
        $essential = array_filter(explode(' ', (string) $chord['essential_tones']), static fn (string $t): bool => $t !== '');
        $chips = array_map(
            static fn (array $c): array => $c + ['essential' => in_array($c['token'], $essential, true)],
            Formula::describe((string) $chord['formula'])
        );
        $scales = array_map(static fn (array $o): array => [
            'name' => (string) $o['name'],
            'href' => self::skillHref('scale-' . $o['code']),
            'firstChoice' => (int) $o['preference'] === 1,
            'context' => (string) $o['context'],
        ], $this->repo->scaleOptionsForChord($id));

        return [
            'type' => 'chord',
            'fretboardHref' => FretboardService::href('chord', (string) $chord['code']),
            'chordName' => (string) $chord['name'],
            'symbol' => (string) $chord['symbol'],
            'family' => ucfirst((string) $chord['family']),
            'chips' => $chips,
            'notes' => $chord['notes'] === null ? null : (string) $chord['notes'],
            'scales' => $scales,
        ];
    }

    /** @return array<string,mixed> */
    private function scaleDetail(int $id): array
    {
        $scale = $this->repo->scaleType($id);
        if ($scale === null) {
            throw new RuntimeException("Scale type {$id} is missing");
        }
        $parentId = $scale['parent_scale_id'] === null ? null : (int) $scale['parent_scale_id'];

        $mode = null;
        $modesHeading = null;
        $modes = [];
        if ($parentId !== null) {
            $mode = [
                'degree' => (int) $scale['mode_degree'],
                'parentName' => (string) $scale['parent_name'],
                'parentHref' => self::skillHref('scale-' . $scale['parent_code']),
            ];
            $modesHeading = 'Other modes of ' . $scale['parent_name'];
            // The parent scale is mode 1 of itself; the stored modes are its other rotations.
            $modes[] = ['name' => (string) $scale['parent_name'], 'degree' => 1, 'href' => $mode['parentHref']];
            $siblings = $this->repo->modesOf($parentId);
        } else {
            $modesHeading = 'Modes of this scale';
            $siblings = $this->repo->modesOf($id);
        }
        foreach ($siblings as $m) {
            if ($m['code'] === $scale['code']) {
                continue;
            }
            $modes[] = [
                'name' => (string) $m['name'],
                'degree' => (int) $m['mode_degree'],
                'href' => self::skillHref('scale-' . $m['code']),
            ];
        }

        $chords = array_map(static fn (array $o): array => [
            'name' => (string) $o['name'],
            'symbol' => (string) $o['symbol'] === '' ? 'maj' : (string) $o['symbol'],
            'href' => self::skillHref('chord-' . $o['code']),
            'firstChoice' => (int) $o['preference'] === 1,
            'context' => (string) $o['context'],
        ], $this->repo->chordOptionsForScale($id));

        return [
            'type' => 'scale',
            'fretboardHref' => FretboardService::href('scale', (string) $scale['code']),
            'scaleName' => (string) $scale['name'],
            'family' => ucfirst(str_replace('_', ' ', (string) $scale['family'])),
            'chips' => Formula::describe((string) $scale['formula']),
            'steps' => StepPattern::names((string) $scale['formula']),
            'mode' => $mode,
            'modesHeading' => $modes === [] ? null : $modesHeading,
            'modes' => $modes,
            'notes' => $scale['notes'] === null ? null : (string) $scale['notes'],
            'chords' => $chords,
        ];
    }

    /** @return array<string,mixed> */
    private function progressionDetail(int $id): array
    {
        $p = $this->repo->progression($id);
        if ($p === null) {
            throw new RuntimeException("Progression {$id} is missing");
        }
        $steps = json_decode((string) $p['steps'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($steps) || $steps === []) {
            throw new UnexpectedValueException("Progression {$p['code']} has no steps");
        }
        $chords = $this->repo->chordTypesByCode(array_map(static fn (array $s): string => (string) $s['q'], $steps));

        $timeline = [];
        $beats = 0;
        foreach ($steps as $i => $s) {
            $q = (string) $s['q'];
            $n = (int) $s['beats'];
            if (!isset(self::BEATS_CLASSES[$n])) {
                throw new UnexpectedValueException("Progression {$p['code']} step {$i} has {$n} beats; the timeline supports 2, 4, 8 and 16");
            }
            if (!isset($chords[$q])) {
                throw new RuntimeException("Progression {$p['code']} uses unknown chord type {$q}");
            }
            $beats += $n;
            $timeline[] = [
                'roman' => Roman::numeral((string) $s['deg'], (string) $chords[$q]['formula']),
                'symbol' => (string) $chords[$q]['symbol'] === '' ? 'maj' : (string) $chords[$q]['symbol'],
                'href' => self::skillHref('chord-' . $q),
                'beats' => $n,
                'class' => self::BEATS_CLASSES[$n],
            ];
        }

        $meter = (string) $p['meter'];
        $length = $meter === '4/4' && $beats % 4 === 0
            ? ($beats / 4) . ($beats === 4 ? ' bar' : ' bars')
            : $beats . ' beats';

        return [
            'type' => 'progression',
            'name' => (string) $p['name'],
            'tonality' => ucfirst((string) $p['tonality']),
            'style' => ucfirst(str_replace('_', ' ', (string) $p['style'])),
            'meter' => $meter,
            'length' => $length,
            'notes' => $p['notes'] === null ? null : (string) $p['notes'],
            'timeline' => $timeline,
            'playHref' => ProgressionsService::href((string) $p['code']),
        ];
    }
}
