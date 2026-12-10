"""Genera las reglas `html.dark .<utilidad>` para las clases de color claras
que usan las vistas Blade y las islas de Vue. Solo emite lo que realmente se
usa en el proyecto y las escribe dentro de `resources/css/dark.css`.

Uso: python scripts/dark-utilities.py
"""

import glob
import re

BG = {
    'white': '--ios-srf-solid',
    'slate-50': '--ios-srf-muted',
    'slate-100': '--ios-srf-soft',
    'slate-200': '--ios-srf-strong',
    'slate-300': '--ios-srf-stronger',
    'gray-50': '--ios-srf-muted',
    'gray-100': '--ios-srf-soft',
    'gray-200': '--ios-srf-strong',
    'gray-300': '--ios-srf-stronger',
    'stone-50': '--ios-srf-muted',
    'stone-100': '--ios-srf-soft',
    'indigo-50': '--ios-tint-soft',
    'indigo-100': '--ios-tint-soft-2',
    'indigo-200': '--ios-tint-soft-3',
    'primary-50': '--ios-tint-soft',
    'primary-100': '--ios-tint-soft-2',
    'primary-200': '--ios-tint-soft-3',
    'violet-50': '--ios-violet-soft',
    'violet-100': '--ios-violet-soft-2',
    'violet-200': '--ios-violet-line',
    'emerald-50': '--ios-success-soft',
    'emerald-100': '--ios-success-soft-2',
    'emerald-200': '--ios-success-line',
    'teal-50': '--ios-success-soft',
    'teal-100': '--ios-success-soft-2',
    'cyan-50': '--ios-info-soft',
    'cyan-100': '--ios-info-soft-2',
    'sky-50': '--ios-info-soft',
    'sky-100': '--ios-info-soft-2',
    'sky-200': '--ios-info-line',
    'amber-50': '--ios-warning-soft',
    'amber-100': '--ios-warning-soft-2',
    'amber-200': '--ios-warning-line',
    'orange-50': '--ios-warning-soft-3',
    'orange-100': '--ios-warning-soft-4',
    'orange-200': '--ios-warning-line-2',
    'rose-50': '--ios-danger-soft',
    'rose-100': '--ios-danger-soft-2',
    'rose-200': '--ios-danger-line',
    'red-50': '--ios-danger-soft',
    'red-100': '--ios-danger-soft-2',
    'red-200': '--ios-danger-line',
}

TEXT = {
    'slate-950': '--ios-text',
    'slate-900': '--ios-text',
    'slate-800': '--ios-text',
    'slate-700': '--ios-text-2',
    'slate-600': '--ios-text-3',
    'slate-500': '--ios-text-muted',
    'slate-400': '--ios-text-faint',
    'slate-300': '--ios-text-ghost',
    'gray-950': '--ios-text',
    'gray-900': '--ios-text',
    'gray-800': '--ios-text',
    'gray-700': '--ios-text-2',
    'gray-600': '--ios-text-3',
    'gray-500': '--ios-text-muted',
    'gray-400': '--ios-text-faint',
    'gray-300': '--ios-text-ghost',
    'indigo-950': '--ios-tint-deep',
    'indigo-900': '--ios-tint-deep',
    'indigo-800': '--ios-tint-deep',
    'indigo-700': '--ios-tint-strong',
    'indigo-600': '--ios-tint-fg',
    'indigo-500': '--ios-tint-fg',
    'primary-700': '--ios-tint-strong',
    'primary-600': '--ios-tint-fg',
    'primary-500': '--ios-tint-fg',
    'violet-800': '--ios-violet-deep',
    'violet-700': '--ios-violet-deep',
    'violet-600': '--ios-violet',
    'violet-500': '--ios-violet',
    'emerald-800': '--ios-success-text',
    'emerald-700': '--ios-success-text',
    'emerald-600': '--ios-success-text-2',
    'emerald-500': '--ios-success-text-2',
    'teal-700': '--ios-success-text',
    'teal-600': '--ios-success-text-2',
    'amber-900': '--ios-warning-text',
    'amber-800': '--ios-warning-text',
    'amber-700': '--ios-warning-text-2',
    'amber-600': '--ios-warning-text-3',
    'amber-500': '--ios-warning-text-3',
    'orange-700': '--ios-warning-deep',
    'orange-600': '--ios-warning-deep-2',
    'rose-900': '--ios-danger-text-2',
    'rose-800': '--ios-danger-text-2',
    'rose-700': '--ios-danger-text-2',
    'rose-600': '--ios-danger-text',
    'rose-500': '--ios-danger-text',
    'sky-800': '--ios-info-text',
    'sky-700': '--ios-info-text',
    'sky-600': '--ios-info-text-2',
    'sky-500': '--ios-info-text-2',
}

LINE = {
    'slate-100': '--ios-line-soft',
    'slate-200': '--ios-line',
    'slate-300': '--ios-line-strong',
    'gray-100': '--ios-line-soft',
    'gray-200': '--ios-line',
    'gray-300': '--ios-line-strong',
    'indigo-100': '--ios-tint-line',
    'indigo-200': '--ios-tint-line',
    'indigo-300': '--ios-tint-line',
    'primary-100': '--ios-tint-line',
    'primary-200': '--ios-tint-line',
    'primary-300': '--ios-tint-line',
    'violet-100': '--ios-violet-line',
    'violet-200': '--ios-violet-line',
    'emerald-100': '--ios-success-line',
    'emerald-200': '--ios-success-line',
    'teal-100': '--ios-success-line',
    'amber-100': '--ios-warning-line',
    'amber-200': '--ios-warning-line',
    'amber-300': '--ios-warning-line',
    'orange-200': '--ios-warning-line-2',
    'rose-100': '--ios-danger-line',
    'rose-200': '--ios-danger-line',
    'sky-100': '--ios-info-line',
    'sky-200': '--ios-info-line',
}

RING = dict(LINE)
RING['white'] = '--ios-line'
RING['primary-400'] = '--ios-tint-line'

TABLES = {
    'bg': (BG, 'background-color'),
    'text': (TEXT, 'color'),
    'border': (LINE, 'border-color'),
    'ring': (RING, '--tw-ring-color'),
    'divide': (LINE, 'border-color'),
    'from': (BG, '--tw-gradient-from'),
    'via': (BG, '--tw-gradient-via'),
    'to': (BG, '--tw-gradient-to'),
}

VARIANTS = {
    'hover': ':hover',
    'focus': ':focus',
    'focus-visible': ':focus-visible',
    'active': ':active',
    'disabled': ':disabled',
    'group-hover': ':is(:where(.group):hover *)',
    'group-focus-within': ':is(:where(.group):focus-within *)',
    'peer-checked': ':is(:where(.peer):checked ~ *)',
    'peer-focus': ':is(:where(.peer):focus ~ *)',
    'peer-focus-visible': ':is(:where(.peer):focus-visible ~ *)',
}

TOKEN_RE = re.compile(
    r'(?:(?P<variant>(?:[a-z-]+:)+))?'
    r'(?P<kind>bg|text|border|ring|divide|from|via|to)-'
    r'(?P<shade>(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|primary|violet|purple|pink|rose|white)'
    r'(?:-\d{2,3})?)'
    r'(?:/(?P<alpha>\d{1,3}))?'
)


def escape(cls):
    return re.sub(r'([:/.%#!])', r'\\\1', cls)


def collect():
    found = set()
    files = glob.glob('resources/views/**/*.blade.php', recursive=True)
    files += glob.glob('resources/js/**/*.vue', recursive=True)

    for path in files:
        with open(path, encoding='utf-8', newline='') as handle:
            source = handle.read()

        for match in TOKEN_RE.finditer(source):
            # `dark:` ya tiene su propio tratamiento.
            window = source[max(0, match.start() - 6) : match.start()]
            if window.endswith('dark:'):
                continue

            found.add(match.group(0))

    return sorted(found)


def rule(token):
    match = TOKEN_RE.fullmatch(token)

    if not match:
        return None

    kind, shade = match.group('kind'), match.group('shade')
    alpha, variant = match.group('alpha'), match.group('variant')
    table, prop = TABLES[kind]

    if shade not in table:
        return None

    token_name = table[shade]

    if alpha and int(alpha) < 60 and shade == 'white':
        return None

    if alpha:
        value = f'color-mix(in srgb, var({token_name}) {alpha}%, transparent)'
    else:
        value = f'var({token_name})'

    suffix = ''

    for segment in filter(None, (variant or '').split(':')):
        if segment not in VARIANTS:
            return None

        suffix += VARIANTS[segment]

    selector = f'html.dark .{escape(token)}{suffix}'

    if kind == 'divide':
        # Tailwind pinta el separador en los hijos y envuelve el selector en
        # `:where()`. Remapear el contenedor no sirve: `border-color` no se
        # hereda y el hijo conserva el color claro (línea blanca en oscuro).
        selector = f'html.dark .{escape(token)}{suffix} > :not(:last-child)'

    return f'{selector} {{ {prop}: {value}; }}'


def main():
    rules = [rule(token) for token in collect()]
    rules = [entry for entry in rules if entry]

    path = 'resources/css/dark.css'
    raw = open(path, encoding='utf-8', newline='').read()
    crlf = '\r\n' in raw
    text = raw.replace('\r\n', '\n')

    start = text.index('/* ------------------------------------------------------------------ *\n * Utilidades Tailwind')
    end = text.index('/* ------------------------------------------------------------------ *\n * Interruptor de tema')

    header = (
        '/* ------------------------------------------------------------------ *\n'
        ' * Utilidades Tailwind claras -> tokens oscuros\n'
        ' * Generado por `scripts/dark-utilities.py`.\n'
        ' * ------------------------------------------------------------------ */\n'
    )

    section = header + '\n'.join(rules) + '\n\n'
    output = text[:start] + section + text[end:]

    if crlf:
        output = output.replace('\n', '\r\n')

    with open(path, 'w', encoding='utf-8', newline='') as handle:
        handle.write(output)

    print(f'{len(rules)} reglas escritas en {path}')


main()

