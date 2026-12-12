<?php /** @var array<int,array{token:string,role:string,title?:string}> $chips */ ?>
<ul class="chips" aria-label="Formula">
<?php foreach ($chips as $c): ?>
  <li class="chip role-<?= e($c['role']) ?>"<?= isset($c['title']) ? ' title="' . e($c['title']) . '"' : '' ?>><?= e($c['token']) ?></li>
<?php endforeach; ?>
</ul>
