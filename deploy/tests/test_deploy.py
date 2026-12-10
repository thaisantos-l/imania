"""Exercise real file publication and rollback in an isolated fake cPanel home."""
import fcntl
import importlib.util
import io
import os
from pathlib import Path
import shutil
import subprocess
import tarfile
import tempfile
import unittest

DEPLOY = Path(__file__).resolve().parents[1]
SHA = 'a' * 40
THEME = 'wp-content/themes/imania-store'
PLUGIN = 'wp-content/plugins/imania-pricing-engine'


class RemoteDeployTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.home = Path(self.temp.name).resolve()
        self.root = self.home / 'hml'
        self.state = self.home / '.imania-deploy-hml'
        self.release = '1-1-' + SHA
        for directory in [THEME, PLUGIN, 'wp-admin', 'wp-includes',
                          'wp-content/uploads', 'wp-content/plugins/woocommerce']:
            (self.root / directory).mkdir(parents=True, exist_ok=True)
        self.protected = ['wp-config.php', 'database.sql', '.htaccess',
                          'wp-content/uploads/photo.jpg',
                          'wp-content/plugins/woocommerce/woocommerce.php']
        for filename in self.protected:
            (self.root / filename).write_text('preserve this')
        (self.root / THEME / 'old.php').write_text('previous theme')
        (self.root / PLUGIN / 'old.php').write_text('previous plugin')
        (self.state / 'incoming').mkdir(parents=True)
        (self.state / 'target').write_text(str(self.root) + '\n')
        (self.state / 'current').write_text('previous-commit\n')
        self.bin = self.home / 'bin'
        self.bin.mkdir()
        # Only HTTP and waiting are simulated. directory swaps, tar, backups and locks are real.
        self.executable('curl', '''#!/usr/bin/env python3
import os, sys
if os.environ.get('FAIL_HEALTH'):
    sys.exit(22)
if 'deploy-version.txt' in sys.argv[-1]:
    print(os.environ['TEST_SHA'])
else:
    print('200', end='')
''')
        self.executable('sleep', '#!/bin/sh\nexit 0\n')
        if not shutil.which('flock'):
            # macOS lacks the flock CLI; use the same inherited descriptor lock.
            self.executable('flock', '''#!/usr/bin/env python3
import fcntl, sys
try:
    fcntl.flock(int(sys.argv[-1]), fcntl.LOCK_EX | fcntl.LOCK_NB)
except BlockingIOError:
    sys.exit(1)
''')
        self.env = dict(os.environ, HOME=str(self.home),
                        PATH=str(self.bin) + os.pathsep + os.environ['PATH'], TEST_SHA=SHA)
        self.make_archive()

    def executable(self, name, text):
        path = self.bin / name
        path.write_text(text)
        path.chmod(0o755)

    def make_archive(self, extra=None):
        files = {THEME + '/style.css': 'new style', THEME + '/functions.php': '<?php',
                 THEME + '/deploy-version.txt': SHA + '\n',
                 PLUGIN + '/imania-pricing-engine.php': '<?php // new plugin'}
        if extra:
            files.update(extra)
        with tarfile.open(self.state / 'incoming' / (self.release + '.tar.gz'), 'w:gz') as archive:
            for name, value in files.items():
                info = tarfile.TarInfo(name)
                info.mode = 0o644
                data = value.encode()
                info.size = len(data)
                archive.addfile(info, io.BytesIO(data))

    def run_deploy(self, success=True, **env):
        result = subprocess.run(['bash', str(DEPLOY / 'remote.sh'), str(self.root),
                                 self.release, SHA], env=dict(self.env, **env),
                                capture_output=True, text=True)
        self.assertEqual(result.returncode == 0, success, result.stdout + result.stderr)
        for filename in self.protected:
            self.assertEqual((self.root / filename).read_text(), 'preserve this')
        return result

    def test_success_removes_obsolete_files_only_in_managed_components(self):
        self.run_deploy()
        self.assertFalse((self.root / THEME / 'old.php').exists())
        self.assertFalse((self.root / PLUGIN / 'old.php').exists())
        self.assertEqual((self.root / THEME / 'style.css').read_text(), 'new style')
        self.assertEqual((self.state / 'current').read_text(), SHA + '\n')
        self.assertEqual((self.state / 'backups' / self.release / THEME / 'old.php').read_text(),
                         'previous theme')

    def test_failed_health_restores_both_components_and_previous_commit(self):
        result = self.run_deploy(False, FAIL_HEALTH='1')
        self.assertIn('restoring both components', result.stderr)
        self.assertEqual((self.root / THEME / 'old.php').read_text(), 'previous theme')
        self.assertEqual((self.root / PLUGIN / 'old.php').read_text(), 'previous plugin')
        self.assertFalse((self.root / THEME / 'style.css').exists())
        self.assertEqual((self.state / 'current').read_text(), 'previous-commit\n')

    def test_failure_between_component_swaps_restores_both(self):
        real_mv = shutil.which('mv')
        self.executable('mv', """#!/usr/bin/env python3
import os, sys
if '/files/wp-content/plugins/' in sys.argv[-2]:
    sys.exit(1)
os.execv(%r, [%r] + sys.argv[1:])
""" % (real_mv, real_mv))
        self.run_deploy(False)
        self.assertEqual((self.root / THEME / 'old.php').read_text(), 'previous theme')
        self.assertEqual((self.root / PLUGIN / 'old.php').read_text(), 'previous plugin')
        self.assertEqual((self.state / 'current').read_text(), 'previous-commit\n')

    def test_unapproved_target_is_rejected_before_changes(self):
        (self.state / 'target').write_text('/somewhere/else')
        self.run_deploy(False)
        self.assertTrue((self.root / THEME / 'old.php').exists())

    def test_symlink_component_is_rejected(self):
        external = self.home / 'production-theme'
        (self.root / THEME).rename(external)
        (self.root / THEME).symlink_to(external, target_is_directory=True)
        self.run_deploy(False)
        self.assertEqual((external / 'old.php').read_text(), 'previous theme')

    def test_traversal_and_unmanaged_paths_are_rejected(self):
        for bad in ['wp-config.php', THEME + '/../outside.php', '/tmp/escaped.php']:
            with self.subTest(path=bad):
                self.make_archive({bad: 'malicious'})
                self.run_deploy(False)
                # Failed releases retain their backup directory; use a new run ID.
                self.release = str(int(self.release.split('-')[0]) + 1) + '-1-' + SHA
        self.assertTrue((self.root / THEME / 'old.php').exists())

    def test_archive_symlink_is_rejected(self):
        path = self.state / 'incoming' / (self.release + '.tar.gz')
        with tarfile.open(path, 'w:gz') as archive:
            member = tarfile.TarInfo(THEME + '/escape')
            member.type, member.linkname = tarfile.SYMTYPE, '/tmp'
            archive.addfile(member)
        self.run_deploy(False)
        self.assertFalse((self.root / THEME / 'escape').exists())

    def test_concurrent_publish_is_rejected(self):
        with (self.state / 'deploy.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            result = self.run_deploy(False)
            self.assertIn('Another deployment holds the HML lock', result.stderr)
        self.assertTrue((self.root / THEME / 'old.php').exists())

    def test_second_deploy_preserves_environment_data(self):
        self.run_deploy()
        self.release = '2-1-' + SHA
        self.make_archive()
        self.run_deploy()
        self.assertEqual((self.state / 'backups' / self.release / 'previous-release').read_text(),
                         SHA + '\n')


class PackageTests(unittest.TestCase):
    def test_only_tracked_runtime_files_in_allowlisted_components_are_packaged(self):
        spec = importlib.util.spec_from_file_location('package', DEPLOY / 'package.py')
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp).resolve()
            subprocess.run(['git', 'init', '-q', str(root)], check=True)
            for filename in [THEME + '/style.css', PLUGIN + '/imania-pricing-engine.php',
                             THEME + '/.env', THEME + '/assets/style.scss',
                             THEME + '/node_modules/module.js', 'wp-config.php']:
                path = root / filename
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_text('fixture')
            subprocess.run(['git', 'add', '.'], cwd=root, check=True)
            (root / THEME / 'untracked-secret.php').write_text('secret')
            archive_path = root / 'release.tar.gz'
            module.package(root, archive_path, SHA)
            with tarfile.open(archive_path) as archive:
                self.assertEqual(set(archive.getnames()), {THEME + '/style.css',
                    PLUGIN + '/imania-pricing-engine.php', THEME + '/deploy-version.txt'})


if __name__ == '__main__':
    unittest.main()
