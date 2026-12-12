<?php
/** @var array<int,array{level:int,label:string,count:int,x:string,width:string}> $levels */
$summary = [];
foreach ($levels as $lv) {
    $summary[] = $lv['label'] . ' ' . $lv['count'];
}
?>
<svg class="levelbar" viewBox="0 0 100 3" width="100%" height="8" preserveAspectRatio="none" role="img"
     aria-label="<?= e('Skill levels: ' . implode(', ', $summary)) ?>">
<?php foreach ($levels as $lv): ?>
<?php if ($lv['count'] > 0): ?>
  <rect class="lv<?= e($lv['level']) ?>" x="<?= e($lv['x']) ?>" y="0" width="<?= e($lv['width']) ?>" height="3"/>
<?php endif; ?>
<?php endforeach; ?>
</svg>
<ul class="legend">
<?php foreach ($levels as $lv): ?>
  <li><span class="swatch lv<?= e($lv['level']) ?>" aria-hidden="true"></span><?= e($lv['label']) ?> <strong><?= e($lv['count']) ?></strong></li>
<?php endforeach; ?>
</ul>
