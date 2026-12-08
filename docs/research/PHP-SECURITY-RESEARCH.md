# PHP security research protocol

Status: proposed protocol; no measured baseline yet.

Use independently reviewed labeled cases, including vulnerable/safe pairs with the same weakness and realistic framework patterns. Evaluate PSAbench only after reviewing corpus license and setup. Keep calibration and held-out fixtures separate; do not tune on the held-out set. Run only in isolated authorized fixtures; do not expose vulnerable services publicly.

Measure per CWE and per provider: TP, FP, FN, TN, precision TP/(TP+FP), recall TP/(TP+FN), F1, FPR FP/(FP+TN), unsupported and inconclusive cases, execution failures, wall time and peak RSS. Report undefined denominators as null. Report sample counts, uncertainty intervals, macro/micro averages and raw confusion matrices; never count unexecuted cases as TN. Pin PHP, tool, rule and dataset revisions and repeat identical runs. Define finding-to-case mapping before evaluation. Review disagreements independently.

Initial aspirational targets: precision 95%, recall 90% on a declared controlled corpus; recalibrate after a baseline, and report per-CWE results. These are not current measurements or guarantees.

Parser research: map existing abstract-state and reference-transfer capabilities before implementing CFG/DFG/call graph, source/sink/sanitizer contracts, intraprocedural then interprocedural analysis, aliases, path and context sensitivity and conservative unknowns. Keep the parser provider experimental until differential testing demonstrates acceptable precision, recall and runtime. Do not require KaririCode Parser for independent DevKit consumers.
