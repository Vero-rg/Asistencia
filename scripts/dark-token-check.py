"""Verifica que todos los tokens `--ios-*` usados estén definidos en ios.css."""

import glob
import re

defined = set()
used = {}

define_re = re.compile(r'(--ios-[a-z0-9-]+)\s*:')

# Definiciones: bloque claro en ios.css (y cualquier otro sitio que los defina).
for path in ['resources/css/ios.css', 'resources/css/dark.css']:
    with open(path, encoding='utf-8', newline='') as handle:
        for name in define_re.findall(handle.read()):
            defined.add(name)

paths = ['resources/css/ios.css', 'resources/css/dark.css']
paths += glob.glob('resources/views/**/*.blade.php', recursive=True)
paths += glob.glob('resources/js/**/*.vue', recursive=True)
paths += glob.glob('resources/js/**/*.js', recursive=True)

use_re = re.compile(r'var\((--ios-[a-z0-9-]+)')

for path in paths:
    with open(path, encoding='utf-8', newline='') as handle:
        for name in use_re.findall(handle.read()):
            used.setdefault(name, set()).add(path.split('asistencia')[-1])

missing = {name: files for name, files in used.items() if name not in defined}

for name, files in sorted(missing.items()):
    print('FALTA', name, '<-', ', '.join(sorted(files))[:160])

print('---')
print('definidos:', len(defined), 'usados:', len(used), 'faltantes:', len(missing))

# Tokens del tema claro que no se redefinen en oscuro (se quedarían claros).
light = set()
dark = set()

with open('resources/css/ios.css', encoding='utf-8', newline='') as handle:
    for name in define_re.findall(handle.read()):
        light.add(name)

with open('resources/css/dark.css', encoding='utf-8', newline='') as handle:
    for name in define_re.findall(handle.read()):
        dark.add(name)

pending = sorted(light - dark)

print('---')
print('luz:', len(light), 'oscuro:', len(dark), 'sin override:', len(pending))

for name in pending:
    print('SIN OVERRIDE', name)
