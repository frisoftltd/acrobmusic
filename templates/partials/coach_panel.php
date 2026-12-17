<?php
/**
 * The coach panel (build step 8d): ask the built-in coach about this lesson or practice session without
 * leaving the page. coach-panel.js shows it docked on the right on wide screens and behind a floating
 * button on narrow ones; without the script it stays hidden and the page's "Ask the coach" link opens
 * the full coach page instead.
 *
 * @var string $type lesson | practice_session @var string $ref lesson slug or session id @var string $label
 * @var string[] $starters @var string $csrfField
 */
?>
<button type="button" class="coach-fab" aria-controls="coach-panel" aria-expanded="false" hidden>
  <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.5 4v-4h0A1.5 1.5 0 0 1 4 14.5z"/></svg>
  <span>Ask the coach</span>
</button>
<aside id="coach-panel" class="coach-panel" aria-labelledby="coach-h" data-context="<?= e($type) ?>" data-ref="<?= e($ref) ?>" hidden>
  <div class="coach-top">
    <div>
      <h2 id="coach-h">Coach</h2>
      <p class="coach-about"><?= e($label) ?></p>
    </div>
    <div class="coach-tools">
      <button type="button" class="linkish coach-new" hidden>New chat</button>
      <a class="coach-full" href="/tutor" hidden>Full page</a>
      <button type="button" class="coach-close" aria-label="Close the coach">
        <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>
      </button>
    </div>
  </div>
  <div class="coach-body">
    <div class="coach-empty">
      <p class="muted small">Ask anything while you play: a technique, a chord or scale, or what to do next. Answers come from the app and your own practice data; nothing leaves the server.</p>
      <ul class="coach-starters">
<?php foreach ($starters as $s): ?>
        <li><button type="button" class="coach-starter"><?= e($s) ?></button></li>
<?php endforeach; ?>
      </ul>
    </div>
    <ol class="turns coach-turns"></ol>
  </div>
  <p class="coach-status small" role="status" aria-live="polite"></p>
  <form class="coach-ask" method="post" action="/tutor/new">
    <?= $csrfField ?>
    <input type="hidden" name="context" value="<?= e($type) ?>">
    <input type="hidden" name="ref" value="<?= e($ref) ?>">
    <label for="coach-message" class="sr-only">Your question for the coach</label>
    <textarea id="coach-message" name="message" rows="2" maxlength="8000" required placeholder="Ask the coach"></textarea>
    <button type="submit" class="button primary">Send</button>
  </form>
</aside>
