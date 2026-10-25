"""Actual Docker COPY/mode regression on an isolated GitHub-hosted runner."""

import os
from pathlib import Path
import sys
import unittest

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docker/deploy"))
from approval_validation import decode
from deployment_runtime import UbuntuRuntime, run
from test_migration_manifest_permissions import actual_git_manifest


class ImagePermissionRehearsalTest(unittest.TestCase):
    def test_group_writable_context_reproduces_copy_modes_but_future_app_normalizes_to_git(self):
        self.assertEqual("linux", sys.platform)
        self.assertEqual("true", os.environ.get("GITHUB_ACTIONS"))
        self.assertEqual("github-hosted", os.environ.get("RUNNER_ENVIRONMENT"))
        self.assertIn(os.environ.get("DOCKER_HOST", ""), ("", "unix:///var/run/docker.sock"))
        head = run(["git", "-c", "safe.directory=" + str(ROOT), "-C", ROOT, "rev-parse", "HEAD"]).decode().strip()
        expected = actual_git_manifest(head)
        self.assertEqual({0o644}, {entry["mode"] for entry in expected.values()})
        for path in expected:
            self.assertEqual(0o664, (ROOT / path).stat().st_mode & 0o7777)
        # No external image or network: reproduce the original raw COPY using scratch.
        dockerfile = b"FROM scratch\nCOPY database/migrations/ /var/www/html/database/migrations/\n"
        run(["docker", "build", "--network", "none", "--file", "-", "--tag", "bunyan-migration-copy:ci", ROOT],
            data=dockerfile, timeout=180)
        raw_id = decode(run(["docker", "image", "inspect", "bunyan-migration-copy:ci"]))[0]["Id"]
        app_id = decode(run(["docker", "image", "inspect", "bunyan-app:ci"]))[0]["Id"]
        runtime = UbuntuRuntime({}, "/unused")
        raw = runtime.image_manifest(raw_id)
        self.assertEqual({path: {**entry, "mode": 0o664} for path, entry in expected.items()}, raw)
        self.assertEqual(expected, runtime.image_manifest(app_id))
        run(["docker", "run", "--rm", "--network", "none", "--entrypoint", "/bin/sh", app_id, "-c",
             'test -z "$(find database/migrations -type d ! -perm 0755 -print -quit)"'])


if __name__ == "__main__":
    result = unittest.TextTestRunner(verbosity=2).run(unittest.defaultTestLoader.loadTestsFromTestCase(ImagePermissionRehearsalTest))
    message = f"Docker migration permission rehearsal: {result.testsRun} executed; failures={len(result.failures)}; errors={len(result.errors)}; skipped={len(result.skipped)}"
    print(message)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as summary:
            summary.write(message + "\n\n")
    sys.exit(0 if result.wasSuccessful() and result.testsRun == 1 and not result.skipped else 1)
