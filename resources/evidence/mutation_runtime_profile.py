#!/usr/bin/env python3
"""Compact execution evidence for Infection 0.35.10 debugEvents.

Raw event traces contain process output; only normalized identities, statuses
and timings are retained in the profile. Never treat a profile as certification.
"""
import collections
import hashlib
import json
import math
import pathlib
import re

STATUS = {
    'killed by tests': 'killedCount', 'killed by SA': 'killedByStaticAnalysisCount',
    'escaped': 'escapedCount', 'error': 'errorCount', 'timed out': 'timeOutCount',
    'skipped': 'skippedCount', 'syntax error': 'syntaxErrorCount',
    'not covered': 'notCoveredCount', 'ignored': 'ignoredCount',
}
HASH = re.compile(r'[0-9a-f]{32}\Z')
# Infection 0.35.10 IterableCounter::UNKNOWN_COUNT for streaming generation.
UNKNOWN_COUNT = 0


def require(condition, message):
    if not condition:
        raise ValueError(message)


def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(',', ':'), ensure_ascii=False)


def fingerprint(value):
    return hashlib.sha256(canonical(value).encode()).hexdigest()


def resolve_path(original, allowed):
    original = original.replace('\\', '/')
    matches = [p for p in allowed if original == p or original.endswith('/' + p)]
    require(len(matches) == 1, f'unknown or ambiguous trace path: {original}')
    return matches[0]


def profile_events(lines, allowed, stats):
    """Reconcile every generated/evaluated/completed ID and outcome counter."""
    generated, started, finished = {}, {}, {}
    counts = collections.Counter()
    testing_started = []
    completion = 0
    for sequence, line in enumerate(lines, 1):
        event = json.loads(line)
        require(event['sequence'] == sequence, 'nonconsecutive trace sequence')
        name = event['event'].rsplit('\\', 1)[-1]
        data = event['data']
        if name == 'MutableFileWasProcessed':
            path = resolve_path(data['sourceFilePath'], allowed)
            for mid in data['mutationHashes']:
                require(isinstance(mid, str) and HASH.fullmatch(mid) and mid not in generated,
                        'invalid or duplicate generated mutant ID')
                generated[mid] = path
        elif name == 'MutationTestingWasStarted':
            declared = data['mutationCount']
            require(type(declared) is int and declared >= 0, 'invalid declared mutation count')
            testing_started.append(declared)
        elif name == 'MutationEvaluationWasStarted':
            mutation = data['mutation']
            mid = mutation['hash']
            require(isinstance(mid, str) and HASH.fullmatch(mid) and mid not in started,
                    'invalid or duplicate evaluation ID')
            path = resolve_path(mutation['originalFilePath'], allowed)
            # Attributes and operator are independent of absolute checkout paths.
            key = fingerprint([path, mutation['mutatorClass'], mutation['mutatorName'],
                               mutation['attributes']])
            started[mid] = (path, key, mutation['mutatorName'])
        elif name == 'MutantProcessWasFinished':
            result = data['executionResult']
            mid = result['mutantHash']
            require(mid in started and mid not in finished, 'unexpected or duplicate completion ID')
            path, key, operator = started[mid]
            require(resolve_path(result['originalFilePath'], allowed) == path
                    and result['mutatorName'] == operator, 'completion identity mismatch')
            status = result['detectionStatus']
            seconds = result['processRuntime']
            require(status in STATUS, 'unknown execution status')
            require(type(seconds) in (int, float) and math.isfinite(seconds) and seconds >= 0,
                    'invalid process runtime')
            counts[STATUS[status]] += 1
            finished[mid] = {'id': mid, 'key': key, 'file': path, 'operator': operator,
                             'status': status, 'seconds': seconds}
        elif name == 'MutationTestingWasFinished':
            completion += 1

    require(completion == 1 and len(testing_started) == 1, 'missing or duplicate testing lifecycle')
    require(set(generated) == set(started) == set(finished), 'trace mutant population mismatch')
    require(all(generated[mid] == started[mid][0] for mid in generated), 'generated source mismatch')
    require(len(finished) == stats['totalMutantsCount'], 'trace total does not match report')
    # Zero is the upstream unknown-count sentinel for streamed generation.
    # Final generated/evaluated/completed IDs and report counts must agree.
    require(testing_started[0] == UNKNOWN_COUNT or testing_started[0] == len(finished),
            'declared mutation total mismatch')
    require(all(counts[key] == stats[key] for key in STATUS.values()), 'trace outcome totals mismatch')
    rows = [finished[mid] for mid in sorted(finished)]
    return {'schema': 1, 'records': rows, 'counts': {key: counts[key] for key in STATUS.values()},
            'total': len(rows), 'process_seconds': sum(row['seconds'] for row in rows)}


def profile_file(trace, allowed, stats):
    with pathlib.Path(trace).open(encoding='utf-8') as stream:
        return profile_events(stream, allowed, stats)


def validate_profile(profile, allowed, stats=None):
    require(profile['schema'] == 1, 'unsupported profile schema')
    records = profile['records']
    require(profile['total'] == len(records) and len(records) > 0, 'invalid profile total')
    ids = set()
    counts = collections.Counter()
    for row in records:
        mid = row['id']
        require(isinstance(mid, str) and HASH.fullmatch(mid) and mid not in ids,
                'invalid or duplicate profile ID')
        ids.add(mid)
        require(row['file'] in allowed and re.fullmatch(r'[0-9a-f]{64}', row['key']),
                'invalid profile source or key')
        require(row['status'] in STATUS and isinstance(row['operator'], str), 'invalid profile status')
        seconds = row['seconds']
        require(type(seconds) in (int, float) and math.isfinite(seconds) and seconds >= 0,
                'invalid profile duration')
        counts[STATUS[row['status']]] += 1
    require(all(profile['counts'].get(k) == counts[k] for k in STATUS.values()), 'profile counter mismatch')
    if stats is not None:
        require(stats['totalMutantsCount'] == len(records)
                and all(stats[k] == counts[k] for k in STATUS.values()), 'profile/report mismatch')
    return records


def combine(profiles, allowed):
    rows = []
    for profile in profiles:
        rows.extend(validate_profile(profile, allowed))
    counts = collections.Counter(STATUS[row['status']] for row in rows)
    combined = {'schema': 1, 'records': rows, 'counts': {k: counts[k] for k in STATUS.values()},
                'total': len(rows), 'process_seconds': sum(row['seconds'] for row in rows)}
    validate_profile(combined, allowed)
    return combined


def weights(paths, profile):
    # Historic source lists can differ. Validate evidence against its own path
    # universe; changed/new sources fall back to median measured cost density.
    old_paths = {row['file'] for row in profile['records']}
    records = validate_profile(profile, old_paths)
    costs = collections.defaultdict(float)
    for row in records:
        if row['file'] in paths:
            # Small nonzero cost for mutation creation and process dispatch.
            costs[row['file']] += row['seconds'] + 0.02
    require(bool(costs), 'runtime history has no matching files')
    densities = sorted(cost / max(1, pathlib.Path(path).stat().st_size)
                       for path, cost in costs.items())
    density = densities[len(densities) // 2]
    return {path: max(1, math.ceil(1000 * (costs[path] if path in costs else
                 max(1, pathlib.Path(path).stat().st_size) * density))) for path in paths}


def compare(reference, candidate, allowed):
    left = validate_profile(reference, allowed)
    right = validate_profile(candidate, allowed)
    # Same-run runners normally have identical absolute checkout paths, so
    # native IDs can establish exact identity. Normalized key multisets remain
    # useful when the checkout root differs (including duplicate keys).
    by_id_left = {row['id']: row for row in left}
    by_id_right = {row['id']: row for row in right}
    keys_left = collections.Counter(row['key'] for row in left)
    keys_right = collections.Counter(row['key'] for row in right)
    missing = by_id_left.keys() - by_id_right.keys()
    extra = by_id_right.keys() - by_id_left.keys()
    shared = by_id_left.keys() & by_id_right.keys()
    # A matching hash with a different normalized key is evidence of a
    # changed identity, not a status transition.
    identity_changes = [mid for mid in sorted(shared)
                        if by_id_left[mid]['key'] != by_id_right[mid]['key']]
    transitions = []
    for mid in sorted(shared):
        a, b = by_id_left[mid], by_id_right[mid]
        if a['key'] == b['key'] and a['status'] != b['status']:
            transitions.append({'id': mid, 'file': a['file'], 'operator': a['operator'],
                                'before': a['status'], 'after': b['status'],
                                'before_seconds': a['seconds'], 'after_seconds': b['seconds']})
    normalized_outcomes_left = collections.Counter((r['key'], r['status']) for r in left)
    normalized_outcomes_right = collections.Counter((r['key'], r['status']) for r in right)
    return {'native_population_matches': not missing and not extra and not identity_changes,
            'normalized_population_matches': keys_left == keys_right,
            'normalized_outcomes_match': normalized_outcomes_left == normalized_outcomes_right,
            'missing': [by_id_left[mid] for mid in sorted(missing)],
            'extra': [by_id_right[mid] for mid in sorted(extra)],
            'changed_identities': identity_changes, 'status_transitions': transitions}
