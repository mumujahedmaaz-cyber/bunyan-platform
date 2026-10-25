"""Real Linux filesystem/process/flock tests; never contacts Docker or production.

Database and container behavior remain adapter doubles in these tests. A staging
Docker/MySQL rehearsal is a separate gate documented in the deployment runbook.
"""

import copy
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "docker/deploy"))
from approval_validation import (Denied, DeploymentLock, Journal, atomic_write, canonical,
                                 secure_read)
from deployment_runtime import UbuntuRuntime
from protected_migration import ProtectedDeployment
from test_protected_deployment import FakeUbuntu, approval_fixture

ROOT = Path(__file__).resolve().parents[2]
LINUX = sys.platform == "linux"


@unittest.skipUnless(LINUX, "requires actual Linux flock, directory fsync and POSIX ownership")
class LinuxDeploymentIntegrationTest(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix="bunyan-deploy-test-")
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)
        self.uid = os.geteuid()

    def test_bsd_flock_excludes_another_python_process_and_existing_bash_flock(self):
        lock_path = self.root / "deploy.lock"
        environment = {**os.environ, "PYTHONPATH": str(ROOT / "docker/deploy")}
        code = ('import os,sys; from approval_validation import DeploymentLock; '
                'lock=DeploymentLock(sys.argv[1],uid=os.geteuid()); lock.__enter__(); print("acquired")')
        with DeploymentLock(lock_path, uid=self.uid):
            other = subprocess.run([sys.executable, "-B", "-c", code, str(lock_path)],
                                   capture_output=True, env=environment, timeout=5)
            self.assertNotEqual(0, other.returncode)
            self.assertIn(b"another_deployment_is_running", other.stderr)
            bash_lock = subprocess.run(["flock", "-n", str(lock_path), "true"], timeout=5)
            self.assertEqual(1, bash_lock.returncode)
        self.assertEqual(0, subprocess.run(["flock", "-n", str(lock_path), "true"], timeout=5).returncode)

    def test_inherited_descriptor_reuses_same_lock_without_unlocking_parent(self):
        lock_path = self.root / "deploy.lock"
        environment = {**os.environ, "PYTHONPATH": str(ROOT / "docker/deploy")}
        code = ('import os,sys; from approval_validation import DeploymentLock; '
                'lock=DeploymentLock(sys.argv[1],uid=os.geteuid()); lock.__enter__(); lock.__exit__()')
        with DeploymentLock(lock_path, uid=self.uid) as lock:
            child = subprocess.run(["bash", "-c", 'exec 9<&"$1"; shift; exec "$@"', "bash",
                                    str(lock.descriptor), sys.executable, "-B", "-c", code, str(lock_path)],
                                   pass_fds=(lock.descriptor,), env=environment, timeout=5)
            self.assertEqual(0, child.returncode)
            self.assertEqual(1, subprocess.run(["flock", "-n", str(lock_path), "true"], timeout=5).returncode)

    def test_real_atomic_journal_is_private_durable_and_bound_to_approval(self):
        approval = approval_fixture()
        path = self.root / "journal.json"
        journal = Journal(path, approval, uid=self.uid)
        journal.record("migration_started", private_evidence={"fixture": True})
        restored = Journal(path, approval, uid=self.uid)
        self.assertEqual("migration_started", restored.phase)
        self.assertEqual(0o600, path.stat().st_mode & 0o777)
        self.assertEqual(1, len(restored.value["events"]))
        changed = copy.deepcopy(approval); changed["approved_by"] = "another-reviewer"
        with self.assertRaises(Denied): Journal(path, changed, uid=self.uid)

    def test_file_symlinks_hardlinks_permissions_and_duplicate_approval_reject(self):
        original = self.root / "approval.json"
        atomic_write(original, b"{}", uid=self.uid, exclusive=True)
        with self.assertRaises(Denied): atomic_write(original, b"{}", uid=self.uid, exclusive=True)
        linked = self.root / "linked.json"; linked.symlink_to(original)
        with self.assertRaises((Denied, OSError)): secure_read(linked, uid=self.uid)
        linked.unlink(); os.link(original, linked)
        with self.assertRaises(Denied): secure_read(original, uid=self.uid)
        linked.unlink(); original.chmod(0o666)
        with self.assertRaises(Denied): secure_read(original, uid=self.uid)

    def test_failed_rename_retains_original_journal(self):
        path = self.root / "journal.json"
        atomic_write(path, b'{"phase":"prepared"}', uid=self.uid)
        with patch("approval_validation.os.replace", side_effect=OSError("fixture disk failure")):
            with self.assertRaises(OSError): atomic_write(path, b'{"phase":"activated"}', uid=self.uid)
        self.assertEqual(b'{"phase":"prepared"}', secure_read(path, uid=self.uid))
        self.assertEqual([path], list(self.root.iterdir()))

    def test_process_exit_after_ddl_intent_reloads_and_reconciles_without_ddl_retry(self):
        path = self.root / "journal.json"
        environment = {**os.environ, "PYTHONPATH": os.pathsep.join((str(ROOT / "docker/deploy"), str(ROOT / "tests/deployment")))}
        code = '''import os,sys
from approval_validation import Journal
from protected_migration import ProtectedDeployment
from test_protected_deployment import FakeUbuntu, approval_fixture
a=approval_fixture(); j=Journal(sys.argv[1],a,uid=os.geteuid()); r=FakeUbuntu(a)
r.after_migrate=lambda: os._exit(37)
ProtectedDeployment(a,j,r,clock=lambda:1000).prepare()
'''
        child = subprocess.run([sys.executable, "-B", "-c", code, str(path)], env=environment, timeout=10)
        self.assertEqual(37, child.returncode)
        approval = approval_fixture()
        journal = Journal(path, approval, uid=self.uid)
        self.assertEqual("migration_started", journal.phase)
        runtime = FakeUbuntu(approval)
        runtime.applied, runtime.maintenance, runtime.timer_active = True, True, False
        ProtectedDeployment(approval, journal, runtime, clock=lambda: 1000).prepare()
        self.assertEqual("prepared", Journal(path, approval, uid=self.uid).phase)
        self.assertNotIn("migrate", runtime.calls)

    @unittest.skipUnless(LINUX and hasattr(os, "geteuid") and os.geteuid() == 0, "requires disposable Linux root")
    def test_actual_release_records_recover_crash_between_previous_and_current(self):
        approval = approval_fixture()
        releases = self.root / "releases"; releases.mkdir(mode=0o700)
        original = {"RELEASE": approval["baseline"][:12], "APP_IMAGE": approval["images"]["baseline_app"],
                    "WEB_IMAGE": approval["images"]["baseline_web"], "DEPLOYED_AT": "2026-10-25T00:00:00Z"}
        encode = lambda record: "".join(key + "=" + value + "\n" for key, value in record.items()).encode()
        atomic_write(releases / "current.env", encode(original))
        runtime = UbuntuRuntime(approval, self.root)
        real_write = atomic_write
        def interrupt(path, data, *args, **kwargs):
            if Path(path).name == "current.env": raise OSError("fixture interrupted publication")
            real_write(path, data, *args, **kwargs)
        with patch("deployment_runtime.DEPLOY", self.root), patch("deployment_runtime.atomic_write", side_effect=interrupt):
            with self.assertRaises(OSError): runtime.publish("candidate", original)
        self.assertIn(approval["baseline"][:12].encode(), secure_read(releases / "current.env"))
        with patch("deployment_runtime.DEPLOY", self.root): runtime.publish("candidate", original)
        self.assertIn(approval["candidate"][:12].encode(), secure_read(releases / "current.env"))
        self.assertIn(approval["baseline"][:12].encode(), secure_read(releases / "previous.env"))


class PatchIntegrationTest(unittest.TestCase):
    def test_patch_applies_to_exact_supplied_sources_and_includes_every_library(self):
        with tempfile.TemporaryDirectory(prefix="bunyan-patch-test-") as folder:
            root = Path(folder); (root / "scripts").mkdir()
            for source in (ROOT / "tests/deployment/fixtures/original").glob("*.sh"):
                (root / "scripts" / source.name).write_text(source.read_text(encoding="utf-8"), encoding="utf-8", newline="\n")
            patch_file = ROOT / "PRODUCTION_EMAIL_MIGRATION_INTEGRATION.patch"
            subprocess.run(["git", "-c", "core.autocrlf=false", "apply", "--check", str(patch_file)], cwd=root, check=True, capture_output=True)
            subprocess.run(["git", "-c", "core.autocrlf=false", "apply", str(patch_file)], cwd=root, check=True, capture_output=True)
            for source in (ROOT / "docker/deploy").iterdir():
                if source.suffix in {".py", ".php", ".sh"}:
                    self.assertEqual(source.read_bytes(), (root / "scripts" / source.name).read_bytes(), source.name)


if __name__ == "__main__":
    unittest.main()
