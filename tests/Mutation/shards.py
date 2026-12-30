#!/usr/bin/env python3
"""The mandatory mutation campaign of this repository, divided over several runners.

`weights` estimates the seconds of each source file, so that the shards end together. `gate` proves that
the shards are one complete campaign of the plan and applies the thresholds of infection.json5 to the sum.
`seconds` renews source-seconds.json, which `weights` reads, from the shards of a finished campaign.
"""
import argparse
import collections
import importlib.util
import json
import math
import pathlib
import re
import sys

EVIDENCE = pathlib.Path(__file__).resolve().parents[2] / 'resources' / 'evidence'
sys.path.insert(0, str(EVIDENCE))
SPEC = importlib.util.spec_from_file_location('orchestrator', EVIDENCE / 'mutation-orchestrator.py')
orchestrator = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(orchestrator)
require = orchestrator.require
SECONDS = pathlib.Path(__file__).with_name('source-seconds.json')


def estimate(sizes, seconds):
    """Milliseconds per file: as measured, or by size at the median measured rate for a file not measured yet."""
    known = {path: value for path, value in seconds.items() if path in sizes}
    require(bool(known), 'no measured source file')
    rates = sorted(value / max(1, sizes[path]) for path, value in known.items())
    rate = rates[len(rates) // 2]
    return {path: max(1, math.ceil(1000 * known.get(path, size * rate))) for path, size in sizes.items()}


def measured(campaign):
    """Seconds the mutants of each source file took, from the manifest and the runtime profile of each shard."""
    seconds = {}
    for manifest, profile in campaign:
        seconds.update(dict.fromkeys(manifest['paths'], 0.0))
        for record in profile['records']:
            seconds[record['file']] += record['seconds']
    return {path: round(value, 1) for path, value in seconds.items()}


def thresholds(text):
    found = {key: float(value) for key, value in re.findall(r'"(minMsi|minCoveredMsi)"\s*:\s*([0-9.]+)', text)}
    require(set(found) == {'minMsi', 'minCoveredMsi'}, 'infection.json5 must set both thresholds')
    return found


def passes(metrics, floor):
    return metrics['msi'] >= floor['minMsi'] and metrics['coveredCodeMsi'] >= floor['minCoveredMsi']


def gate(plan, root, threads, floor):
    """The sum of every shard. A missing, foreign, changed or incomplete shard raises."""
    orchestrator.validate_plan(plan)
    total = collections.Counter()
    shards = []
    for group in plan['groups']:
        manifest, stats, _, _ = orchestrator.load_trial(
            plan, pathlib.Path(root) / f"shard-{group['index']}", 'shard', threads, group['index'])
        # Infection applies the thresholds to its own files. Only that explains an exit status other than 0.
        reached = passes(orchestrator.metrics(stats, strict=True), floor)
        require(manifest['exit_code'] == 0 or (manifest['exit_code'] == 1 and not reached),
                f"shard {group['index']} ended with exit status {manifest['exit_code']}")
        total.update(stats)
        shards.append({'index': group['index'], 'seconds': round(manifest['seconds'], 1), 'files': len(group['paths'])})
    metrics = orchestrator.metrics(total, strict=True)
    return {'schema': 1, 'identity': plan['identity'], 'sources': len(plan['sources']), 'counts': dict(total),
            'metrics': metrics, 'thresholds': floor, 'passed': passes(metrics, floor), 'shards': shards}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    operations = parser.add_subparsers(dest='operation', required=True)
    weights = operations.add_parser('weights')
    weights.add_argument('output')
    renew = operations.add_parser('seconds')
    renew.add_argument('root')
    check = operations.add_parser('gate')
    check.add_argument('plan')
    check.add_argument('root')
    check.add_argument('output')
    check.add_argument('--threads', type=int, required=True)
    args = parser.parse_args()
    if args.operation == 'weights':
        sizes = {path: pathlib.Path(path).stat().st_size for path in orchestrator.source_paths()}
        orchestrator.write(args.output, estimate(sizes, orchestrator.read(SECONDS)))
        return 0
    if args.operation == 'seconds':
        folders = sorted(pathlib.Path(args.root).glob('*shard-*'))
        require(bool(folders), 'no shard of a campaign in this folder')
        campaign = [[orchestrator.read(folder / name) for name in ('manifest.json', 'runtime-profile.json')] for folder in folders]
        orchestrator.write(SECONDS, measured(campaign))
        return 0
    floor = thresholds(pathlib.Path('infection.json5').read_text(encoding='utf-8'))
    result = gate(orchestrator.read(args.plan), args.root, args.threads, floor)
    orchestrator.write(args.output, result)
    print(json.dumps(result, indent=2, sort_keys=True))
    return 0 if result['passed'] else 1


if __name__ == '__main__':
    sys.exit(main())
