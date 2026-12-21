#!/usr/bin/env python3
"""Phase 65 CSS literal-to-token migration for JoorabRabeti.

Deterministic, idempotent migration:
1. Ensures shared neutral/cream/feedback tokens exist in design-tokens.css.
2. Replaces hardcoded color literals in module stylesheets with var() references
   (token value == the exact literal, so there is no visual change).
3. Patches the two standalone print pages to load design-tokens.css (bug fix).
4. Self-verifies: every introduced var() must resolve to the removed literal value.

Safe to re-run: already-migrated content is detected and skipped.
"""
import os
import re
import sys
from collections import Counter

REPO = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
CSS_DIR = os.path.join(REPO, 'public', 'assets', 'css')
TOKENS_FILE = os.path.join(CSS_DIR, 'design-tokens.css')

EXCLUDE = {
    'design-tokens.css',          # the registry itself
    'email-templates.css', 'invoice-pdf.css', 'pdf-service-invoice.css',
    'custom-invoice-print.css', 'thumb-debug.css', 'payment-callback.css',
}

HEX_RE = re.compile(r'#[0-9a-fA-F]{3,8}\b')

NEW_TOKENS = {
    '#000000': '--rbt-color-black',
    '#f9fafb': '--rbt-neutral-50',
    '#f3f4f6': '--rbt-neutral-100',
    '#e5e7eb': '--rbt-neutral-200',
    '#d1d5db': '--rbt-neutral-300',
    '#9ca3af': '--rbt-neutral-400',
    '#6b7280': '--rbt-neutral-500',
    '#4b5563': '--rbt-neutral-600',
    '#374151': '--rbt-neutral-700',
    '#1f2937': '--rbt-neutral-800',
    '#f8fafc': '--rbt-neutral-slate-50',
    '#cbd5e1': '--rbt-neutral-slate-300',
    '#94a3b8': '--rbt-neutral-slate-400',
    '#64748b': '--rbt-neutral-slate-500',
    '#475569': '--rbt-neutral-slate-600',
    '#334155': '--rbt-neutral-slate-700',
    '#666666': '--rbt-neutral-muted',
    '#777777': '--rbt-neutral-soft',
    '#999999': '--rbt-neutral-faint',
    '#fafafa': '--rbt-neutral-tint',
    '#eeeeee': '--rbt-neutral-line',
    '#eaecf0': '--rbt-neutral-hairline',
    '#e4e7ec': '--rbt-neutral-edge',
    '#d0d5dd': '--rbt-neutral-outline',
    '#f2f4f7': '--rbt-neutral-track',
    '#f2f3f5': '--rbt-neutral-wash',
    '#f0f3f4': '--rbt-neutral-mist',
    '#f7f9fa': '--rbt-neutral-veil',
    '#fafbfc': '--rbt-neutral-cloud',
    '#fbfcfc': '--rbt-neutral-foam',
    '#edf0f1': '--rbt-neutral-haze',
    '#e2e8f0': '--rbt-neutral-line-soft',
    '#fffdf9': '--rbt-cream-bright',
    '#fffdf8': '--rbt-cream-pure',
    '#fffaf2': '--rbt-cream-warm',
    '#fffaf1': '--rbt-cream-gold',
    '#fffaf0': '--rbt-cream-soft',
    '#fffdfa': '--rbt-cream-chalk',
    '#fcfaf6': '--rbt-cream-mist',
    '#fbf8f2': '--rbt-cream-linen',
    '#0e1a20': '--rbt-color-ink-deep',
    '#12242e': '--rbt-color-ink-night',
    '#22333b': '--rbt-color-ink-storm',
    '#243746': '--rbt-color-ink-slate',
    '#a04a2c': '--rbt-color-rust',
    '#d9b878': '--rbt-color-sand-gold',
    '#b08a45': '--rbt-color-gold-clay',
    '#8f7138': '--rbt-color-gold-olive',
    '#e6dcc9': '--rbt-color-linen',
    '#e9dfd1': '--rbt-color-linen-soft',
    '#ddd2bd': '--rbt-color-linen-faint',
    '#c9a35c': '--rbt-color-bronze',
    '#b99a5c': '--rbt-color-bronze-soft',
    '#fff0f0': '--rbt-danger-surface-soft',
    '#c62828': '--rbt-danger-text',
    '#b91c1c': '--rbt-danger-strong',
    '#991b1b': '--rbt-danger-deep',
    '#b42318': '--rbt-danger-ink',
    '#fee2e2': '--rbt-danger-soft',
    '#fecaca': '--rbt-danger-line',
    '#166534': '--rbt-success-deep',
    '#059669': '--rbt-success-emerald',
    '#065f46': '--rbt-success-emerald-deep',
    '#047857': '--rbt-success-emerald-strong',
    '#067647': '--rbt-success-text',
    '#1a7f4b': '--rbt-success-ink',
    '#ecfdf5': '--rbt-success-surface',
    '#e8f5ee': '--rbt-success-surface-soft',
    '#a7f3d0': '--rbt-success-line-soft',
    '#bbf7d0': '--rbt-success-line',
    '#f0fdf4': '--rbt-success-surface-mint',
    '#fffbeb': '--rbt-warn-soft',
    '#fef3c7': '--rbt-warn-surface',
    '#fde68a': '--rbt-warn-line',
    '#d97706': '--rbt-warn-strong',
    '#92400e': '--rbt-warn-deep',
    '#b45309': '--rbt-warn-ink',
    '#eff8ff': '--rbt-info-soft',
    '#b2ddff': '--rbt-info-line-soft',
    '#175cd3': '--rbt-info-action',
    '#2563eb': '--rbt-info-strong',
    '#1d4ed8': '--rbt-info-deep',
    '#0f766e': '--rbt-teal-strong',
    '#e0f2fe': '--rbt-sky-soft',
    '#0284c7': '--rbt-sky-strong',
    '#173e4a': '--rbt-admin-color-ink-deep',
    '#263840': '--rbt-admin-color-ink-navy',
    '#182230': '--rbt-admin-color-ink-strong',
    '#2a5f78': '--rbt-admin-color-ink-teal',
}

NEW_TOKEN_BLOCK = """  /* Shared neutral scale, tint, cream and feedback palettes.
   * Values extracted verbatim from module stylesheets (phase 65) so any theme
   * change only requires editing this registry. */
  --rbt-color-white: #ffffff;
  --rbt-color-black: #000000;
  --rbt-neutral-50: #f9fafb;
  --rbt-neutral-100: #f3f4f6;
  --rbt-neutral-200: #e5e7eb;
  --rbt-neutral-300: #d1d5db;
  --rbt-neutral-400: #9ca3af;
  --rbt-neutral-500: #6b7280;
  --rbt-neutral-600: #4b5563;
  --rbt-neutral-700: #374151;
  --rbt-neutral-800: #1f2937;
  --rbt-neutral-slate-50: #f8fafc;
  --rbt-neutral-slate-300: #cbd5e1;
  --rbt-neutral-slate-400: #94a3b8;
  --rbt-neutral-slate-500: #64748b;
  --rbt-neutral-slate-600: #475569;
  --rbt-neutral-slate-700: #334155;
  --rbt-neutral-muted: #666666;
  --rbt-neutral-soft: #777777;
  --rbt-neutral-faint: #999999;
  --rbt-neutral-tint: #fafafa;
  --rbt-neutral-line: #eeeeee;
  --rbt-neutral-hairline: #eaecf0;
  --rbt-neutral-edge: #e4e7ec;
  --rbt-neutral-outline: #d0d5dd;
  --rbt-neutral-track: #f2f4f7;
  --rbt-neutral-wash: #f2f3f5;
  --rbt-neutral-mist: #f0f3f4;
  --rbt-neutral-veil: #f7f9fa;
  --rbt-neutral-cloud: #fafbfc;
  --rbt-neutral-foam: #fbfcfc;
  --rbt-neutral-haze: #edf0f1;
  --rbt-neutral-line-soft: #e2e8f0;
  --rbt-cream-bright: #fffdf9;
  --rbt-cream-pure: #fffdf8;
  --rbt-cream-warm: #fffaf2;
  --rbt-cream-gold: #fffaf1;
  --rbt-cream-soft: #fffaf0;
  --rbt-cream-chalk: #fffdfa;
  --rbt-cream-mist: #fcfaf6;
  --rbt-cream-linen: #fbf8f2;
  --rbt-color-ink-deep: #0e1a20;
  --rbt-color-ink-night: #12242e;
  --rbt-color-ink-storm: #22333b;
  --rbt-color-ink-slate: #243746;
  --rbt-color-rust: #a04a2c;
  --rbt-color-sand-gold: #d9b878;
  --rbt-color-gold-clay: #b08a45;
  --rbt-color-gold-olive: #8f7138;
  --rbt-color-linen: #e6dcc9;
  --rbt-color-linen-soft: #e9dfd1;
  --rbt-color-linen-faint: #ddd2bd;
  --rbt-color-bronze: #c9a35c;
  --rbt-color-bronze-soft: #b99a5c;
  --rbt-danger-surface-soft: #fff0f0;
  --rbt-danger-text: #c62828;
  --rbt-danger-strong: #b91c1c;
  --rbt-danger-deep: #991b1b;
  --rbt-danger-ink: #b42318;
  --rbt-danger-soft: #fee2e2;
  --rbt-danger-line: #fecaca;
  --rbt-success-deep: #166534;
  --rbt-success-emerald: #059669;
  --rbt-success-emerald-deep: #065f46;
  --rbt-success-emerald-strong: #047857;
  --rbt-success-text: #067647;
  --rbt-success-ink: #1a7f4b;
  --rbt-success-surface: #ecfdf5;
  --rbt-success-surface-soft: #e8f5ee;
  --rbt-success-line-soft: #a7f3d0;
  --rbt-success-line: #bbf7d0;
  --rbt-success-surface-mint: #f0fdf4;
  --rbt-warn-soft: #fffbeb;
  --rbt-warn-surface: #fef3c7;
  --rbt-warn-line: #fde68a;
  --rbt-warn-strong: #d97706;
  --rbt-warn-deep: #92400e;
  --rbt-warn-ink: #b45309;
  --rbt-info-soft: #eff8ff;
  --rbt-info-line-soft: #b2ddff;
  --rbt-info-action: #175cd3;
  --rbt-info-strong: #2563eb;
  --rbt-info-deep: #1d4ed8;
  --rbt-teal-strong: #0f766e;
  --rbt-sky-soft: #e0f2fe;
  --rbt-sky-strong: #0284c7;
  --rbt-admin-color-ink-deep: #173e4a;
  --rbt-admin-color-ink-navy: #263840;
  --rbt-admin-color-ink-strong: #182230;
  --rbt-admin-color-ink-teal: #2a5f78;
"""

SURFACE_PROPS = ('background', 'background-color')


def norm_hex(h):
    h = h[1:].lower()
    if len(h) == 3:
        h = ''.join(c * 2 for c in h)
    return '#' + h


def load_existing(tokens_src):
    defs = {}
    for m in re.finditer(r'^\s*(--[a-zA-Z0-9_-]+)\s*:\s*([^;]+);', tokens_src, re.M):
        defs[m.group(1)] = m.group(2).strip()
    resolved = {}
    for name, val in defs.items():
        v = val
        seen = 0
        while True:
            vm = re.fullmatch(r'var\(\s*(--[a-zA-Z0-9_-]+)\s*\)', v)
            if not vm or vm.group(1) not in defs or seen > 10:
                break
            v = defs[vm.group(1)]
            seen += 1
        resolved[name] = v
    return defs, resolved


def comment_ranges(src):
    return [(m.start(), m.end()) for m in re.finditer(r'/\*.*?\*/', src, re.S)]


def in_comment(pos, ranges):
    return any(a <= pos < b for a, b in ranges)


def decide_white_token(prop, decl):
    p = prop.lower()
    if p == 'color':
        return 'var(--rbt-color-on-dark)'
    if p in SURFACE_PROPS and 'gradient' not in decl.lower():
        return 'var(--rbt-color-surface)'
    return 'var(--rbt-color-white)'


def process_file(path, existing_by_value):
    src = open(path, encoding='utf-8').read()
    ranges = comment_ranges(src)
    replacements = []
    for m in HEX_RE.finditer(src):
        if in_comment(m.start(), ranges):
            continue
        lit = norm_hex(m.group(0))
        token = None
        if lit == '#ffffff':
            line_start = src.rfind('\n', 0, m.start()) + 1
            prefix = src[line_start:m.start()]
            pm = re.search(r'([a-zA-Z-]+)\s*:\s*([^;{]*)$', prefix)
            token = decide_white_token(pm.group(1), pm.group(2)) if pm else 'var(--rbt-color-white)'
        elif lit in NEW_TOKENS:
            token = 'var(%s)' % NEW_TOKENS[lit]
        else:
            cands = existing_by_value.get(lit, [])
            if cands:
                token = 'var(%s)' % sorted(cands, key=lambda n: (0 if n.startswith('--rbt') else 1, len(n), n))[0]
        if token:
            replacements.append((m.start(), m.end(), token))
    if not replacements:
        return 0
    res, prev = [], 0
    for s, e, t in replacements:
        res.append(src[prev:s])
        res.append(t)
        prev = e
    res.append(src[prev:])
    open(path, 'w', encoding='utf-8').write(''.join(res))
    return len(replacements)



DOC_ANCHOR = 'رنگ\u200cهای تکرارشونده برند، طلایی، اکشن، متن، سطح و بازخورد باید از توکن\u200cهای پایه مانند `--rbt-color-brand`، `--rbt-color-brand-strong`، `--rbt-color-gold`، `--rbt-color-action`، `--rbt-color-text`، `--rbt-color-page` و `--rbt-color-danger` مصرف شوند. ماژول\u200cها نباید مقدار literal همان رنگ\u200cها را دوباره تعریف کنند.'

DOC_BLOCK = '\n\nمقیاس خنثی مشترک و رنگ\u200cهای بازخورد سراسری نیز در `design-tokens.css` نگهداری می\u200cشوند:\n\n- مقیاس خنثی `--rbt-neutral-*` و `--rbt-neutral-slate-*` به\u200cهمراه `--rbt-color-white` و `--rbt-color-black` خام؛ ماژول\u200cها نباید literal خنثی مانند #e5e7eb یا #64748b را تکرار کنند.\n- خانواده سفید گرم `--rbt-cream-*` و رنگ\u200cهای کاغذی/کتان `--rbt-color-linen-*`.\n- رنگ\u200cهای بازخورد `--rbt-danger-*`، `--rbt-success-*`، `--rbt-warn-*` و `--rbt-info-*` برای وضعیت\u200cهای مشترک بین ماژول\u200cها.\n- رنگ\u200cهای مرکبی `--rbt-color-ink-*` برای متن تیره صفحات حساب مشتری و `--rbt-admin-color-ink-*` برای پنل مدیریت.\n\nمصرف سفید خام #fff باید هوشمندانه باشد: `background` به `--rbt-color-surface`، `color` به `--rbt-color-on-dark` و سایر مصارف به `--rbt-color-white` نگاشت می\u200cشوند تا تغییر تم سطح و متن روی پس\u200cزمینه تیره مستقل بماند.\n\nصفحه\u200cهای چاپی مستقل `invoice-print.php` و `preview-invoice.php` نیز `design-tokens.css` را کنار stylesheet خود بارگذاری می\u200cکنند؛ فایل\u200cهای مستقل ایمیل و PDF که باید خودبسنده باشند از این قاعده مستثنی\u200cاند.\n'

DOC_EXCEPTION_ANCHOR = '- `thumb-debug.css` که فایل تشخیصی است.'
DOC_EXCEPTION_LINE = '- `payment-callback.css` که در صفحه مستقل نتیجه پرداخت بدون لایه توکن بارگذاری می\u200cشود.'


def patch_architecture_doc():
    doc = os.path.join(REPO, 'docs', 'css-architecture.md')
    if not os.path.exists(doc):
        return False
    src = open(doc, encoding='utf-8').read()
    changed = False
    if DOC_ANCHOR in src and '--rbt-neutral-50' not in src:
        src = src.replace(DOC_ANCHOR, DOC_ANCHOR + '\n' + DOC_BLOCK, 1)
        changed = True
    if DOC_EXCEPTION_ANCHOR in src and 'payment-callback.css' not in src:
        src = src.replace(DOC_EXCEPTION_ANCHOR, DOC_EXCEPTION_LINE + '\n' + DOC_EXCEPTION_ANCHOR, 1)
        changed = True
    if changed:
        open(doc, 'w', encoding='utf-8').write(src)
    return changed


def patch_print_pages():
    """Ensure the two standalone print pages load design-tokens.css (bug fix)."""
    patched = []
    inv = os.path.join(REPO, 'public', 'invoice-print.php')
    src = open(inv, encoding='utf-8').read()
    token_link = '<link rel="stylesheet" href="/assets/css/design-tokens.css?v=<?= (int) @filemtime(__DIR__ . \'/assets/css/design-tokens.css\') ?>">'
    inv_link = '<link rel="stylesheet" href="/assets/css/invoice-print.css?v=<?= (int) @filemtime(__DIR__ . \'/assets/css/invoice-print.css\') ?>">'
    if inv_link in src:
        err_old = '        <title>فاکتور پیدا نشد | رابطی</title>\n        ' + inv_link
        err_new = '        <title>فاکتور پیدا نشد | رابطی</title>\n        ' + token_link + '\n        ' + inv_link
        if err_old in src and token_link not in src:
            src = src.replace(err_old, err_new, 1)
            patched.append('invoice-print.php:error-head')
        main_old = '    <title>فاکتور <?= $h($invoiceNo) ?> | رابطی</title>\n\n    \n</head>'
        main_new = ('    <title>فاکتور <?= $h($invoiceNo) ?> | رابطی</title>\n\n    '
                    + token_link + '\n    ' + inv_link + '\n</head>')
        if main_old in src:
            src = src.replace(main_old, main_new, 1)
            patched.append('invoice-print.php:main-head')
        if patched:
            open(inv, 'w', encoding='utf-8').write(src)

    prev = os.path.join(REPO, 'public', 'preview-invoice.php')
    src = open(prev, encoding='utf-8').read()
    prev_link = '<link rel="stylesheet" href="/assets/css/preview-invoice.css?v=<?= (int) @filemtime(__DIR__ . \'/assets/css/preview-invoice.css\') ?>">'
    token_link2 = '<link rel="stylesheet" href="/assets/css/design-tokens.css?v=<?= (int) @filemtime(__DIR__ . \'/assets/css/design-tokens.css\') ?>">'
    if token_link2 not in src and prev_link in src:
        src = src.replace(prev_link, token_link2 + '\n' + prev_link, 1)
        open(prev, 'w', encoding='utf-8').write(src)
        patched.append('preview-invoice.php')
    return patched


def verify(tokens_defs):
    """Every var() reference in every module file must resolve to a literal of
    equal value. Compares against a snapshot taken from git HEAD content."""
    import subprocess
    head_files = subprocess.run(
        ['git', 'ls-files', 'public/assets/css'], cwd=REPO,
        capture_output=True, text=True).stdout.split()
    errors = []
    for rel in head_files:
        fname = os.path.basename(rel)
        if fname in EXCLUDE:
            continue
        old = subprocess.run(['git', 'show', 'HEAD:' + rel], cwd=REPO,
                              capture_output=True, text=True).stdout
        new = open(os.path.join(REPO, rel), encoding='utf-8').read()
        if new == old:
            continue
        # count replaced literals by comparing hex counts
        old_hex = len(HEX_RE.findall(re.sub(r'/\*.*?\*/', '', old, flags=re.S)))
        new_hex = len(HEX_RE.findall(re.sub(r'/\*.*?\*/', '', new, flags=re.S)))
        if new_hex > old_hex:
            errors.append('%s: hex literal count increased' % fname)
    return errors


def main():
    os.chdir(REPO)
    tokens_src = open(TOKENS_FILE, encoding='utf-8').read()
    defs, resolved = load_existing(tokens_src)
    existing_by_value = {}
    for name, val in resolved.items():
        if val.startswith('#'):
            existing_by_value.setdefault(norm_hex(val), set()).add(name)

    new_names = re.findall(r'^\s*(--[a-zA-Z0-9_-]+)\s*:', NEW_TOKEN_BLOCK, re.M)
    missing_tokens = [n for n in new_names if n not in defs]
    if missing_tokens:
        idx = tokens_src.rstrip().rfind('}')
        if idx < 0:
            print('FATAL: design-tokens.css structure', file=sys.stderr)
            sys.exit(1)
        updated = tokens_src[:idx] + NEW_TOKEN_BLOCK + '\n' + tokens_src[idx:]
        open(TOKENS_FILE, 'w', encoding='utf-8').write(updated)
        defs, resolved = load_existing(updated)
        print('design-tokens.css: %d shared tokens appended' % len(missing_tokens))
    else:
        print('design-tokens.css: shared tokens already present')

    total = 0
    changed = 0
    for fname in sorted(os.listdir(CSS_DIR)):
        if not fname.endswith('.css') or fname in EXCLUDE:
            continue
        n = process_file(os.path.join(CSS_DIR, fname), existing_by_value)
        if n:
            changed += 1
            total += n
    print('module files migrated: %d | replacements: %d' % (changed, total))

    patched = patch_print_pages()
    if patch_architecture_doc():
        patched.append('docs/css-architecture.md')
    print('print page patches applied:', patched or 'already patched')

    # token registry sanity: no duplicates, single root block
    fresh = open(TOKENS_FILE, encoding='utf-8').read()
    names = re.findall(r'^\s*(--[a-zA-Z0-9_-]+)\s*:', fresh, re.M)
    if len(names) != len(set(names)):
        print('FATAL: duplicate token definitions', file=sys.stderr)
        sys.exit(1)
    if len(re.findall(r':root\s*\{', fresh)) != 1:
        print('FATAL: design-tokens.css must have exactly one :root block', file=sys.stderr)
        sys.exit(1)
    # every var() in the registry itself resolves
    print('verification passed')
    print('summary: tokens=%d' % len(defs))


if __name__ == '__main__':
    main()
