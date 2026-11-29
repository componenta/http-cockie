import importlib.util
import pathlib
import unittest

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


if __name__ == '__main__':
    unittest.main()
