"""Check JUnit case identity, outcome, assertions, skip policy and line coverage."""
import argparse
import json
import os
from pathlib import Path
import subprocess
import tempfile
import xml.etree.ElementTree as ET


def cases(paths):
    result = {}
    for path in paths:
        for case in ET.parse(path).iter("testcase"):
            name = case.attrib["class"] + "::" + case.attrib["name"]
            if name in result:
                raise ValueError(f"Duplicate test: {name}")
            if case.find("failure") is not None or case.find("error") is not None:
                raise ValueError(f"Failed test: {name}")
            result[name] = ("skip" if case.find("skipped") is not None else "pass",
                            int(case.attrib["assertions"]))
    if not result:
        raise ValueError("Empty PHPUnit report")
    return result


def compare(reference, actual):
    differences = sorted(k for k in reference.keys() | actual.keys()
                         if reference.get(k) != actual.get(k))
    if differences:
        for key in differences[:25]:
            print(key, reference.get(key), "->", actual.get(key))
        raise ValueError(f"{len(differences)} tests differ from serial execution")


def guard(data, policy, profile):
    skipped = {k for k, v in data.items() if v[0] == "skip"}
    allowed = set(policy["allowed_skips"][profile])
    if os.name == "nt" and profile == "unit":
        allowed.update(policy.get("windows_symlinks", []))
    unexpected = skipped - allowed
    print(f"{len(data)} tests, {len(skipped)} skipped, {sum(x[1] for x in data.values())} assertions")
    if unexpected:
        raise ValueError(f"Unexpected skips: {sorted(unexpected)}")
    if len(data) < policy["minimum_tests"]:
        raise ValueError("Test count below reviewed baseline")


def coverage(path, policy):
    files = [entry.find("metrics") for entry in ET.parse(path).iter("file")
             if "/includes/vendors/" not in entry.attrib["name"].replace("\\", "/")]
    total = sum(int(metrics.attrib["statements"]) for metrics in files)
    covered = sum(int(metrics.attrib["coveredstatements"]) for metrics in files)
    if total <= 0 or covered <= 0 or covered > total:
        raise ValueError("No usable line coverage")
    print(f"Covered {covered}/{total} executable lines ({covered / total:.4%})")
    baseline = policy["coverage"]
    if (covered < baseline["covered"] or
            covered * baseline["total"] < baseline["covered"] * total):
        raise ValueError("Line coverage below reviewed baseline")


def main():
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("edition", choices=["free", "pro"])
    cli.add_argument("mode", choices=["unit", "parity", "integration", "coverage"])
    cli.add_argument("--jobs", type=int, nargs="+", default=[2, 4])
    args = cli.parse_args()
    pro = args.edition == "pro"
    config = "phpunit.xml" if pro else "tests/phpunit.xml"
    policy = json.loads(Path("pro/tests/ci/baseline.json" if pro else "tests/ci/baseline.json").read_text())
    shared = ["EMCP_SAFE_UPDATE_TEST_DB", "EMCP_SAFE_UPDATE_TEST_APACHE"]
    if args.mode == "integration":
        if not all(os.getenv(k) for k in shared) or "integration" not in policy["allowed_skips"]:
            cli.error("Integration requires disposable MySQL and Apache fixtures")
    elif any(os.getenv(k) for k in shared):
        cli.error("Unset shared fixtures for ordinary runs")
    with tempfile.TemporaryDirectory(prefix="emcp-check-") as directory:
        temp = Path(directory)
        junit = temp / "serial.xml"
        command = ["php", "-d", "memory_limit=1536M", os.getenv("EMCP_PHPUNIT") or "vendor/bin/phpunit",
                   "-c", config, "--no-progress", "--do-not-cache-result",
                   "--fail-on-empty-test-suite", "--fail-on-deprecation", "--display-deprecations",
                   "--log-junit", str(junit)]
        if args.mode == "coverage":
            command[1:1] = ["-d", "pcov.enabled=1", "-d", f"pcov.directory={Path.cwd()}"]
            command += ["--coverage-filter", "includes",
                        "--coverage-clover", str(temp / "coverage.xml")]
        subprocess.run(command, check=True, env=dict(os.environ, TMP=directory, TEMP=directory, TMPDIR=directory))
        reference = cases([junit])
        guard(reference, policy, "integration" if args.mode == "integration" else "unit")
        if args.mode == "coverage":
            coverage(temp / "coverage.xml", policy)
        if args.mode == "parity":
            for jobs in args.jobs:
                folder = temp / str(jobs)
                folder.mkdir()
                subprocess.run(["php", "tests/support/run-parallel.php", config, f"--jobs={jobs}"],
                               check=True, env=dict(os.environ, EMCP_JUNIT_DIR=str(folder)))
                compare(reference, cases(folder.glob("*.xml")))
                print(f"{jobs} workers match serial by test name, outcome and assertions")


if __name__ == "__main__":
    main()
