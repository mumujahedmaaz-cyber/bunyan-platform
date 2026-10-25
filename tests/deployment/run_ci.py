"""Fail the Ubuntu CI gate if any native test is skipped or fails."""

import os
from pathlib import Path
import sys
import unittest

DIRECTORY = Path(__file__).resolve().parent


class CountedResult(unittest.TextTestResult):
    def __init__(self, *args, **kwargs):
        super().__init__(*args, **kwargs)
        self.native_passed = 0
        self.original_native_passed = 0

    def addSuccess(self, test):
        super().addSuccess(test)
        if test.__class__.__name__ == "LinuxDeploymentIntegrationTest":
            self.original_native_passed += 1
        if test.__class__.__name__ in {"LinuxDeploymentIntegrationTest", "LinuxDatabaseIdentityTest"}:
            self.native_passed += 1


def main():
    if sys.platform != "linux" or os.geteuid() != 0:
        sys.exit("CI gate requires disposable Linux root; no skipped-test success is allowed.")
    suite = unittest.defaultTestLoader.discover(str(DIRECTORY))
    result = unittest.TextTestRunner(verbosity=2, resultclass=CountedResult).run(suite)
    passed = result.testsRun - len(result.failures) - len(result.errors) - len(result.skipped)
    message = (f"Deployment tests: {passed}/{result.testsRun} passed; "
               f"native Linux: {result.native_passed}/8 passed (original {result.original_native_passed}/7); "
               f"skipped: {len(result.skipped)}")
    print(message)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as summary:
            summary.write(message + "\n\n")
    return 0 if result.wasSuccessful() and not result.skipped and result.native_passed == 8 and result.original_native_passed == 7 else 1


if __name__ == "__main__":
    sys.exit(main())
