#!/usr/bin/env python3
"""Race two independent, cache-primed PHP requests against scan startup."""
import json
import os
import pathlib
import shlex
import subprocess
import tempfile

if os.getenv("KREATIV_ILM_TEST_SITE") != "1":
    raise SystemExit("Set KREATIV_ILM_TEST_SITE=1 and use a disposable WordPress site.")
command = shlex.split(os.getenv("KREATIV_ILM_WP_CLI", "wp")) + ["--path=" + os.environ["WP_PATH"], "eval"]
cancel = 'Kreativ\\InternalLinks\\Scanner::control("cancel");'


def php_string(text):
    return "'" + text.replace("\\", "\\\\").replace("'", "\\'") + "'"


try:
    for iteration in range(10):
        subprocess.run(command + [cancel], check=True, capture_output=True, text=True)
        with tempfile.TemporaryDirectory(prefix="kilm-concurrent-") as directory:
            prefix = str(pathlib.Path(directory) / "ready-")
            code = (
                'Kreativ\\InternalLinks\\Scanner::status(); '
                f'$prefix = {php_string(prefix)}; '
                'file_put_contents($prefix . getmypid(), "ready"); '
                '$deadline = microtime(true) + 10; '
                'while (count(glob($prefix . "*")) < 2 && microtime(true) < $deadline) { usleep(10000); } '
                '$result = Kreativ\\InternalLinks\\Scanner::control("start"); '
                'WP_CLI::log(is_wp_error($result) ? "rejected" : "started");'
            )
            workers = [subprocess.Popen(command + [code], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for _ in range(2)]
            outcomes = []
            for worker in workers:
                stdout, stderr = worker.communicate(timeout=30)
                if worker.returncode:
                    raise AssertionError(f"Worker failed: {stdout}\n{stderr}")
                outcomes.append(stdout.strip().splitlines()[-1])
            if sorted(outcomes) != ["rejected", "started"]:
                raise AssertionError(f"Concurrent starts were not exclusive: {outcomes}")
            print(f"PASS Concurrent start pair {iteration + 1}: " + json.dumps(outcomes))
finally:
    subprocess.run(command + [cancel], check=True, capture_output=True, text=True)

print("RESULT 10 independent two-process races passed")
