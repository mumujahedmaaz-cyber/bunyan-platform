"""Saddad profile for the existing locked Ubuntu deployment runtime."""

from approval_validation import decode, require, secure_read
from deployment_runtime import (APP, BINDINGS, DEPLOY, SCRIPTS, UbuntuRuntime,
                                run)
from saddad_approval import MIGRATIONS, validate_manifests

SADDAD_BINDINGS = (*BINDINGS, str(APP / "compose.saddad.yaml"),
                   *(str(SCRIPTS / name) for name in
                     ("saddad_approval.py", "saddad_runtime.py", "saddad_migration.py",
                      "saddad_probe.php", "saddad-backup-db.sh")))
APPROVAL_FILE = DEPLOY / "approvals/saddad-hybrid-ai-v1.json"
JOURNAL_FILE = DEPLOY / "state/saddad-hybrid-ai-preparation.json"


class SaddadRuntime(UbuntuRuntime):
    bindings = SADDAD_BINDINGS
    validate_manifests = staticmethod(validate_manifests)
    probe_name = "saddad_probe.php"
    backup_database_script = "saddad-backup-db.sh"
    migration_container_name = "bunyan-saddad-migration"
    restore_container_name = "bunyan-saddad-backup-restore"
    migration_paths = tuple(MIGRATIONS)
    migration_environment = ("-e", "SADDAD_AI_ENABLED=false")

    @property
    def baseline(self):
        return self.approval["baseline"]

    def configuration(self):
        configuration = decode(self.compose("config", "--format", "json"))
        require(configuration["name"] == "bunyan", "compose_project_changed")
        for service in ("app", "worker", "web"):
            configured = configuration["services"][service]
            expected = self.approval["images"]["candidate_web" if service == "web" else "candidate_app"]
            require(configured["image"] == expected, "compose_image_not_approved")
            require(not configured.get("entrypoint"), "unreviewed_container_entrypoint")
            if service != "web":
                require(str(configured["environment"].get("SADDAD_AI_ENABLED", "")).lower() == "false",
                        "effective_saddad_ai_must_be_disabled")
                require(configured["environment"].get("APP_MAINTENANCE_DRIVER", "file") == "file",
                        "file_maintenance_required")

    def containers(self, direction=None, allow_stopped=False, allow_pair=False):
        for service in ("app", "worker", "web"):
            inspected = decode(run(["docker", "inspect", "bunyan-" + service + "-1"]))[0]
            kind = "web" if service == "web" else "app"
            expected = ({self.approval["images"][key + "_" + kind] for key in ("baseline", "candidate")}
                        if allow_pair else {self.approval["images"][(direction or self.direction) + "_" + kind]})
            require(inspected["Image"] in expected, "running_image_not_approved")
            require(inspected["Config"]["Labels"].get("com.docker.compose.project") == "bunyan"
                    and inspected["Config"]["Labels"].get("com.docker.compose.service") == service,
                    "container_project_identity_changed")
            if not allow_stopped:
                require(inspected["State"]["Running"] is True, "required_container_not_running")
            if service != "web":
                flags = [entry for entry in inspected["Config"]["Env"]
                         if entry.startswith("SADDAD_AI_ENABLED=")]
                require(flags == ["SADDAD_AI_ENABLED=false"]
                        or (inspected["Image"] == self.approval["images"]["baseline_app"] and not flags),
                        "running_saddad_ai_must_be_disabled")

    def probe(self, direction=None, running=False):
        payload = secure_read(SCRIPTS / self.probe_name)
        if running:
            raw = run(["docker", "exec", "-i", "--user", "www-data", "--workdir", "/var/www/html",
                       "bunyan-app-1", "php"], data=payload)
        else:
            raw = self.compose("run", "--rm", "--no-deps", "-T", "--pull", "never",
                               "--user", "www-data", "--workdir", "/var/www/html", "app", "php",
                               direction=direction, data=payload)
        value = decode(raw)
        identity = value["identity"]
        require({key: identity[key] for key in ("name", "server_uuid")} ==
                {key: self.approval["database"][key] for key in ("name", "server_uuid")}
                and identity["version"].startswith("8.4."), "database_identity_or_version_changed")
        runtime = value["runtime"]
        ai_disabled = (runtime["ai_environment_flag"] == "false" and runtime["ai_enabled"] is False)
        legacy_baseline = (runtime["saddad_present"] is False
                           and runtime["ai_environment_flag"] in (False, None, "false")
                           and runtime["ai_enabled"] is None)
        require(runtime["environment"] == "production" and runtime["debug"] is False
                and (ai_disabled or legacy_baseline) and runtime["has_key"] is True,
                "saddad_runtime_security_invalid")
        return value

    def health(self, direction):
        self.containers(direction)
        run([SCRIPTS / "health-check.sh"], timeout=180)
        value = self.probe(running=True)
        require(value["runtime"]["saddad_present"] == (direction == "candidate"),
                "running_saddad_code_mismatch")
        return value
