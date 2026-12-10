#!/usr/bin/env python3
"""Package only the two components owned by this repository; never local secrets."""
import io
import pathlib
import re
import subprocess
import sys
import tarfile

COMPONENTS = ('wp-content/themes/imania-store',
              'wp-content/plugins/imania-pricing-engine')
EXCLUDED_PARTS = {'.git', '.github', '.vscode', 'node_modules', 'vendor', 'tests',
                  'docs', 'scripts', 'sass', '__pycache__'}
EXCLUDED_NAMES = {'composer.json', 'composer.lock', 'package.json',
                  'package-lock.json', 'yarn.lock', 'phpcs.xml.dist', 'LICENSE'}


def package(root, destination, commit):
    if not re.fullmatch(r'[a-f0-9]{40}', commit):
        raise ValueError('A full Git commit SHA is required')
    tracked = subprocess.check_output(
        ['git', 'ls-files', '-z', '--', *COMPONENTS], cwd=root).split(b'\0')
    with tarfile.open(destination, 'w:gz') as archive:
        for raw in tracked:
            if not raw:
                continue
            relative = pathlib.PurePosixPath(raw.decode())
            if (any(p in EXCLUDED_PARTS or p.startswith('.') for p in relative.parts)
                    or relative.name in EXCLUDED_NAMES
                    or relative.suffix in {'.md', '.scss', '.map', '.sql', '.zip', '.wpress'}):
                continue
            source = root / relative
            if source.is_symlink() or any(p.is_symlink() for p in source.parents):
                raise ValueError(f'Symlink is not allowed: {relative}')
            if not source.is_file():
                raise ValueError(f'Missing tracked file: {relative}')
            info = archive.gettarinfo(str(source), arcname=str(relative))
            info.uid = info.gid = 0
            info.uname = info.gname = ''
            info.mode = 0o644
            with source.open('rb') as stream:
                archive.addfile(info, stream)
        marker = tarfile.TarInfo(COMPONENTS[0] + '/deploy-version.txt')
        content = (commit + '\n').encode()
        marker.size, marker.mode = len(content), 0o644
        archive.addfile(marker, io.BytesIO(content))


if __name__ == '__main__':
    package(pathlib.Path(subprocess.check_output(
        ['git', 'rev-parse', '--show-toplevel'], text=True).strip()).resolve(),
        sys.argv[1], sys.argv[2])
