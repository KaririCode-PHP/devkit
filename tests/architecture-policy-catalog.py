"""Exercise the source launcher and its PHAR with the published experimental ARFA catalog.

Run from the repository root with the path to Specification v4.12.0's
arfa/experimental-requirements.json. The policy and verifier are local fixtures.
They carry no authority outside this test.
"""

import argparse
import hashlib
import json
import subprocess
import tempfile
from pathlib import Path

CATALOG_SHA256 = "aeffac921cae24210aa1c55650f6a5849d7c87f4de03bea95d7782ea6e1a761e"


def digest(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def policy(level: int, ids: list[str]) -> bytes:
    return json.dumps({
        "schemaVersion": "0.2",
        "specification": "4.12.0",
        "arfa": "1.3",
        "experimentalLevel": level,
        "catalogSha256": CATALOG_SHA256,
        "required": {key: False for key in ids},
        "verifiers": {"fixture": digest(b"fixture")},
        "requirementVerifiers": {key: "fixture" for key in ids},
    }).encode()


def check(catalog: Path, plan: Path, level: int, ids: list[str], omitted: str | None) -> None:
    content = policy(level, [key for key in ids if key != omitted])
    plan.write_bytes(content)
    for launcher in ("bin/kcode", "build/kcode.phar"):
        result = subprocess.run(
            ["php", launcher, "evidence", "architecture-policy-check", str(plan), digest(content), str(catalog)],
            capture_output=True, timeout=30,
        )
        if omitted is None:
            passed = result.returncode == 0 and result.stdout == b"Architecture policy preflight passed; admission not assessed.\n"
        else:
            passed = result.returncode == 2 and not result.stdout and b"preflight failed" in result.stderr
        if not passed:
            raise SystemExit(f"{launcher} failed level {level}, omitted {omitted}, exit {result.returncode}: {result.stderr!r}")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("catalog", type=Path)
    data = parser.parse_args().catalog.read_bytes()
    if digest(data) != CATALOG_SHA256:
        raise SystemExit("Expected the experimental ARFA catalog from Specification v4.12.0")
    requirements = json.loads(data)["requirements"]
    with tempfile.TemporaryDirectory() as directory:
        catalog = Path(directory) / "catalog.json"
        catalog.write_bytes(data)
        plan = Path(directory) / "plan.json"
        for level, count in enumerate((24, 36, 45), start=1):
            ids = [row["id"] for row in requirements if row["minimumArchitectureLevel"] <= level]
            if len(ids) != count or len(set(ids)) != count:
                raise SystemExit(f"Unexpected catalog inventory for level {level}")
            check(catalog, plan, level, ids, None)
            for key in ids:
                check(catalog, plan, level, ids, key)
            print(f"Level {level}: both launchers accepted the complete plan and refused {count} omissions")


if __name__ == "__main__":
    main()
