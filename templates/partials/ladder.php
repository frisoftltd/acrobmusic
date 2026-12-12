<?php /** @var array<int,array{level:int,label:string,rule:string,state:string}> $ladder @var string $note */ ?>
<ol class="ladder">
<?php foreach ($ladder as $step): ?>
  <li class="step <?= e($step['state']) ?> lv<?= e($step['level']) ?>"<?= $step['state'] === 'current' ? ' aria-current="step"' : '' ?>>
    <span class="step-num"><?= e($step['level']) ?></span>
    <span class="step-body">
      <strong><?= e($step['label']) ?><?php if ($step['state'] === 'current'): ?> <span class="here">You are here</span><?php endif; ?></strong>
      <span class="muted"><?= e($step['rule']) ?></span>
    </span>
  </li>
<?php endforeach; ?>
</ol>
<p class="muted small"><?= e($note) ?></p>
