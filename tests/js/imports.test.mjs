// Browser modules may only import each other by relative path (no CDN, no bare package names),
// because the CSP allows scripts from this site only and there is no build step.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { ROOT } from './helpers.mjs';

function files(dir) {
  return readdirSync(dir).flatMap((f) => {
    const p = join(dir, f);
    return statSync(p).isDirectory() ? files(p) : p.endsWith('.js') ? [p] : [];
  });
}

test('every import is a relative .js path', () => {
  for (const file of files(join(ROOT, 'public/assets/js'))) {
    const src = readFileSync(file, 'utf8');
    for (const m of src.matchAll(/^\s*import\s[^'"]*['"]([^'"]+)['"]/gm)) {
      assert.match(m[1], /^\.\.?\/[\w/.-]+\.js$/, `${file}: ${m[1]}`);
    }
    assert.doesNotMatch(src, /\.style\s*=|setAttribute\(\s*['"]style['"]/, `${file} sets inline styles (blocked by the CSP)`);
  }
});
