<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use InvalidArgumentException;

/**
 * One lesson file from content/: front matter between "---" lines, then the eight sections as
 * "## " headings in this order: Concept, Theory, Fretboard, Practical exercise, Musical application,
 * Backing track, Challenge, Self-assessment.
 *
 * parse() never throws. It returns the lesson with two lists:
 *  - errors: the file cannot be imported at all (bad front matter, unknown skill or track, a widget that
 *    fails its theory check, sections out of order). The importer then writes nothing.
 *  - draftReasons: the file imports, but stays a draft (a section is missing or empty, the fretboard
 *    section has no diagram, the backing-track section has no backing track, fewer than three
 *    self-assessment statements). Only lessons with no draft reasons are published.
 */
final class LessonFile
{
    /** kind => heading, in lesson order. Kinds are the lesson_sections.kind values. */
    public const SECTIONS = [
        'concept' => 'Concept',
        'theory' => 'Theory',
        'diagram' => 'Fretboard',
        'exercise' => 'Practical exercise',
        'application' => 'Musical application',
        'backing_track' => 'Backing track',
        'challenge' => 'Challenge',
        'self_assessment' => 'Self-assessment',
    ];
    private const ALIASES = [
        'concept' => 'concept', 'theory' => 'theory',
        'fretboard' => 'diagram', 'fretboard diagram' => 'diagram', 'diagram' => 'diagram',
        'practical exercise' => 'exercise', 'exercise' => 'exercise', 'exercises' => 'exercise',
        'musical application' => 'application', 'application' => 'application',
        'backing track' => 'backing_track', 'backing-track exercise' => 'backing_track', 'backing track exercise' => 'backing_track',
        'challenge' => 'challenge',
        'self-assessment' => 'self_assessment', 'self assessment' => 'self_assessment',
    ];
    private const KEYS = ['slug', 'title', 'track', 'level', 'minutes', 'order', 'summary', 'teaches', 'practises', 'requires', 'status'];
    public const MIN_CHECKS = 3;

    /**
     * @param array<string,array<string,mixed>> $tracks known tracks by code
     * @return array{meta:array<string,mixed>,sections:array<string,string>,errors:string[],draftReasons:string[],widgets:int}
     */
    public static function parse(string $src, Catalog $catalog, array $tracks): array
    {
        $errors = [];
        $draft = [];
        $meta = [];
        $sections = [];
        $src = str_replace("\r\n", "\n", $src);
        if (str_starts_with($src, "\u{FEFF}")) {
            $src = substr($src, 3);
        }
        if (preg_match('/^---\n(.*?)\n---\n(.*)$/s', $src, $m) !== 1) {
            return ['meta' => [], 'sections' => [], 'errors' => ['The file must start with front matter between two "---" lines'], 'draftReasons' => [], 'widgets' => 0];
        }
        [$meta, $metaErrors] = self::frontMatter($m[1], $catalog, $tracks);
        $errors = array_merge($errors, $metaErrors);

        // Sections
        $parts = preg_split('/^## +(.+?)\s*$/m', $m[2], -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        if (trim((string) array_shift($parts)) !== '') {
            $errors[] = 'There is text before the first "## " section heading';
        }
        $order = array_keys(self::SECTIONS);
        $last = -1;
        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            $heading = trim($parts[$i]);
            $kind = self::ALIASES[strtolower($heading)] ?? null;
            if ($kind === null) {
                $errors[] = "Unknown section \"## {$heading}\"; the sections are: " . implode(', ', self::SECTIONS);
                continue;
            }
            if (isset($sections[$kind])) {
                $errors[] = "Section \"{$heading}\" appears twice";
                continue;
            }
            $pos = (int) array_search($kind, $order, true);
            if ($pos < $last) {
                $errors[] = "Section \"{$heading}\" is out of order; the order is: " . implode(', ', self::SECTIONS);
            }
            $last = max($last, $pos);
            $sections[$kind] = trim($parts[$i + 1]);
        }

        $widgets = 0;
        foreach ($sections as $kind => $body) {
            $label = self::SECTIONS[$kind];
            foreach (Markdown::brokenWidgets($body) as $bad) {
                $errors[] = "{$label}: cannot read the widget tag {$bad} (it must be alone on its line, like [[fretboard root=A scale=major]])";
            }
            foreach (Markdown::widgets($body) as $w) {
                $widgets++;
                try {
                    Widgets::build($w['name'], $w['attrs'], $catalog);
                } catch (InvalidArgumentException $e) {
                    $errors[] = "{$label}: [[{$w['name']}]] " . $e->getMessage();
                }
            }
        }

        foreach (self::SECTIONS as $kind => $label) {
            if (!isset($sections[$kind])) {
                $draft[] = "Missing section: {$label}";
            } elseif ($sections[$kind] === '') {
                $draft[] = "Empty section: {$label}";
            }
        }
        $names = static fn (string $kind): array => array_column(Markdown::widgets($sections[$kind] ?? ''), 'name');
        if (isset($sections['diagram']) && array_intersect($names('diagram'), ['fretboard', 'chord']) === []) {
            $draft[] = 'The Fretboard section needs a [[fretboard]] or [[chord]] diagram';
        }
        if (isset($sections['backing_track']) && !in_array('backing', $names('backing_track'), true)) {
            $draft[] = 'The Backing track section needs a [[backing]] track';
        }
        if (isset($sections['self_assessment']) && count(Markdown::checklist($sections['self_assessment'])) < self::MIN_CHECKS) {
            $draft[] = 'The Self-assessment section needs at least ' . self::MIN_CHECKS . ' "- [ ] I can ..." statements';
        }
        if (($meta['status'] ?? 'published') === 'draft') {
            $draft[] = 'Marked status: draft';
        }
        return ['meta' => $meta, 'sections' => $sections, 'errors' => $errors, 'draftReasons' => $draft, 'widgets' => $widgets];
    }

    /**
     * @param array<string,array<string,mixed>> $tracks
     * @return array{0:array<string,mixed>,1:string[]}
     */
    private static function frontMatter(string $src, Catalog $catalog, array $tracks): array
    {
        $raw = [];
        $errors = [];
        foreach (explode("\n", $src) as $n => $line) {
            if (trim($line) === '' || str_starts_with(trim($line), '#')) {
                continue;
            }
            if (preg_match('/^([a-z]+):\s*(.*)$/', $line, $m) !== 1) {
                $errors[] = 'Front matter line ' . ($n + 1) . " is not \"key: value\": {$line}";
                continue;
            }
            if (!in_array($m[1], self::KEYS, true)) {
                $errors[] = "Unknown front matter key \"{$m[1]}\"; the keys are: " . implode(', ', self::KEYS);
                continue;
            }
            $raw[$m[1]] = trim($m[2]);
        }
        $list = static fn (string $key): array => isset($raw[$key]) && $raw[$key] !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $raw[$key])), static fn (string $s): bool => $s !== ''))
            : [];
        $meta = [
            'slug' => $raw['slug'] ?? '',
            'title' => $raw['title'] ?? '',
            'track' => $raw['track'] ?? '',
            'level' => (int) ($raw['level'] ?? 0),
            'minutes' => (int) ($raw['minutes'] ?? 20),
            'order' => (int) ($raw['order'] ?? 0),
            'summary' => $raw['summary'] ?? null,
            'teaches' => $list('teaches'),
            'practises' => $list('practises'),
            'requires' => $list('requires'),
            'status' => $raw['status'] ?? 'published',
        ];
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $meta['slug']) !== 1 || strlen($meta['slug']) > 120) {
            $errors[] = 'slug must be lowercase words joined by hyphens (got "' . $meta['slug'] . '")';
        }
        if ($meta['title'] === '' || mb_strlen($meta['title']) > 200) {
            $errors[] = 'title is required (at most 200 characters)';
        }
        if (!isset($tracks[$meta['track']])) {
            $errors[] = 'track "' . $meta['track'] . '" is not in content/tracks.json';
        }
        if ($meta['level'] < 1 || $meta['level'] > 6 || preg_match('/^\d$/D', (string) ($raw['level'] ?? '')) !== 1) {
            $errors[] = 'level must be 1 to 6';
        }
        if ($meta['minutes'] < 5 || $meta['minutes'] > 240) {
            $errors[] = 'minutes must be 5 to 240';
        }
        if ($meta['summary'] !== null && mb_strlen($meta['summary']) > 500) {
            $errors[] = 'summary is longer than 500 characters';
        }
        if (!in_array($meta['status'], ['published', 'draft'], true)) {
            $errors[] = 'status must be published or draft';
        }
        if ($meta['teaches'] === []) {
            $errors[] = 'teaches must name at least one skill';
        }
        foreach (['teaches', 'practises'] as $key) {
            foreach ($meta[$key] as $code) {
                if (!isset($catalog->skills[$code])) {
                    $errors[] = "{$key}: unknown skill \"{$code}\"";
                }
            }
        }
        if (array_intersect($meta['teaches'], $meta['practises']) !== []) {
            $errors[] = 'A skill cannot be in both teaches and practises';
        }
        return [$meta, $errors];
    }
}
