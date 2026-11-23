#!/usr/bin/env python3
"""Run the release suites against private native MySQL and actual PHP binaries."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import secrets
import shlex
import shutil
import socket
import subprocess
import sys
import tempfile
import tarfile
import time
import urllib.error
import urllib.request

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--mysql-bin", type=Path, required=True, help="Directory containing mysqld/mysql/mysqladmin")
parser.add_argument("--php74", type=Path, required=True)
parser.add_argument("--php-current", type=Path, required=True)
parser.add_argument("--wp-cli", type=Path, required=True, help="WP-CLI PHAR")
parser.add_argument("--wp62", type=Path, required=True, help="Official WordPress 6.2 tar.gz")
parser.add_argument("--wp-current", type=Path, required=True, help="Official current WordPress tar.gz")
parser.add_argument("--results", type=Path, default=Path("docs/results/native"))
parser.add_argument("--load", type=int, choices=(1000, 10000), help="Also benchmark a separate empty PHP 7.4 site")
parser.add_argument("--plugin-zip", type=Path, help="Install the release ZIP instead of symlinking runtime source")
parser.add_argument("--plugin-check", type=Path, help="Local Plugin Check directory; run default and experimental checks on current WordPress")
parser.add_argument("--cleanup-sites", action="store_true", help="Drop each completed fixture database and remove its site after saving logs")
args = parser.parse_args()
if os.getenv("KREATIV_ILM_TEST_SITE") != "1":
    parser.error("Set KREATIV_ILM_TEST_SITE=1. All sites created by this runner are disposable.")

repo = Path(__file__).resolve().parent.parent
results = args.results.resolve()
results.mkdir(parents=True, exist_ok=True)
root = Path(tempfile.mkdtemp(prefix="kilm-native-", dir="/tmp"))
os.chmod(root, 0o700)
mysql_socket = root / "mysql.sock"
server = None
summary = {"fixture_root": str(root), "database": None, "matrix": [], "failures": []}
if args.plugin_zip:
    summary["plugin_zip_sha256"] = hashlib.sha256(args.plugin_zip.read_bytes()).hexdigest()
base_env = dict(os.environ, KREATIV_ILM_TEST_SITE="1")
database_password = secrets.token_hex(24)


def run(command, label, timeout=600, env=None, required=True):
    command = [str(item) for item in command]
    destination = results / (label + ".txt")
    errors = results / (label + ".stderr")
    with destination.open("w") as output, errors.open("w") as error_output:
        process = subprocess.run(command, stdout=output, stderr=error_output, text=True, timeout=timeout, env=env or base_env)
    completed = subprocess.CompletedProcess(command, process.returncode, destination.read_text(), errors.read_text())
    destination.write_text(completed.stdout + completed.stderr)
    errors.unlink()
    if completed.returncode:
        summary["failures"].append({"check": label, "exit_code": completed.returncode})
        print("FAIL", label, flush=True)
        if required:
            raise RuntimeError(label + " failed; inspect its result log")
    else:
        print("PASS", label, flush=True)
    return completed


def sql(statement):
    return run([args.mysql_bin / "mysql", "--no-defaults", "--socket=" + str(mysql_socket), "-uroot", "--batch", "--skip-column-names", "-e", statement], "mysql-last-command").stdout.strip()


def free_port():
    with socket.socket() as candidate:
        candidate.bind(("127.0.0.1", 0))
        return candidate.getsockname()[1]


def provision(name, php, archive):
    site = root / name
    site.mkdir()
    extracted = 0
    with tarfile.open(archive, "r:gz") as bundle:
        for member in bundle:
            parts = Path(member.name).parts
            if not parts or parts[0] != "wordpress" or ".." in parts or member.issym() or member.islnk():
                raise RuntimeError("Unsupported path in WordPress archive: " + member.name)
            if len(parts) == 1:
                continue
            destination = site.joinpath(*parts[1:])
            if member.isdir():
                destination.mkdir(parents=True, exist_ok=True)
            elif member.isfile():
                destination.parent.mkdir(parents=True, exist_ok=True)
                with bundle.extractfile(member) as source, destination.open("wb") as target:
                    shutil.copyfileobj(source, target)
                os.chmod(destination, member.mode & 0o777)
                extracted += 1
            else:
                raise RuntimeError("Unsupported entry in WordPress archive: " + member.name)
    (results / (name + "-extract.txt")).write_text(f"Extracted {extracted} regular files from {archive.name}\n")
    print("PASS", name + "-extract", flush=True)
    database_name = name.replace("-", "_")
    sql("CREATE DATABASE `" + database_name + "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")
    sql("GRANT ALL PRIVILEGES ON `" + database_name + "`.* TO 'kilm_fixture'@'localhost'")
    php_command = [str(php), "-d", "error_reporting=24575"]
    wp = php_command + [str(args.wp_cli), "--path=" + str(site)]
    run(wp + ["config", "create", "--dbname=" + database_name, "--dbuser=kilm_fixture", "--dbpass=" + database_password, "--dbhost=localhost:" + str(mysql_socket), "--dbcharset=utf8mb4", "--skip-check"], name + "-config")
    config = site / "wp-config.php"
    config.write_text(config.read_text().replace("<?php", "<?php\ndefine('DISABLE_WP_CRON', true);\ndefine('WP_DEBUG', true);\ndefine('WP_DEBUG_LOG', true);\ndefine('WP_DEBUG_DISPLAY', false);", 1).replace("define( 'WP_DEBUG', false );", ""))
    os.chmod(config, 0o600)
    port = free_port()
    base_url = f"http://127.0.0.1:{port}"
    password = secrets.token_hex(18)
    run(wp + ["core", "install", "--url=" + base_url, "--title=Kreativ native fixture", "--admin_user=admin", "--admin_email=admin@example.test", "--admin_password=" + password, "--skip-email"], name + "-install")
    for option in ("home", "siteurl"):
        run(wp + ["option", "update", option, base_url], name + "-" + option)
    if args.plugin_zip:
        run(wp + ["plugin", "install", args.plugin_zip.resolve(), "--activate"], name + "-activation")
    else:
        (site / "wp-content/plugins/kreativ-link-audit-suggestions").symlink_to(repo, target_is_directory=True)
        run(wp + ["plugin", "activate", "kreativ-link-audit-suggestions"], name + "-activation")
    return site, wp, php_command, base_url, password


try:
    run([args.mysql_bin / "mysqld", "--no-defaults", "--initialize-insecure", "--datadir=" + str(root / "mysql-data")], "mysql-initialize", timeout=120)
    server_log = open(root / "mysql-server.log", "w")
    server = subprocess.Popen([str(args.mysql_bin / "mysqld"), "--no-defaults", "--datadir=" + str(root / "mysql-data"), "--socket=" + str(mysql_socket), "--pid-file=" + str(root / "mysql.pid"), "--skip-networking", "--mysqlx=0", "--innodb-buffer-pool-size=128M", "--max-connections=30"], stdout=server_log, stderr=subprocess.STDOUT)
    deadline = time.monotonic() + 60
    while not mysql_socket.exists():
        if server.poll() is not None or time.monotonic() > deadline:
            raise RuntimeError("Private MySQL server did not start: " + str(root / "mysql-server.log"))
        time.sleep(0.1)
    summary["database"] = sql("SELECT VERSION()")
    sql("CREATE USER 'kilm_fixture'@'localhost' IDENTIFIED WITH caching_sha2_password BY '" + database_password + "'")
    summary["authentication"] = "caching_sha2_password; schema-scoped fixture account over a private Unix socket"
    for php_name, php in (("php74", args.php74), ("php-current", args.php_current)):
        for wp_name, archive in (("wp62", args.wp62), ("wp-current", args.wp_current)):
            name = "kilm-" + php_name + "-" + wp_name
            site, wp, php_command, base_url, password = provision(name, php, archive)
            meta = json.loads(run(wp + ["eval", "global $wpdb; echo wp_json_encode(array('php'=>PHP_VERSION,'wordpress'=>get_bloginfo('version'),'database'=>$wpdb->db_server_info(),'database_user'=>$wpdb->get_var('SELECT CURRENT_USER()')));"], name + "-environment").stdout)
            summary["matrix"].append(dict(name=name, **meta))
            run(wp + ["eval-file", repo / "tests/integration.php"], name + "-integration", required=False)
            if (repo / "tests/review-security.php").exists():
                run(wp + ["eval-file", repo / "tests/review-security.php"], name + "-security-review", required=False)
            run([sys.executable, repo / "tests/concurrency.py"], name + "-concurrency", env=dict(base_env, WP_PATH=str(site), KREATIV_ILM_WP_CLI=shlex.join(php_command + [str(args.wp_cli)])), required=False)
            if (repo / "tests/mysql-transactions.php").exists():
                run(wp + ["eval-file", repo / "tests/mysql-transactions.php"], name + "-transactions", required=False)
            if (repo / "tests/mysql-crash.py").exists():
                run([sys.executable, repo / "tests/mysql-crash.py"], name + "-crash-recovery", env=dict(base_env, WP_PATH=str(site), KREATIV_ILM_WP_CLI=shlex.join(php_command + [str(args.wp_cli)])), required=False)
            subscriber_password = secrets.token_hex(18)
            run(wp + ["user", "create", "kilm-subscriber", "subscriber@example.test", "--role=subscriber", "--user_pass=" + subscriber_password], name + "-subscriber")
            web_log = open(root / (name + "-http.log"), "w")
            web = subprocess.Popen(php_command + ["-S", base_url.removeprefix("http://"), "-t", str(site)], stdout=web_log, stderr=subprocess.STDOUT)
            try:
                for attempt in range(60):
                    try:
                        urllib.request.urlopen(base_url + "/wp-login.php", timeout=2).close()
                        break
                    except (urllib.error.URLError, OSError):
                        if web.poll() is not None:
                            raise RuntimeError("Fixture HTTP server exited")
                        time.sleep(0.1)
                run([sys.executable, repo / "tests/http-smoke.py"], name + "-http", env=dict(base_env, KREATIV_ILM_BASE_URL=base_url, KREATIV_ILM_ADMIN_PASSWORD=password, KREATIV_ILM_SUBSCRIBER_PASSWORD=subscriber_password), required=False)
            finally:
                web.terminate()
                web.wait(timeout=15)
                web_log.close()
            if args.plugin_check and wp_name == "wp-current":
                checker = site / "wp-content/plugins/plugin-check"
                shutil.copytree(args.plugin_check, checker)
                run(wp + ["plugin", "activate", "plugin-check"], name + "-plugin-check-activation")
                check_command = wp + ["--require=" + str(checker / "cli.php"), "plugin", "check", "kreativ-link-audit-suggestions"]
                run(check_command, name + "-plugin-check", required=False)
                run(check_command + ["--include-experimental"], name + "-plugin-check-experimental", required=False)
                run(wp + ["plugin", "deactivate", "plugin-check"], name + "-plugin-check-deactivation")
            run(wp + ["core", "multisite-convert", "--base=/", "--title=Kreativ native network"], name + "-network-install")
            run(wp + ["plugin", "activate", "kreativ-link-audit-suggestions", "--network"], name + "-network-activation")
            run(wp + ["eval-file", repo / "tests/multisite.php"], name + "-multisite", required=False)
            debug_log = site / "wp-content/debug.log"
            if debug_log.exists():
                shutil.copyfile(debug_log, results / (name + "-wordpress-debug.txt"))
            if args.cleanup_sites:
                sql("DROP DATABASE `" + name.replace("-", "_") + "`")
                shutil.rmtree(site)
    if args.load:
        name = "kilm-php74-load"
        site, wp, _, _, _ = provision(name, args.php74, args.wp_current)
        run(wp + ["post", "delete", "1", "2", "--force"], name + "-empty")
        run(wp + ["eval-file", repo / "tools/benchmark.php"], name + "-benchmark", timeout=1800, env=dict(base_env, KREATIV_ILM_FIXTURES=str(args.load)))
        run(wp + ["eval", "global $wpdb; $d=Kreativ\\InternalLinks\\Link_Index::table('documents'); $l=Kreativ\\InternalLinks\\Link_Index::table('links'); echo wp_json_encode(array('documents'=>(int)$wpdb->get_var(\"SELECT COUNT(*) FROM $d\"),'links'=>(int)$wpdb->get_var(\"SELECT COUNT(*) FROM $l\"),'outgoing'=>(int)$wpdb->get_var(\"SELECT SUM(outgoing) FROM $d\"),'orphans'=>Kreativ\\InternalLinks\\Link_Index::report(array('kind'=>'orphaned'),1)['total']));"], name + "-graph")
except Exception as error:
    summary["failures"].append({"runner_error": str(error)})
    raise
finally:
    if server and server.poll() is None:
        server.terminate()
        try:
            server.wait(timeout=30)
        except subprocess.TimeoutExpired:
            server.kill()
            server.wait(timeout=10)
    (results / "summary.json").write_text(json.dumps(summary, indent=2) + "\n")
    print("Fixture directory:", root, flush=True)
    print("Results:", results, flush=True)

if summary["failures"]:
    raise SystemExit(1)
