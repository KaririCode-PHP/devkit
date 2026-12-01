#!/usr/bin/env python3
import json
import os
import pathlib
import tempfile
import unittest

import mutation_runtime_profile as profile


def events(status='killed by tests', runtime=0.25, mid='a'*32, path='/work/src/A.php'):
    def event(name, data):
        return {'event': 'Infection\\Event\\' + name, 'data': data}
    items = [
        event('MutationTestingWasStarted', {'mutationCount': 1}),
        event('MutationEvaluationWasStarted', {'mutation': {'hash': mid,
              'originalFilePath': path, 'mutatorClass': 'M', 'mutatorName': 'M',
              'attributes': {'startLine': 1}}}),
        event('MutableFileWasProcessed', {'sourceFilePath': path, 'mutationHashes': [mid]}),
        event('MutantProcessWasFinished', {'executionResult': {'mutantHash': mid,
              'originalFilePath': path, 'mutatorName': 'M', 'detectionStatus': status,
              'processRuntime': runtime}}),
        event('MutationTestingWasFinished', {}),
    ]
    return [json.dumps(dict(item, sequence=i)) for i, item in enumerate(items, 1)]


def stats(status):
    return dict({key: int(key == profile.STATUS[status]) for key in profile.STATUS.values()},
                totalMutantsCount=1)


class RuntimeContracts(unittest.TestCase):
    def test_complete_profile_including_skipped(self):
        result = profile.profile_events(events('skipped', 0), ['src/A.php'], stats('skipped'))
        self.assertEqual(1, result['total'])
        self.assertEqual(1, result['counts']['skippedCount'])
        self.assertEqual(0, result['process_seconds'])

    def test_missing_and_wrong_totals_fail_closed(self):
        with self.assertRaises(ValueError):
            profile.profile_events(events()[:-1], ['src/A.php'], stats('killed by tests'))
        with self.assertRaises(ValueError):
            profile.profile_events(events(), ['src/A.php'], stats('escaped'))
        with self.assertRaises(ValueError):
            profile.profile_events(events(runtime=-1), ['src/A.php'], stats('killed by tests'))

    def test_population_difference_and_timeout_transition(self):
        a = profile.profile_events(events(), ['src/A.php'], stats('killed by tests'))
        b = profile.profile_events(events('timed out', 5), ['src/A.php'], stats('timed out'))
        comparison = profile.compare(a, b, ['src/A.php'])
        self.assertTrue(comparison['native_population_matches'])
        self.assertFalse(comparison['normalized_outcomes_match'])
        self.assertEqual('timed out', comparison['status_transitions'][0]['after'])
        c = profile.profile_events(events(mid='b'*32), ['src/A.php'], stats('killed by tests'))
        self.assertFalse(profile.compare(a, c, ['src/A.php'])['native_population_matches'])
        self.assertTrue(profile.compare(a, c, ['src/A.php'])['normalized_population_matches'])

    def test_runtime_weights_cover_new_files(self):
        previous = os.getcwd()
        with tempfile.TemporaryDirectory() as root:
            try:
                os.chdir(root)
                pathlib.Path('src').mkdir()
                pathlib.Path('src/A.php').write_text('a')
                pathlib.Path('src/B.php').write_text('bb')
                result = profile.profile_events(events(), ['src/A.php'], stats('killed by tests'))
                self.assertEqual({'src/A.php': 270, 'src/B.php': 540},
                                 profile.weights(['src/A.php', 'src/B.php'], result))
            finally:
                os.chdir(previous)

    def test_combined_duplicate_ids_rejected(self):
        result = profile.profile_events(events(), ['src/A.php'], stats('killed by tests'))
        with self.assertRaises(ValueError):
            profile.combine([result, result], ['src/A.php'])


if __name__ == '__main__':
    unittest.main()
