#!/usr/bin/env python3
"""Protected database backup entry point shared by deployment and daily backups."""

import os
import sys

from approval_validation import Denied, require
from deployment_runtime import DEPLOY, create_database_backup


if __name__ == "__main__":
    try:
        require(sys.platform == "linux" and os.geteuid() == 0
                and (len(sys.argv) == 1 or sys.argv == [sys.argv[0], "--saddad"]),
                "root_backup_without_overrides_required")
        create_database_backup(DEPLOY / "backups", "saddad" if len(sys.argv) == 2 else "email")
        print("Database backup completed with verified source identity.")
    except (Denied, OSError, ValueError, KeyError, TypeError):
        print("Database backup rejected; verify protected source approval and infrastructure.", file=sys.stderr)
        sys.exit(1)
