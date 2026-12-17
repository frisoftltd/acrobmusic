<?php
/** @var array<int,array<string,mixed>> $turns from TutorService::panel @var bool $local */
foreach ($turns as $i => $t): ?>
<li class="turn"<?= $i === count($turns) - 1 ? ' data-latest="1"' : '' ?>>
  <div class="bubble me"><p class="who">You</p><p><?= nl2br(e($t['learner'])) ?></p></div>
<?php if ($t['parts'] !== []): ?>
  <div class="bubble tutor-says">
    <p class="who"><?= $local ? 'Coach' : 'Tutor' ?></p>
    <div class="prose">
<?= implode("\n", $t['parts']) ?>
    </div>
  </div>
<?php endif; ?>
</li>
<?php endforeach; ?>
