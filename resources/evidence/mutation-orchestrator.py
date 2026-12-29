#!/usr/bin/env python3
"""Diagnostic mutation orchestration for pinned Infection 0.35.10 reports.

Never replaces the unfiltered quality gate. Plans use Infection's own source
collector; reports retain process exits, source ownership and provenance.
"""
import argparse
import collections
import hashlib
import json
import os
import pathlib
import queue
import re
import subprocess
import threading
import time
import xml.etree.ElementTree as ET

import mutation_runtime_profile as runtime_profile

CATEGORIES = {
    'killed': 'killedCount', 'killedByStaticAnalysis': 'killedByStaticAnalysisCount',
    'uncovered': 'notCoveredCount', 'escaped': 'escapedCount',
    'errored': 'errorCount', 'syntaxErrors': 'syntaxErrorCount',
    'ignored': 'ignoredCount', 'timeouted': 'timeOutCount',
}
COUNTS = tuple(CATEGORIES.values()) + ('skippedCount',)
TOOL = ['php', '.kcode/vendor/bin/infection']
OPTIONS = ['--only-covering-test-cases', '--no-progress', '--show-mutations=0']
CONFIG = 'infection.json5'
NATIVE_SUMMARY = {
    'Total': 'totalMutantsCount', 'Killed by Test Framework': 'killedCount',
    'Killed by Static Analysis': 'killedByStaticAnalysisCount', 'Errored': 'errorCount',
    'Syntax Errors': 'syntaxErrorCount', 'Escaped': 'escapedCount', 'Timed Out': 'timeOutCount',
    'Skipped': 'skippedCount', 'Ignored': 'ignoredCount', 'Not Covered': 'notCoveredCount',
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def canonical(value):
    return json.dumps(value, sort_keys=True, separators=(',', ':'), ensure_ascii=False)


def digest(value):
    return hashlib.sha256(canonical(value).encode()).hexdigest()


def read(path):
    return json.loads(pathlib.Path(path).read_text(encoding='utf-8'))


def write(path, value):
    path = pathlib.Path(path)
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(value, indent=2, sort_keys=True) + '\n', encoding='utf-8')


def capture(command):
    return subprocess.check_output(command, text=True).strip()


def source_paths(select=()):
    paths = capture([*TOOL, 'config:list-sources', '--no-ansi', *select]).splitlines()
    require(bool(paths) and len(paths) == len(set(paths)), 'invalid source list')
    for name in paths:
        path = pathlib.Path(name)
        require(not path.is_absolute() and '..' not in path.parts and path.is_file()
                and path.resolve().is_relative_to(pathlib.Path.cwd().resolve()),
                f'invalid source path: {name}')
    return sorted(paths)


def identity():
    # The consumer must use a clean checkout and identical locked toolchains.
    files = [CONFIG, 'composer.lock', '.kcode/composer.lock', 'devkit.php']
    files += [str(p) for p in pathlib.Path('.').glob('phpunit*.xml*') if p.is_file()]
    return {
        'revision': capture(['git', 'rev-parse', 'HEAD']),
        'run': os.environ.get('GITHUB_RUN_ID', 'local') + ':' + os.environ.get('GITHUB_RUN_ATTEMPT', '1'),
        'php': capture(['php', '-r', 'echo PHP_VERSION;']),
        'infection': capture([*TOOL, '--version', '--no-ansi']),
        'files': {name: hashlib.sha256(pathlib.Path(name).read_bytes()).hexdigest()
                  for name in sorted(set(files))},
    }


def make_plan(paths, weights, count):
    require(type(count) is int and 1 <= count <= len(paths), 'invalid shard count')
    require(len(paths) == len(set(paths)) and set(paths) == set(weights), 'invalid weights')
    require(all(type(v) is int and v > 0 for v in weights.values()), 'weights must be positive integers')
    groups = [{'index': i, 'weight': 0, 'paths': []} for i in range(count)]
    for path in sorted(paths, key=lambda p: (-weights[p], p)):
        group = min(groups, key=lambda g: (g['weight'], g['index']))
        group['paths'].append(path)
        group['weight'] += weights[path]
    for group in groups:
        group['paths'].sort()
    return groups


def historical_weights(paths, report):
    # Use observed mutation volume, weighting timeouts as expensive outcomes.
    # Missing/new files receive the median observed density by source byte.
    costs = collections.Counter()
    for category in CATEGORIES:
        for row in report[category]:
            original = row['mutator']['originalFilePath'].replace('\\', '/')
            matches = [p for p in paths if original == p or original.endswith('/' + p)]
            if len(matches) == 1:
                costs[matches[0]] += 20 if category == 'timeouted' else 1
    require(bool(costs), 'historical report has no matching sources')
    densities = sorted(cost / max(1, pathlib.Path(path).stat().st_size)
                       for path, cost in costs.items())
    density = densities[len(densities) // 2]
    return {p: max(1, costs[p] or round(pathlib.Path(p).stat().st_size * density))
            for p in paths}


def plan(count, historical=None, history_report=None, runtime_history=None, native_devkit=False):
    paths = source_paths()
    weights = {name: max(1, pathlib.Path(name).stat().st_size) for name in paths}
    model = 'file_bytes'
    require(sum(x is not None for x in (historical, history_report, runtime_history)) <= 1,
            'choose one historical model')
    if historical is not None:
        require(set(historical) == set(paths), 'historical weights must cover exact source list')
        weights = historical
        model = 'historical'
    elif history_report is not None:
        weights = historical_weights(paths, history_report)
        model = 'observed_mutation_volume_timeout_weighted'
    elif runtime_history is not None:
        weights = runtime_profile.weights(paths, runtime_history)
        model = 'measured_process_runtime'
    return {'schema': 1, 'identity': identity(), 'sources': paths,
            **({'profile': 'native-devkit'} if native_devkit else {}),
            'groups': make_plan(paths, weights, count),
            'weight_model': model, 'weights_digest': digest(weights)}


def validate_plan(value):
    require(value['schema'] == 1, 'unsupported plan schema')
    require(value.get('profile', 'standard') in ('standard', 'native-devkit'), 'unknown profile')
    groups = value['groups']
    require([g['index'] for g in groups] == list(range(len(groups))), 'invalid shard indexes')
    paths = [p for g in groups for p in g['paths']]
    require(all(g['paths'] for g in groups), 'empty shard')
    require(len(paths) == len(set(paths)) and sorted(paths) == value['sources'], 'incomplete or overlapping plan')


def metrics(stats, strict=False):
    total = stats['totalMutantsCount'] - stats['skippedCount'] - stats['ignoredCount']
    covered = total - stats['notCoveredCount']
    detected = stats['killedCount'] + stats['killedByStaticAnalysisCount']
    detected += stats['errorCount'] + stats['syntaxErrorCount']
    if not strict:
        detected += stats['timeOutCount']
    return {
        'msi': 100 * detected / total if total else 0,
        'coveredCodeMsi': 100 * detected / covered if covered else 0,
        'mutationCodeCoverage': 100 * covered / total if total else 0,
    }


def normalize_report(report, allowed):
    stats = report['stats']
    keys = ('totalMutantsCount', *COUNTS)
    require(all(type(stats.get(k)) is int and stats[k] >= 0 for k in keys), 'invalid counters')
    require(stats['totalMutantsCount'] == sum(stats[k] for k in COUNTS), 'unreconciled population')
    require(stats['totalMutantsCount'] > 0, 'empty mutation population')
    paths = set(allowed)
    records = collections.Counter()
    outcomes = collections.Counter()
    for category, key in CATEGORIES.items():
        rows = report[category]
        require(isinstance(rows, list) and len(rows) == stats[key], f'detail count mismatch: {category}')
        for row in rows:
            mutation = dict(row['mutator'])
            original = mutation['originalFilePath'].replace('\\', '/')
            matches = [p for p in paths if original == p or original.endswith('/' + p)]
            require(len(matches) == 1, f'out-of-scope or ambiguous source: {original}')
            mutation['originalFilePath'] = matches[0]
            fingerprint = digest([mutation, row['diff']])
            records[fingerprint] += 1
            outcomes[(fingerprint, category)] += 1
    # Preserve multiplicity: Infection JSON lacks its internal unique IDs.
    return {k: stats[k] for k in keys}, records, outcomes


def stream_process(command, log, started):
    # Read output on a dedicated thread so even a silent subprocess has a
    # periodic heartbeat. A heartbeat is liveness, not mutant progress.
    messages = queue.Queue(maxsize=256)
    with subprocess.Popen(command, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                          text=True, errors='replace', bufsize=1) as process:
        def reader():
            try:
                for line in process.stdout:
                    messages.put(line)
            finally:
                messages.put(None)

        thread = threading.Thread(target=reader, daemon=True)
        thread.start()
        last = started
        while True:
            try:
                line = messages.get(timeout=1)
                if line is None:
                    break
                log.write(line)
                log.flush()
                print(line, end='', flush=True)
            except queue.Empty:
                pass
            now = time.monotonic()
            if now - last >= 15:
                print(f'Infection running: {now - started:.0f}s elapsed (heartbeat)', flush=True)
                last = now
        thread.join()
        return process.wait()


TRACE_CONFIG = '.infection-trace.json5'
TRACE_LOG = 'build/infection/events.jsonl'


def trace_config():
    source = pathlib.Path(CONFIG).read_text(encoding='utf-8')
    require('"debugEvents"' not in source, 'debugEvents already configured')
    traced, count = re.subn(r'("logs"\s*:\s*\{)', lambda m: m.group(1) +
                            '\n        "debugEvents": "' + TRACE_LOG + '",', source)
    require(count == 1, 'expected exactly one logs configuration')
    with pathlib.Path(TRACE_CONFIG).open('x', encoding='utf-8') as stream:
        stream.write(traced)


def trace_profile(directory, paths, stats):
    directory = pathlib.Path(directory)
    trace = pathlib.Path(TRACE_LOG)
    require(trace.is_file(), 'required mutation event trace missing')
    profile = runtime_profile.profile_file(trace, paths, stats)
    write(directory / 'runtime-profile.json', profile)
    return hashlib.sha256((directory / 'runtime-profile.json').read_bytes()).hexdigest()



def read_reports(directory, native_devkit=False):
    directory = pathlib.Path(directory)
    if not native_devkit:
        report = read(directory / 'mutations.json')
        summary = read(directory / 'summary.json')['stats']
    else:
        report = read(directory / 'infection.json')
        summary = {}
        for line in (directory / 'summary.log').read_text(encoding='utf-8').splitlines():
            if not line.strip():
                continue
            match = re.fullmatch(r'([^:]+): ([0-9]+)', line)
            require(match is not None and match[1] in NATIVE_SUMMARY, 'unknown native summary row')
            key = NATIVE_SUMMARY[match[1]]
            require(key not in summary, 'duplicate native summary row')
            summary[key] = int(match[2])
        require(set(summary) == {'totalMutantsCount', *COUNTS}, 'incomplete native summary')
    require(all(report['stats'].get(k) == v for k, v in summary.items()), 'summary mismatch')
    return report, summary


def coverage_inputs():
    root = pathlib.Path.cwd().resolve()
    require(not capture(['git', 'status', '--porcelain', '--untracked-files=normal']),
            'coverage requires a clean checkout')
    names = subprocess.check_output(['git', 'ls-files', '-z']).decode().split('\0')
    names = set(filter(None, names)) | {'composer.lock', '.kcode/composer.lock',
            'vendor/composer/installed.json', '.kcode/vendor/composer/installed.json'}
    files = {}
    for name in sorted(names):
        path = root / name
        require(path.is_file() and not path.is_symlink() and path.resolve().is_relative_to(root),
                f'invalid coverage input: {name}')
        files[name] = hashlib.sha256(path.read_bytes()).hexdigest()
    runtime = capture(['php', '-r',
        'echo json_encode([PHP_VERSION, PHP_SAPI, PHP_OS_FAMILY, phpversion("pcov"), get_loaded_extensions()]);'])
    return {'root': str(root), 'files': files, 'runtime': json.loads(runtime)}


def coverage_reports(directory):
    root = pathlib.Path.cwd().resolve()
    cases = ET.parse(directory / 'junit.xml').getroot().findall('.//testcase')
    require(cases and not any(c.findall('failure') or c.findall('error') or c.findall('skipped') for c in cases),
            'initial tests not complete and passing')
    index = ET.parse(directory / 'coverage-xml/index.xml').getroot()
    projects = index.findall('.//{*}project')
    require(projects and all(pathlib.Path(p.attrib['source']).is_absolute() and
            pathlib.Path(p.attrib['source']).resolve().is_relative_to(root) for p in projects),
            'coverage source root mismatch')
    reports = {}
    for path in sorted(directory.rglob('*')):
        require(not path.is_symlink(), 'coverage artifact symlink')
        if path.is_file() and path.name != 'receipt.json':
            reports[str(path.relative_to(directory))] = hashlib.sha256(path.read_bytes()).hexdigest()
    return {'tests': len(cases), 'files': reports}


def prepare_coverage(value, directory):
    validate_plan(value)
    require(value.get('profile') == 'native-devkit', 'coverage reuse requires native DevKit profile')
    require(value['identity'] == identity() and value['sources'] == source_paths(), 'plan provenance mismatch')
    before = coverage_inputs()
    directory = pathlib.Path(directory).resolve()
    directory.mkdir(parents=True, exist_ok=False)
    command = ['php', 'bin/kcode', 'run', 'phpunit',
               '--coverage-xml', str(directory / 'coverage-xml'),
               '--log-junit', str(directory / 'junit.xml')]
    started = time.monotonic()
    with (directory / 'coverage.log').open('w', encoding='utf-8') as log:
        exit_code = stream_process(command, log, started)
    require(exit_code == 0, 'initial coverage tests failed')
    require(before == coverage_inputs(), 'coverage inputs changed during test run')
    receipt = {'schema': 1, 'plan_digest': digest(value), 'identity': value['identity'],
               'inputs': before, 'reports': coverage_reports(directory), 'exit_code': exit_code,
               'seconds': time.monotonic() - started}
    write(directory / 'receipt.json', receipt)


def verify_coverage(value, directory):
    require(value.get('profile') == 'native-devkit', 'coverage reuse requires native DevKit profile')
    directory = pathlib.Path(directory).resolve()
    path = directory / 'receipt.json'
    require(path.is_file() and not path.is_symlink(), 'coverage receipt absent')
    receipt = read(path)
    require(receipt.get('schema') == 1 and receipt.get('plan_digest') == digest(value)
            and receipt.get('identity') == value['identity'] and receipt.get('exit_code') == 0,
            'coverage provenance mismatch')
    require(receipt.get('inputs') == coverage_inputs(), 'coverage inputs mismatch')
    require(receipt.get('reports') == coverage_reports(directory), 'coverage report mismatch')
    return hashlib.sha256(path.read_bytes()).hexdigest()


def coverage_group(trials):
    hashes = {trial.get('coverage_receipt_sha256') for trial in trials}
    require(len(hashes) == 1, 'mixed coverage receipts in shards')
    return next(iter(hashes))


def execute(value, mode, output, threads, index=None, trace=False, coverage=None):
    validate_plan(value)
    require(value['identity'] == identity(), 'plan provenance mismatch')
    require(value['sources'] == source_paths(), 'full source set changed')
    require(type(threads) is int and 1 <= threads <= 64, 'invalid thread count')
    require(mode in ('full', 'shard'), 'invalid mode')
    if mode == 'shard':
        require(type(index) is int and 0 <= index < len(value['groups']), 'invalid shard index')
    else:
        require(index is None, 'full run cannot have a shard index')
    selection = value['groups'][index]['paths'] if mode == 'shard' else []
    expected = selection or value['sources']
    require(source_paths(selection) == expected, 'Infection selected unexpected source files')
    output = pathlib.Path(output)
    output.mkdir(parents=True, exist_ok=False)
    report_dir = pathlib.Path('build/infection')
    require(not report_dir.exists(), 'remove/archive existing build/infection before diagnostic run')
    require(not subprocess.check_output(['git', 'status', '--porcelain', '--untracked-files=no']).strip(),
            'tracked checkout is dirty')
    native = value.get('profile') == 'native-devkit'
    options = [*OPTIONS, '--with-uncovered', '--with-timeouts'] if native else OPTIONS
    command = [*TOOL, *options, '--threads=' + str(threads), *selection]
    coverage_sha = None
    if coverage is not None:
        coverage_sha = verify_coverage(value, coverage)
        command[len(TOOL):len(TOOL)] = ['--coverage=' + str(pathlib.Path(coverage).resolve()), '--skip-initial-tests']
    if trace:
        trace_config()
        command.insert(len(TOOL), '--configuration=' + TRACE_CONFIG)
    started = time.monotonic()
    try:
        with (output / 'console.log').open('w', encoding='utf-8') as log:
            exit_code = stream_process(command, log, started)
    finally:
        if trace:
            pathlib.Path(TRACE_CONFIG).unlink()
    elapsed = time.monotonic() - started
    report, summary = read_reports(report_dir, native)
    normalize_report(report, expected)
    if native:
        (output / 'mutations.json').write_bytes((report_dir / 'infection.json').read_bytes())
        write(output / 'summary.json', {'stats': summary})
        (output / 'summary.log').write_bytes((report_dir / 'summary.log').read_bytes())
    for name in ('mutations.json', 'summary.json', 'infection.log', 'debug.log', 'per-mutator.md'):
        path = report_dir / name
        if path.is_file():
            (output / name).write_bytes(path.read_bytes())
    profile_sha = trace_profile(output, expected, report['stats']) if trace else None
    write(output / 'manifest.json', {'schema': 1, 'identity': value['identity'],
          'plan_digest': digest(value), 'mode': mode, 'index': index, 'threads': threads,
          'paths': expected, 'exit_code': exit_code, 'seconds': elapsed,
          'runtime_profile_sha256': profile_sha,
          'coverage_receipt_sha256': coverage_sha,
          'report_sha256': hashlib.sha256((output / 'mutations.json').read_bytes()).hexdigest()})


def load_trial(value, directory, mode, threads, index=None):
    directory = pathlib.Path(directory)
    manifest = read(directory / 'manifest.json')
    paths = value['groups'][index]['paths'] if mode == 'shard' else value['sources']
    expected = {'schema': 1, 'identity': value['identity'], 'plan_digest': digest(value),
                'mode': mode, 'index': index, 'threads': threads, 'paths': paths}
    require(all(manifest.get(k) == v for k, v in expected.items()), 'trial provenance mismatch')
    require(type(manifest['exit_code']) is int and manifest['exit_code'] >= 0, 'invalid trial exit')
    require(type(manifest['seconds']) in (int, float) and 0 < manifest['seconds'] < 86400, 'invalid duration')
    require(manifest['report_sha256'] == hashlib.sha256((directory / 'mutations.json').read_bytes()).hexdigest(),
            'report digest mismatch')
    stats, records, outcomes = normalize_report(read(directory / 'mutations.json'), paths)
    return manifest, stats, records, outcomes


def aggregate(value, root, baseline_threads=2, candidate_threads=4):
    validate_plan(value)
    root = pathlib.Path(root)
    baseline, reference, reference_ids, reference_outcomes = load_trial(value, root / 'baseline', 'full', baseline_threads)
    candidate, parallel, parallel_ids, parallel_outcomes = load_trial(value, root / 'workers', 'full', candidate_threads)
    stats = collections.Counter()
    records = collections.Counter()
    outcomes = collections.Counter()
    manifests = []
    for group in value['groups']:
        index = group['index']
        manifest, counts, ids, statuses = load_trial(value, root / f'shard-{index}', 'shard', baseline_threads, index)
        manifests.append(manifest)
        stats.update(counts)
        records.update(ids)
        outcomes.update(statuses)

    def comparison(counts, ids, statuses, trials, seconds):
        # Skipped mutants have no detailed JSON records. Do not claim identity
        # parity when skipped identities are unavailable, even if counts match.
        population_matches = counts['totalMutantsCount'] == reference['totalMutantsCount'] and ids == reference_ids
        score = metrics(counts)
        strict = metrics(counts, strict=True)
        return {'counts': dict(counts), 'metrics': score, 'strict_metrics': strict,
                'reported_population_matches': population_matches,
                'all_mutant_identities_observable': not (counts['skippedCount'] or reference['skippedCount']),
                'outcomes_match': statuses == reference_outcomes and dict(counts) == reference,
                'all_exits_zero': all(t['exit_code'] == 0 for t in trials),
                'global_thresholds_pass': min(score['msi'], score['coveredCodeMsi']) >= 90,
                'seconds': seconds, 'speedup': baseline['seconds'] / seconds,
                'worker_seconds': sum(t['seconds'] for t in trials)}

    coverage_group(manifests)
    worker = comparison(parallel, parallel_ids, parallel_outcomes, [candidate], candidate['seconds'])
    sharded = comparison(stats, records, outcomes, manifests, max(m['seconds'] for m in manifests))
    return {'diagnostic_only': True, 'baseline': {'counts': reference, 'metrics': metrics(reference),
            'strict_metrics': metrics(reference, strict=True), 'seconds': baseline['seconds'],
            'exit_code': baseline['exit_code']}, 'workers': worker, 'shards': sharded,
            'warning': 'No acceptance substitution: skipped identities, outcome drift and runner variance require review.'}


def record_reference(directory, seconds, exit_code, trace=False):
    directory = pathlib.Path(directory)
    require(type(exit_code) is int and exit_code >= 0 and 0 < seconds < 86400,
            'invalid reference execution')
    paths = source_paths()
    report = read(directory / 'mutations.json')
    summary = read(directory / 'summary.json')
    require(all(report['stats'].get(k) == v for k, v in summary['stats'].items()), 'summary mismatch')
    normalize_report(report, paths)
    profile_sha = trace_profile(directory, paths, report['stats']) if trace else None
    write(directory / 'reference.json', {'schema': 1, 'identity': identity(),
          'paths': paths, 'threads': 2, 'exit_code': exit_code, 'seconds': seconds,
          'runtime_profile_sha256': profile_sha,
          'report_sha256': hashlib.sha256((directory / 'mutations.json').read_bytes()).hexdigest()})


def load_profile(directory, manifest, allowed, stats):
    path = pathlib.Path(directory) / 'runtime-profile.json'
    require(path.is_file() and manifest.get('runtime_profile_sha256') ==
            hashlib.sha256(path.read_bytes()).hexdigest(), 'runtime profile digest mismatch')
    profile = read(path)
    runtime_profile.validate_profile(profile, allowed, stats)
    return profile


def aggregate_shards(value, root, reference_directory=None, trace=False, history_output=None):
    validate_plan(value)
    root = pathlib.Path(root)
    stats = collections.Counter()
    records = collections.Counter()
    outcomes = collections.Counter()
    trials = []
    profiles = []
    for group in value['groups']:
        index = group['index']
        manifest, counts, ids, statuses = load_trial(value, root / f'shard-{index}', 'shard', 2, index)
        trials.append(manifest)
        if trace:
            profiles.append(load_profile(root / f'shard-{index}', manifest, group['paths'], counts))
        stats.update(counts)
        records.update(ids)
        outcomes.update(statuses)
    coverage_sha = coverage_group(trials)
    elapsed = max(m['seconds'] for m in trials)
    score = metrics(stats)
    result = {'diagnostic_only': True, 'counts': dict(stats), 'metrics': score,
              'strict_metrics': metrics(stats, strict=True),
              'all_exits_zero': all(t['exit_code'] == 0 for t in trials),
              'global_thresholds_pass': min(score['msi'], score['coveredCodeMsi']) >= 90,
              'seconds': elapsed, 'worker_seconds': sum(t['seconds'] for t in trials),
              'shards': [{'index': t['index'], 'seconds': t['seconds'], 'exit_code': t['exit_code']}
                         for t in trials],
              'reference_status': 'not_compared', 'coverage_receipt_sha256': coverage_sha}
    if trace:
        combined = runtime_profile.combine(profiles, set(value['sources']))
        runtime_profile.validate_profile(combined, set(value['sources']), stats)
        require(history_output is not None, 'trace aggregation requires history output')
        write(history_output, combined)
        result['runtime_profile'] = {'total': combined['total'], 'process_seconds': combined['process_seconds']}
    if reference_directory is not None:
        directory = pathlib.Path(reference_directory)
        ref = read(directory / 'reference.json')
        require(ref['schema'] == 1 and ref['identity'] == value['identity']
                and ref['paths'] == value['sources'] and ref['threads'] == 2,
                'reference provenance mismatch')
        require(type(ref['exit_code']) is int and ref['exit_code'] >= 0
                and 0 < ref['seconds'] < 86400, 'invalid reference execution')
        require(ref['report_sha256'] == hashlib.sha256((directory / 'mutations.json').read_bytes()).hexdigest(),
                'reference digest mismatch')
        reference, ids, statuses = normalize_report(read(directory / 'mutations.json'), value['sources'])
        result.update(reference_status='compared', baseline_counts=reference,
                      baseline_exit_code=ref['exit_code'], baseline_seconds=ref['seconds'],
                      speedup=ref['seconds'] / elapsed,
                      reported_population_matches=records == ids and stats['totalMutantsCount'] == reference['totalMutantsCount'],
                      outcomes_match=outcomes == statuses and dict(stats) == reference,
                      all_mutant_identities_observable=not (stats['skippedCount'] or reference['skippedCount']))
        if trace:
            reference_profile = load_profile(directory, ref, set(value['sources']), reference)
            result['trace_comparison'] = runtime_profile.compare(reference_profile, combined, set(value['sources']))
    return result


def main():
    cli = argparse.ArgumentParser(description=__doc__)
    sub = cli.add_subparsers(dest='operation', required=True)
    p = sub.add_parser('plan')
    p.add_argument('output')
    p.add_argument('--shards', type=int, default=4)
    p.add_argument('--weights')
    p.add_argument('--history-report')
    p.add_argument('--runtime-history')
    p.add_argument('--native-devkit', action='store_true')
    cov = sub.add_parser('prepare-coverage')
    cov.add_argument('plan')
    cov.add_argument('directory')
    r = sub.add_parser('run')
    r.add_argument('plan')
    r.add_argument('output')
    r.add_argument('--mode', choices=['full', 'shard'], required=True)
    r.add_argument('--threads', type=int, required=True)
    r.add_argument('--index', type=int)
    r.add_argument('--trace', action='store_true')
    r.add_argument('--coverage')
    a = sub.add_parser('aggregate')
    a.add_argument('plan')
    a.add_argument('root')
    a.add_argument('output')
    sh = sub.add_parser('aggregate-shards')
    sh.add_argument('plan')
    sh.add_argument('root')
    sh.add_argument('output')
    sh.add_argument('--reference')
    sh.add_argument('--trace', action='store_true')
    sh.add_argument('--history-output')
    ref = sub.add_parser('record-reference')
    ref.add_argument('directory')
    ref.add_argument('--seconds', type=float, required=True)
    ref.add_argument('--exit-code', type=int, required=True)
    ref.add_argument('--trace', action='store_true')
    sub.add_parser('trace-config')
    c = sub.add_parser('changed')
    c.add_argument('--base', required=True)
    c.add_argument('--threads', type=int, default=2)
    args = cli.parse_args()
    if args.operation == 'plan':
        write(args.output, plan(args.shards, read(args.weights) if args.weights else None,
                                read(args.history_report) if args.history_report else None,
                                read(args.runtime_history) if args.runtime_history else None, args.native_devkit))
    elif args.operation == 'prepare-coverage':
        prepare_coverage(read(args.plan), args.directory)
    elif args.operation == 'run':
        execute(read(args.plan), args.mode, args.output, args.threads, args.index, args.trace, args.coverage)
    elif args.operation == 'aggregate':
        result = aggregate(read(args.plan), args.root)
        write(args.output, result)
        print(json.dumps(result, indent=2))
    elif args.operation == 'aggregate-shards':
        result = aggregate_shards(read(args.plan), args.root, args.reference, args.trace, args.history_output)
        write(args.output, result)
        print(json.dumps(result, indent=2))
    elif args.operation == 'record-reference':
        record_reference(args.directory, args.seconds, args.exit_code, args.trace)
    elif args.operation == 'trace-config':
        trace_config()
    else:
        require(1 <= args.threads <= 64, 'invalid thread count')
        capture(['git', 'merge-base', 'HEAD', args.base])
        print('Diagnostic changed-file mutation run; not full acceptance.', flush=True)
        return subprocess.call([*TOOL, *OPTIONS, '--threads=' + str(args.threads),
                                '--git-diff-filter=AMR', '--git-diff-base=' + args.base])
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
