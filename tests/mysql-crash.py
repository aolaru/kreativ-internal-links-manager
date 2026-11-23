#!/usr/bin/env python3
"""Kill independent PHP workers mid-save/mid-scan and verify native MySQL recovery."""
import json
import os
from pathlib import Path
import shlex
import subprocess
import tempfile
import time

if os.getenv("KREATIV_ILM_TEST_SITE") != "1":
    raise SystemExit("Use a disposable native MySQL site with KREATIV_ILM_TEST_SITE=1.")
command = shlex.split(os.getenv("KREATIV_ILM_WP_CLI", "wp")) + ["--path=" + os.environ["WP_PATH"], "eval"]
checks = 0
fixture = None


def php_string(value):
    return "'" + str(value).replace("\\", "\\\\").replace("'", "\\'") + "'"


def execute(code):
    completed = subprocess.run(command + [code], capture_output=True, text=True, timeout=60)
    if completed.returncode:
        raise AssertionError(completed.stdout + completed.stderr)
    return completed.stdout.strip()


def data(code):
    return json.loads(execute(code))


def check(condition, label):
    global checks
    if not condition:
        raise AssertionError(label)
    checks += 1
    print("PASS", label, flush=True)


def kill_at_barrier(code, marker):
    worker = subprocess.Popen(command + [code], stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
    try:
        deadline = time.monotonic() + 20
        while not marker.exists():
            if worker.poll() is not None:
                stdout, stderr = worker.communicate()
                raise AssertionError("Worker exited before the crash barrier: " + stdout + stderr)
            if time.monotonic() > deadline:
                raise AssertionError("Crash barrier timed out")
            time.sleep(0.02)
        worker.kill()
        worker.communicate(timeout=10)
        if worker.returncode != -9:
            raise AssertionError("Worker was not terminated with SIGKILL")
    finally:
        if worker.poll() is None:
            worker.kill()
            worker.communicate(timeout=10)


admin = "wp_set_current_user(get_users(array('role'=>'administrator','number'=>1,'fields'=>'ID'))[0]); "
prefix = "Kreativ\\InternalLinks\\"
try:
    fixture = data(
        admin
        + "if(defined('DB_ENGINE') && DB_ENGINE==='sqlite'){WP_CLI::error('Native MySQL is required.');} "
        + f"update_option('kreativ_ilm_settings',{prefix}Settings::defaults()); "
        + "$target=wp_insert_post(array('post_title'=>'Recoverable Typography Fonts','post_content'=>'<p>Recoverable typography fonts support readable layouts.</p>','post_status'=>'publish')); "
        + "$original='<p>Explore recoverable typography fonts for readable layouts.</p>'; "
        + "$source=wp_insert_post(array('post_title'=>'Recoverable Typography Fonts Tutorial','post_content'=>$original,'post_status'=>'publish')); "
        + f"{prefix}Link_Index::scan_post($target,'crash-test',new {prefix}URL_Resolver()); "
        + f"{prefix}Link_Index::scan_post($source,'crash-test',new {prefix}URL_Resolver()); {prefix}Suggestion_Engine::generate($source); "
        + f"$preview={prefix}Content_Editor::preview($source,$target); if(is_wp_error($preview)){{WP_CLI::error($preview->get_error_message());}} "
        + "echo wp_json_encode(array('source'=>$source,'target'=>$target,'original'=>$original,'operation'=>$preview['operation_id']));"
    )
    source = int(fixture["source"])
    target = int(fixture["target"])
    operation = php_string(fixture["operation"])

    def snapshot():
        return data(
            f"global $wpdb; $history={prefix}Link_Index::table('history'); "
            + f"echo wp_json_encode(array('content'=>$wpdb->get_var('SELECT post_content FROM '.$wpdb->posts.' WHERE ID={source}'),'status'=>$wpdb->get_var($wpdb->prepare(\"SELECT status FROM $history WHERE operation_id=%s\",{operation}))));"
        )

    def expire(name):
        execute(f"update_option({php_string('kreativ_ilm_lock_' + name)},(time()-10).':killed-worker',false);")

    def edit(task):
        return data(admin + f"$result={prefix}Content_Editor::{task}({operation}); echo wp_json_encode(array('success'=>!is_wp_error($result),'code'=>is_wp_error($result)?$result->get_error_code():''));")

    with tempfile.TemporaryDirectory(prefix="kilm-crash-") as folder:
        for task in ("insert", "undo"):
            marker = Path(folder) / (task + "-ready")
            before = snapshot()
            code = (
                admin
                + f"add_action('post_updated',static function($id){{if($id==={source}){{file_put_contents({php_string(marker)},'ready');while(true){{usleep(100000);}}}}}},999); "
                + f"{prefix}Content_Editor::{task}({operation});"
            )
            kill_at_barrier(code, marker)
            after = snapshot()
            check(after == before, f"SIGKILL during {task} rolls back content and operation history")
            blocked = edit(task)
            check(not blocked["success"] and blocked["code"] == "busy", f"Killed {task} owner retains its expiring lease")
            expire("post_" + str(source))
            check(edit(task)["success"], f"{task.capitalize()} recovers after expired-owner takeover")
            recovered = snapshot()
            if task == "insert":
                check(recovered["status"] == "inserted" and recovered["content"].count('data-kreativ-ilm=') == 1, "Recovered insertion writes exactly one marked link")
            else:
                check(recovered["status"] == "undone" and recovered["content"] == fixture["original"], "Recovered undo preserves the original article")

        execute(f"{prefix}Scanner::control('cancel'); $settings={prefix}Settings::get(); $settings['batch_size']=1;update_option('kreativ_ilm_settings',$settings);{prefix}Scanner::control('start');")
        marker = Path(folder) / "scan-ready"
        code = (
            "global $wpdb; "
            + f"add_filter('query',static function($query)use($wpdb){{if(strpos($query,'UPDATE `'.$wpdb->options.'`')===0 && strpos($query,\"'kreativ_ilm_scan'\")!==false){{file_put_contents({php_string(marker)},'ready');while(true){{usleep(100000);}}}}return $query; }},999); "
            + f"{prefix}Scanner::step();"
        )
        kill_at_barrier(code, marker)
        state = data(f"echo wp_json_encode({prefix}Scanner::status());")
        check(state["status"] == "running" and state["cursor"] == 0, "SIGKILL before the scan checkpoint retains the last durable cursor")
        expire("job")
        result = data(
            f"for($i=0;$i<250;$i++){{$state={prefix}Scanner::step();if($state['status']!=='running'){{break;}}}} "
            + f"global $wpdb;$d={prefix}Link_Index::table('documents');$l={prefix}Link_Index::table('links'); "
            + "echo wp_json_encode(array('state'=>$state,'outgoing'=>(int)$wpdb->get_var(\"SELECT SUM(outgoing) FROM $d\"),'edges'=>(int)$wpdb->get_var(\"SELECT COUNT(*) FROM $l WHERE source_id<>target_id\")));"
        )
        check(result["state"]["status"] == "completed", "Interrupted scan resumes through completion after lease recovery")
        check(result["outgoing"] == result["edges"], "Repeated interrupted work keeps graph counts consistent")
finally:
    if fixture:
        source = int(fixture["source"])
        target = int(fixture["target"])
        execute(f"global $wpdb;wp_delete_post({source},true);wp_delete_post({target},true);{prefix}Link_Index::remove({source});{prefix}Link_Index::remove({target});$wpdb->delete({prefix}Link_Index::table('history'),array('operation_id'=>{php_string(fixture['operation'])}));")

print(f"RESULT {checks} native crash-recovery checks passed")
