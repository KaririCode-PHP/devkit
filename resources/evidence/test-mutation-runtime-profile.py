#!/usr/bin/env python3
import json
import os
import pathlib
import tempfile
import unittest

import mutation_runtime_profile as profile


def events(status='killed by tests', runtime=0.25, mid='a'*32, path='/work/src/A.php', declared=1):
    def event(name, data):
        return {'event': 'Infection\\Event\\' + name, 'data': data}
    items = [
        event('MutationTestingWasStarted', {'mutationCount': declared}),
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

    def test_streamed_population_reconciles_unknown_initial_count(self):
        result = profile.profile_events(events(declared=0), ['src/A.php'], stats('killed by tests'))
        self.assertEqual(1, result['total'])
        self.assertEqual(1, result['counts']['killedCount'])

    def test_unknown_count_does_not_waive_final_population_or_outcomes(self):
        report = stats('killed by tests')
        for wrong in (dict(report, totalMutantsCount=2), stats('escaped')):
            with self.subTest(wrong=wrong), self.assertRaises(ValueError):
                profile.profile_events(events(declared=0), ['src/A.php'], wrong)
        trace = [json.loads(line) for line in events(declared=0)]
        trace = [event for event in trace if not event['event'].endswith('MutableFileWasProcessed')]
        incomplete = [json.dumps(dict(event, sequence=i)) for i, event in enumerate(trace, 1)]
        with self.assertRaisesRegex(ValueError, 'population mismatch'):
            profile.profile_events(incomplete, ['src/A.php'], report)

    def test_known_count_mismatch_and_invalid_types_rejected(self):
        for declared in (2, -1, False, True, '0', 0.0, None):
            with self.subTest(declared=declared), self.assertRaises(ValueError):
                profile.profile_events(events(declared=declared), ['src/A.php'], stats('killed by tests'))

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
