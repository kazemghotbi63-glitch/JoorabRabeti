#!/usr/bin/env node
'use strict';

/**
 * Detect CSS rules whose every declaration is superseded by a later rule
 * with the same selector and identical at-rule context.
 *
 * Conservative by design:
 * - shorthand/longhand properties are not treated as equivalent;
 * - a later declaration must have equal or stronger !important priority;
 * - keyframe contexts are skipped;
 * - rules with any non-overridden declaration are retained.
 */

const fs = require('node:fs');
const path = require('node:path');

const ROOT = process.cwd();
const CSS_ROOT = path.join(ROOT, 'public/assets/css');
const violations = [];
let filesScanned = 0;
let rulesScanned = 0;

function walk(dir) {
  if (!fs.existsSync(dir)) return [];
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) return walk(full);
    return entry.isFile() && entry.name.endsWith('.css') ? [full] : [];
  });
}

function matchingBrace(source, openIndex) {
  let depth = 1;
  let quote = '';
  let escaped = false;
  let inComment = false;

  for (let i = openIndex + 1; i < source.length; i += 1) {
    const char = source[i];
    const next = source[i + 1];

    if (inComment) {
      if (char === '*' && next === '/') {
        inComment = false;
        i += 1;
      }
      continue;
    }

    if (quote) {
      if (escaped) escaped = false;
      else if (char === '\\') escaped = true;
      else if (char === quote) quote = '';
      continue;
    }

    if (char === '/' && next === '*') {
      inComment = true;
      i += 1;
      continue;
    }

    if (char === '"' || char === "'") {
      quote = char;
      continue;
    }

    if (char === '{') depth += 1;
    else if (char === '}') {
      depth -= 1;
      if (depth === 0) return i;
    }
  }

  return source.length - 1;
}

function parseDeclarations(body) {
  const clean = body.replace(/\/\*[\s\S]*?\*\//g, '');
  const declarations = [];
  let start = 0;
  let quote = '';
  let escaped = false;
  let parenDepth = 0;

  for (let i = 0; i <= clean.length; i += 1) {
    const char = clean[i];

    if (quote) {
      if (escaped) escaped = false;
      else if (char === '\\') escaped = true;
      else if (char === quote) quote = '';
      continue;
    }

    if (char === '"' || char === "'") {
      quote = char;
      continue;
    }

    if (char === '(') parenDepth += 1;
    else if (char === ')') parenDepth = Math.max(0, parenDepth - 1);

    if ((char === ';' || i === clean.length) && parenDepth === 0) {
      const part = clean.slice(start, i).trim();
      start = i + 1;
      if (!part) continue;

      const colon = part.indexOf(':');
      if (colon < 1) continue;

      const property = part.slice(0, colon).trim().toLowerCase();
      const value = part.slice(colon + 1).trim();
      if (!property || !value) continue;

      declarations.push({
        property,
        important: /\s*!important\s*$/i.test(value),
      });
    }
  }

  return declarations;
}

function parseRules(source) {
  const rules = [];

  function parseRange(start, end, context) {
    let cursor = start;

    while (cursor < end) {
      while (cursor < end && /\s/.test(source[cursor])) cursor += 1;
      if (cursor >= end) break;

      if (source[cursor] === '/' && source[cursor + 1] === '*') {
        const commentEnd = source.indexOf('*/', cursor + 2);
        cursor = commentEnd < 0 ? end : commentEnd + 2;
        continue;
      }

      let quote = '';
      let escaped = false;
      let parenDepth = 0;
      let bracketDepth = 0;
      let boundary = cursor;

      for (; boundary < end; boundary += 1) {
        const char = source[boundary];
        const next = source[boundary + 1];

        if (quote) {
          if (escaped) escaped = false;
          else if (char === '\\') escaped = true;
          else if (char === quote) quote = '';
          continue;
        }

        if (char === '/' && next === '*') {
          const commentEnd = source.indexOf('*/', boundary + 2);
          boundary = commentEnd < 0 ? end : commentEnd + 1;
          continue;
        }

        if (char === '"' || char === "'") {
          quote = char;
          continue;
        }

        if (char === '(') parenDepth += 1;
        else if (char === ')') parenDepth = Math.max(0, parenDepth - 1);
        else if (char === '[') bracketDepth += 1;
        else if (char === ']') bracketDepth = Math.max(0, bracketDepth - 1);

        if (parenDepth === 0 && bracketDepth === 0 && (char === '{' || char === ';')) {
          break;
        }
      }

      const prelude = source.slice(cursor, boundary).trim().replace(/\s+/g, ' ');
      if (boundary >= end) break;
      if (source[boundary] === ';') {
        cursor = boundary + 1;
        continue;
      }

      const close = matchingBrace(source, boundary);
      if (prelude.startsWith('@')) {
        parseRange(boundary + 1, close, context.concat(prelude));
      } else if (prelude) {
        const body = source.slice(boundary + 1, close);
        rules.push({
          selector: prelude,
          context: context.join(' '),
          line: source.slice(0, cursor).split('\n').length,
          declarations: parseDeclarations(body),
        });
      }

      cursor = close + 1;
    }
  }

  parseRange(0, source.length, []);
  return rules;
}

for (const file of walk(CSS_ROOT)) {
  const source = fs.readFileSync(file, 'utf8');
  const relative = path.relative(ROOT, file).split(path.sep).join('/');
  const rules = parseRules(source);
  const groups = new Map();

  filesScanned += 1;
  rulesScanned += rules.length;

  for (const rule of rules) {
    if (rule.context.includes('@keyframes')) continue;
    const key = rule.context + '||' + rule.selector;
    const group = groups.get(key) || [];
    group.push(rule);
    groups.set(key, group);
  }

  for (const [key, group] of groups) {
    for (let index = 0; index < group.length - 1; index += 1) {
      const current = group[index];
      const isFullySuperseded = current.declarations.length > 0 &&
        current.declarations.every(declaration =>
          group.slice(index + 1).some(later =>
            later.declarations.some(candidate =>
              candidate.property === declaration.property &&
              (candidate.important || !declaration.important)
            )
          )
        );

      if (isFullySuperseded) {
        violations.push({
          file: relative,
          line: current.line,
          selector: current.selector,
          context: current.context || '(root)',
        });
      }
    }
  }
}

console.log('Rabeti CSS superseded-rule guard');
console.log(JSON.stringify({ filesScanned, rulesScanned, supersededRules: violations.length }, null, 2));

for (const item of violations) {
  console.error(
    'ERROR ' + item.file + ':' + item.line +
    ': fully superseded rule "' + item.selector + '" in ' + item.context
  );
}

if (violations.length) {
  console.error('CSS superseded-rule guard failed.');
  process.exitCode = 1;
} else {
  console.log('CSS superseded-rule guard passed.');
}
