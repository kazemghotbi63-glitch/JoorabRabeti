#!/usr/bin/env node
'use strict';

/**
 * Guard the PHP view layer against reintroducing static inline CSS.
 * Dynamic CSS custom properties are permitted for data-driven dimensions,
 * progress values, swatches and semantic colors. PDF CSS remains embedded
 * because the PDF renderer consumes a self-contained HTML document.
 */

const fs = require('node:fs');
const path = require('node:path');

const ROOT = process.cwd();
const errors = [];
const scanned = { php: 0, js: 0, dynamicStyleAttributes: 0, customPropertyWrites: 0, pdfStyleBlocks: 0 };

function filesUnder(directory, extension) {
  const absolute = path.join(ROOT, directory);
  if (!fs.existsSync(absolute)) return [];

  const results = [];
  function walk(current) {
    for (const entry of fs.readdirSync(current, { withFileTypes: true })) {
      const full = path.join(current, entry.name);
      if (entry.isDirectory()) walk(full);
      else if (entry.isFile() && full.toLowerCase().endsWith(extension)) results.push(full);
    }
  }
  walk(absolute);
  return results;
}

function relative(file) {
  return path.relative(ROOT, file).split(path.sep).join('/');
}

for (const file of [...filesUnder('public', '.php'), ...filesUnder('views', '.php')]) {
  const name = relative(file);
  const source = fs.readFileSync(file, 'utf8');
  scanned.php += 1;

  const styleBlocks = [...source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style\s*>/gi)];
  if (styleBlocks.length) {
    const allowedPdfStyle =
      name === 'public/invoice-pdf.php' &&
      styleBlocks.length === 1 &&
      styleBlocks.every((match) => match[1].includes('$invoicePdfCss'));

    if (!allowedPdfStyle) {
      errors.push(name + ': inline <style> block found outside the generated PDF stylesheet exception');
    } else {
      scanned.pdfStyleBlocks += 1;
    }
  }

  const styleAttributes = [
    ...source.matchAll(/(?<![\w-])style\s*=\s*(["'])([\s\S]*?)\1/gi),
  ];

  for (const match of styleAttributes) {
    const rawValue = match[2];
    const withoutPhp = rawValue.replace(/<\?(?:php|=)[\s\S]*?\?>/gi, '  ');
    const declarations = withoutPhp.split(';').map((item) => item.trim()).filter(Boolean);
    const invalid = declarations.filter((declaration) => !/^--[\w-]+\s*:/.test(declaration));

    if (invalid.length) {
      errors.push(
        name + ': static inline style declaration(s): ' + invalid.join('; ')
      );
    } else {
      scanned.dynamicStyleAttributes += 1;
    }
  }

  const directStyleWrites = [
    ...source.matchAll(/\.style\.(?!setProperty\b|removeProperty\b)[A-Za-z_$][\w$]*\s*=/g),
  ];
  for (const match of directStyleWrites) {
    errors.push(name + ': direct element.style assignment at line ' + source.slice(0, match.index).split('\n').length);
  }

  const styleSetCalls = [
    ...source.matchAll(/\.style\.(setProperty|removeProperty)\s*\(\s*(["'])(.*?)\2/gs),
  ];
  for (const match of styleSetCalls) {
    if (!match[3].startsWith('--')) {
      errors.push(name + ': non-custom CSS property mutation "' + match[3] + '" at line ' + source.slice(0, match.index).split('\n').length);
    } else {
      scanned.customPropertyWrites += 1;
    }
  }

  if (/\.style\.cssText\b|setAttribute\s*\(\s*(['"])style\1/i.test(source)) {
    errors.push(name + ': cssText or setAttribute("style") mutation found');
  }
}

for (const file of filesUnder('public/assets/js', '.js')) {
  const name = relative(file);
  const source = fs.readFileSync(file, 'utf8');
  scanned.js += 1;

  const directStyleWrites = [
    ...source.matchAll(/\.style\.(?!setProperty\b|removeProperty\b)[A-Za-z_$][\w$]*\s*=/g),
  ];
  for (const match of directStyleWrites) {
    errors.push(name + ': direct element.style assignment at line ' + source.slice(0, match.index).split('\n').length);
  }

  const styleSetCalls = [
    ...source.matchAll(/\.style\.(setProperty|removeProperty)\s*\(\s*(["'])(.*?)\2/gs),
  ];
  for (const match of styleSetCalls) {
    if (!match[3].startsWith('--')) {
      errors.push(name + ': non-custom CSS property mutation "' + match[3] + '" at line ' + source.slice(0, match.index).split('\n').length);
    } else {
      scanned.customPropertyWrites += 1;
    }
  }

  if (/\.style\.cssText\b|setAttribute\s*\(\s*(['"])style\1/i.test(source)) {
    errors.push(name + ': cssText or setAttribute("style") mutation found');
  }
}

console.log(
  'Inline CSS audit: ' + scanned.php + ' PHP views, ' + scanned.js +
  ' JavaScript assets, ' + scanned.dynamicStyleAttributes +
  ' dynamic custom-property attributes, ' + scanned.customPropertyWrites +
  ' custom-property writes, ' + scanned.pdfStyleBlocks + ' generated PDF style block(s).'
);

if (errors.length) {
  for (const error of errors) console.error('FAIL: ' + error);
  process.exit(1);
}

console.log('PHP and JavaScript inline CSS architecture audit passed.');
