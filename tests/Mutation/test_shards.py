#!/usr/bin/env python3
"""The mutation gate refuses everything that is not one complete campaign over its thresholds."""
import hashlib
import json
import pathlib
import tempfile
import unittest

import shards

FLOOR = {'minMsi': 80.0, 'minCoveredMsi': 80.0}
KEYS = ('totalMutantsCount', *shards.orchestrator.COUNTS)


def report(path, **outcomes):
    stats = dict.fromkeys(KEYS, 0)
    rows = {category: [] for category in shards.orchestrator.CATEGORIES}
    for category, count in outcomes.items():
        stats[shards.orchestrator.CATEGORIES[category]] = count
        stats['totalMutantsCount'] += count
        rows[category] = [{'mutator': {'originalFilePath': path, 'line': i}, 'diff': str(i)} for i in range(count)]
    return {'stats': stats, **rows}


class GateTest(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.root = pathlib.Path(temporary.name)
        self.plan = {'schema': 1, 'profile': 'native-devkit', 'identity': {'revision': 'r'},
                     'sources': ['src/A.php', 'src/B.php'],
                     'groups': [{'index': 0, 'paths': ['src/A.php']}, {'index': 1, 'paths': ['src/B.php']}]}

    def shard(self, index, exit_code=0, **outcomes):
        path = self.plan['groups'][index]['paths'][0]
        data = json.dumps(report(path, **outcomes)).encode()
        directory = self.root / f'shard-{index}'
        directory.mkdir(exist_ok=True)
        (directory / 'mutations.json').write_bytes(data)
        shards.orchestrator.write(directory / 'manifest.json', {
            'schema': 1, 'identity': self.plan['identity'], 'plan_digest': shards.orchestrator.digest(self.plan),
            'mode': 'shard', 'index': index, 'threads': 4, 'paths': [path], 'exit_code': exit_code, 'seconds': 2.0,
            'report_sha256': hashlib.sha256(data).hexdigest()})

    def gate(self):
        return shards.gate(self.plan, self.root, 4, FLOOR)

    def test_applies_the_thresholds_to_the_sum(self):
        self.shard(0, killed=18)
        self.shard(1, exit_code=1, killed=1, escaped=1)
        result = self.gate()
        self.assertTrue(result['passed'])
        self.assertEqual(95.0, result['metrics']['msi'])
        self.assertEqual(20, result['counts']['totalMutantsCount'])
        self.shard(1, exit_code=1, killed=1, escaped=9)
        self.assertFalse(self.gate()['passed'])

    def test_a_timeout_and_an_uncovered_mutant_are_not_detected(self):
        self.shard(0, killed=7)
        self.shard(1, exit_code=1, timeouted=1, uncovered=2)
        self.assertFalse(self.gate()['passed'])
        self.assertEqual(70.0, self.gate()['metrics']['msi'])

    def test_refuses_a_shard_that_did_not_complete(self):
        self.shard(0, killed=10)
        with self.assertRaises(OSError):
            self.gate()
        for exit_code in (1, 2, 143):
            self.shard(1, exit_code=exit_code, killed=10)
            with self.assertRaises(ValueError):
                self.gate()

    def test_refuses_a_changed_report_and_another_plan(self):
        self.shard(0, killed=10)
        self.shard(1, killed=10)
        (self.root / 'shard-1' / 'mutations.json').write_text(json.dumps(report('src/B.php', killed=99)))
        with self.assertRaises(ValueError):
            self.gate()
        self.shard(1, killed=10)
        self.plan['identity'] = {'revision': 'other'}
        with self.assertRaises(ValueError):
            self.gate()

    def test_estimates_a_file_that_was_not_measured(self):
        result = shards.estimate({'a': 100, 'b': 200, 'new': 50}, {'a': 1.0, 'b': 2.0, 'removed': 9.0})
        self.assertEqual({'a': 1000, 'b': 2000, 'new': 500}, result)
        with self.assertRaises(ValueError):
            shards.estimate({'new': 50}, {'removed': 9.0})

    def test_renews_the_seconds_from_the_shards_of_a_campaign(self):
        self.assertEqual({'a': 1.8, 'b': 0.0, 'c': 2.0}, shards.measured([
            ({'paths': ['a', 'b']}, {'records': [{'file': 'a', 'seconds': 1.25}, {'file': 'a', 'seconds': 0.5}]}),
            ({'paths': ['c']}, {'records': [{'file': 'c', 'seconds': 2.0}]}),
        ]))
        with self.assertRaises(KeyError):
            shards.measured([({'paths': ['a']}, {'records': [{'file': 'other', 'seconds': 1.0}]})])

    def test_reads_both_thresholds(self):
        self.assertEqual(FLOOR, shards.thresholds('{"minMsi": 80, "minCoveredMsi": 80}'))
        with self.assertRaises(ValueError):
            shards.thresholds('{"minMsi": 80}')


if __name__ == '__main__':
    unittest.main()
