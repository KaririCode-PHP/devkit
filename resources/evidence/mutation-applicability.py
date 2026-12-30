"""Independent, exact-checkout evidence for Specification 4.11.1 E-102.

This command is intentionally NOT a general mutation-gate replacement.
It does not verify a signature or certify a release. The independent reviewer
must obtain the admitted PHAR checksum and candidate identity outside the checkout.
"""
import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import subprocess
import sys
import tarfile

CONFIG = (
    ".gitattributes", "composer.json", "composer.lock", "devkit.php",
    "devkit.lock", "infection.json5", "phpunit.xml.dist", "phpstan.neon",
    "psalm.xml", ".github/workflows/ci.yml",
)
LIMIT = 300


class Refused(RuntimeError):
    """Incomplete or inapplicable evidence, never a mutation PASS."""


def require(condition, message):
    if not condition:
        raise Refused(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def run(root, argv):
    return subprocess.run(argv, cwd=root, capture_output=True, timeout=LIMIT, check=False)


def git(root, *argv):
    p = run(root, ["git", *argv])
    require(p.returncode == 0, "Git inspection failed: " + argv[0])
    return p.stdout


def clean(root, revision):
    require(git(root, "rev-parse", "HEAD").decode().strip() == revision, "candidate revision differs")
    require(not git(root, "status", "--porcelain", "--untracked-files=all"), "candidate is not clean")


def committed(root, revision, path):
    file = root / path
    require(file.is_file() and not file.is_symlink(), "missing or nonregular file: " + path)
    value = file.read_bytes()
    require(value == git(root, "show", revision + ":" + path), "committed content differs: " + path)
    return value


def package(root, revision):
    data = json.loads(committed(root, revision, "composer.json"))
    require(data.get("name") == "kariricode/contract" and data.get("type") == "library", "E-102 is limited to Contract")
    require(data.get("require") == {"php": "^8.4"}, "unexpected runtime requirement")
    require(data.get("autoload") == {"psr-4": {"KaririCode\\Contract\\": "src/"}}, "unexpected autoload scope")
    require(data.get("extra", {}).get("branch-alias", {}).get("dev-main") == "3.x-dev", "not the Contract 3.x candidate")
    require(data.get("version", "3.0.0") == "3.0.0", "not Contract 3.0.0")
    require(not any(data.get(key) for key in ("bin", "include-path", "target-dir")), "additional package executable metadata")


def inventory(root, revision):
    package(root, revision)
    entries = git(root, "ls-tree", "-r", "-z", revision).decode().split("\0")
    files = {}
    for entry in filter(None, entries):
        metadata, name = entry.split("\t", 1)
        if name.startswith("src/"):
            require(metadata.startswith("100644 blob "), "nonregular production entry: " + name)
            require(name.endswith(".php"), "unexpected source extension: " + name)
            files[name] = digest(committed(root, revision, name))
    require(bool(files), "empty production inventory")
    actual = {p.relative_to(root).as_posix() for p in (root / "src").rglob("*") if not p.is_dir() or p.is_symlink()}
    require(actual == set(files), "working source scope differs from committed scope")
    archive = git(root, "archive", "--format=tar", revision)
    with tarfile.open(fileobj=io.BytesIO(archive)) as tar:
        exported = {m.name: m for m in tar.getmembers() if not m.isdir()}
        require(all(m.isfile() for m in exported.values()), "nonregular distributed entry")
        require({p for p in exported if p.lower().endswith(".php")} == set(files), "distributed PHP scope differs")
        require({p for p in exported if p.startswith("src/")} == set(files), "distributed production scope differs")
        for path, sha in files.items():
            stream = tar.extractfile(exported[path])
            require(stream is not None and digest(stream.read()) == sha, "archive source differs: " + path)
    return dict(sorted(files.items())), archive


def verify_coverage(data, revision, run_id, sources):
    require(data.get("revision") == revision and data.get("run_id") == run_id, "coverage identity differs")
    lines = data.get("lines")
    require(isinstance(lines, dict) and set(lines) == set(sources), "incomplete coverage source scope")
    require(all(isinstance(v, dict) and not v for v in lines.values()), "executable coverage lines exist")
    require(data.get("unresolved_test_ids") == [], "unresolved coverage identities")


def verify_ast(data, sources):
    files = data.get("files")
    require(isinstance(files, dict) and set(files) == set(sources), "incomplete AST inventory")
    for path, sha in sources.items():
        node = files[path]
        require(node.get("sha256") == sha and node.get("interfaces") == 1, "AST source differs: " + path)
        for key in ("bodyless_methods", "bodyless_hooks"):
            require(type(node.get(key)) is int and node[key] >= 0, "invalid declaration counts")
    require(len(data.get("negative_controls", {})) == 7, "AST negative controls incomplete")


def log_run(root, out, name, argv, expected=0):
    result = run(root, argv)
    (out / (name + ".log")).write_bytes(result.stdout + result.stderr)
    (out / (name + ".exit")).write_text(str(result.returncode) + "\n")
    require(result.returncode == expected, name + " did not complete with the required outcome")
    return result


def verify(root, revision, phar, trusted_sha, out):
    require(re.fullmatch(r"[0-9a-f]{40}", revision) is not None, "full candidate SHA required")
    require(root == Path(git(root, "rev-parse", "--show-toplevel").decode().strip()), "repository root required")
    clean(root, revision)
    require(re.fullmatch(r"[0-9a-f]{64}", trusted_sha) is not None, "trusted PHAR SHA-256 required")
    require(phar.is_file() and digest(phar.read_bytes()) == trusted_sha, "PHAR checksum differs")
    sources, archive = inventory(root, revision)
    config = {p: digest(committed(root, revision, p)) for p in CONFIG}
    require(root.joinpath(".kcode/composer.lock").is_file(), "the pinned toolchain must be installed")
    require(digest(root.joinpath(".kcode/composer.lock").read_bytes()) == config["devkit.lock"], "installed toolchain lock differs")
    out.mkdir(parents=True, exist_ok=False)
    tree = git(root, "rev-parse", revision + "^{tree}").decode().strip()
    run_id = "e102-" + revision
    (out / "candidate.tar").write_bytes(archive)
    # This helper is from the running DevKit, not from the candidate.
    ast = log_run(root, out, "ast", ["php", "-d", "auto_prepend_file=.kcode/vendor/autoload.php", str(Path(__file__).with_name("mutation-declarations.php")), *sources])
    declarations = json.loads(ast.stdout)
    verify_ast(declarations, sources)
    tool = ["php", str(phar)]
    log_run(root, out, "php-version", ["php", "-v"])
    log_run(root, out, "tests", tool + ["test", "--coverage-php", str(out / "coverage.php")])
    log_run(root, out, "coverage-export", tool + ["coverage:evidence", str(out / "coverage.php"), ".", revision, run_id, str(out / "coverage.json")])
    coverage = json.loads((out / "coverage.json").read_text())
    verify_coverage(coverage, revision, run_id, sources)
    log_run(root, out, "phpstan", tool + ["run", "phpstan", "analyse", "--no-progress"])
    log_run(root, out, "psalm", tool + ["run", "psalm", "--no-cache", "--threads=1"])
    infection = log_run(root, out, "infection", tool + ["run", "infection", "--threads=max", "--no-progress", "--show-mutations"], expected=1)
    require(b"No source code was executed by the test framework." in infection.stdout + infection.stderr and b"NoSourceFound.php" in infection.stdout + infection.stderr, "unexpected Infection diagnostic")
    clean(root, revision)
    require(inventory(root, revision)[0] == sources, "production scope changed during verification")
    require(all(digest(committed(root, revision, p)) == sha for p, sha in config.items()), "configuration changed")
    require(digest(phar.read_bytes()) == trusted_sha, "PHAR changed during verification")
    require(digest(root.joinpath(".kcode/composer.lock").read_bytes()) == config["devkit.lock"], "toolchain lock changed")
    result = {
        "schema": "kariricode.contract-e102-evidence/1",
        "package": "kariricode/contract", "candidate_version": "3.0.0",
        "revision": revision, "tree": tree,
        "devkit_sha256": trusted_sha, "source_sha256": sources, "configuration_sha256": config,
        "interface_declarations": len(sources), "executable_lines": 0,
        "infection_exit": infection.returncode, "msi": None,
        "applicability": "not_applicable", "verdict": "proof_verified",
        "interpretation": "E-102 technical proof; independent reviewer and release admission remain separate.",
        "artifacts_sha256": {p.name: digest(p.read_bytes()) for p in sorted(out.iterdir()) if p.is_file()},
    }
    (out / "applicability.json").write_text(json.dumps(result, sort_keys=True, indent=2) + "\n")
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("repository", type=Path)
    parser.add_argument("revision")
    parser.add_argument("admitted_phar", type=Path)
    parser.add_argument("trusted_sha256")
    parser.add_argument("output", type=Path)
    parser.add_argument("--candidate-version", required=True, choices=["3.0.0"], help="exact version from the independent candidate identity")
    args = parser.parse_args()
    try:
        result = verify(args.repository.resolve(), args.revision, args.admitted_phar.resolve(), args.trusted_sha256, args.output.resolve())
        print(json.dumps(result, sort_keys=True))
        return 0
    except (Refused, OSError, ValueError, TypeError, KeyError, subprocess.SubprocessError, tarfile.TarError) as error:
        print("E-102 proof refused: " + str(error), file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
