import importlib.util
import pathlib
import unittest
import json
import tempfile
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('prepare_consumer', pathlib.Path(__file__).with_name('prepare-consumer.py'))
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


class GraphTest(unittest.TestCase):
    def test_only_root_dev_and_transitive_runtime_are_selected(self):
        manifests = {
            'componenta/root': {'name': 'componenta/root', 'require': {'componenta/runtime': '^1'}, 'require-dev': {'componenta/test': '^1'}},
            'componenta/runtime': {'name': 'componenta/runtime', 'require': {'componenta/shared': '^1'}, 'require-dev': {'componenta/not-needed': '^1'}},
            'componenta/test': {'name': 'componenta/test', 'require': {'componenta/shared': '^1'}},
            'componenta/shared': {'name': 'componenta/shared'},
        }
        graph = gate.collect_graph('componenta/root', manifests, lambda name, pin: pin)
        self.assertEqual(set(manifests), set(graph))

    def test_unknown_dependency_fails_closed(self):
        manifests = {'componenta/root': {'name': 'componenta/root', 'require': {'componenta/missing': '*'}}}
        with self.assertRaisesRegex(ValueError, 'Unpinned Componenta dependency'):
            gate.collect_graph('componenta/root', manifests, lambda name, pin: pin)

    def test_package_name_mismatch_rejected(self):
        with self.assertRaisesRegex(ValueError, 'Wrong manifest name'):
            gate.collect_graph('componenta/root', {'componenta/root': {}}, lambda name, pin: {'name': 'componenta/other'})


class SourceLockTest(unittest.TestCase):
    def setUp(self):
        self.directory = tempfile.TemporaryDirectory()
        self.addCleanup(self.directory.cleanup)
        self.workspace = pathlib.Path(self.directory.name)
        self.root = self.workspace / 'sources' / 'root'
        self.dep = self.workspace / 'sources' / 'dep'
        self.root.mkdir(parents=True)
        self.dep.mkdir()
        self.pins = {
            'componenta/root': {'repository': 'componenta/root', 'sha': 'a' * 40, 'version': '1.0.0'},
            'componenta/dep': {'repository': 'componenta/dep', 'sha': 'b' * 40, 'version': '2.0.0'},
        }
        (self.workspace / 'source-lock.json').write_text(json.dumps(self.pins))
        self.lock = {'packages': [{'name': 'componenta/dep', 'version': '2.0.0', 'dist': {'type': 'path', 'url': str(self.dep)}}]}
        vendor = self.root / 'vendor' / 'componenta'
        vendor.mkdir(parents=True)
        (vendor / 'dep').symlink_to(self.dep, target_is_directory=True)
        self.git = patch.object(gate, 'git', side_effect=lambda directory, *args: self.pins['componenta/' + directory.name]['sha'])
        self.git.start()
        self.addCleanup(self.git.stop)

    def verify(self):
        (self.root / 'composer.lock').write_text(json.dumps(self.lock))
        gate.verify(self.workspace, 'componenta/root', self.pins)

    def test_exact_pinned_path_is_accepted(self):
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
        link = self.root / 'vendor' / 'componenta' / 'dep'
        link.unlink()
        link.symlink_to(self.root, target_is_directory=True)
        with self.assertRaisesRegex(RuntimeError, 'Wrong installed source'):
            self.verify()

    def test_missing_dependency_is_rejected(self):
        self.lock['packages'] = []
        with self.assertRaisesRegex(RuntimeError, 'Installed Componenta graph differs'):
            self.verify()


if __name__ == '__main__':
    unittest.main()
