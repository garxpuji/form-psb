#!/usr/bin/env python3
"""
Mass rollout script untuk memasang Auto-PSB webhook receiver (Psb_sync.php)
ke seluruh tenant My-Wifi CodeIgniter 3 di /var/www.

Zero external dependencies (Python 3 stdlib + CLI `mysql`).

Contoh pemakaian di server billing:
  # 1. Simulasi aman (tidak mengubah file atau DB)
  python3 deploy_psb_sync_all_billings.py --root /var/www --dry-run

  # 2. Canary rollout 2 tenant dulu
  python3 deploy_psb_sync_all_billings.py --root /var/www --only bill2-gmi.gayuh.net.id,bill3-gyh.gayuh.net.id

  # 3. Rollout penuh ke semua tenant aktif
  python3 deploy_psb_sync_all_billings.py --root /var/www --output-csv /root/billing_tenants_import.csv
"""

import argparse
import csv
import datetime
import os
import re
import secrets
import shutil
import subprocess
import sys
from pathlib import Path
from typing import Dict, List, Optional, Set, Tuple

ROUTES_BLOCK = (
    "$route['api/psb/health'] = 'psb_sync/health';\n"
    "$route['api/psb/customers'] = 'psb_sync/customers';\n"
)

SKIP_NAME_PATTERNS = (
    "-backup",
    "_backup",
    ".bak",
    "backup_",
    ".old",
)

SKIP_SUFFIXES = (
    ".zip",
    ".rar",
    ".tar.gz",
    ".tgz",
    ".gz",
    ".sql",
    ".id1",
)

CONFIG_TEMPLATE = """<?php
defined('BASEPATH') or exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Auto-PSB Webhook Configuration (generated per tenant)
|--------------------------------------------------------------------------
| Default operasional:
| - c_status = 'Aktif' (pelanggan langsung aktif)
| - create_initial_bill = false (tagihan dibuat otomatis oleh cron bulanan)
| - due_date = 'install_day' -> pasang tanggal 1-28 jatuh tempo di tanggal
|   yang sama, pasang tanggal 29-31 jatuh tempo tanggal 1,
|   isolir di tanggal jatuh tempo (max_due_isolir = 0)
*/
$config['psb_webhook_enabled'] = true;
$config['psb_webhook_tenant_code'] = '{tenant_code}';
$config['psb_webhook_secret'] = '{secret}';
$config['psb_webhook_timestamp_tolerance'] = 300;

$config['psb_webhook_default_status'] = 'Aktif';
$config['psb_webhook_default_type_payment'] = 0;
$config['psb_webhook_default_due_date'] = 'install_day';
$config['psb_webhook_default_month_due_date'] = 0;
$config['psb_webhook_default_auto_isolir'] = 1;
$config['psb_webhook_default_action'] = 1;
$config['psb_webhook_default_ppn'] = 0;
$config['psb_webhook_default_codeunique'] = 0;
$config['psb_webhook_create_member_user'] = true;
$config['psb_webhook_create_initial_bill'] = false;
"""


def is_valid_tenant_dir(path: Path) -> bool:
    if not path.is_dir():
        return False

    name_lower = path.name.lower()
    if any(pat in name_lower for pat in SKIP_NAME_PATTERNS):
        return False
    if any(name_lower.endswith(suf) for suf in SKIP_SUFFIXES):
        return False

    return (
        (path / "application" / "config" / "database.php").is_file()
        and (path / "application" / "config" / "routes.php").is_file()
        and (path / "application" / "controllers" / "Customer.php").is_file()
    )


def discover_tenants(root: Path, only: Optional[Set[str]], allowlist: Optional[Set[str]]) -> List[Path]:
    found: List[Path] = []
    if not root.is_dir():
        return found

    for entry in sorted(root.iterdir(), key=lambda p: p.name.lower()):
        if not is_valid_tenant_dir(entry):
            continue
        code = entry.name.lower()
        if only is not None and code not in only:
            continue
        if allowlist is not None and code not in allowlist:
            continue
        found.append(entry)

    return found


def make_label_from_code(code: str) -> str:
    prefix = code.split(".")[0]
    cleaned = re.sub(r"[-_]+", " ", prefix).strip()
    return f"Billing {cleaned.upper()}" if cleaned else f"Billing {code}"


def read_existing_secret(config_path: Path) -> Optional[str]:
    if not config_path.is_file():
        return None
    text = config_path.read_text(encoding="utf-8", errors="ignore")
    m = re.search(r"\$config\['psb_webhook_secret'\]\s*=\s*'([^']+)'", text)
    if not m:
        return None
    secret = m.group(1).strip()
    if len(secret) < 16 or "CHANGE_ME" in secret.upper():
        return None
    return secret


def ensure_due_policy(config_path: Path, dry_run: bool) -> str:
    """Ganti kebijakan lama H-1 menjadi install_day; kebijakan lain (mis. tanggal tetap) dibiarkan."""
    raw = config_path.read_bytes()
    updated, count = re.subn(
        rb"(?m)^(\s*\$config\['psb_webhook_default_due_date'\]\s*=\s*)'day_before_install'",
        rb"\g<1>'install_day'",
        raw,
    )
    if count == 0:
        return "unchanged"

    updated = re.sub(
        rb"\| - due_date = 'day_before_install' -> jatuh tempo H-1 pemasangan,(\r?\n)"
        rb"\|   isolir tepat di tanggal pemasangan \(max_due_isolir = 1\)",
        rb"| - due_date = 'install_day' -> pasang tanggal 1-28 jatuh tempo di tanggal\1"
        rb"|   yang sama, pasang tanggal 29-31 jatuh tempo tanggal 1,\1"
        rb"|   isolir di tanggal jatuh tempo (max_due_isolir = 0)",
        updated,
    )
    if not dry_run:
        config_path.write_bytes(updated)

    return "updated"


def ensure_routes(routes_path: Path, dry_run: bool) -> str:
    content = routes_path.read_text(encoding="utf-8", errors="ignore")
    has_health = "api/psb/health" in content
    has_customers = "api/psb/customers" in content

    if has_health and has_customers:
        return "unchanged"

    additions: List[str] = []
    if not has_health:
        additions.append("$route['api/psb/health'] = 'psb_sync/health';")
    if not has_customers:
        additions.append("$route['api/psb/customers'] = 'psb_sync/customers';")

    if not dry_run:
        sep = "\n" if (content and not content.endswith("\n")) else ""
        routes_path.write_text(content + sep + "\n".join(additions) + "\n", encoding="utf-8")

    return "updated"


def ensure_gitignore(tenant_dir: Path, dry_run: bool) -> None:
    gi = tenant_dir / ".gitignore"
    if not gi.is_file():
        return
    content = gi.read_text(encoding="utf-8", errors="ignore")
    if "psb_webhook.php" in content:
        return
    if not dry_run:
        sep = "\n" if (content and not content.endswith("\n")) else ""
        gi.write_text(content + sep + "/application/config/psb_webhook.php\n", encoding="utf-8")


def parse_ci3_database_php(db_php_path: Path) -> Optional[Dict[str, str]]:
    text = db_php_path.read_text(encoding="utf-8", errors="ignore")
    # Strip line comments to avoid reading commented-out credentials
    text = re.sub(r"//[^\n]*", "", text)
    text = re.sub(r"/\*.*?\*/", "", text, flags=re.S)

    m_block = re.search(r"\$db\['default'\]\s*=\s*(?:array\(|\[)(.*?)(?:\)|\]);", text, flags=re.S)
    search_text = m_block.group(1) if m_block else text

    result: Dict[str, str] = {}
    for key in ("hostname", "username", "password", "database", "port"):
        m = re.search(rf"['\"]{key}['\"]\s*=>\s*['\"]([^'\"]*)['\"]", search_text)
        if m:
            result[key] = m.group(1)
        elif key == "port":
            m_int = re.search(r"['\"]port['\"]\s*=>\s*(\d+)", search_text)
            if m_int:
                result[key] = m_int.group(1)

    if not result.get("database") or not result.get("username"):
        return None

    host = result.get("hostname", "127.0.0.1") or "127.0.0.1"
    port = result.get("port", "")
    if ":" in host and not port:
        host, port = host.split(":", 1)

    result["hostname"] = host
    result["port"] = port or "3306"
    result.setdefault("password", "")
    return result


def migrate_tenant_database(
    db_cfg: Dict[str, str],
    migrated_dbs: Set[Tuple[str, str, str]],
    dry_run: bool,
    mysql_bin: str,
) -> str:
    db_key = (db_cfg["hostname"], db_cfg["port"], db_cfg["database"])
    if db_key in migrated_dbs:
        return "already-checked"

    migrated_dbs.add(db_key)

    if dry_run:
        return f"dry-run ({db_cfg['database']})"

    env = os.environ.copy()
    if db_cfg["password"]:
        env["MYSQL_PWD"] = db_cfg["password"]

    base_cmd = [
        mysql_bin,
        "-h",
        db_cfg["hostname"],
        "-P",
        db_cfg["port"],
        "-u",
        db_cfg["username"],
        "-N",
        "-B",
        db_cfg["database"],
    ]

    check_sql = (
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS "
        "WHERE TABLE_SCHEMA = DATABASE() "
        "AND TABLE_NAME = 'customer' "
        "AND COLUMN_NAME = 'external_psb_id';"
    )
    proc = subprocess.run(base_cmd + ["-e", check_sql], env=env, capture_output=True, text=True)
    if proc.returncode != 0:
        raise RuntimeError(f"mysql check gagal ({db_cfg['database']}): {proc.stderr.strip()}")

    col_exists = proc.stdout.strip() == "1"
    if col_exists:
        return f"column-exists ({db_cfg['database']})"

    alter_sql = (
        "ALTER TABLE `customer` "
        "ADD COLUMN `external_psb_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `customer_id`, "
        "ADD UNIQUE KEY `uq_customer_external_psb_id` (`external_psb_id`);"
    )
    proc2 = subprocess.run(base_cmd + ["-e", alter_sql], env=env, capture_output=True, text=True)
    if proc2.returncode != 0:
        raise RuntimeError(f"mysql ALTER TABLE gagal ({db_cfg['database']}): {proc2.stderr.strip()}")

    return f"migrated ({db_cfg['database']})"


def preserve_group_and_chmod(target: Path, reference: Path, mode: int) -> None:
    if os.name != "posix":
        return
    try:
        ref_stat = reference.stat()
        if os.geteuid() == 0:
            os.chown(target, ref_stat.st_uid, ref_stat.st_gid)
    except OSError:
        pass
    try:
        os.chmod(target, mode)
    except OSError:
        pass


def main() -> int:
    script_dir = Path(__file__).resolve().parent
    default_ctrl_src = script_dir / "ci3" / "Psb_sync.php"

    parser = argparse.ArgumentParser(
        description="Deploy Auto-PSB webhook controller (Psb_sync.php) ke semua tenant My-Wifi CI3."
    )
    parser.add_argument("--root", default="/var/www", help="Direktori induk tenant CI3 (default: /var/www)")
    parser.add_argument("--controller-src", default=str(default_ctrl_src), help="Path file sumber Psb_sync.php")
    parser.add_argument("--only", default="", help="Filter daftar folder tenant dipisahkan koma (untuk canary)")
    parser.add_argument("--allowlist", default="", help="Path file teks berisi 1 nama folder tenant per baris")
    parser.add_argument("--scheme", default="https", choices=["https", "http"], help="Skema URL base_url di CSV")
    parser.add_argument("--dry-run", action="store_true", help="Simulasi tanpa mengubah file atau DB")
    parser.add_argument("--skip-db", action="store_true", help="Lewati migrasi ALTER TABLE customer.external_psb_id")
    parser.add_argument("--rotate-secret", action="store_true", help="Buat ulang secret meskipun psb_webhook.php sudah ada")
    parser.add_argument("--mysql-bin", default="mysql", help="Nama/path binary CLI mysql")
    parser.add_argument("--output-csv", default="", help="Path output CSV untuk diimpor ke form-psb")

    args = parser.parse_args()

    ctrl_src = Path(args.controller_src).resolve()
    if not ctrl_src.is_file():
        print(f"[ERROR] File sumber controller tidak ditemukan: {ctrl_src}", file=sys.stderr)
        return 1

    only_set: Optional[Set[str]] = None
    if args.only.strip():
        only_set = {item.strip().lower() for item in args.only.split(",") if item.strip()}

    allowlist_set: Optional[Set[str]] = None
    if args.allowlist.strip():
        al_path = Path(args.allowlist)
        if not al_path.is_file():
            print(f"[ERROR] File allowlist tidak ditemukan: {al_path}", file=sys.stderr)
            return 1
        allowlist_set = {
            line.strip().lower()
            for line in al_path.read_text(encoding="utf-8").splitlines()
            if line.strip() and not line.strip().startswith("#")
        }

    root = Path(args.root).resolve()
    tenants = discover_tenants(root, only_set, allowlist_set)
    if not tenants:
        print(f"[WARN] Tidak ada folder tenant CI3 yang cocok di {root}")
        return 1

    print(f"Ditemukan {len(tenants)} tenant CI3 di {root} (dry_run={args.dry_run}):")

    migrated_dbs: Set[Tuple[str, str, str]] = set()
    csv_rows: List[Dict[str, str]] = []
    errors: List[str] = []

    for tenant_dir in tenants:
        code = tenant_dir.name.lower()
        ctrl_dst = tenant_dir / "application" / "controllers" / "Psb_sync.php"
        cfg_dst = tenant_dir / "application" / "config" / "psb_webhook.php"
        routes_path = tenant_dir / "application" / "config" / "routes.php"
        db_php_path = tenant_dir / "application" / "config" / "database.php"

        try:
            # 1. Deploy Psb_sync.php
            if not args.dry_run:
                shutil.copyfile(ctrl_src, ctrl_dst)
                preserve_group_and_chmod(ctrl_dst, routes_path, 0o644)

            # 2. Update routes.php idempotently
            route_status = ensure_routes(routes_path, args.dry_run)

            # 3. Generate or preserve per-tenant secret in psb_webhook.php
            existing_secret = None if args.rotate_secret else read_existing_secret(cfg_dst)
            secret = existing_secret or secrets.token_hex(32)
            cfg_status = "preserved" if existing_secret else ("rotated" if args.rotate_secret else "created")

            if existing_secret is None and not args.dry_run:
                cfg_content = CONFIG_TEMPLATE.format(tenant_code=code, secret=secret)
                cfg_dst.write_text(cfg_content, encoding="utf-8")
                preserve_group_and_chmod(cfg_dst, db_php_path, 0o640)

            due_status = ensure_due_policy(cfg_dst, args.dry_run) if existing_secret else cfg_status

            ensure_gitignore(tenant_dir, args.dry_run)

            # 4. Migrate customer.external_psb_id
            db_status = "skipped"
            if not args.skip_db:
                db_cfg = parse_ci3_database_php(db_php_path)
                if db_cfg is None:
                    db_status = "WARN: database.php tidak terbaca"
                else:
                    db_status = migrate_tenant_database(db_cfg, migrated_dbs, args.dry_run, args.mysql_bin)

            csv_rows.append(
                {
                    "code": code,
                    "name": make_label_from_code(code),
                    "base_url": f"{args.scheme}://{code}",
                    "endpoint_path": "/api/psb/customers",
                    "health_path": "/api/psb/health",
                    "api_secret": secret,
                    "is_active": "1",
                }
            )
            print(f"  [OK] {code} | routes={route_status} | secret={cfg_status} | due={due_status} | db={db_status}")
        except Exception as exc:
            msg = f"{code}: {exc}"
            errors.append(msg)
            print(f"  [FAIL] {msg}", file=sys.stderr)

    # 5. Export CSV ready for form-psb Master Billing -> Import CSV Massal
    if csv_rows and not args.dry_run:
        ts = datetime.datetime.now().strftime("%Y%m%d-%H%M%S")
        out_csv = Path(args.output_csv) if args.output_csv else Path(f"billing_tenants_import_{ts}.csv")
        out_csv.parent.mkdir(parents=True, exist_ok=True)

        with out_csv.open("w", encoding="utf-8", newline="") as fp:
            writer = csv.DictWriter(
                fp,
                fieldnames=[
                    "code",
                    "name",
                    "base_url",
                    "endpoint_path",
                    "health_path",
                    "api_secret",
                    "is_active",
                ],
            )
            writer.writeheader()
            writer.writerows(csv_rows)

        if os.name == "posix":
            try:
                os.chmod(out_csv, 0o600)
            except OSError:
                pass

        print(f"\nCSV impor untuk form-psb disimpan di: {out_csv.resolve()} ({len(csv_rows)} tenant)")
        print("Unggah file tersebut ke form-psb -> Master Billing -> Import CSV Massal, lalu hapus file CSV dari PC lokal.")
    elif args.dry_run:
        print(f"\n[DRY-RUN] {len(csv_rows)} tenant siap di-deploy. Tidak ada file atau DB yang diubah.")

    if errors:
        print(f"\nSelesai dengan {len(errors)} error.", file=sys.stderr)
        return 1

    print("\nRollout selesai tanpa error.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
