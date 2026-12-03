#!/usr/bin/env python3
"""Build an upload zip with the correct root and PRINT the upload instruction.
Usage: make_zip.py OUT.zip SRC_HOME_DIR path1 [path2 ...]
SRC_HOME_DIR is a folder shaped like the server HOME (it contains public_html/ and maybe private/).
Paths are relative to it, e.g. public_html/members/action-plan/index.html
Rule: if every path is under public_html/ -> zip root is public_html (upload into public_html).
      if any path is under private/      -> zip root is HOME (upload into the home folder)."""
import sys, zipfile, os
out, src, *paths = sys.argv[1:]
has_private = any(p.startswith('private/') for p in paths)
bad = [p for p in paths if not (p.startswith('public_html/') or p.startswith('private/'))]
if bad: sys.exit('Paths must start with public_html/ or private/: %s' % bad)
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for p in paths:
        z.write(os.path.join(src, p), p if has_private else p[len('public_html/'):])
names = zipfile.ZipFile(out).namelist()
print('Zip contents:'); [print('  ' + n) for n in names]
if has_private:
    print('UPLOAD INTO: the HOME folder (the one that contains public_html and private). Extract destination must be the home folder, NOT /public_html.')
else:
    print('UPLOAD INTO: public_html. Extract destination must say /public_html.')
