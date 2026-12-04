<?php
// ============================================================
//  NEXA FILES - Trabajador de transferencias entre PCs (v2.7.0)
//  Proceso CLI en segundo plano: toma trabajos de la cola en
//  peer-jobs\, copia archivos hacia/desde otra PC con Nexa Files
//  (descarga o subida HTTP con el token de esa PC), publica el
//  progreso en el JSON de cada trabajo y obedece la cancelacion
//  (archivo <id>.cancel). No se llama por el navegador: lo lanza
//  index.php (action=peer_enqueue) con Start-Process oculto.
// ============================================================
if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }

$JOBS = __DIR__ . '\\peer-jobs';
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

function pw_job_path($JOBS, $id) { return $JOBS . '\\' . $id . '.json'; }
function pw_job_save($JOBS, $job) {
    $f = pw_job_path($JOBS, $job['id']);
    $tmp = $f . '.tmp';
    @file_put_contents($tmp, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @rename($tmp, $f);
}
function pw_peers($JOBS) {
    $f = $JOBS . '\\peers.json';
    if (!is_file($f)) return array();
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) ? $j : array();
}
function pw_peer_find($JOBS, $id) {
    foreach (pw_peers($JOBS) as $p) { if (isset($p['id']) && $p['id'] === $id) return $p; }
    return null;
}
function pw_api_url($peer, $params) {
    $base = rtrim(trim((string)$peer['url']), '/');
    if (!preg_match('/\.php$/i', $base)) $base .= '/index.php';
    $params = array_merge(array('api' => 1), $params);
    return $base . '?' . http_build_query($params);
}
function pw_cancelled($JOBS, $id) { return is_file($JOBS . '\\' . $id . '.cancel'); }

function pw_pull($JOBS, $job, $peer) {
    $url = pw_api_url($peer, array('action' => 'download', 'path' => $job['src']));
    $part = $job['dest'] . '.part';
    $fp = @fopen($part, 'wb');
    if (!$fp) { $job['status'] = 'error'; $job['error'] = 'No se pudo crear el archivo destino.'; return $job; }
    $job['done'] = 0;
    $lastSave = 0;
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_FILE => $fp,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => array('X-Nexa-Token: ' . $peer['token']),
        CURLOPT_WRITEFUNCTION => function($ch, $chunk) use ($JOBS, &$job, &$lastSave, $fp) {
            $written = fwrite($fp, $chunk);
            if ($written === false) return 0;
            $job['done'] += $written;
            $now = microtime(true);
            if ($now - $lastSave > 0.4) { $lastSave = $now; pw_job_save($JOBS, $job); }
            if (pw_cancelled($JOBS, $job['id'])) return 0;
            return $written;
        },
    ));
    $ok = curl_exec($ch);
    $code = intval(curl_getinfo($ch, CURLINFO_RESPONSE_CODE));
    $err = curl_error($ch);
    curl_close($ch);
    fclose($fp);
    if (pw_cancelled($JOBS, $job['id'])) {
        @unlink($part);
        $job['status'] = 'cancelled';
        return $job;
    }
    if (!$ok || $code !== 200) {
        $detail = @file_get_contents($part);
        @unlink($part);
        $job['status'] = 'error';
        $job['error'] = 'La otra PC respondio HTTP ' . $code . ($err ? ' (' . $err . ')' : '') . ($detail && strlen($detail) < 200 ? ': ' . trim(strip_tags($detail)) : '');
        return $job;
    }
    if (!empty($job['size']) && $job['done'] < $job['size']) {
        @unlink($part);
        $job['status'] = 'error';
        $job['error'] = 'Descarga incompleta: llegaron ' . $job['done'] . ' de ' . $job['size'] . ' bytes.';
        return $job;
    }
    if (!@rename($part, $job['dest'])) {
        @unlink($part);
        $job['status'] = 'error'; $job['error'] = 'No se pudo guardar el archivo destino.';
        return $job;
    }
    $job['done'] = @filesize($job['dest']);
    if (!$job['size']) $job['size'] = $job['done'];
    $job['status'] = 'done';
    return $job;
}

function pw_push($JOBS, $job, $peer) {
    if (!is_file($job['src'])) { $job['status'] = 'error'; $job['error'] = 'El archivo local ya no existe.'; return $job; }
    $url = pw_api_url($peer, array('action' => 'upload'));
    $job['done'] = 0;
    $lastSave = 0;
    $cf = new CURLFile($job['src'], 'application/octet-stream', $job['name']);
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_HTTPHEADER => array('X-Nexa-Token: ' . $peer['token']),
        CURLOPT_POSTFIELDS => array('path' => $job['dest'], 'file' => $cf),
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => function($ch, $dlTotal, $dlNow, $upTotal, $upNow) use ($JOBS, &$job, &$lastSave) {
            $job['done'] = $upNow;
            if ($upTotal > 0) $job['size'] = $upTotal;
            $now = microtime(true);
            if ($now - $lastSave > 0.4) { $lastSave = $now; pw_job_save($JOBS, $job); }
            return pw_cancelled($JOBS, $job['id']) ? 1 : 0;
        },
    ));
    $body = curl_exec($ch);
    $code = intval(curl_getinfo($ch, CURLINFO_RESPONSE_CODE));
    $err = curl_error($ch);
    curl_close($ch);
    if (pw_cancelled($JOBS, $job['id'])) { $job['status'] = 'cancelled'; return $job; }
    $j = is_string($body) ? json_decode($body, true) : null;
    if ($code !== 200 || !is_array($j) || empty($j['ok'])) {
        $job['status'] = 'error';
        $job['error'] = (is_array($j) && isset($j['error'])) ? $j['error'] : ('La otra PC respondio HTTP ' . $code . ($err ? ' (' . $err . ')' : ''));
        return $job;
    }
    $job['done'] = $job['size'];
    $job['status'] = 'done';
    return $job;
}

// Bucle principal: procesa la cola en orden de creacion.
$idle = 0;
while (true) {
    $next = null;
    $files = glob($JOBS . '\\*.json');
    $jobs = array();
    if (is_array($files)) {
        foreach ($files as $f) {
            if (basename($f) === 'peers.json') continue;
            $j = json_decode((string)@file_get_contents($f), true);
            if (is_array($j) && isset($j['id']) && isset($j['status']) && $j['status'] === 'queued') $jobs[] = $j;
        }
    }
    usort($jobs, function($a, $b){ return strcmp((string)$a['created'], (string)$b['created']); });
    if (!count($jobs)) {
        $idle++;
        if ($idle >= 4) break;
        sleep(2);
        continue;
    }
    $idle = 0;
    $job = $jobs[0];
    $job['status'] = 'running';
    $job['started'] = date('Y-m-d H:i:s');
    pw_job_save($JOBS, $job);
    $peer = pw_peer_find($JOBS, $job['peer']);
    if (!$peer) {
        $job['status'] = 'error'; $job['error'] = 'La PC vinculada ya no existe en la lista.';
    } elseif (!function_exists('curl_init')) {
        $job['status'] = 'error'; $job['error'] = 'Falta la extension cURL de PHP en esta PC.';
    } elseif ($job['dir'] === 'pull') {
        $job = pw_pull($JOBS, $job, $peer);
    } else {
        $job = pw_push($JOBS, $job, $peer);
    }
    $job['finished'] = date('Y-m-d H:i:s');
    if (!empty($job['size']) && $job['size'] > 0) $job['progress'] = ($job['status'] === 'done') ? 100 : min(100, round(100 * floatval($job['done']) / floatval($job['size']), 1));
    pw_job_save($JOBS, $job);
    @unlink($JOBS . '\\' . $job['id'] . '.cancel');
}
@unlink($lockFile);
