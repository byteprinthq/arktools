"""Writes resources/lang and resources/activity from tests/words/*.txt (key|en|ar|de|fr|es|ru|zh)."""
import io, os

LANGS = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans']


def read(name):
    rows = {}
    for line in io.open(os.path.join('tests', 'words', name), encoding='utf8').read().split('\n'):
        if line:
            parts = line.split('|')
            assert len(parts) == 8, parts[0]
            assert parts[0] not in rows, parts[0]
            rows[parts[0]] = parts[1:]
    return rows


def php(value):
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"


def nest(rows, at):
    tree = {}
    for key, values in rows.items():
        node = tree
        *path, last = key.split('.')
        for part in path:
            node = node.setdefault(part, {})
        node[last] = values[at]
    return tree


def dump(tree, depth=1):
    pad = '    ' * depth
    out = ''
    for key, value in tree.items():
        if isinstance(value, dict):
            out += f"{pad}{php(key)} => [\n{dump(value, depth + 1)}{pad}],\n"
        else:
            out += f"{pad}{php(key)} => {php(value)},\n"
    return out


def write(folder, lang, name, tree):
    os.makedirs(f'resources/{folder}/{lang}', exist_ok=True)
    io.open(f'resources/{folder}/{lang}/{name}.php', 'w', encoding='utf8', newline='\n').write('<?php\n\nreturn [\n' + dump(tree) + '];\n')


for at, lang in enumerate(LANGS):
    for code in [lang] + (['zh'] if lang == 'zh-Hans' else []):
        write('lang', code, 'ui', nest(read('ui.txt') , at))
        write('lang', code, 'settings', nest(read('settings.txt'), at))
        write('activity', code, 'activity', {'server': {'arktools': nest(read('activity.txt'), at)}})
        write('lang', code, 'zrzur', {key: values[at] for key, values in read('zrzur.txt').items()})
        flat = read('plans.txt')
        write('lang', code, 'plans', {key: values[at] for key, values in flat.items()})
