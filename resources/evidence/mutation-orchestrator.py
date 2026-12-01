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
import subprocess
import time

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


def plan(count, historical=None):
    paths = source_paths()
    weights = {name: max(1, pathlib.Path(name).stat().st_size) for name in paths}
    if historical is not None:
        require(set(historical) == set(paths), 'historical weights must cover exact source list')
        weights = historical
    return {'schema': 1, 'identity': identity(), 'sources': paths,
            'groups': make_plan(paths, weights, count),
            'weight_model': 'historical' if historical is not None else 'file_bytes'}


def validate_plan(value):
    require(value['schema'] == 1, 'unsupported plan schema')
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


def execute(value, mode, output, threads, index=None):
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
    command = [*TOOL, *OPTIONS, '--threads=' + str(threads), *selection]
    started = time.monotonic()
    with (output / 'console.log').open('w', encoding='utf-8') as log:
        result = subprocess.run(command, stdout=log, stderr=subprocess.STDOUT, check=False)
    elapsed = time.monotonic() - started
    require((report_dir / 'mutations.json').is_file() and (report_dir / 'summary.json').is_file(),
            'Infection did not produce both reports')
    report = read(report_dir / 'mutations.json')
    summary = read(report_dir / 'summary.json')
    require(all(report['stats'].get(k) == v for k, v in summary['stats'].items()), 'summary mismatch')
    normalize_report(report, expected)
    for name in ('mutations.json', 'summary.json', 'infection.log', 'debug.log', 'per-mutator.md'):
        path = report_dir / name
        if path.is_file():
            (output / name).write_bytes(path.read_bytes())
    write(output / 'manifest.json', {'schema': 1, 'identity': value['identity'],
          'plan_digest': digest(value), 'mode': mode, 'index': index, 'threads': threads,
          'paths': expected, 'exit_code': result.returncode, 'seconds': elapsed,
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

    worker = comparison(parallel, parallel_ids, parallel_outcomes, [candidate], candidate['seconds'])
    sharded = comparison(stats, records, outcomes, manifests, max(m['seconds'] for m in manifests))
    return {'diagnostic_only': True, 'baseline': {'counts': reference, 'metrics': metrics(reference),
            'strict_metrics': metrics(reference, strict=True), 'seconds': baseline['seconds'],
            'exit_code': baseline['exit_code']}, 'workers': worker, 'shards': sharded,
            'warning': 'No acceptance substitution: skipped identities, outcome drift and runner variance require review.'}


def main():
    cli = argparse.ArgumentParser(description=__doc__)
    sub = cli.add_subparsers(dest='operation', required=True)
    p = sub.add_parser('plan')
    p.add_argument('output')
    p.add_argument('--shards', type=int, default=4)
    p.add_argument('--weights')
    r = sub.add_parser('run')
    r.add_argument('plan')
    r.add_argument('output')
    r.add_argument('--mode', choices=['full', 'shard'], required=True)
    r.add_argument('--threads', type=int, required=True)
    r.add_argument('--index', type=int)
    a = sub.add_parser('aggregate')
    a.add_argument('plan')
    a.add_argument('root')
    a.add_argument('output')
    c = sub.add_parser('changed')
    c.add_argument('--base', required=True)
    c.add_argument('--threads', type=int, default=2)
    args = cli.parse_args()
    if args.operation == 'plan':
        write(args.output, plan(args.shards, read(args.weights) if args.weights else None))
    elif args.operation == 'run':
        execute(read(args.plan), args.mode, args.output, args.threads, args.index)
    elif args.operation == 'aggregate':
        result = aggregate(read(args.plan), args.root)
        write(args.output, result)
        print(json.dumps(result, indent=2))
    else:
        require(1 <= args.threads <= 64, 'invalid thread count')
        capture(['git', 'merge-base', 'HEAD', args.base])
        print('Diagnostic changed-file mutation run; not full acceptance.', flush=True)
        return subprocess.call([*TOOL, *OPTIONS, '--threads=' + str(args.threads),
                                '--git-diff-filter=AMR', '--git-diff-base=' + args.base])
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
