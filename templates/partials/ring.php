<?php
/** @var int $pct 0 to 100 */
$pct = max(0, min(100, (int) $pct));
?>
<svg class="ring" viewBox="0 0 40 40" width="80" height="80" role="img" aria-label="Mastery <?= e($pct) ?> percent">
  <circle class="ring-track" cx="20" cy="20" r="15.9155" fill="none" stroke-width="3.6"/>
  <circle class="ring-fill" cx="20" cy="20" r="15.9155" fill="none" stroke-width="3.6" stroke-linecap="round"
          stroke-dasharray="<?= e($pct) ?> 100" transform="rotate(-90 20 20)"/>
  <text class="ring-text" x="20" y="20.5" text-anchor="middle" dominant-baseline="middle"><?= e($pct) ?>%</text>
</svg>
