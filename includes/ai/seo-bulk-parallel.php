<?php
/** Fan out provider calls through CLI; the parent alone journals results under the job lock. */
function nibblySeoBulkPhp(): ?string {
    // A CLI worker cannot infer the request's local profile. Keep this batch in the web process.
    if (nibblyAiUsesLocalProfile() || !function_exists('proc_open')) return null;
    $php=in_array(PHP_SAPI,['cli','cli-server'],true)?PHP_BINARY:PHP_BINDIR.'/php';
    if (!is_file($php) || !is_executable($php)) return null;
    return $php;
}
function nibblySeoBulkBatch(array &$job, array $indexes, string $user = ''): void {
    $workerUser = $user !== '' ? $user : (string)($job['user'] ?? $_SESSION['admin_username'] ?? '');
    if (!$indexes || count($indexes)>10 || count(array_unique($indexes))!==count($indexes)) throw new RuntimeException('Choose 1–10 rows');
    foreach ($indexes as $i) if (!is_int($i) || !isset($job['rows'][$i])) throw new RuntimeException('Invalid row');
    $php=nibblySeoBulkPhp();
    $job['parallelism']=$php?10:1;
    if (!$php) { foreach ($indexes as $i) if ($job['rows'][$i]['status']==='pending') { nibblySeoBulkStep($job,$i); break; } return; }
    @set_time_limit(240); ignore_user_abort(true);
    $workers=[];
    try {
        foreach ($indexes as $i) {
            if ($job['rows'][$i]['status']!=='pending') continue;
            $job['rows'][$i]['status']='running'; nibblySeoBulkStore($job);
            $pipes=[];
            $process=@proc_open([$php,dirname(__DIR__,2).'/cli/seo-bulk-worker.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));
            if (!is_resource($process)) { $job['rows'][$i]['status']='error'; $job['rows'][$i]['error']='Could not start AI worker'; nibblySeoBulkStore($job); continue; }
            $payload=json_encode(['task'=>$job['task'] ?? 'seo','mode'=>$job['mode'],'fields'=>$job['fields'],'row'=>$job['rows'][$i],'user'=>$workerUser],JSON_THROW_ON_ERROR);
            fwrite($pipes[0],$payload); fclose($pipes[0]);
            stream_set_blocking($pipes[1],false); stream_set_blocking($pipes[2],false);
            $workers[$i]=['process'=>$process,'pipes'=>$pipes,'out'=>'','started'=>microtime(true)];
        }
        while ($workers) {
            foreach ($workers as $i=>&$worker) {
                $worker['out'].=stream_get_contents($worker['pipes'][1]); stream_get_contents($worker['pipes'][2]);
                $status=proc_get_status($worker['process']);
                if ($status['running'] && microtime(true)-$worker['started']<210) continue;
                if ($status['running']) proc_terminate($worker['process']);
                $worker['out'].=stream_get_contents($worker['pipes'][1]);
                $result=json_decode($worker['out'],true);
                if (!$status['running'] && is_array($result) && ($result['key'] ?? '')===$job['rows'][$i]['key']) $job['rows'][$i]=$result;
                else { $job['rows'][$i]['status']='error'; $job['rows'][$i]['error']='AI worker interrupted; review before retrying (the provider may already have charged).'; }
                fclose($worker['pipes'][1]); fclose($worker['pipes'][2]); proc_close($worker['process']); unset($workers[$i]);
                nibblySeoBulkStore($job);
            }
            unset($worker);
            if ($workers) usleep(30000);
        }
    } finally {
        foreach ($workers as $worker) { proc_terminate($worker['process']); foreach ([1,2] as $p) fclose($worker['pipes'][$p]); proc_close($worker['process']); }
    }
}
