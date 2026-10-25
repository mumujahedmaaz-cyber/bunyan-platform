"""Regression for matching 40/41-file trees with Git 0644 and image 0664."""

import copy
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docker/deploy"))
from approval_validation import (BASELINE, MIGRATION, MIGRATION_SHA256, Denied, canonical,
                                 digest, validate_image_manifest, validate_manifests)
from deployment_runtime import UbuntuRuntime, run
from test_protected_deployment import approval_fixture

HISTORICAL_CANDIDATE = "e283958cdd3605473f990af16171fa753cfd2c56"


def actual_git_manifest(release):
    prefix = ["git", "-c", "safe.directory=" + str(ROOT), "-C", ROOT]
    entries = run([*prefix, "ls-tree", "-rz", release, "--", "database/migrations"])
    result = {}
    for entry in entries.split(b"\0"):
        if entry:
            header, path = entry.split(b"\t", 1)
            mode, kind, blob = header.decode().split()
            if kind != "blob":
                raise AssertionError("Unexpected Git fixture entry")
            result[path.decode()] = {"sha256": digest(run([*prefix, "cat-file", "blob", blob])),
                                     "mode": int(mode[-3:], 8)}
    return result


class MigrationManifestPermissionTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.old = actual_git_manifest(BASELINE)
        cls.new = actual_git_manifest(HISTORICAL_CANDIDATE)

    def test_exact_production_mismatch_uses_git_hashes_and_verifies_images_separately(self):
        self.assertEqual(40, len(self.old))
        self.assertEqual(41, len(self.new))
        self.assertEqual({0o644}, {entry["mode"] for entry in self.new.values()})
        self.assertEqual(MIGRATION_SHA256, self.new[MIGRATION]["sha256"])
        docker = {key: {path: {**entry, "mode": 0o664} for path, entry in tree.items()}
                  for key, tree in (("baseline", self.old), ("candidate", self.new))}
        runtime = UbuntuRuntime(approval_fixture(), "/unused")
        with patch.object(runtime, "git_manifest", side_effect=[self.old, self.new]), \
                patch.object(runtime, "image_manifest", side_effect=[docker["baseline"], docker["candidate"]]) as images:
            approved = runtime.approval_manifest_hashes(HISTORICAL_CANDIDATE)
            images.assert_not_called()
        self.assertEqual(digest(canonical(self.old)), approved["baseline"])
        self.assertEqual(digest(canonical(self.new)), approved["candidate"])
        self.assertNotEqual(digest(canonical(docker["candidate"])), approved["candidate"])
        validate_manifests(self.old, self.new, approved)
        validate_image_manifest(docker["baseline"], self.old, BASELINE)
        validate_image_manifest(docker["candidate"], self.new, HISTORICAL_CANDIDATE)

    def test_existing_canonical_approval_is_unchanged_and_buggy_docker_hashes_are_not_silently_rewritten(self):
        approved = {key: digest(canonical(tree)) for key, tree in (("baseline", self.old), ("candidate", self.new))}
        original = copy.deepcopy(approved)
        validate_manifests(self.old, self.new, approved)
        self.assertEqual(original, approved)
        invalid = {key: digest(canonical({path: {**entry, "mode": 0o664} for path, entry in tree.items()}))
                   for key, tree in (("baseline", self.old), ("candidate", self.new))}
        saved = copy.deepcopy(invalid)
        with self.assertRaisesRegex(Denied, "manifest_not_approved"):
            validate_manifests(self.old, self.new, invalid)
        self.assertEqual(saved, invalid)

    def test_compatibility_does_not_cover_future_releases_or_executable_world_writable_and_special_modes(self):
        for release in (BASELINE, HISTORICAL_CANDIDATE, "f" * 40):
            validate_image_manifest(self.new, self.new, release)
            for mode in (0o600, 0o660, 0o666, 0o755, 0o777, 0o2644, 0o4644):
                image = copy.deepcopy(self.new)
                image[MIGRATION]["mode"] = mode
                with self.subTest(release=release, mode=oct(mode)), self.assertRaises(Denied):
                    validate_image_manifest(image, self.new, release)
        image = {path: {**entry, "mode": 0o664} for path, entry in self.new.items()}
        with self.assertRaises(Denied): validate_image_manifest(image, self.new, "f" * 40)

    def test_legacy_mode_compatibility_still_rejects_wrong_bytes_missing_extra_or_changed_paths(self):
        for mutate in (lambda tree: tree[MIGRATION].update(sha256="0" * 64),
                       lambda tree: tree.pop(MIGRATION),
                       lambda tree: tree.update({"database/migrations/unapproved.php": {"sha256": "a" * 64, "mode": 0o664}})):
            observed = {path: {**entry, "mode": 0o664} for path, entry in self.new.items()}
            mutate(observed)
            with self.assertRaises(Denied): validate_image_manifest(observed, self.new, HISTORICAL_CANDIDATE)

    def test_runtime_retains_immutable_image_and_full_application_checks_with_canonical_approval(self):
        approval = approval_fixture(); approval["candidate"] = HISTORICAL_CANDIDATE
        approval["manifest_sha256"] = {"baseline": digest(canonical(self.old)), "candidate": digest(canonical(self.new))}
        runtime = UbuntuRuntime(approval, "/unused")
        observed = [{path: {**entry, "mode": 0o664} for path, entry in tree.items()} for tree in (self.old, self.new)]
        with patch.object(runtime, "resolve_target", return_value=HISTORICAL_CANDIDATE), \
                patch.object(runtime, "git_manifest", side_effect=[self.old, self.new]), \
                patch.object(runtime, "image_manifest", side_effect=observed) as images, \
                patch.object(runtime, "verify_image_source") as sources, \
                patch("deployment_runtime.run", side_effect=[b"", canonical([{"Id": approval["images"]["baseline_web"]}]),
                                                              canonical([{"Id": approval["images"]["candidate_web"]}])]):
            self.assertEqual(self.old, runtime.manifests())
            self.assertEqual([approval["images"]["baseline_app"], approval["images"]["candidate_app"]],
                             [call.args[0] for call in images.call_args_list])
            self.assertEqual(2, sources.call_count)


if __name__ == "__main__":
    unittest.main()
