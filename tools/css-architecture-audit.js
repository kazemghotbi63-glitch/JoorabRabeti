#!/usr/bin/env node
'use strict';

/**
 * Rabeti CSS architecture guard.
 *
 * Enforces the separation between PHP/JavaScript behavior and static CSS.
 * Runtime values may be passed only through CSS custom properties.
 */

const fs = require('node:fs');
const path = require('node:path');

const ROOT = process.cwd();
const SCAN_ROOTS = ['public', 'views', 'app'];
const errors = [];
const warnings = [];
const counts = {
  phpFiles: 0,
  jsFiles: 0,
  cssFiles: 0,
  styleTags: 0,
  dynamicCustomProperties: 0,
  jsCustomPropertyWrites: 0,
  cssAssetsWithStaticVersions: 0,
  legacyUtilityHashReferences: 0,
  legacyUtilityHashSelectors: 0,
};
const legacyUtilityUsage = {};


function walk(dir) {
  if (!fs.existsSync(dir)) return [];
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  const files = [];
  for (const entry of entries) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) files.push(...walk(full));
    else if (entry.isFile()) files.push(full);
  }
  return files;
}

function relative(file) {
  return path.relative(ROOT, file).split(path.sep).join('/');
}

function lineAt(source, index) {
  return source.slice(0, index).split('\n').length;
}

function inspectPhp(file, source) {
  counts.phpFiles += 1;
  const rel = relative(file);
  const styleTagPattern = /<style\b/gi;
  for (const match of source.matchAll(styleTagPattern)) {
    counts.styleTags += 1;
    const line = lineAt(source, match.index);
    const stylesheetBridges = {
      'public/invoice-pdf.php': ['$invoicePdfCss', 'invoice-pdf.css'],
      'app/services/MailService.php': ['EmailTemplateStyle::get()', 'EmailTemplateStyle.php'],
      'app/services/NotifyService.php': ['EmailTemplateStyle::get()', 'EmailTemplateStyle.php'],
      'app/services/PdfService.php': ['PdfStyle::get()', 'PdfStyle.php'],
    };
    const bridgeMarkers = stylesheetBridges[rel] || [];
    const isExternalStylesheetBridge =
      bridgeMarkers.length > 0 &&
      bridgeMarkers.every(marker => source.includes(marker));
    if (!isExternalStylesheetBridge) {
      errors.push(rel + ':' + line + ': inline <style> block without a dedicated stylesheet loader; move presentation to an external CSS asset.');
    }
  }

  const staticCssVersion = /(?:href|src)\s*=\s*(["'])[^"']+\.css\?v=\d+(?:&[^"']*)?\1/gi;
  for (const match of source.matchAll(staticCssVersion)) {
    counts.cssAssetsWithStaticVersions += 1;
    errors.push(rel + ':' + lineAt(source, match.index) + ': CSS asset uses a hard-coded version; use filemtime-based cache busting.');
  }
  const utilityHashes = [...source.matchAll(/\brbt-u-[a-f0-9]{6,8}\b/g)].map(match => match[0]);
  if (utilityHashes.length) {
    counts.legacyUtilityHashReferences += utilityHashes.length;
    legacyUtilityUsage[rel] = [...new Set(utilityHashes)];
  }
  const attrPattern = /\sstyle\s*=\s*(["'])([\s\S]*?)\1/gi;
  for (const match of source.matchAll(attrPattern)) {
    const value = match[2];
    const line = lineAt(source, match.index);
    const hasPhp = /<\?(?:php|=)/i.test(value);
    const hasCustomProperty = /--[a-z0-9_-]+\s*:/i.test(value);
    if (hasPhp && hasCustomProperty) {
      counts.dynamicCustomProperties += 1;
      continue;
    }
    errors.push(
      `${rel}:${line}: inline style attribute is not a runtime CSS custom property; move it to CSS/classes.`
    );
  }
}

function inspectJs(file, source) {
  counts.jsFiles += 1;
  const rel = relative(file);
  const utilityHashes = [...source.matchAll(/\brbt-u-[a-f0-9]{6,8}\b/g)].map(match => match[0]);
  if (utilityHashes.length) {
    counts.legacyUtilityHashReferences += utilityHashes.length;
    legacyUtilityUsage[rel] = [...new Set(utilityHashes)];
  }
  const directAssignment = /\.style\.(?!setProperty\b)([A-Za-z_$][\w$]*)\s*=/g;
  for (const match of source.matchAll(directAssignment)) {
    errors.push(
      `${rel}:${lineAt(source, match.index)}: direct style.${match[1]} assignment; use a state class or a CSS custom property for runtime data.`
    );
  }

  const cssText = /\.style\s*\.\s*cssText\s*=|\.setAttribute\(\s*(['"])style\1\s*,/g;
  for (const match of source.matchAll(cssText)) {
    errors.push(
      `${rel}:${lineAt(source, match.index)}: dynamic cssText/style attribute assignment is not allowed.`
    );
  }

  const setProperty = /\.style\.setProperty\(\s*(['"])(--[a-z0-9_-]+)\1/g;
  for (const match of source.matchAll(setProperty)) {
    counts.jsCustomPropertyWrites += 1;
  }
  const nonCustomProperty = /\.style\.setProperty\(\s*(['"])(?!--)[^'"]+\1/g;
  for (const match of source.matchAll(nonCustomProperty)) {
    errors.push(
      `${rel}:${lineAt(source, match.index)}: style.setProperty must write a CSS custom property beginning with --.`
    );
  }
}

const files = SCAN_ROOTS.flatMap(root => walk(path.join(ROOT, root)));
for (const file of files) {
  const rel = relative(file);
  if (rel.endsWith('.php')) inspectPhp(file, fs.readFileSync(file, 'utf8'));
  else if (rel.endsWith('.js')) inspectJs(file, fs.readFileSync(file, 'utf8'));
  else if (rel.endsWith('.css')) {
    counts.cssFiles += 1;
    if (rel === 'public/assets/css/admin-utilities.css') {
      const css = fs.readFileSync(file, 'utf8');
      counts.legacyUtilityHashSelectors = [...css.matchAll(/\.rbt-u-[a-f0-9]{6,8}\s*\{/g)].length;
    }
  }
}

const adminUtilityFile = path.join(ROOT, 'public/assets/css/admin-utilities.css');
if (fs.existsSync(adminUtilityFile)) {
  const utilityCss = fs.readFileSync(adminUtilityFile, 'utf8');
  const cssClasses = new Set(
    [...utilityCss.matchAll(/\.rbt-u-[a-f0-9]{6,8}\s*\{/g)].map(match => match[0].match(/\.rbt-u-[a-f0-9]{6,8}/)[0].slice(1))
  );
  const usedClasses = new Set(Object.values(legacyUtilityUsage).flat());
  const unusedClasses = [...cssClasses].filter(name => !usedClasses.has(name));
  const missingClasses = [...usedClasses].filter(name => !cssClasses.has(name));
  counts.legacyUtilityHashUnused = unusedClasses.length;
  counts.legacyUtilityHashMissing = missingClasses.length;
  for (const name of unusedClasses) {
    errors.push('admin-utilities.css: orphaned utility selector ' + name + '; remove it or restore its component usage.');
  }
  for (const name of missingClasses) {
    errors.push('admin-utilities.css: referenced utility class has no stylesheet rule: ' + name + '.');
  }
}

// The design-token registry is the single source for shared design values.
const tokenFile = path.join(ROOT, 'public/assets/css/design-tokens.css');
if (!fs.existsSync(tokenFile)) {
  errors.push('public/assets/css/design-tokens.css: canonical design-token registry is missing.');
} else {
  const tokenSource = fs.readFileSync(tokenFile, 'utf8');
  const definitions = [...tokenSource.matchAll(/(--[a-z0-9_-]+)\s*:/gi)].map(match => match[1]);
  const seen = new Set();
  for (const name of definitions) {
    if (seen.has(name)) errors.push(`design-tokens.css: duplicate custom property definition ${name}.`);
    seen.add(name);
  }
}

console.log('Rabeti CSS architecture guard');
console.log(JSON.stringify(counts, null, 2));
console.log('Legacy utility hash usage by file: ' + JSON.stringify(legacyUtilityUsage));
for (const warning of warnings) console.warn('WARN ' + warning);
for (const error of errors) console.error('ERROR ' + error);

if (errors.length) {
  console.error(`CSS architecture guard failed with ${errors.length} violation(s).`);
  process.exitCode = 1;
} else {
  console.log('CSS architecture guard passed.');
}
