<?php
/** @var array<string,mixed> $p Pillar page model from LibraryService @var callable $partial */
?>
<nav class="crumbs" aria-label="Breadcrumb">
  <ol>
    <li><a href="/dashboard">Dashboard</a></li>
    <li aria-current="page"><?= e($p['pillar']['name']) ?></li>
  </ol>
</nav>

<section class="card pillar-head">
  <div class="ph-text">
    <h1><?= e($p['pillar']['name']) ?></h1>
    <p class="muted">Priority <?= e($p['pillar']['priority']) ?> · <?= e($p['skillTotal']) ?> <?= $p['skillTotal'] === 1 ? 'skill' : 'skills' ?></p>
    <?= $partial('levelbar', ['levels' => $p['levels']]) ?>
  </div>
  <?= $partial('ring', ['pct' => $p['ringPercent']]) ?>
</section>

<?php if ($p['emptyMessage'] !== null): ?>
<section class="card"><p class="empty"><?= e($p['emptyMessage']) ?></p></section>
<?php endif; ?>

<?php foreach ($p['groups'] as $g): ?>
<section class="group" id="<?= e($g['kind']) ?>" aria-labelledby="h-<?= e($g['kind']) ?>">
  <h2 id="h-<?= e($g['kind']) ?>"><?= e($g['heading']) ?></h2>
  <ul class="skill-list">
<?php foreach ($g['skills'] as $s): ?>
    <li>
      <a class="card skill-row" href="<?= e($s['href']) ?>">
        <span class="sr-main">
          <span class="sr-name"><?= e($s['name']) ?></span>
<?php if ($s['chips'] !== []): ?>
          <?= $partial('chips', ['chips' => $s['chips']]) ?>
<?php endif; ?>
        </span>
        <?= $partial('pill', ['level' => $s['level'], 'label' => $s['levelLabel']]) ?>
      </a>
    </li>
<?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
