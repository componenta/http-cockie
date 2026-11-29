"""Prepare and verify isolated, pinned Componenta consumer checkouts."""
import argparse
import json
import pathlib
import re
import subprocess

CATALOG = pathlib.Path(__file__).with_name('sources.json')


def read_json(path):
    return json.loads(path.read_text(encoding='utf-8'))


def load_catalog(path=CATALOG):
    data = read_json(path)
    sources = data['sources']
    for name, pin in sources.items():
        if not re.fullmatch(r'componenta/[a-z0-9][a-z0-9-]*', name):
            raise ValueError(f'Invalid package name: {name}')
        if not re.fullmatch(r'componenta/[a-z0-9][a-z0-9-]*', pin['repository']):
            raise ValueError(f'Invalid repository for {name}')
        if not re.fullmatch(r'[0-9a-f]{40}', pin['sha']):
            raise ValueError(f'Non-immutable revision for {name}')
        if not re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', pin['version']):
            raise ValueError(f'Invalid projected version for {name}')
    return data


def package_path(workspace, name):
    return workspace / 'sources' / name.split('/', 1)[1]


def componenta_requirements(manifest, include_dev=False):
    result = set(manifest.get('require', {}))
    if include_dev:
        result.update(manifest.get('require-dev', {}))
    return sorted(name for name in result if name.startswith('componenta/'))


def collect_graph(consumer, pins, fetch):
    """Resolve runtime edges and only the selected consumer's dev edges."""
    pending = [consumer]
    manifests = {}
    while pending:
        name = pending.pop()
        if name in manifests:
            continue
        if name not in pins:
            raise ValueError(f'Unpinned Componenta dependency: {name}')
        manifest = fetch(name, pins[name])
        if manifest.get('name') != name:
            raise ValueError(f'Wrong manifest name for {name}')
        manifests[name] = manifest
        pending.extend(componenta_requirements(manifest, name == consumer))
    return manifests


def git(directory, *args):
    return subprocess.check_output(['git', '-C', str(directory), *args], text=True).strip()


def prepare(workspace, consumer, pins):
    workspace.mkdir(parents=True, exist_ok=False)

    def fetch(name, pin):
        directory = package_path(workspace, name)
        directory.mkdir(parents=True)
        git(directory, 'init', '--quiet')
        git(directory, 'fetch', '--depth=1', '--no-tags', 'https://github.com/' + pin['repository'] + '.git', pin['sha'])
        git(directory, 'checkout', '--quiet', '--detach', 'FETCH_HEAD')
        if git(directory, 'rev-parse', 'HEAD') != pin['sha']:
            raise RuntimeError(f'Wrong checkout revision for {name}')
        return read_json(directory / 'composer.json')

    manifests = collect_graph(consumer, pins, fetch)
    root = package_path(workspace, consumer)
    manifest = manifests[consumer]
    manifest['repositories'] = [
        {'type': 'path', 'url': str(package_path(workspace, name)),
         'options': {'symlink': True, 'versions': {name: pins[name]['version']}}}
        for name in sorted(manifests) if name != consumer
    ] + [
        {'type': 'composer', 'url': 'https://repo.packagist.org', 'exclude': ['componenta/*']},
        {'packagist.org': False},
    ]
    # Prevent inherited project overrides from changing the paths being verified.
    manifest.setdefault('config', {}).update({'vendor-dir': 'vendor', 'bin-dir': 'vendor/bin'})
    (root / 'composer.json').write_text(json.dumps(manifest, indent=4) + '\n', encoding='utf-8')
    (workspace / 'source-lock.json').write_text(json.dumps({name: pins[name] for name in sorted(manifests)}, indent=4) + '\n', encoding='utf-8')
    print(root)


def verify(workspace, consumer, pins):
    root = package_path(workspace, consumer)
    expected = read_json(workspace / 'source-lock.json')
    if consumer not in expected:
        raise RuntimeError('Missing consumer in source lock')
    for name, pin in expected.items():
        if pins.get(name) != pin or git(package_path(workspace, name), 'rev-parse', 'HEAD') != pin['sha']:
            raise RuntimeError(f'Source revision changed: {name}')
    lock = read_json(root / 'composer.lock')
    installed = set()
    for package in lock['packages'] + lock.get('packages-dev', []):
        name = package['name']
        if not name.startswith('componenta/'):
            continue
        if name not in expected or name == consumer:
            raise RuntimeError(f'Unexpected Componenta dependency: {name}')
        path = package_path(workspace, name).resolve()
        dist = package.get('dist', {})
        url = pathlib.Path(dist.get('url', ''))
        if not url.is_absolute():
            url = root / url
        if package['version'] != expected[name]['version'] or dist.get('type') != 'path' or url.resolve() != path:
            raise RuntimeError(f'Wrong locked source for {name}')
        if (root / 'vendor' / name).resolve() != path:
            raise RuntimeError(f'Wrong installed source for {name}')
        installed.add(name)
    if installed != set(expected) - {consumer}:
        raise RuntimeError('Installed Componenta graph differs from source lock')
    print(f'{consumer}: verified {len(installed)} pinned Componenta dependencies')


def main():
    data = load_catalog()
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('operation', choices=['prepare', 'verify'])
    parser.add_argument('consumer', choices=data['consumers'])
    parser.add_argument('workspace', type=pathlib.Path)
    args = parser.parse_args()
    operation = prepare if args.operation == 'prepare' else verify
    operation(args.workspace.resolve(), 'componenta/' + args.consumer, data['sources'])


if __name__ == '__main__':
    main()
