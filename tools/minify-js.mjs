import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const srcDir = path.join(root, 'assets-src', 'js');
const outDir = path.join(root, 'public', 'assets', 'js');

const REGEX_PREV = new Set(['(', '[', '{', ',', ';', ':', '=', '!', '?', '&', '|', '^', '~', '+', '-', '*', '/', '%', '<', '>', 'return', 'throw', 'case', 'delete', 'typeof', 'void', 'in', 'instanceof', 'of', 'await', 'yield', 'else']);
const ID_RE = /[A-Za-z0-9_$\u0080-\uFFFF]/;

function minifyJS(code) {
  let out = '', i = 0, n = code.length, lastTok = '';
  const push = s => { out += s; };
  const lastChar = () => out ? out[out.length - 1] : '';
  let pendingSpace = false, pendingNL = false;

  const flushWS = nextCh => {
    if (!out) { pendingSpace = false; pendingNL = false; return; }
    const lc = lastChar();
    const needSpace = (ID_RE.test(lc) && ID_RE.test(nextCh)) || (lc === '+' && nextCh === '+') || (lc === '-' && nextCh === '-');
    if (pendingNL && ![';', '{', '(', '[', ',', ':', '=', '?', '+', '-', '*', '/', '%', '&', '|', '^', '<', '>', '.'].includes(lc) && ![';', '}', ')', ']', ',', ':', '.', '?'].includes(nextCh)) {
      push('\n');
    } else if ((pendingSpace || pendingNL) && (needSpace || (lc === '/' && nextCh === '/'))) {
      push(' ');
    }
    pendingSpace = false; pendingNL = false;
  };

  while (i < n) {
    const ch = code[i];
    if (ch === ' ' || ch === '\t' || ch === '\r') { pendingSpace = true; i++; continue; }
    if (ch === '\n') { pendingNL = true; i++; continue; }
    if (ch === '/' && code[i + 1] === '/') {
      i += 2; while (i < n && code[i] !== '\n') i++;
      pendingNL = true; continue;
    }
    if (ch === '/' && code[i + 1] === '*') {
      i += 2; while (i < n && !(code[i] === '*' && code[i + 1] === '/')) i++;
      i += 2; pendingSpace = true; continue;
    }
    if (ch === "'" || ch === '"' || ch === '`') {
      flushWS(ch);
      const q = ch; let s = q; i++;
      while (i < n) {
        const c = code[i]; s += c; i++;
        if (c === '\\' && i < n) { s += code[i]; i++; continue; }
        if (c === q) break;
        if (q === '`' && c === '$' && code[i] === '{') {
          s += '{'; i++; let depth = 1;
          while (i < n && depth > 0) {
            const tc = code[i]; s += tc; i++;
            if (tc === '\\' && i < n) { s += code[i]; i++; }
            else if (tc === '{') depth++;
            else if (tc === '}') depth--;
          }
        }
      }
      push(s); lastTok = 'str'; continue;
    }
    if (ch === '/' && REGEX_PREV.has(lastTok)) {
      flushWS('/');
      let s = '/'; i++; let inClass = false;
      while (i < n) {
        const c = code[i]; s += c; i++;
        if (c === '\\' && i < n) { s += code[i]; i++; continue; }
        if (c === '[') inClass = true;
        else if (c === ']') inClass = false;
        else if (c === '/' && !inClass) break;
      }
      while (i < n && /[a-z]/i.test(code[i])) { s += code[i]; i++; }
      push(s); lastTok = 're'; continue;
    }
    if (ID_RE.test(ch)) {
      let j = i + 1; while (j < n && ID_RE.test(code[j])) j++;
      const word = code.slice(i, j);
      flushWS(word[0]);
      push(word);
      lastTok = word; i = j; continue;
    }
    flushWS(ch);
    push(ch);
    lastTok = ch; i++;
  }
  return out;
}

let totBefore = 0, totAfter = 0;
for (const file of fs.readdirSync(srcDir).filter(f => f.endsWith('.js')).sort()) {
  const srcPath = path.join(srcDir, file);
  const outPath = path.join(outDir, file);
  const raw = fs.readFileSync(srcPath, 'utf8');
  const min = minifyJS(raw);
  fs.writeFileSync(outPath, min, 'utf8');
  execFileSync(process.execPath, ['--check', outPath], { stdio: 'pipe' });
  totBefore += Buffer.byteLength(raw);
  totAfter += Buffer.byteLength(min);
  console.log(`${file.padEnd(16)} ${(Buffer.byteLength(raw)/1024).toFixed(1).padStart(5)} KB -> ${(Buffer.byteLength(min)/1024).toFixed(1).padStart(5)} KB`);
}
console.log(`Total JS: ${(totBefore/1024).toFixed(1)} KB -> ${(totAfter/1024).toFixed(1)} KB (${Math.round((1-totAfter/totBefore)*100)}% lebih kecil)`);
