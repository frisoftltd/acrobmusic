<?php
/** @var array<string,mixed> $d @var array<int,array{heading:string,html:string}> $sections @var array $widgets @var array $tuning @var string $suggestedPath @var string $csrfField */
$reasons = $d['draft_reasons'] === null ? [] : array_values(array_filter(explode("\n", (string) $d['draft_reasons']), static fn (string $r): bool => $r !== '' && $r !== 'Marked status: draft'));
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/tutor">Tutor</a></li>
    <li><a href="/tutor/drafts">Draft lessons</a></li>
    <li aria-current="page"><?= e($d['title']) ?></li>
  </ol>
</nav>
<section class="card">
  <p class="eyebrow">Draft by the AI tutor · <?= e($d['track_name']) ?> · level <?= e($d['level']) ?></p>
  <h1><?= e($d['title']) ?></h1>
<?php if ($d['summary'] !== null): ?>
  <p class="muted"><?= e($d['summary']) ?></p>
<?php endif; ?>
  <p class="flash">This lesson has not been reviewed. Its diagrams passed the theory engine's checks; read the text critically and play everything before you trust it.<?= $d['conversation_id'] !== null ? ' <a href="/tutor/c/' . e($d['conversation_id']) . '">Back to the conversation</a>.' : '' ?></p>
<?php if ($reasons !== []): ?>
  <p class="muted small">Even after review it would import as a draft because: <?= e(implode('; ', $reasons)) ?>.</p>
<?php endif; ?>
</section>

<?php foreach ($sections as $s): ?>
<section class="card lesson-section">
  <h2><?= e($s['heading']) ?></h2>
  <div class="prose">
<?= $s['html'] ?>
  </div>
</section>
<?php endforeach; ?>

<section class="card">
  <h2>Make it a real lesson</h2>
  <p class="muted">After you have checked and played it: save the file below as <code><?= e($suggestedPath) ?></code>, commit and push it, then run <code>php bin/import-content.php</code> on the server. It then goes through the normal lesson import.</p>
  <details>
    <summary>The lesson file</summary>
    <textarea class="source" rows="18" readonly aria-label="Lesson file"><?= e($d['source_md']) ?></textarea>
  </details>
  <form method="post" action="/tutor/drafts/<?= e($d['id']) ?>/delete">
    <?= $csrfField ?>
    <button type="submit" class="linkish">Delete this draft</button>
  </form>
</section>

<script type="application/json" id="lesson-data"><?= json_encode(['widgets' => $widgets, 'tuning' => $tuning], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
