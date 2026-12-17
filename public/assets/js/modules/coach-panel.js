// The coach panel on lesson and practice session pages (build step 8d). Asks the coach about the page
// without leaving it: docked on the right on wide screens, behind a floating button on narrow ones.
// Replies run step by step through the same endpoint as the coach page, then the panel shows the answer
// (with its diagrams, drawn by lesson-page.js) in place.

const panel = document.getElementById('coach-panel');
if (panel) setup(panel);

function setup(panel) {
  const fab = document.querySelector('.coach-fab');
  const form = panel.querySelector('.coach-ask');
  const box = form.querySelector('textarea');
  const send = form.querySelector('button[type="submit"]');
  const body = panel.querySelector('.coach-body');
  const empty = panel.querySelector('.coach-empty');
  const turns = panel.querySelector('.coach-turns');
  const status = panel.querySelector('.coach-status');
  const newBtn = panel.querySelector('.coach-new');
  const full = panel.querySelector('.coach-full');
  const starters = panel.querySelector('.coach-starters');
  const csrf = form.querySelector('input[name="_csrf"]')?.value ?? '';
  const context = panel.dataset.context;
  const ref = panel.dataset.ref;
  const STORE = 'gm.coach.v1';
  const wide = window.matchMedia('(min-width: 72rem)');
  const phone = window.matchMedia('(max-width: 39.99rem)');
  let conversation = null;
  let busy = false;
  let loaded = false;

  const closedByUser = () => { try { return JSON.parse(localStorage.getItem(STORE) ?? '{}').closed === true; } catch { return false; } };
  const remember = (closed) => { try { localStorage.setItem(STORE, JSON.stringify({ closed })); } catch { /* not kept */ } };

  // ---------- open and close ----------

  function layout() {
    const open = !panel.hidden;
    document.body.classList.toggle('coach-docked', open && wide.matches);
    document.body.classList.toggle('coach-sheet', open && phone.matches);
    fab.hidden = open;
    fab.setAttribute('aria-expanded', String(open));
  }

  function open(focus) {
    panel.hidden = false;
    layout();
    if (!loaded) load();
    refreshStepStarter();
    if (focus) box.focus({ preventScroll: true });
  }

  function close() {
    panel.hidden = true;
    layout();
    remember(true);
    fab.focus({ preventScroll: true });
  }

  fab.addEventListener('click', () => { remember(false); open(true); });
  panel.querySelector('.coach-close').addEventListener('click', close);
  panel.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !wide.matches) close(); });
  for (const a of document.querySelectorAll('a.coach-link')) {
    a.addEventListener('click', (e) => { e.preventDefault(); remember(false); open(true); });
  }
  wide.addEventListener('change', layout);
  phone.addEventListener('change', layout);

  // ---------- starters ----------

  // On a practice session, the first suggestion follows the step on screen.
  function currentStep() {
    const h = [...document.querySelectorAll('section.block')].find((s) => !s.hidden)?.querySelector('h2');
    return h ? h.textContent.trim() : null;
  }
  function lowerFirst(s) { return /^[A-Z][a-z]/.test(s) ? s[0].toLowerCase() + s.slice(1) : s; }
  function refreshStepStarter() {
    if (context !== 'practice_session') return;
    const step = currentStep();
    let li = starters.querySelector('li.step-starter');
    if (!step) { li?.remove(); return; }
    if (!li) {
      li = document.createElement('li');
      li.className = 'step-starter';
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'coach-starter';
      li.append(b);
      starters.prepend(li);
    }
    li.firstChild.textContent = `How do I practise ${lowerFirst(step)}?`;
  }
  const log = document.getElementById('log');
  if (log) new MutationObserver(refreshStepStarter).observe(log, { subtree: true, attributes: true, attributeFilter: ['hidden'] });
  starters.addEventListener('click', (e) => {
    const b = e.target.closest('.coach-starter');
    if (b) ask(b.textContent.trim());
  });

  // ---------- the conversation ----------

  function setStatus(text, cls = '') {
    status.textContent = text;
    status.className = `coach-status small ${cls}`.trim();
  }

  function showConversation(on) {
    empty.hidden = on;
    newBtn.hidden = !on;
    full.hidden = !on;
  }

  async function load() {
    loaded = true;
    const q = new URLSearchParams({ context, ref });
    if (conversation !== null) q.set('c', String(conversation));
    let r;
    try {
      const res = await fetch(`/tutor/panel?${q}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      r = await res.json();
    } catch {
      setStatus('Could not reach the server.', 'failed');
      return;
    }
    if (r.error) { setStatus(r.error, 'failed'); return; }
    conversation = r.conversation;
    turns.innerHTML = r.html;
    showConversation(conversation !== null && turns.children.length > 0);
    if (r.href) full.href = r.href;
    document.dispatchEvent(new CustomEvent('gm:widgets', { detail: { root: turns, widgets: r.widgets } }));
    const latest = turns.querySelector('[data-latest]');
    if (latest) body.scrollTop = latest.offsetTop - body.offsetTop - 8;
    if (r.pending && conversation !== null) await runReply(`/tutor/c/${conversation}/step`);
  }

  async function runReply(stepUrl) {
    busy = true;
    send.disabled = true;
    setStatus('The coach is thinking…', 'busy');
    try {
      for (let i = 0; i < 25; i++) {
        let r;
        try {
          const res = await fetch(stepUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ _csrf: csrf }),
            credentials: 'same-origin',
          });
          r = await res.json();
        } catch {
          r = { state: 'error', error: 'The connection to the server was lost.' };
        }
        if (r.state === 'done') {
          setStatus('');
          busy = false;
          await load();
          return;
        }
        if (r.state === 'error') {
          setStatus(`${r.error || 'Something went wrong.'} Your question is saved.`, 'failed');
          return;
        }
        const tools = (r.tools || []).join(', ');
        setStatus(tools ? `${tools}…` : 'The coach is thinking…', 'busy');
      }
      setStatus('The coach is taking too long. Open the full page to continue.', 'failed');
    } finally {
      busy = false;
      send.disabled = false;
    }
  }

  async function ask(text) {
    text = text.trim();
    if (!text || busy) return;
    busy = true;
    send.disabled = true;
    // Show the question at once; the real turn replaces it when the answer is loaded.
    const li = document.createElement('li');
    li.className = 'turn';
    li.innerHTML = '<div class="bubble me"><p class="who">You</p><p></p></div>';
    li.querySelector('p:last-child').textContent = text;
    turns.append(li);
    showConversation(true);
    body.scrollTop = body.scrollHeight;
    box.value = '';
    const data = new URLSearchParams({ _csrf: csrf, message: text, context, ref });
    if (conversation !== null) data.set('conversation', String(conversation));
    let r;
    try {
      const res = await fetch('/tutor/panel/ask', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
        body: data,
        credentials: 'same-origin',
      });
      r = await res.json();
    } catch {
      r = { error: 'The connection to the server was lost.' };
    }
    busy = false;
    send.disabled = false;
    if (r.error) {
      li.remove();
      box.value = text;
      if (turns.children.length === 0) showConversation(false);
      setStatus(r.error, 'failed');
      return;
    }
    conversation = r.conversation;
    await runReply(r.step);
  }

  form.addEventListener('submit', (e) => { e.preventDefault(); ask(box.value); });
  box.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); ask(box.value); }
  });
  newBtn.addEventListener('click', () => {
    conversation = null;
    turns.innerHTML = '';
    showConversation(false);
    setStatus('');
    refreshStepStarter();
    box.focus({ preventScroll: true });
  });

  // ---------- start ----------

  showConversation(false);
  if (wide.matches && !closedByUser()) open(false);
  else layout();
}
