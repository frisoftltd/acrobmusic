<?php
/** @var array<string,mixed> $x Page model from TutorService::page @var ?array $context @var ?array $flash @var string $csrfField */
$conv = $x['conversation'];
$u = $x['usage'];
$starters = $x['local'] ? [
    'How am I doing? Analyse my practice.',
    'What should I work on next?',
    'How do I target guide tones over a ii-V-I in Bb?',
    'When should I use Dorian and when Aeolian over a minor chord?',
] : [
    'What should I work on in my next practice session, given where I am?',
    'How do I target guide tones when I solo over a ii-V-I in Bb?',
    'When should I use Dorian and when Aeolian over a minor chord?',
    'Give me three melodic ideas for a slow 12-bar blues in A.',
];
?>
<div class="tutor">
<aside class="tutor-side card" aria-label="Conversations">
  <p><a class="button primary-outline" href="/tutor">New conversation</a></p>
<?php if ($x['conversations'] !== []): ?>
  <h2 class="small-h">Conversations</h2>
  <ul class="conv-list">
<?php foreach ($x['conversations'] as $c): ?>
    <li><a href="<?= e($c['href']) ?>"<?= $c['current'] ? ' aria-current="page"' : '' ?>><?= e($c['title']) ?></a></li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
<?php if (!$x['local'] || $x['drafts'] > 0): ?>
  <p class="small"><a href="/tutor/drafts">Draft lessons</a><?= $x['drafts'] > 0 ? ' <span class="muted">(' . e($x['drafts']) . ')</span>' : '' ?></p>
<?php endif; ?>
<?php if ($x['local']): ?>
  <p class="small muted">Runs on this server from your own data. No outside AI, no cost.</p>
<?php else: ?>
  <div class="usage small" aria-label="Tutor spending this month">
    <p class="muted">This month: about $<?= e(number_format($u['spent'], 2)) ?> of the $<?= e(number_format($u['budget'], 2)) ?> budget</p>
    <progress class="usage-bar<?= $u['percent'] >= 80 ? ' high' : '' ?>" max="100" value="<?= (int) $u['percent'] ?>"><?= (int) $u['percent'] ?>%</progress>
  </div>
<?php endif; ?>
</aside>

<section class="tutor-main" aria-labelledby="h-tutor">
<?php if ($conv === null): ?>
  <div class="card">
<?php if ($x['local']): ?>
    <p class="eyebrow">Your coach</p>
    <h1 id="h-tutor">Ask your coach</h1>
    <p class="muted">The coach answers from the app itself: the theory engine spells every chord, scale and progression, and your own practice logs, results, ear-training answers and skill levels drive its analysis and suggestions. Nothing is sent outside this server.</p>
<?php else: ?>
    <p class="eyebrow">AI tutor</p>
    <h1 id="h-tutor">Ask your tutor</h1>
    <p class="muted">The tutor knows your skill levels, lessons and practice plan, and checks every note name, chord spelling and scale choice with the app's own theory engine before it answers. It can draw fretboards, chord shapes and playable phrases, and write draft lessons for you to review.</p>
<?php endif; ?>
  </div>
<?php else: ?>
  <div class="card conv-head">
    <h1 id="h-tutor"><?= e($conv['title']) ?></h1>
    <form method="post" action="/tutor/c/<?= e($conv['id']) ?>/delete" class="inline">
      <?= $csrfField ?>
      <button type="submit" class="linkish small">Delete this conversation</button>
    </form>
  </div>
<?php endif; ?>

<?php if (!$x['configured']): ?>
  <p class="flash flash-error" role="status">The tutor is not set up yet: the server's .env file has no ANTHROPIC_API_KEY. Your messages are kept, and the tutor answers them once the key is added.</p>
<?php endif; ?>
<?php if ($flash !== null): ?>
  <p class="flash <?= $flash['ok'] ? 'flash-done' : 'flash-error' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

<?php if ($conv !== null): ?>
  <ol class="turns">
<?php foreach ($x['turns'] as $i => $t): ?>
    <li class="turn"<?= $i === count($x['turns']) - 1 ? ' id="latest"' : '' ?>>
      <div class="bubble me"><p class="who">You</p><p><?= nl2br(e($t['learner'])) ?></p></div>
<?php if ($t['parts'] !== [] || $t['tools'] !== []): ?>
      <div class="bubble tutor-says">
        <p class="who"><?= $x['local'] ? 'Coach' : 'Tutor' ?></p>
        <div class="prose">
<?= implode("\n", $t['parts']) ?>
        </div>
<?php if ($t['tools'] !== []): ?>
        <details class="tools small">
          <summary>How the <?= $x['local'] ? 'coach' : 'tutor' ?> checked (<?= e(count($t['tools'])) ?>)</summary>
          <ul>
<?php foreach ($t['tools'] as $label): ?>
            <li><?= e($label) ?></li>
<?php endforeach; ?>
          </ul>
        </details>
<?php endif; ?>
      </div>
<?php endif; ?>
    </li>
<?php endforeach; ?>
  </ol>

<?php if ($x['pending']): ?>
  <div class="card working" id="tutor-status" data-step="/tutor/c/<?= e($conv['id']) ?>/step"<?= $x['configured'] ? ' data-auto="1"' : '' ?>>
    <p class="status-line" role="status" aria-live="polite">The tutor has not finished this reply.</p>
    <form method="post" action="/tutor/c/<?= e($conv['id']) ?>/run" class="continue">
      <?= $csrfField ?>
      <button type="submit" class="button">Continue</button>
    </form>
  </div>
<?php else: ?>
  <form method="post" action="/tutor/c/<?= e($conv['id']) ?>/send" class="card ask" id="ask">
    <?= $csrfField ?>
    <label for="message" class="sr-only">Your message</label>
    <textarea id="message" name="message" rows="3" maxlength="8000" required placeholder="Reply to the <?= $x['local'] ? 'coach' : 'tutor' ?>"></textarea>
    <p><button type="submit" class="button primary">Send</button></p>
  </form>
<?php endif; ?>
<?php else: ?>
  <form method="post" action="/tutor/new" class="card ask" id="ask">
    <?= $csrfField ?>
<?php if ($context !== null): ?>
    <input type="hidden" name="context" value="<?= e($context['type']) ?>">
    <input type="hidden" name="ref" value="<?= e($context['ref']) ?>">
    <p class="context-note"><?= e($context['label']) ?></p>
<?php endif; ?>
    <label for="message">What would you like to work on?</label>
    <textarea id="message" name="message" rows="4" maxlength="8000" required></textarea>
    <p><button type="submit" class="button primary">Ask the <?= $x['local'] ? 'coach' : 'tutor' ?></button></p>
  </form>
<?php if ($context === null): ?>
  <div class="card starters">
    <h2 class="small-h">Or start with one of these</h2>
    <form method="post" action="/tutor/new">
      <?= $csrfField ?>
      <ul>
<?php foreach ($starters as $s): ?>
        <li><button type="submit" name="message" value="<?= e($s) ?>" class="starter"><?= e($s) ?></button></li>
<?php endforeach; ?>
      </ul>
    </form>
  </div>
<?php endif; ?>
<?php endif; ?>
</section>
</div>

<script type="application/json" id="lesson-data"><?= json_encode(['widgets' => $x['widgets'], 'tuning' => $x['tuning']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
