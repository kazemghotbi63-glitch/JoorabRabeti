#!/usr/bin/env node
'use strict';

/**
 * Detect exact duplicate declarations repeated for the same selector and
 * identical at-rule context in cart.css and smart-cart.css.
 *
 * Only exact property/value/!important matches are considered duplicates.
 * Different breakpoints, selectors, fallbacks and priorities remain distinct.
 */

const fs = require('node:fs');
const path = require('node:path');

const ROOT = process.cwd();
const FILES = [
  'public/assets/css/cart.css',
  'public/assets/css/smart-cart.css',
];
const errors = [];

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
    else if (char === '}' && --depth === 0) return i;
  }

  return -1;
}

function parseDeclarations(source, start, end) {
  const declarations = [];
  let segmentStart = start;
  let quote = '';
  let escaped = false;
  let parenDepth = 0;
  let inComment = false;

  for (let i = start; i <= end; i += 1) {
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

    if (char === '(') parenDepth += 1;
    else if (char === ')') parenDepth = Math.max(0, parenDepth - 1);

    if ((char === ';' || i === end) && parenDepth === 0) {
      const raw = source.slice(segmentStart, i);
      const trimmed = raw.replace(/\/\*[\s\S]*?\*\//g, '').trim();
      const colon = trimmed.indexOf(':');

      if (colon > 0) {
        const property = trimmed.slice(0, colon).trim().toLowerCase();
        const rawValue = trimmed.slice(colon + 1).trim();
        const important = /\\s*!important\\s*$/i.test(rawValue);
        const value = rawValue.replace(/\\s*!important\\s*$/i, '').trim();

        if (property && value) {
          const leading = raw.search(/\\S/);
          declarations.push({
            property,
            value,
            important,
            line: source.slice(0, segmentStart + Math.max(leading, 0)).split('\\n').length,
          });
        }
      }

      segmentStart = i + 1;
    }
  }

  return declarations;
}

function inspect(source) {
  const blocks = [];

  function walk(start, end, context) {
    let cursor = start;

    while (cursor < end) {
      while (cursor < end && /\\s/.test(source[cursor])) cursor += 1;
      if (cursor >= end) break;

      if (source[cursor] === '/' && source[cursor + 1] === '*') {
        const commentEnd = source.indexOf('*/', cursor + 2);
        cursor = commentEnd < 0 ? end : commentEnd + 2;
        continue;
      }

      const open = source.indexOf('{', cursor);
      if (open < 0 || open >= end) break;

      const prelude = source.slice(cursor, open).trim();
      const close = matchingBrace(source, open);
      if (close < 0 || close > end) {
        errors.push('Unbalanced CSS block near line ' + source.slice(0, open).split('\\n').length);
        break;
      }

      if (prelude.startsWith('@')) {
        if (/^@(media|supports|container|layer|document)\\b/i.test(prelude)) {
          walk(open + 1, close, context.concat(prelude.replace(/\\s+/g, ' ')));
        }
        // Keyframes and declaration-only at-rules are intentionally excluded.
      } else {
        blocks.push({
          selector: prelude.replace(/\\s+/g, ' ').trim(),
          context: context.join(' > '),
          declarations: parseDeclarations(source, open + 1, close),
        });
      }

      cursor = close + 1;
    }
  }

  walk(0, source.length, []);

  const occurrences = new Map();
  for (const block of blocks) {
    for (const declaration of block.declarations) {
      const key = [
        block.selector,
        block.context,
        declaration.property,
        declaration.value,
        declaration.important ? 'important' : 'normal',
      ].join('\\u0001');

      const entries = occurrences.get(key) || [];
      entries.push(declaration.line);
      occurrences.set(key, entries);
    }
  }

  const duplicates = [];
  for (const [key, lines] of occurrences) {
    if (lines.length > 1) {
      const [selector, context, property, value, priority] = key.split('\\u0001');
      duplicates.push({ selector, context: context || '(base)', property, value, priority, lines });
    }
  }

  return { blocks: blocks.length, duplicates };
}

for (const relativePath of FILES) {
  const file = path.join(ROOT, relativePath);
  if (!fs.existsSync(file)) {
    errors.push(relativePath + ': file not found');
    continue;
  }

  const result = inspect(fs.readFileSync(file, 'utf8'));
  console.log(relativePath + ': ' + result.blocks + ' rules inspected');

  for (const duplicate of result.duplicates) {
    errors.push(
      relativePath + ': duplicate ' + duplicate.property + ': ' + duplicate.value +
      ' for ' + duplicate.selector + ' in ' + duplicate.context +
      ' (lines ' + duplicate.lines.join(', ') + ')'
    );
  }
}

if (errors.length) {
  for (const error of errors) console.error('FAIL: ' + error);
  process.exit(1);
}

console.log('Cart CSS duplicate declaration audit passed.');
