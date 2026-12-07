"""Detecta utilidades de color claras en las vistas que NO tienen remapeo oscuro.

Uso: python scripts/dark-gaps.py

Las clases que aparecen en el listado se están pintando igual en tema claro y
oscuro, así que conviene revisarlas una por una (muchas veces son deliberadas:
texto blanco o blanco translúcido sobre paneles ya oscuros).
"""

import collections
import glob
import re

COLORS = (
    'slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|primary'
)
KINDS = 'bg|text|border|ring|divide|from|via|to'

shade_re = re.compile(
    r'(?<![\w:/-])(?:(?:[a-z-]+:)+)?(?:' + KINDS + r')-(?:' + COLORS + r')-(?:50|100|200|300)(?![\d])(?:/\d{1,3})?'
)
white_re = re.compile(r'(?<![\w:/-])(?:(?:[a-z-]+:)+)?(?:' + KINDS + r')-white(?![\w])(?:/\d{1,3})?')

handled = set()

with open('resources/css/dark.css', encoding='utf-8', newline='') as handle:
    for line in handle:
        match = re.match(r'html\.dark \.((?:[^\\: ]|\\.)+)', line)

        if match:
            # La clase puede venir con pseudo-clase o con `:is(...)` de grupo.
            handled.add(match.group(1).replace(chr(92), ''))

gaps = collections.Counter()
files = glob.glob('resources/views/**/*.blade.php', recursive=True)
files += glob.glob('resources/js/**/*.vue', recursive=True)

for path in files:
    if path.endswith('welcome.blade.php'):
        continue

    with open(path, encoding='utf-8', newline='') as handle:
        source = handle.read()

    for match in list(shade_re.finditer(source)) + list(white_re.finditer(source)):
        token = match.group(0)

        if token.startswith('dark:'):
            continue

        if token not in handled:
            gaps[token] += 1

for token, count in sorted(gaps.items()):
    print(count, token)

print('---')
print('huecos:', len(gaps))
