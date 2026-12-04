<?php
// ============================================================
//  NEXA FILES - Trabajador del convertidor (v2.5.2)
//  Proceso CLI en segundo plano: toma trabajos de la cola en
//  media-jobs\, los convierte con FFmpeg UNO a uno, publica el
//  progreso en el JSON de cada trabajo y obedece la cancelacion
//  (archivo <id>.cancel). No se llama por el navegador: lo lanza
//  index.php (action=media_enqueue) con Start-Process oculto.
// ============================================================
if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }

$JOBS = __DIR__ . '\\media-jobs';
if (!is_dir($JOBS)) @mkdir($JOBS, 0777, true);

// Singleton: si otro trabajador vive, salir.
$lockFile = $JOBS . '\\worker.lock';
$myPid = getmypid();
if (is_file($lockFile)) {
    $old = intval(trim((string)@file_get_contents($lockFile)));
    if ($old > 0 && $old !== $myPid) {
        $alive = false;
        $out = array();
        @exec('tasklist /FI "PID eq ' . $old . '" /NH 2>nul', $out);
        foreach ($out as $line) { if (strpos($line, (string)$old) !== false) { $alive = true; break; } }
        if ($alive) exit;
    }
}
@file_put_contents($lockFile, (string)$myPid);

function w_find_ffmpeg() {
    $cands = array();
    $winget = glob('C:\\Users\\*\\AppData\\Local\\Microsoft\\WinGet\\Packages\\Gyan.FFmpeg_*\\*\\bin\\ffmpeg.exe');
    if (is_array($winget)) $cands = array_merge($cands, $winget);
    $cands[] = __DIR__ . '\\tools\\ffmpeg.exe';
    $cands[] = 'C:\\ffmpeg\\bin\\ffmpeg.exe';
    $cands[] = 'C:\\Program Files\\ffmpeg\\bin\\ffmpeg.exe';
    foreach ($cands as $c) { if (is_file($c)) return $c; }
    $out = array(); @exec('where ffmpeg.exe 2>nul', $out);
    foreach ($out as $line) { $line = trim($line); if ($line !== '' && is_file($line)) return $line; }
    return null;
}
function w_find_ffprobe_for($ffmpeg) {
    if ($ffmpeg) { $p = dirname($ffmpeg) . '\\ffprobe.exe'; if (is_file($p)) return $p; }
    $winget = glob('C:\\Users\\*\\AppData\\Local\\Microsoft\\WinGet\\Packages\\Gyan.FFmpeg_*\\*\\bin\\ffprobe.exe');
    if (is_array($winget) && count($winget)) return $winget[0];
    return null;
}
function w_presets() {
    return array(
        'mp4'     => array('ext' => 'mp4',  'args' => array('-c:v','libx264','-preset','veryfast','-crf','23','-pix_fmt','yuv420p','-c:a','aac','-b:a','160k','-movflags','+faststart')),
        'mp4_720' => array('ext' => 'mp4',  'args' => array('-vf','scale=w=1280:h=720:force_original_aspect_ratio=decrease','-c:v','libx264','-preset','veryfast','-crf','23','-pix_fmt','yuv420p','-c:a','aac','-b:a','160k','-movflags','+faststart')),
        'webm'    => array('ext' => 'webm', 'args' => array('-c:v','libvpx-vp9','-b:v','0','-crf','30','-pix_fmt','yuv420p','-deadline','good','-cpu-used','2','-c:a','libopus','-b:a','128k')),
        'gif'     => array('ext' => 'gif',  'args' => array('-vf','fps=12,scale=480:-2:flags=lanczos','-loop','0')),
        'mp3'     => array('ext' => 'mp3',  'args' => array('-vn','-c:a','libmp3lame','-b:a','192k')),
        'm4a'     => array('ext' => 'm4a',  'args' => array('-vn','-c:a','aac','-b:a','192k')),
        'wav'     => array('ext' => 'wav',  'args' => array('-vn','-c:a','pcm_s16le')),
        'ogg'     => array('ext' => 'ogg',  'args' => array('-vn','-c:a','libvorbis','-q:a','5')),
    );
}
function w_job_path($JOBS, $id) { return $JOBS . '\\' . $id . '.json'; }
function w_job_load($JOBS, $id) {
    $f = w_job_path($JOBS, $id);
    if (!is_file($f)) return null;
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) ? $j : null;
}
function w_job_save($JOBS, $job) {
    $f = w_job_path($JOBS, $job['id']);
    $tmp = $f . '.tmp';
    @file_put_contents($tmp, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @rename($tmp, $f);
}
function w_next_job($JOBS) {
    $files = glob($JOBS . '\\*.json');
    if (!is_array($files)) return null;
    $queued = array();
    foreach ($files as $f) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (is_array($j) && isset($j['status']) && $j['status'] === 'queued') $queued[] = $j;
    }
    usort($queued, function($a, $b){ return strcmp((string)$a['created'], (string)$b['created']); });
    foreach ($queued as $j) {
        $claim = $JOBS . '\\' . $j['id'] . '.claim';
        $fh = @fopen($claim, 'x');
        if ($fh) { fclose($fh); return $j; }
    }
    return null;
}

$ffmpeg = w_find_ffmpeg();
$ffprobe = w_find_ffprobe_for($ffmpeg);

while (true) {
    $job = w_next_job($JOBS);
    if ($job === null) break;
    $id = $job['id'];
    $cancelFile = $JOBS . '\\' . $id . '.cancel';
    $logFile = $JOBS . '\\' . $id . '.log';
    if ($ffmpeg === null) {
        $job['status'] = 'error'; $job['error'] = 'ffmpeg no encontrado en esta PC.'; $job['finished'] = date('Y-m-d H:i:s');
        w_job_save($JOBS, $job); @unlink($JOBS . '\\' . $id . '.claim'); continue;
    }
    $presets = w_presets();
    if (!isset($presets[$job['preset']])) {
        $job['status'] = 'error'; $job['error'] = 'Preset desconocido: ' . $job['preset']; $job['finished'] = date('Y-m-d H:i:s');
        w_job_save($JOBS, $job); @unlink($JOBS . '\\' . $id . '.claim'); continue;
    }
    // Duracion total (para el %): del propio trabajo o con ffprobe.
    $total = isset($job['total_sec']) ? floatval($job['total_sec']) : 0;
    if ($total <= 0 && $ffprobe && is_file($job['input'])) {
        $out = array();
        @exec(escapeshellarg($ffprobe) . ' -v quiet -show_entries format=duration -of csv=p=0 ' . escapeshellarg($job['input']) . ' 2>nul', $out);
        if (isset($out[0]) && is_numeric(trim($out[0]))) { $total = floatval(trim($out[0])); $job['total_sec'] = $total; }
    }
    if (isset($job['duration']) && is_numeric($job['duration']) && floatval($job['duration']) > 0) $total = floatval($job['duration']);

    $cfg = $presets[$job['preset']];
    $args = array($ffmpeg, '-nostdin', '-y');
    if (isset($job['start']) && is_numeric($job['start']) && floatval($job['start']) > 0) { $args[] = '-ss'; $args[] = (string)$job['start']; }
    $args[] = '-i'; $args[] = $job['input'];
    if (isset($job['duration']) && is_numeric($job['duration']) && floatval($job['duration']) > 0) { $args[] = '-t'; $args[] = (string)$job['duration']; }
    $args = array_merge($args, $cfg['args']);
    $args[] = $job['output'];

    $job['status'] = 'running'; $job['started'] = date('Y-m-d H:i:s'); $job['progress'] = 0;
    w_job_save($JOBS, $job);

    // Progreso: se lee del registro (stderr de ffmpeg escribe sus
    // lineas de estado "time=..." en tiempo real). NO se usa una
    // tuberia para el progreso: en Windows el stdout de ffmpeg
    // queda en buffer y no llega hasta el final (probado en la
    // v2.5.0: el % quedaba en 0 durante toda la conversion).
    $desc = array(0 => array('pipe', 'r'), 1 => array('file', $logFile . '.out', 'a'), 2 => array('file', $logFile, 'a'));
    $proc = @proc_open($args, $desc, $pipes);
    if (!is_resource($proc)) {
        $job['status'] = 'error'; $job['error'] = 'No se pudo iniciar ffmpeg.'; $job['finished'] = date('Y-m-d H:i:s');
        w_job_save($JOBS, $job); @unlink($JOBS . '\\' . $id . '.claim'); continue;
    }
    fclose($pipes[0]);
    $st = proc_get_status($proc);
    $job['pid'] = $st['pid'];
    w_job_save($JOBS, $job);

    $cancelled = false; $lastSave = 0; $exit = null;
    while (true) {
        if (is_file($logFile)) {
            $sz = @filesize($logFile);
            $tail = @file_get_contents($logFile, false, null, max(0, $sz - 8192));
            if ($tail !== false && preg_match_all('/time=(\d+):(\d+):(\d+(?:\.\d+)?)/', $tail, $mm, PREG_SET_ORDER)) {
                $last = end($mm);
                $sec = intval($last[1]) * 3600 + intval($last[2]) * 60 + floatval($last[3]);
                $job['out_sec'] = round($sec, 2);
                if ($total > 0) $job['progress'] = max(0, min(99, round($sec / $total * 100, 1)));
            }
        }
        if (is_file($cancelFile)) {
            $cancelled = true;
            @exec('taskkill /PID ' . intval($job['pid']) . ' /T /F 2>nul');
            proc_terminate($proc, 9);
            break;
        }
        $st = proc_get_status($proc);
        if (!$st['running']) { $exit = $st['exitcode']; break; }
        if (time() - $lastSave >= 1) { $lastSave = time(); w_job_save($JOBS, $job); }
        usleep(200000);
    }
    proc_close($proc);
    @unlink($cancelFile);
    @unlink($JOBS . '\\' . $id . '.claim');

    $job['finished'] = date('Y-m-d H:i:s');
    $job['pid'] = null;
    if ($cancelled) {
        $job['status'] = 'cancelled'; $job['progress'] = 0;
        if (is_file($job['output']) && @filesize($job['output']) !== false) @unlink($job['output']);
    } elseif ($exit === 0 && is_file($job['output']) && filesize($job['output']) > 0) {
        $job['status'] = 'done'; $job['progress'] = 100; $job['out_size'] = filesize($job['output']);
    } else {
        $job['status'] = 'error';
        $tail = is_file($logFile) ? trim(substr((string)@file_get_contents($logFile), -1200)) : '';
        $job['error'] = 'ffmpeg salio con codigo ' . var_export($exit, true) . ($tail !== '' ? ' — ' . $tail : '');
        if (is_file($job['output']) && filesize($job['output']) === 0) @unlink($job['output']);
    }
    w_job_save($JOBS, $job);
}

@unlink($lockFile);
