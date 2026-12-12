// Draws the neck as SVG. Horizontal (nut on the left, high string on top) on wide screens;
// vertical (nut on top, low string on the left) on phones. Left-handed mirrors either view.
// No inline styles: colours come from CSS classes (see the CSP).

import { inlay } from './model.js';

const NS = 'http://www.w3.org/2000/svg';

const LAYOUT = {
  horizontal: { head: 34, open: 46, fret: 58, side: 20, gap: 40, numbers: 26 },
  vertical: { head: 28, open: 44, fret: 50, side: 22, gap: 48, numbers: 30 },
};

function el(name, attrs = {}, parent = null) {
  const node = document.createElementNS(NS, name);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, String(v));
  if (parent) parent.appendChild(node);
  return node;
}

/**
 * @param {HTMLElement} host element the SVG goes into (its content is replaced)
 * @param {object} o
 * @param {number} o.strings number of strings
 * @param {number} o.maxFret
 * @param {'horizontal'|'vertical'} o.orientation
 * @param {boolean} o.leftHanded
 * @param {string[]} o.stringLabels open-string names, index 0 = string 1
 * @param {Map<string, {label:string, shape:string, cls:string}>} o.marks keyed "string/fret"
 * @param {(string:number, fret:number) => string} o.ariaLabel
 * @param {(string:number, fret:number) => void} o.onActivate
 * @param {string|null} o.focusKey cell that holds the keyboard focus stop
 */
export function renderFretboard(host, o) {
  const L = LAYOUT[o.orientation];
  const n = o.strings;
  const vertical = o.orientation === 'vertical';
  const along = L.head + L.open + o.maxFret * L.fret + 12;            // length along the neck
  const across = 2 * L.side + (n - 1) * L.gap;                        // width across the strings
  const W = vertical ? across + L.numbers : along;
  const H = vertical ? along : across + L.numbers;
  const nutU = L.head + L.open;

  // u runs along the neck from the head, v across it. Map to x/y for the chosen view.
  const vOf = (string) => (vertical ? L.side + (n - string) * L.gap : L.side + (string - 1) * L.gap);
  const xy = (u, v) => {
    if (vertical) {
      const x = o.leftHanded ? across - v : v + L.numbers;
      return [x, u];
    }
    return [o.leftHanded ? W - u : u, v];
  };
  const uOfFret = (fret) => (fret === 0 ? L.head + L.open / 2 : nutU + (fret - 0.5) * L.fret);
  const rect = (u1, v1, u2, v2, attrs, parent) => {
    const [x1, y1] = xy(u1, v1);
    const [x2, y2] = xy(u2, v2);
    return el('rect', { x: Math.min(x1, x2), y: Math.min(y1, y2), width: Math.abs(x2 - x1), height: Math.abs(y2 - y1), ...attrs }, parent);
  };
  const line = (u1, v1, u2, v2, attrs, parent) => {
    const [x1, y1] = xy(u1, v1);
    const [x2, y2] = xy(u2, v2);
    return el('line', { x1, y1, x2, y2, ...attrs }, parent);
  };

  const svg = el('svg', {
    viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: `fb-svg fb-${o.orientation}`,
    role: 'group', 'aria-label': 'Fretboard', 'data-frets': o.maxFret,
  });

  // Fingerboard, inlays, nut, frets, strings
  const vLo = Math.min(vOf(1), vOf(n)) - 14;
  const vHi = Math.max(vOf(1), vOf(n)) + 14;
  rect(nutU, vLo, nutU + o.maxFret * L.fret, vHi, { class: 'fb-wood', rx: 4 }, svg);
  const vMid = (vOf(1) + vOf(n)) / 2;
  for (let f = 1; f <= o.maxFret; f++) {
    const dots = inlay(f);
    const u = nutU + (f - 0.5) * L.fret;
    const spots = dots === 2 ? [vOf(1) + 1.5 * L.gap, vOf(1) + (n - 2.5) * L.gap] : dots === 1 ? [vMid] : [];
    for (const v of spots) {
      const [cx, cy] = xy(u, v);
      el('circle', { cx, cy, r: 6, class: 'fb-inlay' }, svg);
    }
  }
  line(nutU, vLo, nutU, vHi, { class: 'fb-nut', 'stroke-width': 6 }, svg);
  for (let f = 1; f <= o.maxFret; f++) {
    line(nutU + f * L.fret, vLo, nutU + f * L.fret, vHi, { class: 'fb-fret', 'stroke-width': 2 }, svg);
  }
  for (let s = 1; s <= n; s++) {
    line(L.head, vOf(s), nutU + o.maxFret * L.fret, vOf(s), { class: 'fb-string', 'stroke-width': (0.9 + (s - 1) * 0.35).toFixed(2) }, svg);
    const [tx, ty] = xy(L.head / 2, vOf(s));
    const t = el('text', { x: tx, y: ty, class: 'fb-string-label', 'text-anchor': 'middle', 'dominant-baseline': 'central', 'aria-hidden': 'true' }, svg);
    t.textContent = o.stringLabels[s - 1] ?? '';
  }

  // Fret numbers beside the board
  for (let f = 1; f <= o.maxFret; f++) {
    if (inlay(f) === 0 && f !== 1) continue;
    const u = nutU + (f - 0.5) * L.fret;
    let x; let y;
    if (vertical) {
      [, y] = xy(u, 0);
      x = o.leftHanded ? across + L.numbers / 2 : L.numbers / 2;
    } else {
      [x] = xy(u, 0);
      y = across + L.numbers / 2;
    }
    const t = el('text', { x, y, class: 'fb-fretnum', 'text-anchor': 'middle', 'dominant-baseline': 'central', 'aria-hidden': 'true' }, svg);
    t.textContent = String(f);
  }

  // Cells: one focusable target per string and fret, with an optional note marker
  const cells = el('g', { class: 'fb-cells' }, svg);
  for (let s = 1; s <= n; s++) {
    for (let f = 0; f <= o.maxFret; f++) {
      const key = `${s}/${f}`;
      const g = el('g', {
        class: 'fb-cell', role: 'button', tabindex: key === o.focusKey ? 0 : -1,
        'data-key': key, 'aria-label': o.ariaLabel(s, f),
      }, cells);
      const u = uOfFret(f);
      const half = (f === 0 ? L.open : L.fret) / 2;
      rect(u - half + 1, vOf(s) - L.gap / 2 + 1, u + half - 1, vOf(s) + L.gap / 2 - 1, { class: 'fb-hit', rx: 8 }, g);
      const mark = o.marks.get(key);
      if (mark) drawMark(g, xy(u, vOf(s)), mark);
    }
  }

  cells.addEventListener('click', (e) => {
    const g = e.target.closest('.fb-cell');
    if (!g) return;
    const [s, f] = g.dataset.key.split('/').map(Number);
    focusCell(svg, g.dataset.key);
    o.onActivate(s, f);
  });
  cells.addEventListener('keydown', (e) => {
    const g = e.target.closest('.fb-cell');
    if (!g) return;
    const [s, f] = g.dataset.key.split('/').map(Number);
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      o.onActivate(s, f);
      return;
    }
    const next = moveFocus(e.key, s, f, n, o.maxFret, vertical, o.leftHanded);
    if (next) {
      e.preventDefault();
      focusCell(svg, next, true);
    }
  });

  host.replaceChildren(svg);
  return svg;
}

function drawMark(g, [x, y], mark) {
  const m = el('g', { class: `fb-mark fb-${mark.shape} ${mark.cls ?? ''}`, 'aria-hidden': 'true' }, g);
  if (mark.shape === 'square') {
    el('rect', { x: x - 15, y: y - 15, width: 30, height: 30, rx: 7 }, m);
  } else if (mark.shape === 'miss') {
    el('path', { d: `M${x - 9} ${y - 9}L${x + 9} ${y + 9}M${x + 9} ${y - 9}L${x - 9} ${y + 9}`, 'stroke-width': 4, 'stroke-linecap': 'round' }, m);
    return;
  } else {
    el('circle', { cx: x, cy: y, r: mark.shape === 'plain' ? 13 : 15, 'stroke-width': mark.shape === 'ring' ? 3.5 : 1.5 }, m);
  }
  if (mark.label) {
    const t = el('text', { x, y, 'text-anchor': 'middle', 'dominant-baseline': 'central', class: mark.label.length > 2 ? 'fb-label fb-label-long' : 'fb-label' }, m);
    t.textContent = mark.label;
  }
}

/** Arrow keys move in the direction they point on screen. */
export function moveFocus(key, s, f, strings, maxFret, vertical, leftHanded) {
  let ds = 0;
  let df = 0;
  const flip = leftHanded ? -1 : 1;
  if (vertical) {
    if (key === 'ArrowDown') df = 1;
    else if (key === 'ArrowUp') df = -1;
    else if (key === 'ArrowRight') ds = -1 * flip; // towards the high string
    else if (key === 'ArrowLeft') ds = 1 * flip;
  } else {
    if (key === 'ArrowRight') df = flip;
    else if (key === 'ArrowLeft') df = -flip;
    else if (key === 'ArrowDown') ds = 1;
    else if (key === 'ArrowUp') ds = -1;
  }
  if (key === 'Home') return `${s}/0`;
  if (key === 'End') return `${s}/${maxFret}`;
  if (ds === 0 && df === 0) return null;
  const ns = Math.min(strings, Math.max(1, s + ds));
  const nf = Math.min(maxFret, Math.max(0, f + df));
  return `${ns}/${nf}`;
}

function focusCell(svg, key, move = false) {
  for (const c of svg.querySelectorAll('.fb-cell[tabindex="0"]')) c.setAttribute('tabindex', '-1');
  const g = svg.querySelector(`.fb-cell[data-key="${key}"]`);
  if (!g) return;
  g.setAttribute('tabindex', '0');
  if (move) g.focus();
  svg.dispatchEvent(new CustomEvent('fb-focus', { detail: key }));
}
