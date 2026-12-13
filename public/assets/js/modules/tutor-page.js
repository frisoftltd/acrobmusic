// The tutor page: runs the tutor's reply step by step (each step is one request; the server sends the
// conversation to the API once and runs any tools it asked for), shows what it is doing, then reloads
// the page to show the answer. Without this script the Continue button runs the whole reply at once.

const box = document.getElementById('tutor-status');
const csrf = document.querySelector('input[name="_csrf"]')?.value ?? '';

function scrollToLatest() {
  const latest = document.getElementById('latest');
  if (latest && location.hash === '#latest') latest.scrollIntoView({ block: 'start' });
}

async function runReply() {
  const line = box.querySelector('.status-line');
  box.classList.add('js', 'busy');
  line.textContent = 'The tutor is thinking…';
  for (let i = 0; i < 25; i++) {
    let r;
    try {
      const res = await fetch(box.dataset.step, {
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
      line.textContent = 'Done. Loading the answer…';
      location.replace(`${location.pathname}?t=${Date.now()}#latest`);
      return;
    }
    if (r.state === 'error') {
      box.classList.remove('busy');
      box.classList.add('failed');
      line.textContent = (r.error || 'Something went wrong.') + ' Your conversation is saved.';
      return;
    }
    const tools = (r.tools || []).join(', ');
    line.textContent = tools ? `Checking: ${tools}…` : 'The tutor is thinking…';
  }
  box.classList.remove('busy');
  box.classList.add('failed');
  line.textContent = 'The tutor is taking too long. Press Continue to keep going.';
}

for (const form of document.querySelectorAll('form.ask, .starters form')) {
  form.addEventListener('submit', () => {
    // After the browser has read the pressed button's value: a disabled button is not sent.
    window.setTimeout(() => { for (const b of form.querySelectorAll('button')) b.disabled = true; }, 0);
  });
}

scrollToLatest();
if (box && box.dataset.auto === '1') runReply();
