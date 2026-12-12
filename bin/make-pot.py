import re, os, sys, json
root = sys.argv[1]
fn = r"(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e|_x|_n)"
pat = re.compile(fn + r"\(\s*(['\"])((?:\\.|(?!\1).)*)\1\s*,\s*(?:(['\"])((?:\\.|(?!\3).)*)\3\s*,\s*)?(['\"])boltchat-ai\5")
pat_n = re.compile(r"_n\(\s*'((?:\\.|[^'])*)'\s*,\s*'((?:\\.|[^'])*)'\s*,[^,]+,\s*'boltchat-ai'")
entries = {}
for d, _, files in os.walk(root):
    if any(x in d for x in ('/vendor', '/tests', '/node_modules', '/build', '/assets/dist', '/.git')):
        continue
    for f in files:
        if not f.endswith(('.php', '.js')):
            continue
        p = os.path.join(d, f)
        rel = os.path.relpath(p, root)
        src = open(p, encoding='utf-8').read()
        for m in pat.finditer(src):
            line = src.count('\n', 0, m.start()) + 1
            s = m.group(2)
            q = m.group(1)
            s = s.replace("\\" + q, q)
            ctx = None
            if m.group(0).startswith('_x(') and m.group(4) is not None:
                ctx = m.group(4)
            entries.setdefault((ctx, s), []).append(f"{rel}:{line}")
def esc(s): return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n')
out = ['# Copyright (C) 2026 StackBolt', '# This file is distributed under the GPL-2.0-or-later.', 'msgid ""', 'msgstr ""',
 '"Project-Id-Version: BoltChat AI 0.1.0\\n"', '"MIME-Version: 1.0\\n"', '"Content-Type: text/plain; charset=UTF-8\\n"',
 '"Content-Transfer-Encoding: 8bit\\n"', '"X-Domain: boltchat-ai\\n"', '']
for (ctx, s), refs in sorted(entries.items(), key=lambda e: e[1][0]):
    out.append('#: ' + ' '.join(refs[:4]))
    if ctx: out.append(f'msgctxt "{esc(ctx)}"')
    out.append(f'msgid "{esc(s)}"'); out.append('msgstr ""'); out.append('')
open(os.path.join(root, 'languages', 'boltchat-ai.pot'), 'w').write('\n'.join(out))
print(len(entries), 'strings')
