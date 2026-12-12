// Draws a chord diagram (a placed voicing from theory/voicing.js) as SVG: strings upright with the
// low string on the left, the nut on top when the shape starts at fret 1, otherwise the starting
// fret written beside the grid. Root = square, other tones = circles in their role colour, finger
// numbers inside, x / o above, interval tokens below. Mirrored for left-handed players.
// No inline styles (CSP): colours come from CSS classes.

import { diagramWindow } from '../theory/voicing.js';
import { display } from '../theory/pitch.js';

const NS = 'http://www.w3.org/2000/svg';
const GAP = 22;      // between strings
const ROW = 26;      // between frets
const LEFT = 30;     // room for the fret number
const TOP = 30;      // room for x / o
const BOTTOM = 26;   // room for interval tokens

function el(name, attrs, parent) {
  const node = document.createElementNS(NS, name);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, String(v));
  if (parent) parent.appendChild(node);
  return node;
}

function text(parent, x, y, value, cls) {
  const t = el('text', { x, y, 'text-anchor': 'middle', 'dominant-baseline': 'central', class: cls }, parent);
  t.textContent = value;
  return t;
}

/**
 * @param {{strings: Array<null|{string:number, fret:number, finger:string, token:string, role:string, isRoot:boolean}>}} placed
 * @param {{label: string, leftHanded?: boolean}} o label is the accessible name, e.g. "C major, open position"
 */
export function renderDiagram(placed, o) {
  const n = placed.strings.length;
  const { base, rows } = diagramWindow(placed);
  const W = LEFT + (n - 1) * GAP + 16;
  const H = TOP + rows * ROW + BOTTOM;
  const xOf = (i) => (o.leftHanded ? LEFT + (n - 1 - i) * GAP : LEFT + i * GAP);
  const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, class: 'cd-svg', role: 'img', 'aria-label': o.label });

  for (let r = 0; r <= rows; r++) {
    el('line', { x1: xOf(0), x2: xOf(n - 1), y1: TOP + r * ROW, y2: TOP + r * ROW, class: r === 0 && base === 1 ? 'cd-nut' : 'cd-fret', 'stroke-width': r === 0 && base === 1 ? 5 : 1.5 }, svg);
  }
  for (let i = 0; i < n; i++) el('line', { x1: xOf(i), x2: xOf(i), y1: TOP, y2: TOP + rows * ROW, class: 'cd-string', 'stroke-width': 1.5 }, svg);
  if (base > 1) text(svg, o.leftHanded ? W - 12 : 12, TOP + ROW / 2, String(base), 'cd-base');

  placed.strings.forEach((s, i) => {
    const x = xOf(i);
    if (s === null) { text(svg, x, TOP - 13, '×', 'cd-top'); return; }
    text(svg, x, TOP + rows * ROW + 14, display(s.token), 'cd-token');
    if (s.fret === 0) {
      el('circle', { cx: x, cy: TOP - 13, r: 6, class: `cd-open role-${s.role}`, 'stroke-width': 2 }, svg);
      return;
    }
    const y = TOP + (s.fret - base + 0.5) * ROW;
    const g = el('g', { class: `cd-dot role-${s.role}` }, svg);
    if (s.isRoot) el('rect', { x: x - 9, y: y - 9, width: 18, height: 18, rx: 4 }, g);
    else el('circle', { cx: x, cy: y, r: 9 }, g);
    if (s.finger && s.finger !== '0') text(g, x, y, s.finger, 'cd-finger');
  });
  return svg;
}

/** "x 3 2 0 1 0" style summary of a placed voicing, low string first. */
export function fretList(placed) {
  return placed.strings.map((s) => (s === null ? 'x' : String(s.fret))).join(' ');
}
