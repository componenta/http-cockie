import importlib.util
import json
import pathlib
import subprocess
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('prepare_consumer', pathlib.Path(__file__).with_name('prepare-consumer.py'))
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


class SourceIntegrityTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.workspace = pathlib.Path(directory.name)
        self.root_name = 'componenta/root'
        self.dep_name = 'componenta/dep'
        self.root = self.workspace / 'sources' / 'root'
        self.dep = self.workspace / 'sources' / 'dep'
        self.manifests = {
            self.root_name: {'name': self.root_name, 'require': {self.dep_name: '^2.0'}},
            self.dep_name: {'name': self.dep_name},
        }
        self.pins = {}
        for name, path, version in [(self.root_name, self.root, '1.0.0'), (self.dep_name, self.dep, '2.0.0')]:
            path.mkdir(parents=True)
            (path / 'composer.json').write_text(json.dumps(self.manifests[name]))
            (path / 'Source.php').write_text('<?php return true;\n')
            self.git(path, 'init', '--quiet')
            self.git(path, 'add', '.')
            self.git(path, '-c', 'user.name=Test', '-c', 'user.email=test@example.test', 'commit', '--quiet', '-m', 'fixture')
            self.pins[name] = {'repository': name, 'sha': self.git(path, 'rev-parse', 'HEAD'), 'version': version}
        self.source_lock = self.workspace / 'source-lock.json'
        self.source_lock.write_text(json.dumps(self.pins))
        manifest = dict(self.manifests[self.root_name])
        manifest['repositories'] = [
            {'type': 'path', 'url': str(self.dep), 'options': {'symlink': True, 'versions': {self.dep_name: '2.0.0'}}},
            {'type': 'composer', 'url': 'https://repo.packagist.org', 'exclude': ['componenta/*']},
            {'packagist.org': False},
        ]
        manifest['config'] = {'vendor-dir': 'vendor', 'bin-dir': 'vendor/bin'}
        (self.root / 'composer.json').write_text(json.dumps(manifest))
        self.lock = {'packages': [{'name': self.dep_name, 'version': '2.0.0', 'dist': {'type': 'path', 'url': str(self.dep)}}]}
        self.vendor = self.root / 'vendor' / 'componenta'
        self.vendor.mkdir(parents=True)
        (self.vendor / 'dep').symlink_to(self.dep, target_is_directory=True)

    @staticmethod
    def git(directory, *args):
        return subprocess.check_output(['git', '-C', str(directory), *args], text=True).strip()

    def verify(self):
        (self.root / 'composer.lock').write_text(json.dumps(self.lock))
        gate.verify(self.workspace, self.root_name, self.pins)

    def test_prepared_checkout_is_accepted(self):
        self.verify()

    def test_modified_dependency_is_rejected_even_with_same_head(self):
        (self.dep / 'Source.php').write_text('<?php return false;\n')
        with self.assertRaisesRegex(RuntimeError, 'Source files changed'):
            self.verify()

    def test_modified_root_code_is_rejected_even_with_same_head(self):
        (self.root / 'Source.php').write_text('<?php return false;\n')
        with self.assertRaisesRegex(RuntimeError, 'Source files changed'):
            self.verify()

    def test_untracked_source_is_rejected(self):
        (self.dep / 'Extra.php').write_text('<?php return false;\n')
        with self.assertRaisesRegex(RuntimeError, 'Unexpected untracked files'):
            self.verify()

    def test_changed_root_manifest_is_rejected(self):
        data = json.loads((self.root / 'composer.json').read_text())
        data['require'] = {}
        (self.root / 'composer.json').write_text(json.dumps(data))
        with self.assertRaisesRegex(RuntimeError, 'Prepared manifest differs'):
            self.verify()

    def test_truncated_source_lock_is_rejected_even_with_matching_composer_lock(self):
        self.source_lock.write_text(json.dumps({self.root_name: self.pins[self.root_name]}))
        self.lock['packages'] = []
        with self.assertRaisesRegex(RuntimeError, 'Source lock differs'):
            self.verify()

    def test_untracked_vendor_files_and_generated_lock_are_allowed(self):
        (self.root / 'vendor' / 'autoload.php').write_text('<?php\n')
        self.verify()

    def test_published_package_cannot_satisfy_the_gate(self):
        self.lock['packages'][0]['dist']['type'] = 'zip'
        with self.assertRaisesRegex(RuntimeError, 'Wrong locked source'):
            self.verify()

    def test_wrong_projected_version_is_rejected(self):
        self.lock['packages'][0]['version'] = '1.9.0'
        with self.assertRaisesRegex(RuntimeError, 'Wrong locked source'):
            self.verify()

    def test_wrong_installed_checkout_is_rejected(self):
        link = self.vendor / 'dep'
        link.unlink()
        link.symlink_to(self.root, target_is_directory=True)
        with self.assertRaisesRegex(RuntimeError, 'Wrong installed source'):
            self.verify()

    def test_missing_dependency_is_rejected(self):
        self.lock['packages'] = []
        with self.assertRaisesRegex(RuntimeError, 'Installed Componenta graph differs'):
            self.verify()

    def test_wrong_commit_is_rejected(self):
        (self.dep / 'Source.php').write_text('<?php return false;\n')
        self.git(self.dep, 'add', '.')
        self.git(self.dep, '-c', 'user.name=Test', '-c', 'user.email=test@example.test', 'commit', '--quiet', '-m', 'changed')
        with self.assertRaisesRegex(RuntimeError, 'Source revision changed'):
            self.verify()


if __name__ == '__main__':
    unittest.main()
