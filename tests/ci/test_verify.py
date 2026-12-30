import tempfile
import unittest
from pathlib import Path

from verify import cases, compare, coverage, guard


class GateTest(unittest.TestCase):
    def test_name_outcome_and_assertions_are_independent(self):
        original = {"test": ("pass", 2)}
        compare(original, original)
        for other in ({"replacement": ("pass", 2)}, {"test": ("skip", 2)}, {"test": ("pass", 1)}):
            with self.assertRaises(ValueError):
                compare(original, other)

    def test_new_skip_fails_even_if_total_is_unchanged(self):
        rules = {"minimum_tests": 1, "allowed_skips": {"unit": ["expected"]}}
        guard({"expected": ("pass", 1)}, rules, "unit")
        with self.assertRaises(ValueError):
            guard({"unexpected": ("skip", 0)}, rules, "unit")
        with self.assertRaises(ValueError):
            guard({}, rules, "unit")

    def test_missing_duplicate_and_failed_reports(self):
        with tempfile.TemporaryDirectory() as directory:
            report = Path(directory) / "junit.xml"
            with self.assertRaises(ValueError):
                cases([])
            for content in ("<failure/>", "<error/>", ""):
                report.write_text(f'<testcase class="T" name="n" assertions="1">{content}</testcase>')
                with self.assertRaises(ValueError):
                    cases([report, report] if not content else [report])

    def test_coverage_protects_both_fraction_and_count(self):
        with tempfile.TemporaryDirectory() as directory:
            report = Path(directory) / "coverage.xml"
            report.write_text('<coverage><project><file name="/site/includes/test.php"><metrics statements="20" coveredstatements="10"/></file></project></coverage>')
            for count, total in [(9, 12), (11, 30)]:
                with self.assertRaises(ValueError):
                    coverage(report, {"coverage": {"covered": count, "total": total}})


if __name__ == "__main__":
    unittest.main()
