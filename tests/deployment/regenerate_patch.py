"""Generate/check the review patch; never installs files or executes deployment."""

import argparse
import difflib
from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parents[2]


def rendered_patch():
    parts = []
    for source in sorted((ROOT / "docker/deploy").iterdir()):
        if source.suffix not in {".py", ".php", ".sh"}:
            continue
        old = ROOT / "tests/deployment/fixtures/original" / source.name
        before = old.read_text(encoding="utf-8").splitlines(keepends=True) if old.exists() else []
        after = source.read_text(encoding="utf-8").splitlines(keepends=True)
        name = "scripts/" + source.name
        parts.append("diff --git a/" + name + " b/" + name + "\n")
        if not old.exists():
            parts.append("new file mode " + ("100755" if source.suffix == ".sh" else "100644") + "\n")
        parts.extend(difflib.unified_diff(before, after,
                                         fromfile="a/" + name if old.exists() else "/dev/null", tofile="b/" + name))
    return "".join(parts)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--check", action="store_true")
    arguments = parser.parse_args()
    expected = rendered_patch()
    target = ROOT / "PRODUCTION_EMAIL_MIGRATION_INTEGRATION.patch"
    if arguments.check:
        if target.read_text(encoding="utf-8") != expected:
            print("Review patch differs from implementation.", file=sys.stderr)
            sys.exit(1)
    else:
        target.write_text(expected, encoding="utf-8", newline="\n")
