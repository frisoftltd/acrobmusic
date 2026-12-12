<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use JsonException;
use PDO;
use Throwable;

/**
 * Imports content/ into the database: tracks from content/tracks.json, then every lesson file
 * (content/**\/*.md except README.md and files starting with "_").
 *
 * All or nothing: when any file has an error, nothing is written. Unchanged files (same SHA-256 and
 * status) are skipped. A curriculum lesson whose file has gone is set back to draft, never deleted,
 * so nobody's progress is lost.
 */
final class LessonImporter
{
    /** @var string[] */
    public array $log = [];
    /** @var string[] */
    public array $errors = [];

    public function __construct(private readonly PDO $pdo, private readonly Catalog $catalog, private readonly string $contentDir)
    {
    }

    /** @return bool true when the content is valid (and, unless $dryRun, written) */
    public function run(bool $dryRun = false, bool $force = false): bool
    {
        $tracks = $this->tracks();
        $lessons = [];
        foreach ($this->files() as $rel) {
            $src = (string) file_get_contents($this->contentDir . '/' . $rel);
            $r = LessonFile::parse($src, $this->catalog, $tracks);
            foreach ($r['errors'] as $e) {
                $this->errors[] = "{$rel}: {$e}";
            }
            $r['path'] = 'content/' . $rel;
            $r['hash'] = hash('sha256', $src);
            if ($r['errors'] === []) {
                if (isset($lessons[$r['meta']['slug']])) {
                    $this->errors[] = "{$rel}: slug \"{$r['meta']['slug']}\" is also used by " . $lessons[$r['meta']['slug']]['path'];
                }
                $lessons[$r['meta']['slug']] = $r;
            }
        }
        foreach ($lessons as $slug => $r) {
            foreach ($r['meta']['requires'] as $req) {
                if (!isset($lessons[$req])) {
                    $this->errors[] = "{$r['path']}: requires \"{$req}\", which is not a lesson in content/";
                } elseif ($req === $slug) {
                    $this->errors[] = "{$r['path']}: a lesson cannot require itself";
                }
            }
        }
        if ($this->errors !== []) {
            $this->log[] = 'Nothing was written: fix the errors above and run the import again.';
            return false;
        }
        foreach ($lessons as $r) {
            $state = $r['draftReasons'] === [] ? 'published' : 'draft (' . implode('; ', $r['draftReasons']) . ')';
            $this->log[] = "{$r['path']}: {$r['meta']['slug']}: {$state}, {$r['widgets']} widgets checked";
        }
        if ($dryRun) {
            $this->log[] = 'Dry run: the content is valid; nothing was written.';
            return true;
        }

        $this->pdo->beginTransaction();
        try {
            $trackIds = $this->writeTracks($tracks);
            $ids = [];
            foreach ($lessons as $slug => $r) {
                $ids[$slug] = $this->writeLesson($r, $trackIds[$r['meta']['track']], $force);
            }
            foreach ($lessons as $slug => $r) {
                $this->pdo->prepare('DELETE FROM lesson_prerequisites WHERE lesson_id = ?')->execute([$ids[$slug]]);
                $ins = $this->pdo->prepare('INSERT INTO lesson_prerequisites (lesson_id, requires_lesson_id) VALUES (?, ?)');
                foreach ($r['meta']['requires'] as $req) {
                    $ins->execute([$ids[$slug], $ids[$req]]);
                }
            }
            // Curriculum lessons whose file is gone go back to draft.
            $st = $this->pdo->query("SELECT id, slug FROM lessons WHERE source = 'curriculum' AND status = 'published'");
            foreach ($st !== false ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
                if (!isset($lessons[(string) $row['slug']])) {
                    $this->pdo->prepare("UPDATE lessons SET status = 'draft' WHERE id = ?")->execute([$row['id']]);
                    $this->log[] = "{$row['slug']}: its file is gone, set to draft";
                }
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        $published = count(array_filter($lessons, static fn (array $r): bool => $r['draftReasons'] === []));
        $this->log[] = 'Imported ' . count($lessons) . " lessons ({$published} published) in " . count($tracks) . ' tracks.';
        return true;
    }

    /** @return string[] paths relative to the content folder, sorted */
    private function files(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->contentDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            /** @var \SplFileInfo $file */
            $name = $file->getFilename();
            if ($file->isFile() && str_ends_with($name, '.md') && $name !== 'README.md' && !str_starts_with($name, '_')) {
                $out[] = str_replace('\\', '/', substr($file->getPathname(), strlen($this->contentDir) + 1));
            }
        }
        sort($out);
        return $out;
    }

    /** @return array<string,array<string,mixed>> tracks by code */
    private function tracks(): array
    {
        $file = $this->contentDir . '/tracks.json';
        if (!is_file($file)) {
            $this->errors[] = 'content/tracks.json is missing';
            return [];
        }
        try {
            $rows = json_decode((string) file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->errors[] = 'content/tracks.json: ' . $e->getMessage();
            return [];
        }
        $pillars = $this->pdo->query('SELECT code, id FROM pillars')?->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $i => $t) {
            $code = is_array($t) ? (string) ($t['code'] ?? '') : '';
            if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $code) !== 1 || !isset($pillars[(string) ($t['pillar'] ?? '')]) || trim((string) ($t['name'] ?? '')) === '') {
                $this->errors[] = "content/tracks.json: track {$i} needs a code (lowercase-hyphenated), a known pillar and a name";
                continue;
            }
            $out[$code] = ['code' => $code, 'pillar_id' => (int) $pillars[$t['pillar']], 'name' => (string) $t['name'],
                'description' => isset($t['description']) ? (string) $t['description'] : null, 'sort_order' => (int) ($t['order'] ?? 0)];
        }
        return $out;
    }

    /**
     * @param array<string,array<string,mixed>> $tracks
     * @return array<string,int>
     */
    private function writeTracks(array $tracks): array
    {
        $st = $this->pdo->prepare(
            'INSERT INTO tracks (pillar_id, code, name, description, sort_order) VALUES (:pillar_id, :code, :name, :description, :sort_order)
             ON DUPLICATE KEY UPDATE pillar_id = VALUES(pillar_id), name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order)'
        );
        foreach ($tracks as $t) {
            $st->execute($t);
        }
        return $this->pdo->query('SELECT code, id FROM tracks')?->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    }

    /** @param array<string,mixed> $r a parsed file */
    private function writeLesson(array $r, int|string $trackId, bool $force): int
    {
        $m = $r['meta'];
        $status = $r['draftReasons'] === [] ? 'published' : 'draft';
        $find = $this->pdo->prepare('SELECT id, content_hash, status FROM lessons WHERE slug = ?');
        $find->execute([$m['slug']]);
        $old = $find->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($old !== null && !$force && $old['content_hash'] === $r['hash'] && $old['status'] === $status) {
            $this->log[] = "{$m['slug']}: unchanged";
            return (int) $old['id'];
        }
        $row = [
            'track_id' => $trackId, 'slug' => $m['slug'], 'title' => $m['title'], 'summary' => $m['summary'],
            'level' => $m['level'], 'minutes' => $m['minutes'], 'sort_order' => $m['order'], 'status' => $status,
            'source_path' => $r['path'], 'content_hash' => $r['hash'],
        ];
        if ($old === null) {
            $this->pdo->prepare(
                "INSERT INTO lessons (track_id, slug, title, summary, level, estimated_minutes, sort_order, status, source, source_path, content_hash)
                 VALUES (:track_id, :slug, :title, :summary, :level, :minutes, :sort_order, :status, 'curriculum', :source_path, :content_hash)"
            )->execute($row);
            $id = (int) $this->pdo->lastInsertId();
        } else {
            $id = (int) $old['id'];
            $this->pdo->prepare(
                'UPDATE lessons SET track_id = :track_id, title = :title, summary = :summary, level = :level, estimated_minutes = :minutes,
                        sort_order = :sort_order, status = :status, source_path = :source_path, content_hash = :content_hash
                 WHERE slug = :slug'
            )->execute($row);
        }
        $this->pdo->prepare('DELETE FROM lesson_sections WHERE lesson_id = ?')->execute([$id]);
        $ins = $this->pdo->prepare('INSERT INTO lesson_sections (lesson_id, kind, position, body_md) VALUES (?, ?, ?, ?)');
        $pos = 1;
        foreach (array_keys(LessonFile::SECTIONS) as $kind) {
            if (isset($r['sections'][$kind])) {
                $ins->execute([$id, $kind, $pos, $r['sections'][$kind]]);
            }
            $pos++;
        }
        $this->pdo->prepare('DELETE FROM lesson_skills WHERE lesson_id = ?')->execute([$id]);
        $sk = $this->pdo->prepare('INSERT INTO lesson_skills (lesson_id, skill_id, role) SELECT ?, id, ? FROM skills WHERE code = ?');
        foreach (['teaches', 'practises'] as $role) {
            foreach ($m[$role] as $code) {
                $sk->execute([$id, $role, $code]);
            }
        }
        $this->log[] = "{$m['slug']}: " . ($old === null ? 'added' : 'updated');
        return $id;
    }
}
