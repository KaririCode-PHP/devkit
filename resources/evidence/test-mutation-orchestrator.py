#!/usr/bin/env python3
import importlib.util
import pathlib
import unittest
import tempfile
import os
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('orchestrator', pathlib.Path(__file__).with_name('mutation-orchestrator.py'))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def report(category='killed', path='src/A.php', skipped=0):
    stats = {key: 0 for key in module.COUNTS}
    stats[module.CATEGORIES[category]] = 1
    stats['skippedCount'] = skipped
    stats['totalMutantsCount'] = 1 + skipped
    value = {key: [] for key in module.CATEGORIES}
    value[category] = [{'mutator': {'originalFilePath': path, 'mutatorName': 'Example',
                                     'originalStartLine': 1}, 'diff': 'diff'}]
    return dict(value, stats=stats)


class Contracts(unittest.TestCase):
    def test_lpt_partition_is_complete_deterministic_and_balanced(self):
        weights = {'a': 9, 'b': 8, 'c': 2, 'd': 1}
        groups = module.make_plan(list(weights), weights, 2)
        self.assertEqual([10, 10], [g['weight'] for g in groups])
        self.assertEqual(groups, module.make_plan(list(reversed(weights)), weights, 2))
        module.validate_plan({'schema': 1, 'groups': groups, 'sources': sorted(weights)})

    def test_duplicate_and_missing_sources_fail(self):
        with self.assertRaises(ValueError):
            module.make_plan(['a', 'a'], {'a': 1}, 2)
        with self.assertRaises(ValueError):
            module.validate_plan({'schema': 1, 'groups': [{'index': 0, 'paths': ['a']},
                 {'index': 1, 'paths': ['a']}], 'sources': ['a', 'b']})

    def test_normalization_is_checkout_independent(self):
        left = module.normalize_report(report(path='/runner/one/src/A.php'), ['src/A.php'])
        right = module.normalize_report(report(path='/runner/two/src/A.php'), ['src/A.php'])
        self.assertEqual(left, right)

    def test_wrong_source_and_incomplete_report_fail(self):
        with self.assertRaises(ValueError):
            module.normalize_report(report(), ['src/B.php'])
        value = report()
        value['killed'] = []
        with self.assertRaises(ValueError):
            module.normalize_report(value, ['src/A.php'])

    def test_timeout_and_skipped_semantics(self):
        counts, _, _ = module.normalize_report(report('timeouted', skipped=2), ['src/A.php'])
        self.assertEqual(100, module.metrics(counts)['msi'])
        self.assertEqual(0, module.metrics(counts, strict=True)['msi'])

    def test_historical_weights_cover_new_sources_and_timeouts(self):
        with tempfile.TemporaryDirectory() as root:
            previous = os.getcwd()
            try:
                os.chdir(root)
                pathlib.Path('A.php').write_text('a')
                pathlib.Path('B.php').write_text('b')
                weights = module.historical_weights(['A.php', 'B.php'], report('timeouted', 'A.php'))
                self.assertEqual({'A.php': 20, 'B.php': 20}, weights)
            finally:
                os.chdir(previous)

    def test_shards_aggregate_without_reference(self):
        value = {'schema': 1, 'sources': ['A.php'], 'groups': [{'index': 0, 'paths': ['A.php']}]}
        counts, ids, outcomes = module.normalize_report(report(path='A.php'), ['A.php'])
        with patch.object(module, 'load_trial', return_value=(
                {'index': 0, 'seconds': 3, 'exit_code': 0}, counts, ids, outcomes)):
            result = module.aggregate_shards(value, '.')
        self.assertEqual('not_compared', result['reference_status'])
        self.assertEqual(100, result['metrics']['msi'])

    def test_aggregate_score_is_weighted_not_mean(self):
        counts = {key: 0 for key in module.COUNTS}
        counts.update(totalMutantsCount=100, killedCount=91, escapedCount=9)
        self.assertEqual(91, module.metrics(counts)['msi'])


    def test_native_summary_requires_every_exact_counter(self):
        with tempfile.TemporaryDirectory() as temp:
            root = pathlib.Path(temp)
            value = report()
            module.write(root / 'infection.json', value)
            rows = [f'{label}: {value["stats"][key]}' for label, key in module.NATIVE_SUMMARY.items()]
            (root / 'summary.log').write_text('\n'.join(rows))
            actual, summary = module.read_reports(root, True)
            self.assertEqual(value, actual)
            self.assertEqual(value['stats'], summary)
            for invalid in (rows[:-1], rows + [rows[0]], ['Total: 9', *rows[1:]]):
                (root / 'summary.log').write_text('\n'.join(invalid))
                with self.assertRaises(ValueError):
                    module.read_reports(root, True)

    def test_coverage_is_bound_to_plan_inputs_and_reports(self):
        value = {'profile': 'native-devkit', 'identity': {'revision': 'example'}}
        with tempfile.TemporaryDirectory() as temp:
            root = pathlib.Path(temp)
            receipt = {'schema': 1, 'plan_digest': module.digest(value), 'identity': value['identity'],
                       'exit_code': 0, 'inputs': {'root': '/same'}, 'reports': {'tests': 2}}
            module.write(root / 'receipt.json', receipt)
            with patch.object(module, 'coverage_inputs', return_value=receipt['inputs']), \
                    patch.object(module, 'coverage_reports', return_value=receipt['reports']):
                self.assertEqual(64, len(module.verify_coverage(value, root)))
                with self.assertRaises(ValueError):
                    module.verify_coverage(dict(value, identity={'revision': 'other'}), root)
            with patch.object(module, 'coverage_inputs', return_value={'root': '/different'}):
                with self.assertRaises(ValueError):
                    module.verify_coverage(value, root)
            with patch.object(module, 'coverage_inputs', return_value=receipt['inputs']), \
                    patch.object(module, 'coverage_reports', return_value={'tests': 1}):
                with self.assertRaises(ValueError):
                    module.verify_coverage(value, root)

    def test_coverage_receipts_cannot_be_mixed(self):
        self.assertEqual('a', module.coverage_group([{'coverage_receipt_sha256': 'a'}] * 2))
        self.assertIsNone(module.coverage_group([{}, {}]))
        with self.assertRaises(ValueError):
            module.coverage_group([{'coverage_receipt_sha256': 'a'}, {}])
        with self.assertRaises(ValueError):
            module.coverage_group([{'coverage_receipt_sha256': 'a'}, {'coverage_receipt_sha256': 'b'}])

    def test_coverage_report_requires_passing_tests_and_same_root(self):
        with tempfile.TemporaryDirectory() as temp:
            root = pathlib.Path(temp)
            (root / 'coverage-xml').mkdir()
            index = root / 'coverage-xml/index.xml'
            junit = root / 'junit.xml'
            index.write_text(f'<phpunit xmlns="urn:test"><project source="{pathlib.Path.cwd()}/src"/></phpunit>')
            junit.write_text('<testsuites><testsuite><testcase name="a"/></testsuite></testsuites>')
            self.assertEqual(1, module.coverage_reports(root)['tests'])
            junit.write_text('<testsuites><testcase name="a"><failure/></testcase></testsuites>')
            with self.assertRaises(ValueError):
                module.coverage_reports(root)
            junit.write_text('<testsuites><testcase name="a"/></testsuites>')
            index.write_text('<phpunit><project source="/unrelated"/></phpunit>')
            with self.assertRaises(ValueError):
                module.coverage_reports(root)


if __name__ == '__main__':
    unittest.main()
