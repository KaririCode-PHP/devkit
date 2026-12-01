#!/usr/bin/env python3
import importlib.util
import pathlib
import unittest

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

    def test_aggregate_score_is_weighted_not_mean(self):
        counts = {key: 0 for key in module.COUNTS}
        counts.update(totalMutantsCount=100, killedCount=91, escapedCount=9)
        self.assertEqual(91, module.metrics(counts)['msi'])


if __name__ == '__main__':
    unittest.main()
