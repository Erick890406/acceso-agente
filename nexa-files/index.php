<?php
// ============================================================
//  NEXA FILES v2.9.0
//  (v2.9.0: fase visual premium — arrastrar y soltar
//  entre los paneles de Compartir y desde el escritorio
//  al explorador, animaciones de entrada, focos y
//  barras de desplazamiento pulidas en toda la app.)
//  (v2.8.0: Compartir SIN lenguaje tecnico — buscar
//  computadoras cercanas, conectar con un toque y un codigo
//  de 6 digitos que se aprueba en la otra PC; acceso de
//  invitado propio y revocable por computadora.)
//  (v2.7.0: Compartir entre PCs — panel doble contra otra PC
//  con Nexa Files vinculada por su token: copiar archivos en
//  ambos sentidos con cola, progreso y cancelacion, sin usar
//  el recurso compartido de Windows.)
//  (v2.6.1: la busqueda global NUNCA se rompe sin Everything:
//   respaldo nativo por unidades con aviso en pantalla; sysinfo
//   reporta el estado de Everything. Everything y FFmpeg son
//   opcionales: el nucleo funciona sin ellos.)
//  (v2.6.0:
//  (v2.6.0: compresor de imagenes estilo OptiPhoto (calidad
//   con presets y deslizador, WebP/JPEG/PNG, ancho maximo, por
//   lote, con ahorro %) y boton rapido A MP3 en el explorador.)
//  (v2.5.3:
//  (v2.5.3: ffmpeg desde Apache SIN tuberias (stdin NUL y
//   salida a archivos, como el trabajador): con tuberias las
//   miniaturas quedaban colgadas al arrancar en Windows.)
//  (v2.5.2:
//  (v2.5.2: correccion de cuelgues: ffmpeg con -nostdin (en
//   Windows, lanzado desde Apache, quedaba vivo tras terminar y
//   bloqueaba la sesion), session_write_close tras autenticar y
//   taskkill duro al agotar el tiempo de los procesos.)
//  (v2.5.1:
//  (v2.5.1: progreso REAL en vivo: el trabajador lee el time=
//   del registro de ffmpeg; por tuberia quedaba en 0 en Windows.)
//  (v2.5.0:
//  (v2.5.0: CONVERTIDOR PROFESIONAL tipo FormatFactory: cola de
//   trabajos en segundo plano (convert-worker.php), progreso
//   animado en vivo con % real de FFmpeg, cancelar trabajos en
//   cola o en curso, y conversion por lote desde el explorador.)
//  (v2.4.0:
//  (v2.4.0: MULTIMEDIA con FFmpeg/FFprobe de la PC: reproducir en el
//   navegador (streaming con Range), informacion tecnica (ffprobe),
//   miniaturas y forma de onda, capturar fotogramas y convertir a
//   MP4 / MP4 720p / WebM / GIF / MP3 / M4A / WAV / OGG. Rediseño
//   visual completo con iconos Phosphor del paquete de esta PC:
//   ninguna pantalla queda sin estilo.)
//  (v2.3.2: busqueda global afinada: primero es.exe, la CLI oficial
//   de Everything, con rutas exactas a nivel de archivo.)
//  Panel de control de archivos y sistema para Laragon (Windows).
//  Permite a Nexa (via el Chrome de Erick, en localhost) operar
//  la PC: archivos completos + busqueda + zip + ejecutar comandos.
//
//  SEGURIDAD:
//  - Todo acceso exige el token de config.php.
//  - El .htaccess incluido solo permite conexiones locales
//    (127.0.0.1). NO abras puertos del router hacia esta PC ni
//    quites esa restriccion: con el token se puede leer, borrar
//    y EJECUTAR cualquier cosa en esta PC.
//  - Toda accion por API queda registrada en nexa-files.log.
// ============================================================

require __DIR__ . '/config.php';

// Valores por defecto: si tu config.php es de la v1.x, no hace
// falta tocarlo; estas constantes toman estos valores.
if (!defined('NEXA_MAX_TEXT'))   define('NEXA_MAX_TEXT', 5 * 1024 * 1024);
if (!defined('NEXA_ALLOW_EXEC')) define('NEXA_ALLOW_EXEC', true);
if (!defined('NEXA_LOG'))        define('NEXA_LOG', true);
if (!defined('NEXA_TRASH'))      define('NEXA_TRASH', 'C:\\NexaPapelera');
if (!defined('NEXA_FFMPEG'))     define('NEXA_FFMPEG', '');
if (!defined('NEXA_FFPROBE'))    define('NEXA_FFPROBE', '');
if (!defined('NEXA_MEDIA_CACHE')) define('NEXA_MEDIA_CACHE', '');

session_start();

// ---------- Utilidades de rutas (Windows) ----------
function norm_path($p) {
    $p = str_replace('/', '\\', trim((string)$p));
    if (strlen($p) > 3) $p = rtrim($p, '\\');
    return $p;
}
function parent_path($p) {
    $p = norm_path($p);
    if (preg_match('/^[A-Za-z]:$/', $p)) return '';
    if (preg_match('/^[A-Za-z]:\\\\$/', $p)) return '';
    $pos = strrpos($p, '\\');
    if ($pos === false) return '';
    $parent = substr($p, 0, $pos);
    if (preg_match('/^[A-Za-z]:$/', $parent)) $parent .= '\\';
    return $parent;
}
function drives_list() {
    $out = array();
    foreach (range('A', 'Z') as $d) {
        $root = $d . ':\\';
        if (is_dir($root)) $out[] = $root;
    }
    return $out;
}
function is_text_file($path, $size) {
    if ($size > NEXA_MAX_TEXT) return false;
    $fh = @fopen($path, 'rb');
    if (!$fh) return false;
    $chunk = fread($fh, 8192);
    fclose($fh);
    if ($chunk === false || $chunk === '') return true;
    if (strpos($chunk, "\0") !== false) return false;
    return mb_check_encoding($chunk, 'UTF-8') || mb_check_encoding($chunk, 'Windows-1252');
}
// ---------- Multimedia (FFmpeg / FFprobe) v2.4 ----------
function media_ext($p) { return strtolower(pathinfo((string)$p, PATHINFO_EXTENSION)); }
function media_kind($p) {
    $e = media_ext($p);
    $video = array('mp4','m4v','mkv','avi','mov','webm','wmv','flv','mpg','mpeg','ts','m2ts','3gp','ogv');
    $audio = array('mp3','wav','ogg','oga','m4a','aac','flac','opus','wma','aif','aiff','mid','midi');
    if (in_array($e, $video, true)) return 'video';
    if (in_array($e, $audio, true)) return 'audio';
    return '';
}
function is_media_file($p) { return media_kind($p) !== ''; }
function media_mime($p) {
    $map = array('mp4'=>'video/mp4','m4v'=>'video/mp4','webm'=>'video/webm','mov'=>'video/quicktime',
        'mkv'=>'video/x-matroska','avi'=>'video/x-msvideo','mpg'=>'video/mpeg','mpeg'=>'video/mpeg',
        'mp3'=>'audio/mpeg','wav'=>'audio/wav','ogg'=>'audio/ogg','oga'=>'audio/ogg','opus'=>'audio/opus',
        'm4a'=>'audio/mp4','aac'=>'audio/aac','flac'=>'audio/flac','wma'=>'audio/x-ms-wma');
    $e = media_ext($p);
    return isset($map[$e]) ? $map[$e] : 'application/octet-stream';
}
function find_tool($which) {
    static $cache = array();
    if (isset($cache[$which])) return $cache[$which];
    $exe = $which . '.exe';
    $candidates = array();
    if ($which === 'ffmpeg' && defined('NEXA_FFMPEG') && NEXA_FFMPEG !== '') $candidates[] = NEXA_FFMPEG;
    if ($which === 'ffprobe' && defined('NEXA_FFPROBE') && NEXA_FFPROBE !== '') $candidates[] = NEXA_FFPROBE;
    $candidates[] = __DIR__ . '\\tools\\' . $exe;
    $candidates[] = 'C:\\ffmpeg\\bin\\' . $exe;
    $candidates[] = 'C:\\Program Files\\ffmpeg\\bin\\' . $exe;
    $candidates[] = 'C:\\laragon\\bin\\ffmpeg\\bin\\' . $exe;
    // Instalacion de WinGet (Gyan.FFmpeg) detectada en esta PC:
    $winget = glob('C:\\Users\\*\\AppData\\Local\\Microsoft\\WinGet\\Packages\\Gyan.FFmpeg_*\\*\\bin\\' . $exe);
    if (is_array($winget)) $candidates = array_merge($candidates, $winget);
    $winget2 = glob('C:\\Users\\*\\AppData\\Local\\Microsoft\\WinGet\\Links\\' . $exe);
    if (is_array($winget2)) $candidates = array_merge($candidates, $winget2);
    foreach ($candidates as $c) { if ($c && is_file($c)) { $cache[$which] = $c; return $c; } }
    // Ultimo recurso: buscar en el PATH con "where".
    if (function_exists('proc_open')) {
        $desc = array(0 => array('pipe','r'), 1 => array('pipe','w'), 2 => array('pipe','w'));
        $proc = @proc_open(array('where', $exe), $desc, $pipes);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            $out = stream_get_contents($pipes[1]); fclose($pipes[1]); fclose($pipes[2]);
            proc_close($proc);
            foreach (preg_split('/\r\n|\r|\n/', (string)$out) as $line) {
                $line = trim($line);
                if ($line !== '' && is_file($line)) { $cache[$which] = $line; return $line; }
            }
        }
    }
    $cache[$which] = null;
    return null;
}
function run_proc_args($args, $timeoutSec) {
    if (!function_exists('proc_open')) return array(null, '', 'proc_open no disponible');
    $desc = array(0 => array('pipe','r'), 1 => array('pipe','w'), 2 => array('pipe','w'));
    $proc = @proc_open($args, $desc, $pipes);
    if (!is_resource($proc)) return array(null, '', 'No se pudo iniciar el proceso');
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = ''; $err = ''; $start = time(); $exit = null; $timedOut = false;
    while (true) {
        $out .= stream_get_contents($pipes[1]);
        $err .= stream_get_contents($pipes[2]);
        $st = proc_get_status($proc);
        if (!$st['running']) { $exit = $st['exitcode']; $out .= stream_get_contents($pipes[1]); $err .= stream_get_contents($pipes[2]); break; }
        if (time() - $start > $timeoutSec) { $timedOut = true; $stp = proc_get_status($proc); if (!empty($stp['pid'])) { @exec('taskkill /PID ' . intval($stp['pid']) . ' /T /F 2>nul'); } proc_terminate($proc, 9); break; }
        usleep(120000);
    }
    fclose($pipes[1]); fclose($pipes[2]);
    proc_close($proc);
    if ($timedOut) return array(null, $out, $err . "\n[tiempo agotado: " . $timeoutSec . "s]");
    return array($exit, $out, $err);
}
function run_ffmpeg_fileio($args, $timeoutSec, &$errOut) {
    // v2.5.3: ffmpeg lanzado desde Apache con TUBERIAS puede quedar
    // colgado al arrancar en Windows (probado: el mismo comando por
    // PowerShell tarda 90 ms). Con stdin desde NUL y stdout/stderr a
    // ARCHIVOS (igual que el trabajador de la cola) no se cuelga.
    $errOut = '';
    if (!function_exists('proc_open')) return null;
    $tmpBase = media_cache_dir() . '\\ffrun-' . substr(md5(uniqid('', true)), 0, 10);
    $errFile = $tmpBase . '.err'; $outFile = $tmpBase . '.out';
    $desc = array(
        0 => array('file', 'NUL', 'r'),
        1 => array('file', $outFile, 'a'),
        2 => array('file', $errFile, 'a'),
    );
    $proc = @proc_open($args, $desc, $pipes);
    if (!is_resource($proc)) return null;
    $start = time(); $exit = null; $timedOut = false;
    while (true) {
        $st = proc_get_status($proc);
        if (!$st['running']) { $exit = $st['exitcode']; break; }
        if (time() - $start > $timeoutSec) {
            $timedOut = true;
            if (!empty($st['pid'])) @exec('taskkill /PID ' . intval($st['pid']) . ' /T /F 2>nul');
            proc_terminate($proc, 9);
            break;
        }
        usleep(150000);
    }
    proc_close($proc);
    if (is_file($errFile)) { $errOut = (string)@file_get_contents($errFile); @unlink($errFile); }
    if (is_file($outFile)) @unlink($outFile);
    if ($timedOut) { $errOut .= "\n[tiempo agotado: " . $timeoutSec . "s]"; return null; }
    return $exit;
}
function media_tools_info() {
    $ff = find_tool('ffmpeg'); $fp = find_tool('ffprobe');
    $info = array('ffmpeg' => $ff, 'ffprobe' => $fp, 'ffmpeg_version' => null, 'ffprobe_version' => null);
    if ($ff) { $r = run_proc_args(array($ff, '-version'), 15); $lines = preg_split('/\r\n|\r|\n/', (string)$r[1]); $info['ffmpeg_version'] = isset($lines[0]) ? $lines[0] : null; }
    if ($fp) { $r = run_proc_args(array($fp, '-version'), 15); $lines = preg_split('/\r\n|\r|\n/', (string)$r[1]); $info['ffprobe_version'] = isset($lines[0]) ? $lines[0] : null; }
    $info['ok'] = ($ff !== null && $fp !== null);
    return $info;
}
function media_probe($path) {
    $fp = find_tool('ffprobe');
    if (!$fp) return null;
    $r = run_proc_args(array($fp, '-v', 'quiet', '-print_format', 'json', '-show_format', '-show_streams', $path), 30);
    if ($r[0] !== 0 && trim((string)$r[1]) === '') return null;
    $j = json_decode((string)$r[1], true);
    return is_array($j) ? $j : null;
}
function media_cache_dir() {
    $dir = defined('NEXA_MEDIA_CACHE') && NEXA_MEDIA_CACHE !== '' ? NEXA_MEDIA_CACHE : (__DIR__ . '\\media-cache');
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    return $dir;
}
function media_thumb_file($path, $t, $kind) {
    $cache = media_cache_dir();
    $key = md5($path . '|' . @filemtime($path) . '|' . $t . '|' . $kind);
    $ext = $kind === 'audio' ? 'png' : 'jpg';
    $out = $cache . '\\' . $key . '.' . $ext;
    if (is_file($out) && filesize($out) > 0) return $out;
    $ff = find_tool('ffmpeg');
    if (!$ff) return null;
    if ($kind === 'audio') {
        $args = array($ff, '-nostdin', '-y', '-i', $path, '-filter_complex', 'showwavespic=s=960x270:colors=0xE8A33D', '-frames:v', '1', $out);
    } else {
        $args = array($ff, '-nostdin', '-y', '-ss', (string)max(0, floatval($t)), '-i', $path, '-frames:v', '1', '-vf', 'scale=960:-2', '-q:v', '3', $out);
    }
    $errTxt = '';
    $code = run_ffmpeg_fileio($args, 60, $errTxt);
    if ($code === 0 && is_file($out) && filesize($out) > 0) return $out;
    return null;
}

// ---------- Cola de conversion (v2.5) ----------
function jobs_dir() {
    $dir = __DIR__ . '\\media-jobs';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    return $dir;
}
function job_save($job) {
    $f = jobs_dir() . '\\' . $job['id'] . '.json';
    $tmp = $f . '.tmp';
    @file_put_contents($tmp, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @rename($tmp, $f);
}
function job_load($id) {
    if (!preg_match('/^[a-f0-9]{12}$/', (string)$id)) return null;
    $f = jobs_dir() . '\\' . $id . '.json';
    if (!is_file($f)) return null;
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) ? $j : null;
}
function job_list_all() {
    $out = array();
    $files = glob(jobs_dir() . '\\*.json');
    if (is_array($files)) {
        foreach ($files as $f) {
            $j = json_decode((string)@file_get_contents($f), true);
            if (is_array($j) && isset($j['id'])) {
                $j['name'] = basename(isset($j['input']) ? $j['input'] : '');
                $out[] = $j;
            }
        }
    }
    usort($out, function($a, $b){ return strcmp((string)$b['created'], (string)$a['created']); });
    return $out;
}
function job_output_for($input, $preset) {
    $presets = array('mp4'=>'mp4','mp4_720'=>'mp4','webm'=>'webm','gif'=>'gif','mp3'=>'mp3','m4a'=>'m4a','wav'=>'wav','ogg'=>'ogg');
    $ext = isset($presets[$preset]) ? $presets[$preset] : 'out';
    $dir = dirname($input);
    $base = pathinfo($input, PATHINFO_FILENAME);
    $to = $dir . '\\' . $base . '_nexa.' . $ext;
    if (is_file($to)) $to = $dir . '\\' . $base . '_nexa-' . date('His') . '.' . $ext;
    return $to;
}
function ensure_worker() {
    $lock = jobs_dir() . '\\worker.lock';
    if (is_file($lock)) {
        $pid = intval(trim((string)@file_get_contents($lock)));
        if ($pid > 0) {
            $r = run_proc_args(array('tasklist', '/FI', 'PID eq ' . $pid, '/NH'), 10);
            if (strpos((string)$r[1], (string)$pid) !== false) return true;
        }
    }
    $php = null;
    $bins = glob('C:\\laragon\\bin\\php\\*\\php.exe');
    if (is_array($bins) && count($bins)) $php = $bins[0];
    if ($php === null && defined('PHP_BINARY') && PHP_BINARY && is_file(PHP_BINARY) && stripos(PHP_BINARY, 'php.exe') !== false) $php = PHP_BINARY;
    if ($php === null) $php = 'php';
    $worker = __DIR__ . '\\convert-worker.php';
    if (!is_file($worker)) return false;
    $ps = 'Start-Process -WindowStyle Hidden -FilePath ' . "'" . str_replace("'", "''", $php) . "'" .
          ' -ArgumentList ' . "'" . str_replace("'", "''", $worker) . "'";
    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    $proc = @proc_open(array('powershell', '-NoProfile', '-Command', $ps), $desc, $pipes);
    if (is_resource($proc)) {
        fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
        proc_close($proc);
        return true;
    }
    return false;
}


// ============================================================
//  PCs vinculadas (v2.7.0): compartir archivos entre dos PCs
//  que corren Nexa Files, desde el navegador, sin depender del
//  recurso compartido de Windows. Las transferencias corren en
//  segundo plano (peer-worker.php) con progreso y cancelacion.
//  Los tokens de las PCs vinculadas viven SOLO en el servidor
//  (peer-jobs\peers.json, carpeta con acceso denegado por web);
//  jamas viajan al navegador.
// ============================================================
function pjobs_dir() {
    $d = __DIR__ . '\\peer-jobs';
    if (!is_dir($d)) @mkdir($d, 0777, true);
    return $d;
}
function peers_load() {
    $f = pjobs_dir() . '\\peers.json';
    if (!is_file($f)) return array();
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) ? $j : array();
}
function peers_save_all($peers) {
    $f = pjobs_dir() . '\\peers.json';
    $tmp = $f . '.tmp';
    @file_put_contents($tmp, json_encode(array_values($peers), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @rename($tmp, $f);
}
function peer_find($id) {
    foreach (peers_load() as $p) { if (isset($p['id']) && $p['id'] === $id) return $p; }
    return null;
}
function peer_public($p) {
    return array('id' => $p['id'], 'name' => $p['name'], 'url' => $p['url']);
}
function peer_api_url($peer, $params) {
    $base = rtrim(trim((string)$peer['url']), '/');
    if (!preg_match('/\.php$/i', $base)) $base .= '/index.php';
    $params = array_merge(array('api' => 1), $params);
    return $base . '?' . http_build_query($params);
}
function peer_api_get($peer, $params, $timeout = 25) {
    $url = peer_api_url($peer, $params);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array('X-Nexa-Token: ' . $peer['token']),
        ));
        $body = curl_exec($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_RESPONSE_CODE));
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) return array(false, 'Sin conexion con la otra PC (' . $err . ')');
        $j = json_decode((string)$body, true);
        if ($code === 401) return array(false, 'La otra PC rechazo el token. Revisa el token guardado.');
        if (!is_array($j)) return array(false, 'Respuesta invalida de la otra PC (HTTP ' . $code . '). ¿La direccion es de un Nexa Files?');
        if (empty($j['ok'])) return array(false, isset($j['error']) ? $j['error'] : 'Error en la otra PC.');
        return array(true, $j);
    }
    $ctx = stream_context_create(array('http' => array(
        'method' => 'GET', 'timeout' => $timeout,
        'header' => 'X-Nexa-Token: ' . $peer['token'],
        'ignore_errors' => true,
    )));
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) return array(false, 'Sin conexion con la otra PC.');
    $j = json_decode((string)$body, true);
    if (!is_array($j)) return array(false, 'Respuesta invalida de la otra PC.');
    if (empty($j['ok'])) return array(false, isset($j['error']) ? $j['error'] : 'Error en la otra PC.');
    return array(true, $j);
}
function pjob_save($job) {
    $f = pjobs_dir() . '\\' . $job['id'] . '.json';
    $tmp = $f . '.tmp';
    @file_put_contents($tmp, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @rename($tmp, $f);
}
function pjob_load($id) {
    if (!preg_match('/^[a-f0-9]{12}$/', (string)$id)) return null;
    $f = pjobs_dir() . '\\' . $id . '.json';
    if (!is_file($f)) return null;
    $j = json_decode((string)@file_get_contents($f), true);
    return is_array($j) ? $j : null;
}
function pjob_list_all() {
    $out = array();
    $files = glob(pjobs_dir() . '\\*.json');
    if (is_array($files)) {
        foreach ($files as $f) {
            if (basename($f) === 'peers.json') continue;
            $j = json_decode((string)@file_get_contents($f), true);
            if (is_array($j) && isset($j['id'])) {
                if (!empty($j['size']) && $j['size'] > 0) $j['progress'] = min(100, round(100 * floatval(isset($j['done']) ? $j['done'] : 0) / floatval($j['size']), 1));
                $out[] = $j;
            }
        }
    }
    usort($out, function($a, $b){ return strcmp((string)$b['created'], (string)$a['created']); });
    return $out;
}
function ensure_peer_worker() {
    $lock = pjobs_dir() . '\\worker.lock';
    if (is_file($lock)) {
        $pid = intval(trim((string)@file_get_contents($lock)));
        if ($pid > 0) {
            $r = run_proc_args(array('tasklist', '/FI', 'PID eq ' . $pid, '/NH'), 10);
            if (strpos((string)$r[1], (string)$pid) !== false) return true;
        }
    }
    $php = null;
    $bins = glob('C:\\laragon\\bin\\php\\*\\php.exe');
    if (is_array($bins) && count($bins)) $php = $bins[0];
    if ($php === null && defined('PHP_BINARY') && PHP_BINARY && is_file(PHP_BINARY) && stripos(PHP_BINARY, 'php.exe') !== false) $php = PHP_BINARY;
    if ($php === null) $php = 'php';
    $worker = __DIR__ . '\\peer-worker.php';
    if (!is_file($worker)) return false;
    $ps = 'Start-Process -WindowStyle Hidden -FilePath ' . "'" . str_replace("'", "''", $php) . "'" .
          ' -ArgumentList ' . "'" . str_replace("'", "''", $worker) . "'";
    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    $proc = @proc_open(array('powershell', '-NoProfile', '-Command', $ps), $desc, $pipes);
    if (is_resource($proc)) {
        fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
        proc_close($proc);
        return true;
    }
    return false;
}

function rrmdir($dir) {
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') continue;
        $full = $dir . '\\' . $item;
        if (is_dir($full) && !is_link($full)) rrmdir($full); else @unlink($full);
    }
    return @rmdir($dir);
}
function rcopy($src, $dst) {
    if (is_dir($src) && !is_link($src)) {
        if (!is_dir($dst)) @mkdir($dst, 0777, true);
        foreach (scandir($src) as $item) {
            if ($item === '.' || $item === '..') continue;
            if (!rcopy($src . '\\' . $item, $dst . '\\' . $item)) return false;
        }
        return true;
    }
    $dir = dirname($dst);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    return @copy($src, $dst);
}
function fmt_size($n) {
    if ($n === null || $n === false) return '-';
    $u = array('B','KB','MB','GB','TB');
    $i = 0;
    while ($n >= 1024 && $i < count($u) - 1) { $n /= 1024; $i++; }
    return ($i === 0 ? $n : round($n, 1)) . ' ' . $u[$i];
}
function log_action($action, $detail) {
    if (!NEXA_LOG) return;
    $line = date('Y-m-d H:i:s') . ' | ' . $action . ' | ' . $detail . PHP_EOL;
    @file_put_contents(__DIR__ . '\\nexa-files.log', $line, FILE_APPEND | LOCK_EX);
}

// ---------- Autenticacion por token ----------
function token_ok() {
    if (!empty($_SESSION['nexa_auth'])) return true;
    $given = '';
    if (!empty($_SERVER['HTTP_X_NEXA_TOKEN'])) $given = $_SERVER['HTTP_X_NEXA_TOKEN'];
    elseif (!empty($_REQUEST['token'])) $given = $_REQUEST['token'];
    else {
        $auth = '';
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) $auth = $_SERVER['HTTP_AUTHORIZATION'];
        elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) $auth = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        if (stripos($auth, 'Bearer ') === 0) $given = trim(substr($auth, 7));
    }
    if ($given !== '' && hash_equals(NEXA_TOKEN, $given)) return true;
    if ($given !== '') {
        $gf = __DIR__ . '\\peer-jobs\\guest-tokens.json';
        if (is_file($gf)) {
            $gs = json_decode((string)@file_get_contents($gf), true);
            if (is_array($gs)) {
                foreach ($gs as $g) {
                    if (isset($g['token']) && hash_equals((string)$g['token'], $given)) return true;
                }
            }
        }
    }
    return false;
}

$isApi = isset($_REQUEST['api']);

if (isset($_POST['login_token'])) {
    if (hash_equals(NEXA_TOKEN, (string)$_POST['login_token'])) {
        $_SESSION['nexa_auth'] = true;
        header('Location: index.php');
        exit;
    }
    $loginError = 'Token incorrecto.';
}
if (isset($_GET['logout'])) { $_SESSION = array(); session_destroy(); header('Location: index.php'); exit; }


// ---------- Presentacion entre dos Nexa Files (v2.8.0) ----------
// whoami / pair_request / pair_poll NO piden token: son la puerta
// de presentacion para vincular dos computadoras sin saber nada
// tecnico. La seguridad la dan: (1) Apache solo acepta redes
// privadas (.htaccess), (2) la aprobacion humana en la otra PC
// comparando el codigo de 6 digitos, (3) el token que se entrega
// es nuevo, exclusivo para esa computadora y revocable.
$pubAction = isset($_REQUEST['action']) ? (string)$_REQUEST['action'] : '';
if ($isApi && in_array($pubAction, array('whoami', 'pair_request', 'pair_poll'), true)) {
    header('Content-Type: application/json; charset=utf-8');
    if ($pubAction === 'whoami') {
        echo json_encode(array('ok' => true, 'app' => 'nexa-files', 'name' => php_uname('n'), 'version' => '2.9.0'));
        exit;
    }
    $pdir = __DIR__ . '\\peer-jobs';
    if (!is_dir($pdir)) @mkdir($pdir, 0777, true);
    $pf = $pdir . '\\pairings.json';
    $pairings = is_file($pf) ? json_decode((string)@file_get_contents($pf), true) : array();
    if (!is_array($pairings)) $pairings = array();
    $now = time();
    $pairings = array_values(array_filter($pairings, function($x) use ($now) { return isset($x['expires']) && $x['expires'] > $now - 3600; }));
    if ($pubAction === 'pair_request') {
        $name = isset($_POST['name']) ? trim((string)$_POST['name']) : '';
        if ($name === '') $name = 'Una computadora';
        $pending = 0;
        foreach ($pairings as $x) { if ($x['status'] === 'pending') $pending++; }
        if ($pending >= 3) { http_response_code(429); echo json_encode(array('ok' => false, 'error' => 'Hay demasiados pedidos esperando en la otra computadora.')); exit; }
        $id = bin2hex(random_bytes(16));
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $pairings[] = array('id' => $id, 'name' => $name, 'code' => $code, 'status' => 'pending', 'created' => $now, 'expires' => $now + 300, 'token' => null);
        @file_put_contents($pf, json_encode($pairings), LOCK_EX);
        echo json_encode(array('ok' => true, 'id' => $id, 'code' => $code));
        exit;
    }
    $id = isset($_REQUEST['id']) ? (string)$_REQUEST['id'] : '';
    foreach ($pairings as $i => $x) {
        if ($x['id'] === $id) {
            if ($x['status'] === 'approved' && !empty($x['token'])) {
                $tk = $x['token'];
                $pairings[$i]['token'] = null;
                $pairings[$i]['status'] = 'consumed';
                @file_put_contents($pf, json_encode($pairings), LOCK_EX);
                echo json_encode(array('ok' => true, 'status' => 'approved', 'token' => $tk));
                exit;
            }
            echo json_encode(array('ok' => true, 'status' => $x['status']));
            exit;
        }
    }
    http_response_code(404);
    echo json_encode(array('ok' => false, 'error' => 'Pedido no encontrado.'));
    exit;
}

if (!token_ok()) {
    if ($isApi) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => false, 'error' => 'Token invalido o ausente.'));
        exit;
    }
    ?>
    <!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Nexa Files - Acceso</title>
    <link rel="stylesheet" href="assets/phosphor/regular/style.css">
    <link rel="stylesheet" href="assets/phosphor/fill/style.css">
    <style>body{font-family:"Segoe UI",system-ui,Arial,sans-serif;background:radial-gradient(1000px 600px at 20% -10%,#1e293b,#0b1120 60%);color:#e5e7eb;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
    .box{background:rgba(17,24,39,.92);padding:36px;border-radius:16px;width:340px;border:1px solid #263449;box-shadow:0 24px 60px rgba(0,0,0,.5)}
    .logo{width:52px;height:52px;border-radius:14px;background:linear-gradient(135deg,#E8A33D,#b45309);display:flex;align-items:center;justify-content:center;font-size:28px;color:#111827;margin-bottom:14px}
    h2{margin:0 0 4px;font-size:22px}p{color:#94a3b8;font-size:14px}input{width:100%;padding:11px;margin:12px 0;border-radius:8px;border:1px solid #374151;background:#0b1120;color:#fff;box-sizing:border-box}
    input:focus{outline:2px solid #E8A33D;border-color:transparent}
    button{width:100%;padding:11px;border:0;border-radius:8px;background:#E8A33D;color:#111;font-weight:700;cursor:pointer;font-size:15px}button:hover{background:#f2b95c}.err{color:#f87171}</style></head>
    <body><form class="box" method="post"><div class="logo"><i class="ph-fill ph-folder-open"></i></div><h2>Nexa Files</h2>
    <p>Ingresa el token de acceso (esta en <code>config.php</code>).</p>
    <?php if (!empty($loginError)) echo '<p class="err">' . htmlspecialchars($loginError) . '</p>'; ?>
    <input type="password" name="login_token" placeholder="Token" autofocus>
    <button type="submit">Entrar</button></form></body></html>
    <?php
    exit;
}

// Sesion: ya autenticado, se suelta el bloqueo de sesion para que
// las peticiones largas (streaming, miniaturas, conversiones) no
// dejen cargando el resto de paginas del mismo navegador (v2.5.2).
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

// ---------- Salida API ----------
$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : 'list';
$path   = isset($_REQUEST['path']) ? norm_path($_REQUEST['path']) : '';

function api_out($data) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function api_err($msg, $code = 400) {
    http_response_code($code);
    api_out(array('ok' => false, 'error' => $msg));
}

// ---------- API / descargas ----------
if ($isApi || $action === 'download' || $action === 'view' || $action === 'media_stream' || $action === 'media_thumb') {
    switch ($action) {
        case 'drives': {
            $out = array();
            foreach (drives_list() as $d) {
                $out[] = array('root' => $d, 'free' => @disk_free_space($d), 'total' => @disk_total_space($d));
            }
            api_out(array('ok' => true, 'drives' => $out));
            break;
        }
        case 'discover': {
            // Busca otras computadoras con Nexa Files en las redes de esta PC.
            $ips = @gethostbynamel(gethostname());
            if (!is_array($ips)) $ips = array();
            $subnets = array();
            foreach ($ips as $ip) {
                if (!preg_match('/^(\d+)\.(\d+)\.(\d+)\.\d+$/', $ip, $m)) continue;
                $priv = ($m[1] === '192' && $m[2] === '168') || $m[1] === '10' || ($m[1] === '172' && intval($m[2]) >= 16 && intval($m[2]) <= 31);
                if ($priv) $subnets[$m[1] . '.' . $m[2] . '.' . $m[3]] = true;
            }
            $found = array();
            if (function_exists('curl_multi_init') && count($subnets)) {
                $targets = array();
                foreach (array_keys($subnets) as $sn) {
                    for ($i = 1; $i <= 254; $i++) $targets[] = $sn . '.' . $i;
                }
                $mh = curl_multi_init();
                $handles = array();
                $window = 40; $idx = 0; $total = count($targets);
                $addNext = function() use (&$idx, $total, $targets, $mh, &$handles) {
                    while ($idx < $total && count($handles) < 40) {
                        $ip = $targets[$idx++];
                        $ch = curl_init('http://' . $ip . '/nexa-files/index.php?api=1&action=whoami');
                        curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 500, CURLOPT_TIMEOUT_MS => 900));
                        curl_multi_add_handle($mh, $ch);
                        $handles[spl_object_id($ch)] = array($ch, $ip);
                    }
                };
                $addNext();
                while (count($handles)) {
                    curl_multi_exec($mh, $running);
                    curl_multi_select($mh, 0.2);
                    while ($info = curl_multi_info_read($mh)) {
                        $ch = $info['handle'];
                        $key = spl_object_id($ch);
                        $ip = $handles[$key][1];
                        $body = curl_multi_getcontent($ch);
                        $j = is_string($body) ? json_decode($body, true) : null;
                        if (is_array($j) && isset($j['app']) && $j['app'] === 'nexa-files' && !in_array($ip, $ips, true)) {
                            $found[] = array('name' => isset($j['name']) ? $j['name'] : $ip, 'url' => 'http://' . $ip . '/nexa-files/', 'version' => isset($j['version']) ? $j['version'] : '');
                        }
                        curl_multi_remove_handle($mh, $ch);
                        curl_close($ch);
                        unset($handles[$key]);
                    }
                    $addNext();
                }
                curl_multi_close($mh);
            }
            api_out(array('ok' => true, 'found' => $found, 'scanned' => count($subnets)));
            break;
        }
        case 'pair_start': {   // POST: url -> pide vinculo a la otra PC y devuelve el codigo
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $url = isset($_POST['url']) ? trim((string)$_POST['url']) : '';
            if (!preg_match('#^https?://#i', $url)) api_err('Direccion invalida.');
            $fakePeer = array('url' => $url, 'token' => '');
            list($okW, $who) = peer_api_get($fakePeer, array('action' => 'whoami'), 8);
            if (!$okW || !isset($who['app'])) api_err('Esa computadora no responde como Nexa Files.', 502);
            $base = rtrim($url, '/');
            if (!preg_match('/\.php$/i', $base)) $base .= '/index.php';
            $resp = null;
            if (function_exists('curl_init')) {
                $ch = curl_init($base . '?api=1&action=pair_request');
                curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 12, CURLOPT_POSTFIELDS => array('name' => php_uname('n'))));
                $body = curl_exec($ch);
                curl_close($ch);
                $resp = is_string($body) ? json_decode($body, true) : null;
            }
            if (!is_array($resp) || empty($resp['ok'])) api_err(isset($resp['error']) ? $resp['error'] : 'La otra computadora no acepto el pedido.', 502);
            $out = array('id' => $resp['id'], 'code' => $resp['code'], 'url' => $url, 'name' => isset($who['name']) ? $who['name'] : $url);
            @file_put_contents(pjobs_dir() . '\\pair-out.json', json_encode($out), LOCK_EX);
            log_action('pair_start', $out['name']);
            api_out(array('ok' => true, 'code' => $resp['code'], 'name' => $out['name']));
            break;
        }
        case 'pair_status': {   // consulta si la otra PC ya aprobo; si si, guarda el vinculo solo
            $f = pjobs_dir() . '\\pair-out.json';
            if (!is_file($f)) api_out(array('ok' => true, 'status' => 'none'));
            $out = json_decode((string)@file_get_contents($f), true);
            if (!is_array($out)) api_out(array('ok' => true, 'status' => 'none'));
            $fakePeer = array('url' => $out['url'], 'token' => '');
            $url = peer_api_url($fakePeer, array('action' => 'pair_poll', 'id' => $out['id']));
            $j = null;
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 12));
                $body = curl_exec($ch);
                curl_close($ch);
                $j = is_string($body) ? json_decode($body, true) : null;
            }
            if (!is_array($j) || empty($j['ok'])) api_out(array('ok' => true, 'status' => 'pending'));
            if ($j['status'] === 'approved' && !empty($j['token'])) {
                $peers = peers_load();
                $peers[] = array('id' => substr(md5(uniqid('', true) . $out['url']), 0, 12), 'name' => $out['name'], 'url' => $out['url'], 'token' => $j['token']);
                peers_save_all($peers);
                @unlink($f);
                log_action('pair_done', $out['name']);
                api_out(array('ok' => true, 'status' => 'ready', 'name' => $out['name']));
            }
            if ($j['status'] === 'rejected' || $j['status'] === 'consumed') {
                @unlink($f);
                api_out(array('ok' => true, 'status' => $j['status']));
            }
            api_out(array('ok' => true, 'status' => 'pending', 'code' => $out['code']));
            break;
        }
        case 'pair_pending': {   // pedidos que OTRAS pcs hicieron a ESTA
            $pf = pjobs_dir() . '\\pairings.json';
            $pairings = is_file($pf) ? json_decode((string)@file_get_contents($pf), true) : array();
            if (!is_array($pairings)) $pairings = array();
            $now = time();
            $out = array();
            foreach ($pairings as $x) {
                if ($x['status'] === 'pending' && $x['expires'] > $now) $out[] = array('id' => $x['id'], 'name' => $x['name'], 'code' => $x['code']);
            }
            api_out(array('ok' => true, 'pending' => $out));
            break;
        }
        case 'pair_decide': {   // POST: id, allow -> aprueba o rechaza un pedido entrante
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $id = isset($_POST['id']) ? (string)$_POST['id'] : '';
            $allow = !empty($_POST['allow']);
            $pf = pjobs_dir() . '\\pairings.json';
            $pairings = is_file($pf) ? json_decode((string)@file_get_contents($pf), true) : array();
            if (!is_array($pairings)) $pairings = array();
            $done = false;
            foreach ($pairings as $i => $x) {
                if ($x['id'] === $id && $x['status'] === 'pending') {
                    if ($allow) {
                        $tk = bin2hex(random_bytes(20));
                        $gf = pjobs_dir() . '\\guest-tokens.json';
                        $gs = is_file($gf) ? json_decode((string)@file_get_contents($gf), true) : array();
                        if (!is_array($gs)) $gs = array();
                        $gs[] = array('id' => substr(md5(uniqid('', true)), 0, 12), 'name' => $x['name'], 'token' => $tk, 'created' => date('Y-m-d H:i:s'));
                        @file_put_contents($gf, json_encode($gs), LOCK_EX);
                        $pairings[$i]['status'] = 'approved';
                        $pairings[$i]['token'] = $tk;
                    } else {
                        $pairings[$i]['status'] = 'rejected';
                    }
                    $done = true;
                }
            }
            if (!$done) api_err('Ese pedido ya no esta esperando.', 404);
            @file_put_contents($pf, json_encode($pairings), LOCK_EX);
            log_action('pair_decide', ($allow ? 'permitido ' : 'rechazado ') . $id);
            api_out(array('ok' => true));
            break;
        }
        case 'guests': {   // computadoras autorizadas a entrar a ESTA
            $gf = pjobs_dir() . '\\guest-tokens.json';
            $gs = is_file($gf) ? json_decode((string)@file_get_contents($gf), true) : array();
            if (!is_array($gs)) $gs = array();
            $out = array();
            foreach ($gs as $g) $out[] = array('id' => $g['id'], 'name' => $g['name'], 'created' => isset($g['created']) ? $g['created'] : '');
            api_out(array('ok' => true, 'guests' => $out));
            break;
        }
        case 'guest_revoke': {   // POST: id -> le quita el acceso a una computadora invitada
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $id = isset($_POST['id']) ? (string)$_POST['id'] : '';
            $gf = pjobs_dir() . '\\guest-tokens.json';
            $gs = is_file($gf) ? json_decode((string)@file_get_contents($gf), true) : array();
            if (!is_array($gs)) $gs = array();
            $gs = array_values(array_filter($gs, function($g) use ($id) { return $g['id'] !== $id; }));
            @file_put_contents($gf, json_encode($gs), LOCK_EX);
            api_out(array('ok' => true));
            break;
        }
        case 'my_link_code': {   // codigo de vinculo de ESTA pc (forma avanzada de conectar)
            $ips = @gethostbynamel(gethostname());
            $lan = '';
            if (is_array($ips)) foreach ($ips as $ip) { if (preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2\d|3[01])\.)/', $ip)) { $lan = $ip; break; } }
            if ($lan === '') api_err('Esta PC no tiene direccion de red local.');
            $data = array('name' => php_uname('n'), 'url' => 'http://' . $lan . '/nexa-files/', 'token' => NEXA_TOKEN);
            api_out(array('ok' => true, 'code' => base64_encode(json_encode($data)), 'url' => $data['url']));
            break;
        }
        case 'peer_save_code': {   // POST: code -> guarda el vinculo desde un codigo pegado
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $raw = isset($_POST['code']) ? trim((string)$_POST['code']) : '';
            $j = json_decode((string)@base64_decode($raw), true);
            if (!is_array($j) || empty($j['url']) || empty($j['token'])) api_err('Ese codigo no sirve. Copialo de nuevo desde la otra computadora.');
            $peers = peers_load();
            $peers[] = array('id' => substr(md5(uniqid('', true) . $j['url']), 0, 12), 'name' => isset($j['name']) && $j['name'] !== '' ? $j['name'] : 'Otra computadora', 'url' => $j['url'], 'token' => $j['token']);
            peers_save_all($peers);
            log_action('peer_save_code', $j['url']);
            api_out(array('ok' => true));
            break;
        }
        case 'peers': {
            $out = array();
            foreach (peers_load() as $p) $out[] = peer_public($p);
            api_out(array('ok' => true, 'peers' => $out));
            break;
        }
        case 'peer_save': {   // POST: name, url, token, id(opcional)
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $name = isset($_POST['name']) ? trim((string)$_POST['name']) : '';
            $url = isset($_POST['url']) ? trim((string)$_POST['url']) : '';
            $tk = isset($_POST['token']) ? trim((string)$_POST['token']) : '';
            $id = isset($_POST['id']) ? trim((string)$_POST['id']) : '';
            if ($name === '') api_err('Falta el nombre de la PC.');
            if (!preg_match('#^https?://#i', $url)) api_err('La direccion debe empezar con http:// o https://');
            $peers = peers_load();
            if ($id !== '') {
                $found = false;
                foreach ($peers as $i => $p) {
                    if ($p['id'] === $id) {
                        $peers[$i]['name'] = $name; $peers[$i]['url'] = $url;
                        if ($tk !== '') $peers[$i]['token'] = $tk;
                        $found = true;
                    }
                }
                if (!$found) api_err('PC vinculada no encontrada.', 404);
            } else {
                if ($tk === '') api_err('Falta el token de la otra PC.');
                $peers[] = array('id' => substr(md5(uniqid('', true) . $url), 0, 12), 'name' => $name, 'url' => $url, 'token' => $tk);
            }
            peers_save_all($peers);
            log_action('peer_save', $name . ' -> ' . $url);
            api_out(array('ok' => true));
            break;
        }
        case 'peer_delete': {   // POST: id
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $id = isset($_POST['id']) ? trim((string)$_POST['id']) : '';
            $peers = array();
            foreach (peers_load() as $p) { if ($p['id'] !== $id) $peers[] = $p; }
            peers_save_all($peers);
            log_action('peer_delete', $id);
            api_out(array('ok' => true));
            break;
        }
        case 'peer_ping': {   // GET: peer
            $peer = peer_find(isset($_REQUEST['peer']) ? (string)$_REQUEST['peer'] : '');
            if (!$peer) api_err('PC vinculada no encontrada.', 404);
            list($ok, $res) = peer_api_get($peer, array('action' => 'sysinfo'), 12);
            if (!$ok) api_err($res, 502);
            api_out(array('ok' => true, 'host' => isset($res['host']) ? $res['host'] : '', 'version' => isset($res['version']) ? $res['version'] : '', 'os' => isset($res['os']) ? $res['os'] : ''));
            break;
        }
        case 'peer_list': {   // GET: peer, path -> lista remota tal cual
            $peer = peer_find(isset($_REQUEST['peer']) ? (string)$_REQUEST['peer'] : '');
            if (!$peer) api_err('PC vinculada no encontrada.', 404);
            list($ok, $res) = peer_api_get($peer, array('action' => 'list', 'path' => $path));
            if (!$ok) api_err($res, 502);
            api_out($res);
            break;
        }
        case 'peer_enqueue': {   // POST: peer, dir(pull|push), items(JSON [{path,name,size}]), dest
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $peer = peer_find(isset($_POST['peer']) ? (string)$_POST['peer'] : '');
            if (!$peer) api_err('PC vinculada no encontrada.', 404);
            $dir = isset($_POST['dir']) ? strtolower(trim((string)$_POST['dir'])) : '';
            if ($dir !== 'pull' && $dir !== 'push') api_err('Direccion invalida.');
            $dest = isset($_POST['dest']) ? norm_path((string)$_POST['dest']) : '';
            $items = array();
            if (!empty($_POST['items'])) {
                $dec = json_decode((string)$_POST['items'], true);
                if (is_array($dec)) $items = $dec;
            }
            if (!count($items)) api_err('No elegiste archivos.');
            if ($dir === 'pull') {
                if ($dest === '' || !is_dir($dest)) api_err('La carpeta destino local no existe.', 404);
            } else {
                if ($dest === '') api_err('En la otra PC entra primero a una carpeta destino.');
            }
            $created = array(); $skipped = array();
            foreach ($items as $it) {
                if (!isset($it['path']) || !isset($it['name'])) { $skipped[] = $it; continue; }
                $srcPath = norm_path((string)$it['path']);
                $name = basename((string)$it['name']);
                if ($dir === 'push') {
                    if (!is_file($srcPath)) { $skipped[] = $it; continue; }
                    $size = @filesize($srcPath);
                    $target = $dest;
                } else {
                    $size = isset($it['size']) && is_numeric($it['size']) ? floatval($it['size']) : null;
                    $target = rtrim($dest, '\\') . '\\' . $name;
                    if (is_file($target)) $target = rtrim($dest, '\\') . '\\' . pathinfo($name, PATHINFO_FILENAME) . '_nexa-' . date('His') . ($name && strpos($name, '.') !== false ? '.' . pathinfo($name, PATHINFO_EXTENSION) : '');
                }
                $job = array(
                    'id' => substr(md5(uniqid('', true) . $srcPath . microtime(true)), 0, 12),
                    'peer' => $peer['id'], 'peer_name' => $peer['name'],
                    'dir' => $dir, 'src' => $srcPath, 'dest' => $target, 'name' => $name,
                    'size' => $size, 'done' => 0, 'progress' => 0,
                    'status' => 'queued',
                    'created' => date('Y-m-d H:i:s'), 'started' => null, 'finished' => null,
                    'error' => null,
                );
                pjob_save($job);
                $created[] = $job;
            }
            $worker = count($created) ? ensure_peer_worker() : false;
            log_action('peer_enqueue', count($created) . ' archivo(s) ' . $dir . ' con ' . $peer['name'] . ' worker=' . ($worker ? 'si' : 'no'));
            api_out(array('ok' => true, 'jobs' => $created, 'skipped' => $skipped, 'worker_started' => $worker));
            break;
        }
        case 'peer_jobs': {
            api_out(array('ok' => true, 'jobs' => pjob_list_all()));
            break;
        }
        case 'peer_job_cancel': {   // POST: id
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $id = isset($_POST['id']) ? (string)$_POST['id'] : '';
            $job = pjob_load($id);
            if (!$job) api_err('Trabajo no encontrado.', 404);
            if ($job['status'] === 'queued') {
                $job['status'] = 'cancelled'; $job['finished'] = date('Y-m-d H:i:s');
                pjob_save($job);
            } elseif ($job['status'] === 'running') {
                @file_put_contents(pjobs_dir() . '\\' . $id . '.cancel', '1');
            }
            api_out(array('ok' => true));
            break;
        }
        case 'peer_jobs_clear': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            foreach (pjob_list_all() as $j) {
                if (in_array($j['status'], array('done', 'error', 'cancelled'), true)) {
                    @unlink(pjobs_dir() . '\\' . $j['id'] . '.json');
                    @unlink(pjobs_dir() . '\\' . $j['id'] . '.cancel');
                }
            }
            api_out(array('ok' => true));
            break;
        }

        case 'sysinfo': {
            $drives = array();
            foreach (drives_list() as $d) $drives[] = array('root' => $d, 'free' => @disk_free_space($d), 'total' => @disk_total_space($d));
            api_out(array('ok' => true,
                'os' => php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')',
                'host' => php_uname('n'),
                'php' => PHP_VERSION,
                'server' => isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '',
                'user' => get_current_user(),
                'time' => date('Y-m-d H:i:s'),
                'version' => '2.9.0',
                'exec_enabled' => NEXA_ALLOW_EXEC,
                'media' => media_tools_info(),
                'everything' => array('es_exe' => is_file(__DIR__ . '/es.exe') ? (__DIR__ . '/es.exe') : (is_file('C:\\Program Files\\Everything\\es.exe') ? 'C:\\Program Files\\Everything\\es.exe' : null), 'fallback_nativo' => true),
                'drives' => $drives));
            break;
        }
        case 'list': {
            if ($path === '') {
                $out = array();
                foreach (drives_list() as $d) $out[] = array('name' => $d, 'path' => $d, 'type' => 'dir', 'size' => null, 'mtime' => null);
                api_out(array('ok' => true, 'path' => '', 'parent' => '', 'items' => $out));
            }
            if (!is_dir($path)) api_err('No es una carpeta: ' . $path, 404);
            $ext = isset($_REQUEST['ext']) ? strtolower(trim($_REQUEST['ext'], '.')) : '';
            $items = array();
            foreach (scandir($path) as $name) {
                if ($name === '.' || $name === '..') continue;
                $full = rtrim($path, '\\') . '\\' . $name;
                $isDir = is_dir($full);
                if (!$isDir && $ext !== '' && strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== $ext) continue;
                $items[] = array('name' => $name, 'path' => $full, 'type' => $isDir ? 'dir' : 'file',
                    'size' => $isDir ? null : @filesize($full), 'mtime' => @filemtime($full));
            }
            usort($items, function($a, $b){
                if ($a['type'] !== $b['type']) return $a['type'] === 'dir' ? -1 : 1;
                return strcasecmp($a['name'], $b['name']);
            });
            api_out(array('ok' => true, 'path' => $path, 'parent' => parent_path($path), 'items' => $items));
            break;
        }
        case 'read': {
            if (!is_file($path)) api_err('No es un archivo: ' . $path, 404);
            $size = filesize($path);
            if (is_text_file($path, $size)) {
                $content = file_get_contents($path);
                if (!mb_check_encoding($content, 'UTF-8')) $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
                log_action('read', $path);
                api_out(array('ok' => true, 'path' => $path, 'size' => $size, 'encoding' => 'utf-8', 'content' => $content));
            }
            if ($size > NEXA_MAX_TEXT) api_err('Binario o demasiado grande para leer (' . fmt_size($size) . '). Usa action=download.');
            log_action('read-b64', $path);
            api_out(array('ok' => true, 'path' => $path, 'size' => $size, 'encoding' => 'base64', 'content' => base64_encode(file_get_contents($path))));
            break;
        }
        case 'download': {
            if (!is_file($path)) { http_response_code(404); echo 'No encontrado'; exit; }
            log_action('download', $path);
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . basename($path) . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
        case 'view': {
            if (!is_file($path)) { http_response_code(404); echo 'No encontrado'; exit; }
            $mime = function_exists('mime_content_type') ? @mime_content_type($path) : 'application/octet-stream';
            if (!$mime) $mime = 'application/octet-stream';
            header('Content-Type: ' . $mime);
            header('Content-Disposition: inline; filename="' . basename($path) . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
        case 'write': {   // POST: path, content | content_b64, append=1
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $flags = !empty($_POST['append']) ? FILE_APPEND : 0;
            if (isset($_POST['content_b64'])) $data = base64_decode($_POST['content_b64']);
            else $data = isset($_POST['content']) ? $_POST['content'] : '';
            $dir = dirname($path);
            if (!is_dir($dir) && !@mkdir($dir, 0777, true)) api_err('No se pudo crear la carpeta: ' . $dir, 500);
            if (@file_put_contents($path, $data, $flags) === false) api_err('No se pudo escribir: ' . $path, 500);
            log_action('write', $path);
            api_out(array('ok' => true, 'path' => $path, 'size' => filesize($path)));
            break;
        }
        case 'mkdir': {
            if (@mkdir($path, 0777, true)) { log_action('mkdir', $path); api_out(array('ok' => true, 'path' => $path)); }
            api_err('No se pudo crear la carpeta: ' . $path, 500);
            break;
        }
        case 'copy': {   // POST: path (origen), to (destino)
            $to = norm_path(isset($_POST['to']) ? $_POST['to'] : '');
            if ($to === '' || !file_exists($path)) api_err('Origen o destino invalido.', 404);
            if (rcopy($path, $to)) { log_action('copy', $path . ' -> ' . $to); api_out(array('ok' => true, 'from' => $path, 'to' => $to)); }
            api_err('No se pudo copiar.', 500);
            break;
        }
        case 'rename': {   // POST: path, to
            $to = norm_path(isset($_POST['to']) ? $_POST['to'] : '');
            if ($to === '' || !file_exists($path)) api_err('Origen o destino invalido.', 404);
            $dir = dirname($to);
            if (!is_dir($dir)) @mkdir($dir, 0777, true);
            if (@rename($path, $to)) { log_action('rename', $path . ' -> ' . $to); api_out(array('ok' => true, 'from' => $path, 'to' => $to)); }
            api_err('No se pudo renombrar/mover.', 500);
            break;
        }
        case 'delete': {   // POST: path, confirm=1
            if (empty($_POST['confirm'])) api_err('Falta confirm=1. Borrar es irreversible.');
            if (!file_exists($path)) api_err('No existe: ' . $path, 404);
            $ok = is_dir($path) && !is_link($path) ? rrmdir($path) : @unlink($path);
            if ($ok) { log_action('delete', $path); api_out(array('ok' => true, 'deleted' => $path)); }
            api_err('No se pudo borrar: ' . $path, 500);
            break;
        }
        case 'trash': {   // POST: path -> mueve a la papelera de Nexa (reversible)
            if (!file_exists($path)) api_err('No existe: ' . $path, 404);
            if (!is_dir(NEXA_TRASH)) @mkdir(NEXA_TRASH, 0777, true);
            $dest = rtrim(NEXA_TRASH, '\\') . '\\' . date('Ymd-His') . '-' . basename($path);
            if (@rename($path, $dest) || rcopy($path, $dest)) {
                if (file_exists($path) && $dest !== $path) { is_dir($path) && !is_link($path) ? rrmdir($path) : @unlink($path); }
                log_action('trash', $path . ' -> ' . $dest);
                api_out(array('ok' => true, 'from' => $path, 'to' => $dest));
            }
            api_err('No se pudo mover a la papelera.', 500);
            break;
        }
        case 'zip': {   // POST: path (archivo o carpeta), to (ruta del .zip)
            if (!class_exists('ZipArchive')) api_err('La extension zip de PHP no esta disponible.', 500);
            $to = norm_path(isset($_POST['to']) ? $_POST['to'] : '');
            if ($to === '' || !file_exists($path)) api_err('Origen o destino invalido.', 404);
            $zip = new ZipArchive();
            if ($zip->open($to, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) api_err('No se pudo crear el zip.', 500);
            $base = basename($path);
            if (is_dir($path)) {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $f) {
                    $fp = $f->getPathname();
                    $local = $base . substr($fp, strlen($path));
                    if ($f->isDir()) $zip->addEmptyDir($local); else $zip->addFile($fp, $local);
                }
            } else {
                $zip->addFile($path, $base);
            }
            $zip->close();
            log_action('zip', $path . ' -> ' . $to);
            api_out(array('ok' => true, 'path' => $to, 'size' => @filesize($to)));
            break;
        }
        case 'unzip': {   // POST: path (.zip), to (carpeta destino)
            if (!class_exists('ZipArchive')) api_err('La extension zip de PHP no esta disponible.', 500);
            $to = norm_path(isset($_POST['to']) ? $_POST['to'] : '');
            if ($to === '' || !is_file($path)) api_err('Origen o destino invalido.', 404);
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) api_err('No se pudo abrir el zip.', 500);
            if (!is_dir($to)) @mkdir($to, 0777, true);
            $ok = $zip->extractTo($to);
            $zip->close();
            if ($ok) { log_action('unzip', $path . ' -> ' . $to); api_out(array('ok' => true, 'to' => $to)); }
            api_err('No se pudo descomprimir.', 500);
            break;
        }
        case 'search': {   // GET: path (raiz), q (texto en el nombre), limit
            $q = isset($_REQUEST['q']) ? (string)$_REQUEST['q'] : '';
            $limit = isset($_REQUEST['limit']) ? max(1, min(1000, intval($_REQUEST['limit']))) : 200;
            $root = $path === '' ? (count(drives_list()) ? drives_list()[0] : '') : $path;
            if ($q === '' || !is_dir($root)) api_err('Falta q o la raiz no es una carpeta.', 404);
            $results = array();
            try {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $f) {
                    if (stripos($f->getFilename(), $q) !== false) {
                        $fp = $f->getPathname();
                        $results[] = array('name' => $f->getFilename(), 'path' => $fp, 'type' => $f->isDir() ? 'dir' : 'file',
                            'size' => $f->isDir() ? null : $f->getSize(), 'mtime' => $f->getMTime());
                        if (count($results) >= $limit) break;
                    }
                }
            } catch (Exception $e) { /* carpetas sin permiso: se ignoran */ }
            log_action('search', $q . ' en ' . $root . ' (' . count($results) . ')');
            api_out(array('ok' => true, 'root' => $root, 'q' => $q, 'count' => count($results), 'results' => $results));
            break;
        }
        case 'hash': {
            if (!is_file($path)) api_err('No es un archivo: ' . $path, 404);
            api_out(array('ok' => true, 'path' => $path, 'size' => filesize($path),
                'md5' => @md5_file($path), 'sha256' => @hash_file('sha256', $path)));
            break;
        }
        case 'upload': {   // POST multipart: path (carpeta), file
            if (!is_dir($path)) api_err('Carpeta destino invalida: ' . $path, 404);
            if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) api_err('No llego el archivo.');
            $dest = rtrim($path, '\\') . '\\' . basename($_FILES['file']['name']);
            if (@move_uploaded_file($_FILES['file']['tmp_name'], $dest)) { log_action('upload', $dest); api_out(array('ok' => true, 'path' => $dest, 'size' => filesize($dest))); }
            api_err('No se pudo guardar el archivo.', 500);
            break;
        }
        case 'exec': {   // POST: cmd, cwd(opcional), timeout(seg, max 120)
            if (!NEXA_ALLOW_EXEC) api_err('La ejecucion de comandos esta desactivada (NEXA_ALLOW_EXEC).', 403);
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $cmd = isset($_POST['cmd']) ? trim((string)$_POST['cmd']) : '';
            if ($cmd === '') api_err('Falta el comando.');
            $cwd = isset($_POST['cwd']) && is_dir($_POST['cwd']) ? norm_path($_POST['cwd']) : __DIR__;
            $timeout = isset($_POST['timeout']) ? max(1, min(120, intval($_POST['timeout']))) : 30;
            $spec = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
            $proc = @proc_open('cmd /C ' . $cmd, $spec, $pipes, $cwd);
            if (!is_resource($proc)) api_err('No se pudo iniciar el proceso.', 500);
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $out = ''; $err = ''; $start = time(); $timedOut = false;
            while (true) {
                $out .= stream_get_contents($pipes[1]);
                $err .= stream_get_contents($pipes[2]);
                $status = proc_get_status($proc);
                if (!$status['running']) { $out .= stream_get_contents($pipes[1]); $err .= stream_get_contents($pipes[2]); break; }
                if (time() - $start > $timeout) { $timedOut = true; proc_terminate($proc, 9); break; }
                usleep(100000);
            }
            fclose($pipes[1]); fclose($pipes[2]);
            $exit = proc_close($proc);
            $fix = function($s){ return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252'); };
            log_action('exec', $cmd . ' (cwd ' . $cwd . ')');
            api_out(array('ok' => true, 'cmd' => $cmd, 'cwd' => $cwd, 'exit' => $timedOut ? null : $exit,
                'timeout' => $timedOut, 'stdout' => $fix($out), 'stderr' => $fix($err)));
            break;
        }
        case 'log': {   // GET: ultimas lineas del registro de acciones
            $file = __DIR__ . '\\nexa-files.log';
            if (!is_file($file)) api_out(array('ok' => true, 'lines' => array()));
            $lines = file($file, FILE_IGNORE_NEW_LINES);
            $n = isset($_REQUEST['n']) ? max(1, min(500, intval($_REQUEST['n']))) : 100;
            api_out(array('ok' => true, 'lines' => array_slice($lines, -$n)));
            break;
        }
        case 'esearch': {   // Busqueda GLOBAL via Everything (su indice, instantanea)
            if (!defined('NEXA_EVERYTHING_URL')) define('NEXA_EVERYTHING_URL', '');
            if (!defined('NEXA_EV_USER')) define('NEXA_EV_USER', '');
            if (!defined('NEXA_EV_PASS')) define('NEXA_EV_PASS', '');
            $q = isset($_REQUEST['q']) ? (string)$_REQUEST['q'] : '';
            if ($q === '') api_err('Falta q.');
            $count = isset($_REQUEST['count']) ? max(1, min(500, intval($_REQUEST['count']))) : 100;
            // v2.3.2: primero es.exe (la CLI oficial de Everything):
            // resultados exactos a nivel de archivo, sin leer HTML.
            if (!defined('NEXA_ES_EXE')) define('NEXA_ES_EXE', '');
            if (defined('NEXA_ALLOW_EXEC') && NEXA_ALLOW_EXEC) {
                $esCandidates = array();
                if (NEXA_ES_EXE !== '') $esCandidates[] = NEXA_ES_EXE;
                $esCandidates[] = __DIR__ . '/es.exe';
                $esCandidates[] = 'C:\\Program Files\\Everything\\es.exe';
                $esCandidates[] = 'C:\\Program Files (x86)\\Everything\\es.exe';
                $esExe = null;
                foreach ($esCandidates as $cand) { if (is_file($cand)) { $esExe = $cand; break; } }
                if ($esExe !== null && function_exists('proc_open')) {
                    $desc = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
                    $proc = @proc_open(array($esExe, '-n', (string)$count, $q), $desc, $pipes);
                    if (is_resource($proc)) {
                        fclose($pipes[0]);
                        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
                        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
                        proc_close($proc);
                        // v2.6.1: si es.exe esta pero Everything no
                        // esta corriendo, es.exe escribe "Error 8..."
                        // en stderr y no devuelve nada: NO es un
                        // resultado vacio valido, se sigue al respaldo.
                        if (trim((string)$stdout) === '' && stripos((string)$stderr, 'error') !== false) {
                            $esExe = null;
                        } else {
                        $results = array();
                        foreach (preg_split('/\r\n|\r|\n/', (string)$stdout) as $line) {
                            $p = norm_path(trim($line));
                            if (!preg_match('/^[A-Za-z]:\\\\/', $p)) continue;
                            if (isset($results[$p])) continue;
                            $results[$p] = array('name' => basename($p), 'path' => $p,
                                'type' => is_dir($p) ? 'dir' : 'file',
                                'size' => is_file($p) ? @filesize($p) : null,
                                'mtime' => @filemtime($p));
                        }
                        $results = array_values($results);
                        log_action('esearch', $q . ' [es.exe] (' . count($results) . ' exactos)');
                        api_out(array('ok' => true, 'source' => 'everything-es', 'q' => $q,
                            'total' => count($results) >= $count ? null : count($results),
                            'count' => count($results), 'results' => $results));
                        }
                    }
                }
            }
            $bases = array();
            if (NEXA_EVERYTHING_URL !== '') $bases[] = rtrim(NEXA_EVERYTHING_URL, '/');
            $bases[] = 'http://127.0.0.1:70';
            // (v2.6.1: sin IP fija de ninguna LAN: solo esta PC.)
            $bases = array_unique($bases);
            $html = null; $usedBase = null; $lastErr = '';
            foreach ($bases as $base) {
                $url = $base . '/?search=' . urlencode($q) . '&count=' . $count;
                $headers = '';
                if (NEXA_EV_USER !== '') $headers = 'Authorization: Basic ' . base64_encode(NEXA_EV_USER . ':' . NEXA_EV_PASS) . "\r\n";
                $ctx = stream_context_create(array('http' => array('method' => 'GET', 'timeout' => 8, 'header' => $headers, 'ignore_errors' => true)));
                $resp = @file_get_contents($url, false, $ctx);
                if ($resp !== false && stripos($resp, 'Everything') !== false) { $html = $resp; $usedBase = $base; break; }
                $lastErr = 'sin respuesta util desde ' . $base;
            }
            if ($html === null) {
                // v2.6.1: sin Everything NO se rompe la busqueda:
                // respaldo nativo recorriendo las unidades (mas
                // lento, con tope de tiempo). Everything queda como
                // acelerador opcional, no como requisito.
                @set_time_limit(0);
                $results = array(); $deadline = time() + 25; $scanned = 0;
                foreach (drives_list() as $drv) {
                    if (time() > $deadline || count($results) >= $count) break;
                    try {
                        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($drv, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                        foreach ($it as $f) {
                            $scanned++;
                            if (($scanned % 1500) === 0 && time() > $deadline) break;
                            if (stripos($f->getFilename(), $q) !== false) {
                                $p = norm_path($f->getPathname());
                                $results[$p] = array('name' => $f->getFilename(), 'path' => $p,
                                    'type' => $f->isDir() ? 'dir' : 'file',
                                    'size' => $f->isFile() ? $f->getSize() : null,
                                    'mtime' => $f->getMTime());
                                if (count($results) >= $count) break;
                            }
                        }
                    } catch (Exception $e) { }
                }
                $results = array_values($results);
                log_action('esearch', $q . ' [nativo] (' . count($results) . ')');
                api_out(array('ok' => true, 'source' => 'nativo', 'q' => $q,
                    'total' => null, 'count' => count($results), 'results' => $results,
                    'note' => 'Everything no esta instalado o no responde: se uso la busqueda compatible (mas lenta, hasta 25 s por unidad). Para busqueda instantanea instala Everything gratis de voidtools.com y deja que indexe.'));
            }
            $total = null;
            if (preg_match('/de\s+([\d\.\,]+)\s+resultados/i', $html, $m)) $total = intval(str_replace(array('.', ','), '', $m[1]));
            elseif (preg_match('/of\s+([\d,\.]+)\s+results/i', $html, $m)) $total = intval(str_replace(array('.', ','), '', $m[1]));
            $results = array();
            $addPath = function ($p) use (&$results) {
                $p = norm_path(trim($p));
                if (!preg_match('/^[A-Za-z]:\\\\/', $p)) return;
                if (isset($results[$p])) return;
                $results[$p] = array('name' => basename($p), 'path' => $p,
                    'type' => is_dir($p) ? 'dir' : 'file',
                    'size' => is_file($p) ? @filesize($p) : null,
                    'mtime' => @filemtime($p));
            };
            // Estrategia 1: enlaces <a href="..."> con rutas de Windows.
            if (preg_match_all('/<a[^>]+href="([^"]+)"[^>]*>([^<]*)<\/a>/i', $html, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $a) {
                    $href = $a[1];
                    // Quitar esquema y host si el enlace es absoluto.
                    $href = preg_replace('#^https?://[^/]+#i', '', $href);
                    $addPath(urldecode(urldecode(ltrim($href, '/'))));
                    // Si el texto del enlace es una ruta completa, tambien vale.
                    if (preg_match('/^[A-Za-z]:\\\\/', $a[2])) $addPath($a[2]);
                }
            }
            // Estrategia 2: rutas escritas en el texto (complementa si
            // la 1 no alcanzo el total que Everything anuncia).
            if (count($results) === 0 || ($total !== null && count($results) < $total)) {
                $plain = urldecode(html_entity_decode($html, ENT_QUOTES, 'UTF-8'));
                if (preg_match_all('#[A-Za-z]:\\\\[^\s"\'<>|]+#', $plain, $pm)) {
                    foreach ($pm[0] as $p) {
                        $p = rtrim($p, '.,;');
                        if (is_dir($p) || is_file($p)) $addPath($p);
                    }
                }
            }
            // Si lo leido no alcanza el total, guardar la pagina cruda.
            if (count($results) === 0 || ($total !== null && count($results) < $total)) {
                @file_put_contents(__DIR__ . '/esearch-debug.html', $html);
            }
            $results = array_values($results);
            log_action('esearch', $q . ' (' . count($results) . ' visibles, total ' . ($total === null ? '?' : $total) . ')');
            api_out(array('ok' => true, 'source' => 'everything', 'base' => $usedBase, 'q' => $q,
                'total' => $total, 'count' => count($results), 'results' => $results));
            break;
        }
        case 'media_tools': {
            api_out(array_merge(array('ok' => true), media_tools_info()));
            break;
        }
        case 'media_info': {
            if (!is_file($path)) api_err('No es un archivo: ' . $path, 404);
            if (!is_media_file($path)) api_err('No es un archivo multimedia reconocido.');
            $probe = media_probe($path);
            if ($probe === null) api_err('ffprobe no esta disponible o no pudo leer el archivo. Revisa action=media_tools.', 500);
            $fmt = isset($probe['format']) ? $probe['format'] : array();
            log_action('media_info', $path);
            api_out(array('ok' => true, 'path' => $path, 'kind' => media_kind($path),
                'size' => @filesize($path), 'format' => $fmt,
                'streams' => isset($probe['streams']) ? $probe['streams'] : array(),
                'tools' => media_tools_info()));
            break;
        }
        case 'media_stream': {
            if (!is_file($path)) { http_response_code(404); echo 'No encontrado'; exit; }
            $size = filesize($path);
            $start = 0; $end = $size - 1; $status = 200;
            if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
                if ($m[1] !== '') $start = intval($m[1]);
                if ($m[2] !== '') $end = intval($m[2]);
                if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
                if ($end >= $size) $end = $size - 1;
                $status = 206;
            }
            http_response_code($status);
            header('Content-Type: ' . media_mime($path));
            header('Accept-Ranges: bytes');
            header('Content-Length: ' . ($end - $start + 1));
            if ($status === 206) header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
            header('Content-Disposition: inline; filename="' . basename($path) . '"');
            $fh = fopen($path, 'rb');
            if ($fh) {
                fseek($fh, $start);
                $left = $end - $start + 1;
                while ($left > 0 && !feof($fh)) {
                    $chunk = fread($fh, min(8192, $left));
                    if ($chunk === false) break;
                    echo $chunk; flush();
                    $left -= strlen($chunk);
                }
                fclose($fh);
            }
            exit;
        }
        case 'media_thumb': {
            if (!is_file($path) || !is_media_file($path)) { http_response_code(404); echo 'No encontrado'; exit; }
            $t = isset($_REQUEST['t']) ? floatval($_REQUEST['t']) : 2;
            $kind = media_kind($path);
            $thumb = media_thumb_file($path, $t, $kind);
            if ($thumb === null) { http_response_code(500); echo 'No se pudo generar la miniatura (ffmpeg).'; exit; }
            header('Content-Type: ' . ($kind === 'audio' ? 'image/png' : 'image/jpeg'));
            header('Content-Length: ' . filesize($thumb));
            header('Cache-Control: private, max-age=3600');
            readfile($thumb);
            exit;
        }
        case 'media_convert': {   // POST: path, preset, to(opcional), start, duration
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            if (!is_file($path)) api_err('No es un archivo: ' . $path, 404);
            if (!is_media_file($path)) api_err('No es un archivo multimedia reconocido.');
            $ff = find_tool('ffmpeg');
            if (!$ff) api_err('ffmpeg no encontrado en esta PC. Revisa action=media_tools.', 500);
            $preset = isset($_POST['preset']) ? strtolower(trim((string)$_POST['preset'])) : 'mp4';
            $presets = array(
                'mp4'     => array('ext' => 'mp4',  'args' => array('-c:v','libx264','-preset','veryfast','-crf','23','-pix_fmt','yuv420p','-c:a','aac','-b:a','160k','-movflags','+faststart')),
                'mp4_720' => array('ext' => 'mp4',  'args' => array('-vf','scale=w=1280:h=720:force_original_aspect_ratio=decrease','-c:v','libx264','-preset','veryfast','-crf','23','-pix_fmt','yuv420p','-c:a','aac','-b:a','160k','-movflags','+faststart')),
                'webm'    => array('ext' => 'webm', 'args' => array('-c:v','libvpx-vp9','-b:v','0','-crf','30','-pix_fmt','yuv420p','-deadline','good','-cpu-used','2','-c:a','libopus','-b:a','128k')),
                'gif'     => array('ext' => 'gif',  'args' => array('-vf','fps=12,scale=480:-2:flags=lanczos','-loop','0')),
                'mp3'     => array('ext' => 'mp3',  'args' => array('-vn','-c:a','libmp3lame','-b:a','192k')),
                'm4a'     => array('ext' => 'm4a',  'args' => array('-vn','-c:a','aac','-b:a','192k')),
                'wav'     => array('ext' => 'wav',  'args' => array('-vn','-c:a','pcm_s16le')),
                'ogg'     => array('ext' => 'ogg',  'args' => array('-vn','-c:a','libvorbis','-q:a','5')),
            );
            if (!isset($presets[$preset])) api_err('Preset desconocido: ' . $preset . '. Opciones: ' . implode(', ', array_keys($presets)));
            $cfg = $presets[$preset];
            $to = isset($_POST['to']) ? norm_path($_POST['to']) : '';
            if ($to === '') {
                $base = pathinfo($path, PATHINFO_FILENAME);
                $dir = dirname($path);
                $to = $dir . '\\' . $base . '_nexa.' . $cfg['ext'];
                if (is_file($to)) $to = $dir . '\\' . $base . '_nexa-' . date('His') . '.' . $cfg['ext'];
            }
            $args = array($ff, '-nostdin', '-y');
            $start = isset($_POST['start']) ? trim((string)$_POST['start']) : '';
            if ($start !== '' && is_numeric($start) && floatval($start) > 0) { $args[] = '-ss'; $args[] = $start; }
            $args[] = '-i'; $args[] = $path;
            $dur = isset($_POST['duration']) ? trim((string)$_POST['duration']) : '';
            if ($dur !== '' && is_numeric($dur) && floatval($dur) > 0) { $args[] = '-t'; $args[] = $dur; }
            $args = array_merge($args, $cfg['args']);
            $args[] = $to;
            @set_time_limit(0);
            $errTxt = '';
            $code = run_ffmpeg_fileio($args, 1800, $errTxt);
            $r = array($code, '', $errTxt);
            $tail = trim(substr((string)$r[2], -3000));
            if ($r[0] === 0 && is_file($to) && filesize($to) > 0) {
                log_action('media_convert', $path . ' -> ' . $to . ' [' . $preset . ']');
                api_out(array('ok' => true, 'path' => $path, 'preset' => $preset, 'output' => $to,
                    'size' => filesize($to), 'log_tail' => $tail));
            }
            if (is_file($to) && filesize($to) === 0) @unlink($to);
            api_err('ffmpeg fallo (exit ' . var_export($r[0], true) . '). ' . $tail, 500);
            break;
        }
        case 'media_enqueue': {   // POST: path | paths(JSON), preset, start, duration
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            if (!find_tool('ffmpeg')) api_err('ffmpeg no encontrado en esta PC.', 500);
            $preset = isset($_POST['preset']) ? strtolower(trim((string)$_POST['preset'])) : 'mp4';
            $valid = array('mp4','mp4_720','webm','gif','mp3','m4a','wav','ogg');
            if (!in_array($preset, $valid, true)) api_err('Preset desconocido: ' . $preset);
            $paths = array();
            if (!empty($_POST['paths'])) {
                $dec = json_decode((string)$_POST['paths'], true);
                if (is_array($dec)) foreach ($dec as $p) $paths[] = norm_path($p);
            }
            if ($path !== '') $paths[] = $path;
            $paths = array_values(array_unique(array_filter($paths)));
            if (!count($paths)) api_err('Falta path o paths.');
            $start = isset($_POST['start']) && is_numeric($_POST['start']) ? floatval($_POST['start']) : null;
            $dur = isset($_POST['duration']) && is_numeric($_POST['duration']) ? floatval($_POST['duration']) : null;
            $created = array(); $skipped = array();
            foreach ($paths as $p) {
                if (!is_file($p) || !is_media_file($p)) { $skipped[] = $p; continue; }
                $probe = media_probe($p);
                $total = ($probe && isset($probe['format']['duration'])) ? floatval($probe['format']['duration']) : 0;
                $job = array(
                    'id' => substr(md5(uniqid('', true) . $p . microtime(true)), 0, 12),
                    'input' => $p, 'preset' => $preset,
                    'output' => job_output_for($p, $preset),
                    'start' => $start, 'duration' => $dur,
                    'total_sec' => $total, 'out_sec' => 0,
                    'size' => @filesize($p), 'out_size' => null,
                    'status' => 'queued', 'progress' => 0,
                    'created' => date('Y-m-d H:i:s'), 'started' => null, 'finished' => null,
                    'pid' => null, 'error' => null,
                );
                job_save($job);
                $created[] = $job;
            }
            if (!count($created)) api_err('Ningun archivo valido para convertir (¿son video/audio?).');
            $worker = ensure_worker();
            log_action('media_enqueue', count($created) . ' trabajo(s) [' . $preset . '] worker=' . ($worker ? 'si' : 'no'));
            api_out(array('ok' => true, 'jobs' => $created, 'skipped' => $skipped, 'worker_started' => $worker));
            break;
        }
        case 'media_jobs': {
            api_out(array('ok' => true, 'jobs' => job_list_all(), 'tools' => media_tools_info()));
            break;
        }
        case 'media_job_cancel': {   // POST: id
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $id = isset($_POST['id']) ? (string)$_POST['id'] : '';
            $job = job_load($id);
            if ($job === null) api_err('Trabajo no encontrado.', 404);
            if ($job['status'] === 'queued') {
                $job['status'] = 'cancelled'; $job['finished'] = date('Y-m-d H:i:s');
                job_save($job);
                log_action('media_job_cancel', $id . ' (en cola)');
                api_out(array('ok' => true, 'job' => $job));
            }
            if ($job['status'] === 'running') {
                @file_put_contents(jobs_dir() . '\\' . $id . '.cancel', '1');
                if (!empty($job['pid'])) {
                    $r = run_proc_args(array('taskkill', '/PID', (string)intval($job['pid']), '/T', '/F'), 15);
                }
                log_action('media_job_cancel', $id . ' (en curso)');
                api_out(array('ok' => true, 'job' => $job, 'cancelling' => true));
            }
            api_err('Ese trabajo ya termino (' . $job['status'] . ').');
            break;
        }
        case 'media_job_remove': {   // POST: id
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $id = isset($_POST['id']) ? (string)$_POST['id'] : '';
            $job = job_load($id);
            if ($job === null) api_err('Trabajo no encontrado.', 404);
            if ($job['status'] === 'running' || $job['status'] === 'queued') api_err('Cancela el trabajo antes de quitarlo.');
            $d = jobs_dir();
            @unlink($d . '\\' . $id . '.json'); @unlink($d . '\\' . $id . '.log'); @unlink($d . '\\' . $id . '.claim');
            log_action('media_job_remove', $id);
            api_out(array('ok' => true));
            break;
        }
        case 'media_jobs_clear': {   // POST: quita terminados (done/error/cancelled)
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $n = 0;
            foreach (job_list_all() as $j) {
                if (in_array($j['status'], array('done', 'error', 'cancelled'), true)) {
                    $d = jobs_dir();
                    @unlink($d . '\\' . $j['id'] . '.json'); @unlink($d . '\\' . $j['id'] . '.log'); @unlink($d . '\\' . $j['id'] . '.claim');
                    $n++;
                }
            }
            log_action('media_jobs_clear', $n . ' trabajo(s)');
            api_out(array('ok' => true, 'removed' => $n));
            break;
        }
        case 'media_job_log': {   // GET: id -> cola del registro ffmpeg
            $id = isset($_REQUEST['id']) ? (string)$_REQUEST['id'] : '';
            if (job_load($id) === null) api_err('Trabajo no encontrado.', 404);
            $f = jobs_dir() . '\\' . $id . '.log';
            $txt = is_file($f) ? (string)@file_get_contents($f) : '';
            api_out(array('ok' => true, 'id' => $id, 'log' => substr($txt, -4000)));
            break;
        }
        case 'media_frame': {   // POST: path, t(segundos) -> guarda un .jpg junto al archivo
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            if (!is_file($path) || media_kind($path) !== 'video') api_err('Solo para archivos de video.');
            $ff = find_tool('ffmpeg');
            if (!$ff) api_err('ffmpeg no encontrado en esta PC.', 500);
            $t = isset($_POST['t']) ? floatval($_POST['t']) : 2;
            $to = dirname($path) . '\\' . pathinfo($path, PATHINFO_FILENAME) . '_frame-' . str_replace('.', '_', (string)$t) . 's.jpg';
            $errTxt = '';
            $code = run_ffmpeg_fileio(array($ff, '-nostdin', '-y', '-ss', (string)$t, '-i', $path, '-frames:v', '1', '-q:v', '2', $to), 60, $errTxt);
            if ($code === 0 && is_file($to) && filesize($to) > 0) {
                log_action('media_frame', $path . ' @' . $t . 's -> ' . $to);
                api_out(array('ok' => true, 'output' => $to, 'size' => filesize($to)));
            }
            api_err('No se pudo capturar el fotograma. ' . trim(substr((string)$errTxt, -800)), 500);
            break;
        }
        case 'img_info': {   // GET: path -> datos de una imagen (sin ffmpeg)
            if (!is_file($path)) api_err('El archivo no existe.');
            $gi = @getimagesize($path);
            if ($gi === false) api_err('No es una imagen valida.');
            api_out(array('ok' => true, 'path' => $path, 'w' => $gi[0], 'h' => $gi[1], 'size' => filesize($path)));
            break;
        }
        case 'img_compress': {   // POST: paths(JSON) | path, format, quality, maxwidth -> comprime imagenes (lote)
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') api_err('Usa POST.');
            $ff = find_tool('ffmpeg');
            if (!$ff) api_err('ffmpeg no encontrado en esta PC.', 500);
            $paths = array();
            if (isset($_POST['paths'])) { $dec = json_decode((string)$_POST['paths'], true); if (is_array($dec)) $paths = $dec; }
            if (isset($_POST['path']) && is_string($_POST['path']) && $_POST['path'] !== '') $paths[] = $_POST['path'];
            if (!$paths) api_err('Falta la lista de imagenes (paths).');
            if (count($paths) > 60) api_err('Demasiadas imagenes de una vez (maximo 60).');
            $format = isset($_POST['format']) ? strtolower(trim((string)$_POST['format'])) : 'webp';
            if (!in_array($format, array('webp', 'jpg', 'png'), true)) $format = 'webp';
            $quality = isset($_POST['quality']) ? intval($_POST['quality']) : 65;
            $quality = max(5, min(100, $quality));
            $maxw = isset($_POST['maxwidth']) ? intval($_POST['maxwidth']) : 0;
            if ($maxw < 0) $maxw = 0;
            @set_time_limit(0);
            $results = array();
            foreach ($paths as $p) {
                $p = norm_path((string)$p);
                $row = array('input' => $p, 'ok' => false);
                if (!is_file($p)) { $row['error'] = 'No existe.'; $results[] = $row; continue; }
                $gi = @getimagesize($p);
                if ($gi === false) { $row['error'] = 'No es una imagen valida.'; $results[] = $row; continue; }
                $row['w'] = $gi[0]; $row['h'] = $gi[1]; $row['size_in'] = filesize($p);
                $to = dirname($p) . '\\' . pathinfo($p, PATHINFO_FILENAME) . '_opt.' . $format;
                if (is_file($to)) $to = dirname($p) . '\\' . pathinfo($p, PATHINFO_FILENAME) . '_opt-' . date('His') . '.' . $format;
                $args = array($ff, '-nostdin', '-y', '-i', $p);
                if ($maxw > 0 && $gi[0] > $maxw) { $args[] = '-vf'; $args[] = 'scale=' . $maxw . ':-2'; }
                $args[] = '-frames:v'; $args[] = '1';
                if ($format === 'jpg') {
                    $qv = (int)round(31 - ($quality / 100) * 29);
                    $args[] = '-q:v'; $args[] = (string)max(2, min(31, $qv));
                } elseif ($format === 'webp') {
                    $args[] = '-c:v'; $args[] = 'libwebp'; $args[] = '-quality'; $args[] = (string)$quality;
                } else {
                    $args[] = '-compression_level'; $args[] = '100';
                }
                $args[] = $to;
                $errTxt = '';
                $code = run_ffmpeg_fileio($args, 120, $errTxt);
                if ($code === 0 && is_file($to) && filesize($to) > 0) {
                    $go = @getimagesize($to);
                    $row['ok'] = true; $row['output'] = $to; $row['size_out'] = filesize($to);
                    $row['w_out'] = $go ? $go[0] : null; $row['h_out'] = $go ? $go[1] : null;
                    $row['saving'] = $row['size_in'] > 0 ? round((1 - $row['size_out'] / $row['size_in']) * 100, 1) : 0;
                } else {
                    if (is_file($to) && filesize($to) === 0) @unlink($to);
                    $row['error'] = 'FFmpeg no pudo comprimirla. ' . trim(substr((string)$errTxt, -300));
                }
                $results[] = $row;
            }
            log_action('img_compress', count($results) . ' imagen(es) a ' . $format . ' q=' . $quality . ($maxw > 0 ? ' maxw=' . $maxw : ''));
            api_out(array('ok' => true, 'format' => $format, 'quality' => $quality, 'maxwidth' => $maxw, 'results' => $results));
            break;
        }
        default:
            api_err('Accion desconocida: ' . $action);
    }
}

// ---------- Interfaz web ----------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function icon($name, $fill = false) { return '<i class="' . ($fill ? 'ph-fill' : 'ph') . ' ph-' . $name . '"></i>'; }
function url_for($params) { return 'index.php?' . http_build_query($params); }
function page_head($title) {
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h($title) . '</title>'
    . '<link rel="stylesheet" href="assets/phosphor/regular/style.css">'
    . '<link rel="stylesheet" href="assets/phosphor/fill/style.css">'
    . '<link rel="stylesheet" href="assets/phosphor/bold/style.css">'
    . '<style>
    :root{--bg:#0b1120;--panel:#111827;--panel2:#1f2937;--line:#263449;--txt:#e5e7eb;--mut:#94a3b8;--acc:#E8A33D;--acc2:#f2b95c;--red:#ef4444;--ok:#34d399;--radius:12px}
    *{box-sizing:border-box}
    body{font-family:"Segoe UI",system-ui,Arial,sans-serif;margin:0;background:radial-gradient(1100px 500px at 15% -10%,#16233c,var(--bg) 55%);color:var(--txt);min-height:100vh}
    main,.wrap{max-width:1180px;margin:0 auto;padding:18px 20px 40px}
    a{color:var(--acc2);text-decoration:none}a:hover{text-decoration:underline}
    .ph,.ph-fill,.ph-bold{vertical-align:-2px}
    header.top{position:sticky;top:0;z-index:40;background:rgba(11,17,32,.88);backdrop-filter:blur(10px);border-bottom:1px solid var(--line)}
    header.top .in{max-width:1180px;margin:0 auto;padding:12px 20px;display:flex;align-items:center;gap:14px;flex-wrap:wrap}
    .brand{display:flex;align-items:center;gap:11px;font-weight:800;font-size:19px;color:var(--txt)}
    .brand:hover{text-decoration:none}
    .brand .logo{width:38px;height:38px;border-radius:11px;background:linear-gradient(135deg,var(--acc),#b45309);display:flex;align-items:center;justify-content:center;font-size:21px;color:#111827;box-shadow:0 6px 18px rgba(232,163,61,.35)}
    .brand .ver{font-size:11px;font-weight:700;color:#111827;background:var(--acc);border-radius:999px;padding:2px 8px;letter-spacing:.4px}
    nav.main{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto}
    nav.main a{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;border:1px solid var(--line);background:var(--panel);color:var(--txt);font-size:13.5px;font-weight:600}
    nav.main a:hover{border-color:var(--acc);color:var(--acc2);text-decoration:none}
    .drives{display:flex;gap:6px;flex-wrap:wrap;max-width:1180px;margin:0 auto;padding:10px 20px 0}
    .chip{display:inline-flex;align-items:center;gap:6px;background:var(--panel);border:1px solid var(--line);border-radius:999px;padding:6px 13px;color:var(--txt);font-size:13.5px;font-weight:600}
    .chip:hover{border-color:var(--acc);color:var(--acc2);text-decoration:none}
    .pill{display:inline-flex;align-items:center;gap:5px;background:#2b2110;border:1px solid #57451c;color:var(--acc2);border-radius:999px;padding:2px 9px;font-size:12px;font-weight:700}
    .bar{background:linear-gradient(180deg,rgba(31,41,55,.55),rgba(17,24,39,.9));background-color:var(--panel);border:1px solid var(--line);border-radius:var(--radius);padding:16px 18px;margin:16px 0;box-shadow:0 10px 30px rgba(0,0,0,.25)}
    .bar>strong{font-size:15.5px}
    table{border-collapse:separate;border-spacing:0;width:100%;background:var(--panel);border:1px solid var(--line);border-radius:var(--radius);overflow:hidden}
    td,th{border-bottom:1px solid #1c2940;padding:9px 11px;text-align:left;font-size:14px;vertical-align:middle}
    th{background:#0e1626;color:var(--mut);font-size:12px;text-transform:uppercase;letter-spacing:.6px}
    tr:last-child td{border-bottom:0}
    tbody tr:hover td,table tr:hover td{background:rgba(232,163,61,.045)}
    .fname{display:flex;align-items:center;gap:9px;font-weight:600}
    .fname .fic{font-size:21px;color:var(--acc);flex:none}
    .fname .fic.img{color:#38bdf8}.fname .fic.vid{color:#f472b6}.fname .fic.aud{color:#a78bfa}.fname .fic.zip{color:#fbbf24}.fname .fic.code{color:#34d399}.fname .fic.doc{color:#93c5fd}
    .acts{display:flex;gap:5px;flex-wrap:wrap}
    .act{display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:8px;border:1px solid var(--line);background:var(--panel2);color:var(--txt);font-size:12.5px;font-weight:600;white-space:nowrap}
    .act:hover{border-color:var(--acc);color:var(--acc2);text-decoration:none}
    .act.media{border-color:#57451c;background:#2b2110;color:var(--acc2)}
    input[type=text],input[type=password],textarea,select{background:#0b1120;color:var(--txt);border:1px solid #374151;border-radius:8px;padding:9px 11px;font-size:14px}
    input[type=text]:focus,textarea:focus,select:focus{outline:2px solid var(--acc);border-color:transparent}
    input[type=text]{min-width:280px}textarea{width:100%;height:55vh;font-family:Consolas,monospace}
    input[type=file]{color:var(--mut)}
    input[type=checkbox]{width:16px;height:16px;accent-color:var(--acc)}
    button{background:var(--acc);color:#111;border:0;border-radius:8px;padding:9px 15px;font-weight:700;cursor:pointer;font-size:14px;display:inline-flex;align-items:center;gap:6px}
    button:hover{background:var(--acc2)}
    button.danger{background:var(--red);color:#fff}button.danger:hover{background:#f87171}
    button.ghost{background:var(--panel2);color:var(--txt);border:1px solid var(--line)}button.ghost:hover{border-color:var(--acc);color:var(--acc2)}
    .mut{color:var(--mut)}.err{color:#f87171}.ok{color:var(--ok)}
    code{color:#fca5a5;background:rgba(248,113,113,.08);padding:1px 5px;border-radius:5px;font-family:Consolas,monospace;font-size:.92em;word-break:break-all}
    pre{background:#0b1120;border:1px solid var(--line);border-radius:10px;padding:13px;overflow:auto;max-height:60vh;font-family:Consolas,monospace;font-size:13px}
    hr{border:0;border-top:1px solid var(--line);margin:14px 0}
    #modal{position:fixed;inset:0;background:rgba(2,6,16,.75);display:none;align-items:center;justify-content:center;z-index:60}
    #modal .box{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:26px;max-width:520px;width:92%;box-shadow:0 24px 60px rgba(0,0,0,.5)}
    .pbar{height:14px;background:#0b1120;border:1px solid var(--line);border-radius:999px;overflow:hidden;min-width:150px}
    .pfill{height:100%;width:0%;border-radius:999px;background:linear-gradient(90deg,#b45309,var(--acc));transition:width .6s ease}
    .pfill.anim{background-image:linear-gradient(45deg,rgba(255,255,255,.22) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.22) 50%,rgba(255,255,255,.22) 75%,transparent 75%);background-size:14px 14px,100% 100%;animation:stripes .7s linear infinite}
    @keyframes stripes{from{background-position:0 0,0 0}to{background-position:14px 0,0 0}}
    #toast{position:fixed;left:50%;bottom:26px;transform:translateX(-50%) translateY(20px);background:#1B2745;border:1px solid var(--amber);color:var(--ink);padding:11px 18px;border-radius:12px;font-size:14px;box-shadow:0 10px 30px rgba(0,0,0,.5);opacity:0;pointer-events:none;transition:all .25s;z-index:99;max-width:92vw}
#toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
#toast a{color:var(--amber);font-weight:700}
.spin{display:inline-block;animation:rot 1s linear infinite}
    @keyframes rot{to{transform:rotate(360deg)}}
    .st{display:inline-flex;align-items:center;gap:5px;border-radius:999px;padding:3px 10px;font-size:12px;font-weight:700;border:1px solid var(--line);white-space:nowrap}
    .st.queued{color:#93c5fd}.st.running{color:var(--acc2);border-color:#57451c;background:#2b2110}
    .st.done{color:var(--ok)}.st.error{color:#f87171}.st.cancelled{color:var(--mut)}
    @media(max-width:720px){input[type=text]{min-width:0;width:100%}nav.main{margin-left:0}td,th{padding:7px}main,.wrap{padding:12px}}
    :root{--amber:#E8A33D;--ink:#e5e7eb}
    ::selection{background:rgba(232,163,61,.35)}
    html{scroll-behavior:smooth}
    .bar{animation:nfUp .45s ease both}
    @keyframes nfUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
    button,.act,nav.main a,.chip{transition:all .16s ease}
    button:active{transform:scale(.97)}
    nav.main a:hover,.chip:hover{transform:translateY(-1px)}
    :focus-visible{outline:2px solid var(--acc);outline-offset:2px}
    ::-webkit-scrollbar{width:10px;height:10px}
    ::-webkit-scrollbar-thumb{background:#2b3a55;border-radius:8px;border:2px solid var(--bg)}
    ::-webkit-scrollbar-thumb:hover{background:var(--acc)}
    ::-webkit-scrollbar-track{background:transparent}
    #dropOverlay{position:fixed;inset:14px;border:2.5px dashed var(--acc);border-radius:18px;background:rgba(11,17,32,.92);display:none;align-items:center;justify-content:center;z-index:80;pointer-events:none}
    #dropOverlay.show{display:flex}
    #dropOverlay .in{text-align:center;color:var(--acc2)}
    #dropOverlay .in .big{font-size:52px}
    #dropOverlay .in p{font-size:19px;font-weight:700;margin:8px 0 0}
    @media (prefers-reduced-motion: reduce){.bar{animation:none}html{scroll-behavior:auto}}
    </style></head><body>';
}
function page_nav() {
    echo '<header class="top"><div class="in">'
        . '<a class="brand" href="index.php"><span class="logo">' . icon('folder-open', true) . '</span> Nexa Files <span class="ver">v2.9.0</span></a>'
        . '<nav class="main">'
        . '<a href="index.php">' . icon('house') . ' Archivos</a>'
        . '<a href="' . h(url_for(array('action' => 'code'))) . '">' . icon('code') . ' Editor</a>'
        . '<a href="' . h(url_for(array('action' => 'media_ui'))) . '">' . icon('film-strip') . ' Multimedia</a>'
        . '<a href="' . h(url_for(array('action' => 'convert_ui'))) . '">' . icon('arrows-left-right') . ' Convertidor</a>'
        . '<a href="' . h(url_for(array('action' => 'share_ui'))) . '">' . icon('share-network') . ' Compartir</a>'
        . '<a href="' . h(url_for(array('action' => 'img_ui'))) . '">' . icon('image') . ' Imágenes</a>'
        . '<a href="' . h(url_for(array('action' => 'console'))) . '">' . icon('terminal-window') . ' Consola</a>'
        . '<a href="' . h(url_for(array('action' => 'log_ui'))) . '">' . icon('scroll') . ' Registro</a>'
        . '<a href="?logout=1">' . icon('sign-out') . ' Salir</a>'
        . '</nav></div></header>'
        . '<div class="drives">';
    foreach (drives_list() as $d) echo '<a class="chip" href="' . h(url_for(array('path' => $d))) . '">' . icon('hard-drive') . ' ' . h($d) . '</a> ';
    echo '</div><main>';
}
function page_foot() { echo '</main></body></html>'; }

// Pantalla propia de confirmacion de borrado (sin confirm() nativo)
if ($action === 'confirm_delete') {
    page_head('Nexa Files - Borrar');
    $exists = file_exists($path);
    $isDir = $exists && is_dir($path) && !is_link($path);
    $back = url_for(array('path' => parent_path($path)));
    ?>
    <h2>&#9673; Nexa Files — Borrar</h2>
    <?php if (!$exists): ?>
      <div class="bar">La ruta no existe: <code><?php echo h($path); ?></code></div>
      <a class="chip" href="<?php echo h($back); ?>">Volver</a>
    <?php else: ?>
      <div class="bar">
        <p>Borrar <strong>DEFINITIVAMENTE</strong>:</p>
        <p><code><?php echo h($path); ?></code></p>
        <?php if ($isDir) echo '<p>Es una CARPETA: se borra con todo su contenido.</p>'; ?>
        <p>Esta accion no se puede deshacer. (Alternativa suave: Papelera, desde el listado.)</p>
        <button class="danger" id="btnDelete">Si, borrar definitivamente</button>
        <a class="chip" href="<?php echo h($back); ?>">Cancelar</a>
        <span id="delmsg" class="mut"></span>
      </div>
      <script>
      document.getElementById('btnDelete').onclick = function(){
        var body = new URLSearchParams();
        body.set('action','delete'); body.set('path', <?php echo json_encode($path); ?>); body.set('confirm','1');
        fetch('index.php?api=1', {method:'POST', body: body}).then(r => r.json()).then(j => {
          if (j.ok) location.href = <?php echo json_encode($back); ?>;
          else document.getElementById('delmsg').textContent = 'Error: ' + j.error;
        });
      };
      </script>
    <?php endif; ?>
    </body></html>
    <?php
    exit;
}

// Pantalla propia para renombrar / copiar / mover (sin prompt() nativo)
if ($action === 'rename_form' || $action === 'copy_form') {
    $mode = $action === 'rename_form' ? 'rename' : 'copy';
    page_head('Nexa Files - ' . ($mode === 'rename' ? 'Renombrar' : 'Copiar'));
    $exists = file_exists($path);
    $back = url_for(array('path' => parent_path($path)));
    ?>
    <h2>&#9673; Nexa Files — <?php echo $mode === 'rename' ? 'Renombrar / mover' : 'Copiar'; ?></h2>
    <?php if (!$exists): ?>
      <div class="bar">La ruta no existe: <code><?php echo h($path); ?></code></div>
      <a class="chip" href="<?php echo h($back); ?>">Volver</a>
    <?php else: ?>
      <div class="bar">
        <p><?php echo $mode === 'rename' ? 'Ruta actual' : 'Origen'; ?>: <code><?php echo h($path); ?></code></p>
        <p><?php echo $mode === 'rename' ? 'Nueva ruta completa' : 'Ruta de destino completa'; ?>:</p>
        <input type="text" id="newpath" value="<?php echo h($path); ?>" style="width:100%">
        <p><button id="btnGo"><?php echo $mode === 'rename' ? 'Renombrar / mover' : 'Copiar'; ?></button>
        <a class="chip" href="<?php echo h($back); ?>">Cancelar</a>
        <span id="gomsg" class="mut"></span></p>
      </div>
      <script>
      document.getElementById('btnGo').onclick = function(){
        var body = new URLSearchParams();
        body.set('action', <?php echo json_encode($mode); ?>);
        body.set('path', <?php echo json_encode($path); ?>);
        body.set('to', document.getElementById('newpath').value);
        fetch('index.php?api=1', {method:'POST', body: body}).then(r => r.json()).then(j => {
          if (j.ok) location.href = <?php echo json_encode($back); ?>;
          else document.getElementById('gomsg').textContent = 'Error: ' + j.error;
        });
      };
      </script>
    <?php endif; ?>
    </body></html>
    <?php
    exit;
}

// Consola de comandos
if ($action === 'console') {
    page_head('Nexa Files - Consola');
    page_nav();
    ?>
    <div class="bar">
      <strong><i class="ph ph-terminal-window"></i> Consola de comandos (cmd de Windows)</strong>
      <p class="mut">Ejecuta en esta PC con los permisos del usuario de Laragon. Queda registrado en el log.</p>
      <p><input type="text" id="cmd" placeholder="Comando, ej. ipconfig" style="width:70%">
      <input type="text" id="cwd" placeholder="Carpeta (opcional)" style="min-width:180px">
      <button id="run">Ejecutar</button></p>
      <p>
        <button class="ghost" onclick="preset('ipconfig')">ipconfig</button>
        <button class="ghost" onclick="preset('tasklist')">tasklist</button>
        <button class="ghost" onclick="preset('systeminfo')">systeminfo</button>
        <button class="ghost" onclick="preset('dir C:\\')">dir C:\</button>
      </p>
      <pre id="out" class="mut">Salida…</pre>
    </div>
    <script>
    function preset(c){ document.getElementById('cmd').value = c; }
    document.getElementById('run').onclick = function(){
      var body = new URLSearchParams();
      body.set('action','exec');
      body.set('cmd', document.getElementById('cmd').value);
      var cwd = document.getElementById('cwd').value; if (cwd) body.set('cwd', cwd);
      body.set('timeout','60');
      var out = document.getElementById('out');
      out.textContent = 'Ejecutando…';
      fetch('index.php?api=1', {method:'POST', body: body}).then(r => r.json()).then(j => {
        if (!j.ok) { out.textContent = 'Error: ' + j.error; return; }
        out.textContent = (j.timeout ? '[tiempo agotado]\n' : '') + (j.stdout || '') + (j.stderr ? '\n[stderr]\n' + j.stderr : '') + '\n[exit: ' + (j.exit === null ? '?' : j.exit) + ']';
      });
    };
    </script>
    </body></html>
    <?php
    exit;
}

// Registro de acciones
if ($action === 'log_ui') {
    page_head('Nexa Files - Registro');
    page_nav();
    echo '<div class="bar"><strong><i class="ph ph-scroll"></i> Registro de acciones (API)</strong><pre id="log" class="mut">Cargando…</pre></div>';
    echo '<script>fetch("index.php?api=1&action=log&n=200").then(r=>r.json()).then(j=>{document.getElementById("log").textContent = j.ok ? j.lines.join("\n") : ("Error: "+j.error);});</script></body></html>';
    exit;
}

// Resultados de busqueda (Everything o interna), renderizados por JS
if ($action === 'esearch_ui' || $action === 'search_ui') {
    $isEv = $action === 'esearch_ui';
    $q = isset($_GET['q']) ? (string)$_GET['q'] : '';
    $root = $path;
    page_head('Nexa Files - Buscar');
    page_nav();
    ?>
    <div class="bar"><strong><?php echo $isEv ? 'Busqueda global (Everything)' : 'Busqueda interna'; ?>:</strong>
    <code><?php echo h($q); ?></code><?php if (!$isEv && $root !== '') echo ' <span class="mut">en ' . h($root) . '</span>'; ?>
    &nbsp; <span id="st" class="mut">Buscando…</span></div>
    <table><thead><tr><th>Nombre</th><th>Ruta</th><th>Tipo</th><th>Tamaño</th><th>Acciones</th></tr></thead><tbody id="rows"></tbody></table>
    <script>
    var API = <?php echo json_encode($isEv ? 'esearch' : 'search'); ?>;
    var url = 'index.php?api=1&action=' + API + '&q=' + encodeURIComponent(<?php echo json_encode($q); ?>)
      <?php if (!$isEv) echo " + '&path=' + encodeURIComponent(" . json_encode($root) . ") + '&limit=300'"; else echo " + '&count=200'"; ?>;
    function esc(s){ var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    fetch(url).then(r => r.json()).then(j => {
      var st = document.getElementById('st');
      if (!j.ok) { st.textContent = 'Error: ' + j.error; return; }
      st.textContent = j.results.length + ' resultado(s)' + (j.total ? ' de ' + j.total + ' en total' : '') + '.' + (j.note ? ' ' + j.note : '');
      var tb = document.getElementById('rows');
      j.results.forEach(function(it){
        var parent = it.path.replace(/\\[^\\]+$/, '');
        var acts = '';
        if (it.type === 'dir') acts = '<a href="index.php?path=' + encodeURIComponent(it.path) + '">Abrir</a>';
        else { acts = '<a href="index.php?action=edit&path=' + encodeURIComponent(it.path) + '">Editar</a> · <a href="index.php?action=download&path=' + encodeURIComponent(it.path) + '">Descargar</a>';
          var ext = (it.name.split('.').pop() || '').toLowerCase();
          if (['mp4','m4v','mkv','avi','mov','webm','wmv','mpg','mpeg','mp3','wav','ogg','m4a','aac','flac','opus'].indexOf(ext) >= 0) acts += ' · <a href="index.php?action=media_ui&path=' + encodeURIComponent(it.path) + '">Multimedia</a>'; }
        acts += ' · <a href="index.php?path=' + encodeURIComponent(parent) + '">Ir a la carpeta</a>';
        var tr = document.createElement('tr');
        tr.innerHTML = '<td>' + esc(it.name) + '</td><td>' + esc(it.path) + '</td><td>' + it.type + '</td><td>' + (it.size === null ? '-' : it.size) + '</td><td>' + acts + '</td>';
        tb.appendChild(tr);
      });
    });
    </script>
    </body></html>
    <?php
    exit;
}

// ============ CONVERTIDOR PROFESIONAL (cola) ============
if ($action === 'share_ui') {
    page_head('Nexa Files - Compartir');
    page_nav();
    ?>
    <style>
      .bigbtn{font-size:16px;padding:13px 22px}
      .steps{display:flex;gap:14px;flex-wrap:wrap;margin:10px 0}
      .step{flex:1;min-width:180px;background:var(--panel2);border:1px solid var(--line);border-radius:12px;padding:12px}
      .step .n{display:inline-flex;width:28px;height:28px;border-radius:50%;background:var(--amber);color:#111;font-weight:800;align-items:center;justify-content:center;margin-bottom:6px}
      .found{display:flex;gap:10px;flex-wrap:wrap;margin-top:10px}
      .pccard{background:var(--panel2);border:1px solid var(--line);border-radius:12px;padding:14px;min-width:210px;display:flex;gap:12px;align-items:center}
      .pccard .ic{font-size:34px;color:var(--amber)}
      .bigcode{font-size:42px;font-weight:800;letter-spacing:8px;color:var(--amber);text-align:center;margin:8px 0}
      .spin{width:22px;height:22px;border-radius:50%;border:3px solid var(--line);border-top-color:var(--amber);display:inline-block;animation:nfspin 0.9s linear infinite;vertical-align:-5px}
      @keyframes nfspin{to{transform:rotate(360deg)}}
      .askbox{border:2px solid var(--amber);border-radius:12px;padding:14px;margin-bottom:12px;background:rgba(232,163,61,.07)}
      .peerbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:12px}
      .peerbar select,.peerbar input{background:var(--panel2);border:1px solid var(--line);color:var(--ink);border-radius:8px;padding:9px 10px;font-size:14px}
      .dot{width:10px;height:10px;border-radius:50%;background:#64748b;display:inline-block}
      .dot.ok{background:#4ADE80}.dot.bad{background:#f87171}
      .panes{display:flex;gap:12px;align-items:stretch}
      .pane{flex:1;min-width:300px;display:flex;flex-direction:column}
      .pane .phead{display:flex;gap:8px;align-items:center;margin-bottom:8px;flex-wrap:wrap}
      .pane .phead input{flex:1;min-width:140px;background:var(--panel2);border:1px solid var(--line);color:var(--ink);border-radius:8px;padding:8px 10px;font-size:13.5px}
      .plist{border:1px solid var(--line);border-radius:10px;overflow:auto;max-height:430px;background:var(--panel)}
      .plist table{width:100%;border-collapse:collapse;font-size:13.5px}
      .plist td,.plist th{padding:7px 9px;border-bottom:1px solid var(--line);text-align:left}
      .plist tr.dir{cursor:pointer}
      .plist tr:hover td{background:rgba(232,163,61,.05)}
      .midcol{display:flex;flex-direction:column;gap:10px;justify-content:center;min-width:180px}
      .copybtn{padding:14px 10px;font-size:14.5px}
      .job{border:1px solid var(--line);border-radius:10px;padding:10px 12px;margin-bottom:8px;background:var(--panel)}
      .bar2{height:10px;border-radius:6px;background:var(--panel2);overflow:hidden;margin-top:6px}
      .bar2>div{height:100%;background:linear-gradient(90deg,#E8A33D,#f2b95c);border-radius:6px;transition:width .5s ease}
      details.adv summary{cursor:pointer;font-weight:600}
      .guestrow{display:flex;gap:8px;align-items:center;padding:6px 0;border-bottom:1px solid var(--line)}
      .pane .plist{transition:box-shadow .15s ease,background .15s ease}
      .pane.droptarget .plist{box-shadow:0 0 0 2px var(--amber) inset,0 0 24px rgba(232,163,61,.25);background:rgba(232,163,61,.06)}
      tr.dragging{opacity:.45}
      tr[data-drag]{cursor:grab}
      tr[data-drag]:active{cursor:grabbing}
      @media (max-width:900px){.panes{flex-direction:column}.midcol{flex-direction:row}}
    </style>
    <div id="askZone"></div>
    <div class="bar">
      <strong style="font-size:17px"><i class="ph ph-share-network"></i> Compartir con otra computadora</strong>
      <div class="steps">
        <div class="step"><span class="n">1</span><br>Abri <b>Nexa Files</b> en la otra computadora (desde su navegador).</div>
        <div class="step"><span class="n">2</span><br>Toca el boton <b>Buscar computadoras cerca</b> de aca abajo.</div>
        <div class="step"><span class="n">3</span><br>Toca <b>Conectar</b> en la que quieras y, en la otra computadora, toca <b>Permitir</b>.</div>
      </div>
      <button type="button" class="btn primary bigbtn" id="btnDiscover"><i class="ph ph-magnifying-glass"></i> Buscar computadoras cerca</button>
      <span id="discMsg" style="margin-left:10px;color:var(--muted)"></span>
      <div class="found" id="foundBox"></div>
      <div id="pairBox" style="display:none;margin-top:14px">
        <p style="margin:0">En la otra computadora va a aparecer este numero. Si es el mismo, alla tocan <b>Permitir</b>:</p>
        <div class="bigcode" id="pairCode">------</div>
        <p style="text-align:center;margin:0"><span class="spin"></span> Esperando que acepten en la otra computadora… <button type="button" class="btn" id="btnPairCancel">Cancelar</button></p>
      </div>
    </div>
    <div class="bar">
      <div class="peerbar">
        <label><i class="ph ph-plugs-connected"></i> Computadora conectada:
          <select id="peerSel" style="margin-left:6px"><option value="">— ninguna —</option></select></label>
        <span id="peerStatus"><span class="dot"></span> <span id="peerStatusTxt">sin probar</span></span>
        <button type="button" class="btn" id="btnPing"><i class="ph ph-pulse"></i> Probar</button>
        <button type="button" class="btn" id="btnDel"><i class="ph ph-trash"></i> Desconectar</button>
      </div>
      <div class="panes">
        <div class="pane">
          <div class="phead"><strong><i class="ph ph-desktop"></i> Esta computadora</strong>
            <input id="localPath" placeholder="Unidades"><button type="button" class="btn" id="localUp"><i class="ph ph-arrow-up"></i> Subir</button></div>
          <div class="plist" id="localList"><table><tbody><tr><td>Cargando…</td></tr></tbody></table></div>
        </div>
        <div class="midcol">
          <button type="button" class="btn primary copybtn" id="btnPush">Enviar a la otra <i class="ph ph-arrow-right"></i></button>
          <button type="button" class="btn primary copybtn" id="btnPull"><i class="ph ph-arrow-left"></i> Traer de la otra</button>
          <p style="font-size:12.5px;color:var(--muted);margin:0">Marca archivos de un lado y envialos a la carpeta abierta en el otro lado.</p>
        </div>
        <div class="pane">
          <div class="phead"><strong><i class="ph ph-laptop"></i> <span id="remoteTitle">La otra computadora</span></strong>
            <input id="remotePath" placeholder="Unidades"><button type="button" class="btn" id="remoteUp"><i class="ph ph-arrow-up"></i> Subir</button></div>
          <div class="plist" id="remoteList"><table><tbody><tr><td>Conecta una computadora para ver sus archivos.</td></tr></tbody></table></div>
        </div>
      </div>
    </div>
    <div class="bar">
      <strong><i class="ph ph-arrows-left-right"></i> Envios</strong>
      <button type="button" class="btn" id="btnClearJobs" style="float:right"><i class="ph ph-broom"></i> Limpiar terminados</button>
      <div id="jobsBox" style="margin-top:10px"><p style="color:var(--muted)">Todavia no enviaste nada.</p></div>
    </div>
    <div class="bar">
      <strong><i class="ph ph-shield-check"></i> ¿Quien puede entrar a esta computadora?</strong>
      <div id="guestBox" style="margin-top:8px"><p style="color:var(--muted)">Nadie mas. Cuando aceptas una conexion, esa computadora queda en esta lista y le podes quitar el acceso cuando quieras.</p></div>
      <details class="adv" style="margin-top:12px">
        <summary>Formas avanzadas de conectar</summary>
        <div style="margin-top:10px">
          <p><b>Con un codigo:</b> en la otra computadora, en esta misma pantalla, toca «Mostrar mi codigo», copialo y pegalo aca:</p>
          <p><input id="pasteCode" size="46" placeholder="Pega el codigo de la otra computadora"> <button type="button" class="btn" id="btnPaste"><i class="ph ph-link-simple"></i> Conectar con codigo</button>
          <button type="button" class="btn" id="btnMyCode"><i class="ph ph-qr-code"></i> Mostrar mi codigo</button></p>
          <p id="myCodeBox" style="display:none"><textarea id="myCode" rows="3" style="width:100%;background:var(--panel2);color:var(--ink);border:1px solid var(--line);border-radius:8px" readonly></textarea>
          <span style="color:var(--muted);font-size:12.5px">Pasale este codigo solo a quien quieras dejar entrar a esta computadora.</span></p>
          <hr>
          <p><b>A mano</b> (nombre, direccion y clave de la otra computadora):</p>
          <form id="peerForm" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
            <div><label style="font-size:12.5px;color:var(--muted)">Nombre</label><br><input id="pfName" size="14"></div>
            <div><label style="font-size:12.5px;color:var(--muted)">Direccion</label><br><input id="pfUrl" size="30" placeholder="http://192.168.1.20/nexa-files/"></div>
            <div><label style="font-size:12.5px;color:var(--muted)">Clave (token)</label><br><input id="pfToken" size="18" type="password" autocomplete="off"></div>
            <button type="submit" class="btn"><i class="ph ph-floppy-disk"></i> Guardar</button>
          </form>
        </div>
      </details>
    </div>
    <script>
    var API = 'index.php?api=1&action=';
    var state = { peer: '', localPath: '', remotePath: '', localParent: '', remoteParent: '', peers: [] };
    function esc(s){ return String(s==null?'':s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function fmtSize(n){ if(n==null) return '-'; var u=['B','KB','MB','GB','TB'], i=0; n=Number(n); while(n>=1024 && i<4){ n/=1024; i++; } return (i===0?n:Math.round(n*10)/10)+' '+u[i]; }
    function fmtCode(c){ return c ? c.substring(0,3) + ' ' + c.substring(3,6) : '------'; }
    function api(action, opts){
      opts = opts || {};
      var url = API + action + (opts.qs ? '&' + opts.qs : '');
      var init = { method: opts.method || 'GET' };
      if (opts.body) init.body = opts.body;
      return fetch(url, init).then(function(r){ return r.json(); });
    }
    function qs(obj){ return Object.keys(obj).map(function(k){ return encodeURIComponent(k)+'='+encodeURIComponent(obj[k]); }).join('&'); }
    function post(obj){ var b = new URLSearchParams(); Object.keys(obj).forEach(function(k){ b.set(k, obj[k]); }); return b; }

    // ---------- Buscar y conectar ----------
    document.getElementById('btnDiscover').addEventListener('click', function(){
      var msg = document.getElementById('discMsg');
      msg.innerHTML = '<span class="spin"></span> Buscando… puede tardar unos segundos';
      document.getElementById('foundBox').innerHTML = '';
      api('discover').then(function(j){
        msg.textContent = '';
        var box = document.getElementById('foundBox');
        if (!j.found || !j.found.length) {
          box.innerHTML = '<p style="color:var(--muted)">No encontre ninguna otra computadora con Nexa Files cerca. Fijate que este abierto en la otra y que esten en la misma red (el mismo wifi o cable).</p>';
          return;
        }
        box.innerHTML = j.found.map(function(f){
          return '<div class="pccard"><span class="ic"><i class="ph ph-desktop"></i></span><div><b>' + esc(f.name) + '</b><br><span style="color:var(--muted);font-size:12.5px">Computadora cercana</span></div><button type="button" class="btn primary" data-connect="' + esc(f.url) + '">Conectar</button></div>';
        }).join('');
        box.querySelectorAll('[data-connect]').forEach(function(b){
          b.addEventListener('click', function(){ startPair(b.getAttribute('data-connect')); });
        });
      }).catch(function(){ msg.textContent = 'La busqueda fallo. Proba de nuevo.'; });
    });
    var pairTimer = null;
    function startPair(url){
      api('pair_start', { method: 'POST', body: post({ url: url }) }).then(function(j){
        if (!j.ok) { alert(j.error || 'No se pudo pedir la conexion.'); return; }
        document.getElementById('pairCode').textContent = fmtCode(j.code);
        document.getElementById('pairBox').style.display = 'block';
        document.getElementById('pairBox').scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (pairTimer) clearInterval(pairTimer);
        pairTimer = setInterval(pollPair, 2000);
        pollPair();
      });
    }
    function stopPair(){
      if (pairTimer) { clearInterval(pairTimer); pairTimer = null; }
      document.getElementById('pairBox').style.display = 'none';
    }
    function pollPair(){
      api('pair_status').then(function(j){
        if (j.status === 'ready') {
          stopPair();
          alert('¡Listo! Ya estas conectado con ' + (j.name || 'la otra computadora') + '.');
          loadPeers();
        } else if (j.status === 'rejected') {
          stopPair();
          alert('En la otra computadora dijeron que no. Proba de nuevo cuando esten de acuerdo.');
        } else if (j.status === 'consumed' || j.status === 'none') {
          stopPair();
        }
      });
    }
    document.getElementById('btnPairCancel').addEventListener('click', stopPair);

    // ---------- Pedidos que llegan a ESTA computadora ----------
    function pollPending(){
      api('pair_pending').then(function(j){
        var zone = document.getElementById('askZone');
        if (!j.pending || !j.pending.length) { zone.innerHTML = ''; return; }
        zone.innerHTML = j.pending.map(function(p){
          return '<div class="askbox"><strong style="font-size:16px"><i class="ph ph-bell-ringing"></i> «' + esc(p.name) + '» quiere conectarse a esta computadora</strong>'
            + '<p style="margin:6px 0">Si el numero que te muestra la otra computadora es este, toca Permitir:</p>'
            + '<div class="bigcode">' + fmtCode(p.code) + '</div>'
            + '<p style="text-align:center;margin:0"><button type="button" class="btn primary bigbtn" data-allow="' + p.id + '"><i class="ph ph-check"></i> Permitir</button> '
            + '<button type="button" class="btn" data-deny="' + p.id + '"><i class="ph ph-x"></i> No permitir</button></p></div>';
        }).join('');
        zone.querySelectorAll('[data-allow]').forEach(function(b){ b.addEventListener('click', function(){ decide(b.getAttribute('data-allow'), 1); }); });
        zone.querySelectorAll('[data-deny]').forEach(function(b){ b.addEventListener('click', function(){ decide(b.getAttribute('data-deny'), 0); }); });
      });
    }
    function decide(id, allow){
      api('pair_decide', { method: 'POST', body: post({ id: id, allow: allow ? '1' : '' }) }).then(function(){ pollPending(); loadGuests(); });
    }
    setInterval(pollPending, 4000);
    pollPending();

    // ---------- Invitados de esta computadora ----------
    function loadGuests(){
      api('guests').then(function(j){
        var box = document.getElementById('guestBox');
        if (!j.guests || !j.guests.length) { box.innerHTML = '<p style="color:var(--muted)">Nadie mas. Cuando aceptas una conexion, esa computadora queda en esta lista y le podes quitar el acceso cuando quieras.</p>'; return; }
        box.innerHTML = j.guests.map(function(g){
          return '<div class="guestrow"><i class="ph ph-desktop"></i> <b>' + esc(g.name) + '</b> <span style="color:var(--muted);font-size:12.5px">desde ' + esc(g.created) + '</span> <button type="button" class="btn" data-revoke="' + g.id + '"><i class="ph ph-prohibit"></i> Quitar acceso</button></div>';
        }).join('');
        box.querySelectorAll('[data-revoke]').forEach(function(b){
          b.addEventListener('click', function(){
            if (!confirm('¿Quitarle el acceso a esta computadora?')) return;
            api('guest_revoke', { method: 'POST', body: post({ id: b.getAttribute('data-revoke') }) }).then(loadGuests);
          });
        });
      });
    }
    loadGuests();

    // ---------- Formas avanzadas ----------
    document.getElementById('btnMyCode').addEventListener('click', function(){
      api('my_link_code').then(function(j){
        if (!j.ok) { alert(j.error || 'Error'); return; }
        document.getElementById('myCode').value = j.code;
        document.getElementById('myCodeBox').style.display = 'block';
      });
    });
    document.getElementById('btnPaste').addEventListener('click', function(){
      var code = document.getElementById('pasteCode').value.trim();
      if (!code) { alert('Primero pega el codigo.'); return; }
      api('peer_save_code', { method: 'POST', body: post({ code: code }) }).then(function(j){
        if (!j.ok) { alert(j.error || 'Error'); return; }
        alert('¡Conectado! Ya podes copiar archivos abajo.');
        loadPeers();
      });
    });
    document.getElementById('peerForm').addEventListener('submit', function(ev){
      ev.preventDefault();
      api('peer_save', { method: 'POST', body: post({ name: document.getElementById('pfName').value, url: document.getElementById('pfUrl').value, token: document.getElementById('pfToken').value }) }).then(function(j){
        if (!j.ok) { alert(j.error || 'Error'); return; }
        loadPeers();
      });
    });

    // ---------- Paneles ----------
    function renderPane(boxId, data, side){
      var box = document.getElementById(boxId);
      if (!data || !data.ok) { box.innerHTML = '<table><tbody><tr><td>' + esc(data && data.error ? data.error : 'Error') + '</td></tr></tbody></table>'; return; }
      var rows = '';
      (data.items || []).forEach(function(it){
        var icon = it.type === 'dir' ? 'ph-folder' : 'ph-file';
        var check = it.type === 'dir' ? '' : '<input type="checkbox" class="sel" data-side="' + side + '" data-path="' + esc(it.path) + '" data-name="' + esc(it.name) + '" data-size="' + (it.size==null?'':it.size) + '">';
        rows += '<tr class="' + (it.type === 'dir' ? 'dir' : '') + '" data-side="' + side + '" data-path="' + esc(it.path) + '" data-type="' + it.type + '"' + (it.type === 'dir' ? '' : ' draggable="true" data-drag="1"') + '"><td style="width:26px">' + check + '</td><td><i class="ph ' + icon + '"></i> ' + esc(it.name) + '</td><td style="width:90px;text-align:right">' + (it.type === 'dir' ? '' : fmtSize(it.size)) + '</td></tr>';
      });
      box.innerHTML = '<table><tbody>' + (rows || '<tr><td>Carpeta vacia.</td></tr>') + '</tbody></table>';
      box.querySelectorAll('tr.dir').forEach(function(tr){
        tr.addEventListener('dblclick', function(){
          if (side === 'local') loadLocal(tr.getAttribute('data-path')); else loadRemote(tr.getAttribute('data-path'));
        });
      });
    }
    function loadLocal(path){
      state.localPath = path || '';
      document.getElementById('localPath').value = state.localPath;
      api('list', { qs: qs({ path: state.localPath }) }).then(function(j){
        state.localParent = j && j.parent != null ? j.parent : '';
        renderPane('localList', j, 'local');
      });
    }
    function loadRemote(path){
      if (!state.peer) return;
      state.remotePath = path || '';
      document.getElementById('remotePath').value = state.remotePath;
      api('peer_list', { qs: qs({ peer: state.peer, path: state.remotePath }) }).then(function(j){
        state.remoteParent = j && j.parent != null ? j.parent : '';
        renderPane('remoteList', j, 'remote');
      });
    }
    function selected(side){
      var out = [];
      document.querySelectorAll('input.sel[data-side="' + side + '"]:checked').forEach(function(c){
        out.push({ path: c.getAttribute('data-path'), name: c.getAttribute('data-name'), size: c.getAttribute('data-size') === '' ? null : Number(c.getAttribute('data-size')) });
      });
      return out;
    }
    function enqueue(dir){
      var items = dir === 'push' ? selected('local') : selected('remote');
      if (!items.length) { alert('Marca al menos un archivo en el lado de origen.'); return; }
      enqueueItems(dir, items);
    }
    function renderJobs(jobs){
      var box = document.getElementById('jobsBox');
      if (!jobs || !jobs.length) { box.innerHTML = '<p style="color:var(--muted)">Todavia no enviaste nada.</p>'; return false; }
      var active = false, html = '';
      jobs.forEach(function(j){
        if (j.status === 'queued' || j.status === 'running') active = true;
        var arrow = j.dir === 'push' ? 'ph-arrow-right' : 'ph-arrow-left';
        var st = { queued: 'Esperando', running: 'Copiando…', done: 'Listo', error: 'Error', cancelled: 'Cancelado' }[j.status] || j.status;
        html += '<div class="job"><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><i class="ph ' + arrow + '"></i> <b>' + esc(j.name) + '</b> <span style="color:var(--muted)">' + esc(j.peer_name) + ' · ' + st + (j.size ? ' · ' + fmtSize(j.done) + ' / ' + fmtSize(j.size) : (j.done ? ' · ' + fmtSize(j.done) : '')) + (j.error ? ' · <span style="color:#f87171">' + esc(j.error) + '</span>' : '') + '</span>'
          + ((j.status === 'queued' || j.status === 'running') ? '<button type="button" class="btn" data-cancel="' + j.id + '"><i class="ph ph-x"></i> Cancelar</button>' : '')
          + '</div><div class="bar2"><div style="width:' + (j.progress || 0) + '%"></div></div></div>';
      });
      box.innerHTML = html;
      box.querySelectorAll('[data-cancel]').forEach(function(b){
        b.addEventListener('click', function(){
          api('peer_job_cancel', { method: 'POST', body: post({ id: b.getAttribute('data-cancel') }) }).then(function(){ pollJobs(); });
        });
      });
      return active;
    }
    var jobTimer = null;
    function pollJobs(){
      api('peer_jobs').then(function(j){
        var active = renderJobs(j.jobs || []);
        if (active && !jobTimer) jobTimer = setInterval(pollJobs, 1500);
        if (!active && jobTimer) { clearInterval(jobTimer); jobTimer = null; loadLocal(state.localPath); if (state.peer) loadRemote(state.remotePath); }
      });
    }
    function loadPeers(){
      api('peers').then(function(j){
        state.peers = j.peers || [];
        var sel = document.getElementById('peerSel');
        var keep = state.peer;
        sel.innerHTML = '<option value="">— ninguna —</option>' + state.peers.map(function(p){ return '<option value="' + p.id + '">' + esc(p.name) + '</option>'; }).join('');
        state.peer = (keep && state.peers.some(function(p){ return p.id === keep; })) ? keep : (state.peers.length ? state.peers[state.peers.length - 1].id : '');
        sel.value = state.peer;
        onPeerChange();
      });
    }
    function onPeerChange(){
      var p = state.peers.filter(function(x){ return x.id === state.peer; })[0];
      document.getElementById('remoteTitle').textContent = p ? p.name : 'La otra computadora';
      setStatus('', 'sin probar');
      if (state.peer) { ping(); loadRemote(''); }
      else document.getElementById('remoteList').innerHTML = '<table><tbody><tr><td>Conecta una computadora para ver sus archivos.</td></tr></tbody></table>';
    }
    function setStatus(cls, txt){
      var d = document.querySelector('#peerStatus .dot');
      d.className = 'dot' + (cls ? ' ' + cls : '');
      document.getElementById('peerStatusTxt').textContent = txt;
    }
    function ping(){
      if (!state.peer) { setStatus('', 'sin probar'); return; }
      setStatus('', 'probando…');
      api('peer_ping', { qs: qs({ peer: state.peer }) }).then(function(j){
        if (j.ok) setStatus('ok', 'conectada');
        else setStatus('bad', 'sin conexion ahora');
      }).catch(function(){ setStatus('bad', 'sin conexion ahora'); });
    }
    document.getElementById('peerSel').addEventListener('change', function(){ state.peer = this.value; onPeerChange(); });
    document.getElementById('btnPing').addEventListener('click', ping);
    document.getElementById('btnDel').addEventListener('click', function(){
      if (!state.peer) return;
      if (!confirm('¿Desconectar esta computadora?')) return;
      api('peer_delete', { method: 'POST', body: post({ id: state.peer }) }).then(function(){ state.peer = ''; loadPeers(); });
    });
    document.getElementById('btnPush').addEventListener('click', function(){ enqueue('push'); });
    document.getElementById('btnPull').addEventListener('click', function(){ enqueue('pull'); });
    document.getElementById('localUp').addEventListener('click', function(){ loadLocal(state.localParent); });
    document.getElementById('remoteUp').addEventListener('click', function(){ loadRemote(state.remoteParent); });
    document.getElementById('localPath').addEventListener('keydown', function(ev){ if (ev.key === 'Enter') loadLocal(this.value); });
    document.getElementById('remotePath').addEventListener('keydown', function(ev){ if (ev.key === 'Enter') loadRemote(this.value); });
    document.getElementById('btnClearJobs').addEventListener('click', function(){
      api('peer_jobs_clear', { method: 'POST', body: post({}) }).then(function(){ pollJobs(); });
    });
    // ---------- Arrastrar y soltar entre paneles ----------
    function enqueueItems(dir, items){
      if (!state.peer) { alert('Primero conecta una computadora (busca arriba).'); return; }
      if (!items.length) return;
      var dest = dir === 'push' ? state.remotePath : state.localPath;
      if (!dest) { alert('En el otro lado entra primero a una carpeta.'); return; }
      api('peer_enqueue', { method: 'POST', body: post({ peer: state.peer, dir: dir, dest: dest, items: JSON.stringify(items) }) }).then(function(j){
        if (!j.ok) { alert(j.error || 'Error'); return; }
        pollJobs();
      });
    }
    var dragItem = null;
    document.addEventListener('dragstart', function(e){
      var tr = e.target && e.target.closest ? e.target.closest('tr[data-drag]') : null;
      if (!tr) return;
      dragItem = { side: tr.getAttribute('data-side'), path: tr.getAttribute('data-path'), name: '', size: null };
      var cb = tr.querySelector('input.sel');
      if (cb) { dragItem.name = cb.getAttribute('data-name'); dragItem.size = cb.getAttribute('data-size') === '' ? null : Number(cb.getAttribute('data-size')); }
      e.dataTransfer.effectAllowed = 'copy';
      try { e.dataTransfer.setData('text/plain', 'nexa-file'); } catch (err) {}
      tr.classList.add('dragging');
    });
    document.addEventListener('dragend', function(){
      dragItem = null;
      document.querySelectorAll('.dragging').forEach(function(x){ x.classList.remove('dragging'); });
      document.querySelectorAll('.pane').forEach(function(p){ p.classList.remove('droptarget'); });
    });
    function uploadOsFiles(files){
      if (!state.localPath) { alert('Primero entra a una carpeta en el panel de esta computadora.'); return; }
      var list = Array.prototype.slice.call(files), chain = Promise.resolve(), ok = 0;
      list.forEach(function(f){
        chain = chain.then(function(){
          var fd = new FormData(); fd.set('action', 'upload'); fd.set('path', state.localPath); fd.set('file', f);
          return fetch('index.php?api=1', { method: 'POST', body: fd }).then(function(r){ return r.json(); }).then(function(j){ if (j.ok) ok++; }).catch(function(){});
        });
      });
      chain.then(function(){ loadLocal(state.localPath); if (list.length) alert('Subidos ' + ok + ' de ' + list.length + ' archivo(s) a esta computadora.'); });
    }
    [['localList', 'local'], ['remoteList', 'remote']].forEach(function(pair){
      var box = document.getElementById(pair[0]), side = pair[1];
      box.addEventListener('dragover', function(e){ e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; box.closest('.pane').classList.add('droptarget'); });
      box.addEventListener('dragleave', function(e){ if (!box.contains(e.relatedTarget)) box.closest('.pane').classList.remove('droptarget'); });
      box.addEventListener('drop', function(e){
        e.preventDefault();
        box.closest('.pane').classList.remove('droptarget');
        if (dragItem && dragItem.side !== side) {
          var it = dragItem; dragItem = null;
          enqueueItems(it.side === 'local' ? 'push' : 'pull', [{ path: it.path, name: it.name, size: it.size }]);
          return;
        }
        dragItem = null;
        if (e.dataTransfer.files && e.dataTransfer.files.length) {
          if (side === 'remote') { alert('Esos archivos vienen de tu escritorio: soltalos primero en el panel de esta computadora y despues arrastralos al otro panel.'); return; }
          uploadOsFiles(e.dataTransfer.files);
        }
      });
    });
    loadLocal('');
    loadPeers();
    pollJobs();
    </script>
    <?php
    page_foot();
    exit;
}

if ($action === 'img_ui') {
    page_head('Nexa Files - Compresor de imagenes');
    page_nav();
    $initial = array();
    if ($path !== '' && is_file($path)) {
        $gi = @getimagesize($path);
        if ($gi !== false) $initial[] = array('path' => $path, 'w' => $gi[0], 'h' => $gi[1], 'size' => filesize($path));
    }
    ?>
    <style>
      .imgwrap{display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap}
      .imgpanel{width:320px;flex-shrink:0}
      .imgmain{flex:1;min-width:320px}
      .presets{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px}
      .presetb{background:var(--panel2);border:1px solid var(--line);color:var(--ink);padding:10px;border-radius:8px;cursor:pointer;font-size:13.5px}
      .presetb.active{border-color:var(--amber);color:var(--amber);background:rgba(232,163,61,.08)}
      input[type=range]{width:100%;accent-color:var(--amber)}
      .savepct{color:#4ADE80;font-weight:800}
      .growpct{color:var(--red);font-weight:700}
      td img.thumb{width:54px;height:40px;object-fit:cover;border-radius:6px;border:1px solid var(--line);vertical-align:middle}
      @media (max-width:900px){.imgpanel{width:100%}}
    </style>
    <div class="imgwrap">
      <div class="bar imgpanel">
        <strong><i class="ph ph-sliders-horizontal"></i> Compresión de calidad</strong>
        <div class="presets" style="margin-top:10px">
          <button type="button" class="presetb" data-q="30">Baja (30%)</button>
          <button type="button" class="presetb active" data-q="65">Web (65%)</button>
          <button type="button" class="presetb" data-q="85">Alta (85%)</button>
          <button type="button" class="presetb" data-q="100">Original (100%)</button>
        </div>
        <p style="margin:8px 0 4px"><label>Manual: <b id="qval">65%</b></label>
        <input type="range" id="quality" min="5" max="100" value="65"></p>
        <hr>
        <strong><i class="ph ph-gear-six"></i> Ajustes avanzados</strong>
        <p style="margin:10px 0 4px"><label>Formato de salida</label><br>
        <select id="format" style="width:100%">
          <option value="webp">WebP (recomendado)</option>
          <option value="jpg">JPEG (universal)</option>
          <option value="png">PNG (sin pérdida)</option>
        </select></p>
        <p style="margin:10px 0 4px"><label>Ancho máximo (píxeles)</label><br>
        <input type="number" id="maxwidth" min="0" placeholder="0 = tamaño original" style="width:100%"></p>
        <p class="mut" style="margin:4px 0 0">PNG es sin pérdida: ahí la calidad no aplica; solo el ancho máximo reduce el peso. El resultado se guarda junto a cada original con sufijo <code>_opt</code>.</p>
      </div>
      <div class="bar imgmain">
        <strong><i class="ph ph-images"></i> Imágenes a comprimir</strong>
        <span class="mut" id="imgcount"></span>
        <p style="margin:10px 0">
          <input type="text" id="addpath" placeholder="Ruta completa de una imagen de la PC (ej. F:\Fotos\playa.jpg)" style="min-width:320px">
          <button class="ghost" onclick="addPath()"><i class="ph ph-plus"></i> Añadir</button>
          <button onclick="compressAll()" id="btnall"><i class="ph ph-file-image"></i> Comprimir todo</button>
          <button class="ghost" onclick="clearList()"><i class="ph ph-trash"></i> Vaciar lista</button>
        </p>
        <p class="mut" style="margin:0 0 8px">Consejo: en el explorador marca varias imágenes y usa <strong>Comprimir imágenes</strong> en la barra Lote: llegan acá solas.</p>
        <div id="imgsummary" class="mut" style="margin-bottom:8px"></div>
        <table>
          <tr><th></th><th>Archivo</th><th>Resolución</th><th>Original</th><th>Optimizado</th><th>Ahorro</th><th>Acción</th></tr>
          <tbody id="imgrows"></tbody>
        </table>
        <p class="mut" id="imgempty">Todavía no hay imágenes en la lista.</p>
      </div>
    </div>
    <script>
    var imgList = <?php echo json_encode($initial); ?>;
    try {
      var stored = localStorage.getItem('nexa_img_list');
      if (stored) { JSON.parse(stored).forEach(function(p){ if (!imgList.find(function(x){return x.path===p;})) imgList.push({path:p, w:null, h:null, size:null}); }); localStorage.removeItem('nexa_img_list'); }
    } catch(e) {}
    function fmtB(n){ if (n === null || n === undefined) return '…'; if (n === 0) return '0 B'; var i = Math.floor(Math.log(n)/Math.log(1024)); return (n/Math.pow(1024,i)).toFixed(1) + ' ' + ['B','KB','MB','GB'][i]; }
    function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/"/g,'&quot;'); }
    function render(){
      var tb = document.getElementById('imgrows'); tb.innerHTML = '';
      document.getElementById('imgempty').style.display = imgList.length ? 'none' : 'block';
      document.getElementById('imgcount').textContent = imgList.length ? ' — ' + imgList.length + ' en la lista' : '';
      imgList.forEach(function(it, ix){
        var tr = document.createElement('tr');
        var res = (it.w ? it.w + 'x' + it.h : '…') + (it.w_out ? ' → ' + it.w_out + 'x' + it.h_out : '');
        var out = it.size_out !== undefined && it.size_out !== null ? '<b>' + fmtB(it.size_out) + '</b>' : '—';
        var sav = '—';
        if (it.saving !== undefined && it.saving !== null) sav = it.saving >= 0 ? '<span class="savepct">' + it.saving + '%</span>' : '<span class="growpct">+' + Math.abs(it.saving) + '%</span>';
        var act = '<a class="act" href="index.php?action=view&path=' + encodeURIComponent(it.path) + '"><i class="ph ph-eye"></i> Ver</a>';
        if (it.output) act += ' <a class="act" href="index.php?action=download&path=' + encodeURIComponent(it.output) + '"><i class="ph ph-download-simple"></i> Descargar</a>';
        if (it.error) act += ' <span class="err">' + esc(it.error) + '</span>';
        act += ' <button class="ghost" onclick="removeItem(' + ix + ')">Quitar</button>';
        tr.innerHTML = '<td><img class="thumb" src="index.php?action=view&path=' + encodeURIComponent(it.path) + '"></td>'
          + '<td>' + esc(it.path.split('\\').pop()) + '<br><span class="mut">' + esc(it.path) + '</span></td>'
          + '<td><span class="pill">' + res + '</span></td>'
          + '<td>' + fmtB(it.size) + '</td><td>' + out + '</td><td>' + sav + '</td><td>' + act + '</td>';
        tb.appendChild(tr);
      });
      var tin = 0, tout = 0, done = 0;
      imgList.forEach(function(it){ if (it.size) tin += it.size; if (it.size_out) { tout += it.size_out; done++; } });
      document.getElementById('imgsummary').innerHTML = done ? ('Optimizadas: <b>' + done + '</b> · Total: ' + fmtB(tin) + ' → <b>' + fmtB(tout) + '</b> (ahorro ' + (tin > 0 ? Math.round((1 - tout/tin) * 100) : 0) + '%)') : '';
    }
    function removeItem(ix){ imgList.splice(ix, 1); render(); }
    function clearList(){ imgList = []; render(); }
    function addPath(){
      var v = document.getElementById('addpath').value.trim(); if (!v) return;
      fetch('index.php?api=1&action=img_info&path=' + encodeURIComponent(v)).then(r => r.json()).then(function(j){
        if (!j.ok) { alert('No se pudo agregar: ' + (j.error || 'error')); return; }
        if (!imgList.find(function(x){ return x.path === j.path; })) imgList.push({path: j.path, w: j.w, h: j.h, size: j.size});
        document.getElementById('addpath').value = ''; render();
      });
    }
    function compressAll(){
      if (!imgList.length) { alert('La lista está vacía.'); return; }
      var btn = document.getElementById('btnall'); btn.disabled = true; btn.textContent = 'Comprimiendo…';
      var body = new URLSearchParams();
      body.set('action', 'img_compress');
      body.set('paths', JSON.stringify(imgList.map(function(x){ return x.path; })));
      body.set('format', document.getElementById('format').value);
      body.set('quality', document.getElementById('quality').value);
      body.set('maxwidth', document.getElementById('maxwidth').value || '0');
      fetch('index.php?api=1', {method: 'POST', body: body}).then(r => r.json()).then(function(j){
        btn.disabled = false; btn.innerHTML = '<i class="ph ph-file-image"></i> Comprimir todo';
        if (!j.ok) { alert('Error: ' + (j.error || 'desconocido')); return; }
        j.results.forEach(function(r){
          var it = imgList.find(function(x){ return x.path === r.input; });
          if (it) { it.output = r.output || null; it.size_out = r.size_out || null; it.saving = (r.saving !== undefined ? r.saving : null); it.w_out = r.w_out || null; it.h_out = r.h_out || null; it.error = r.ok ? null : (r.error || 'error'); if (r.size_in) it.size = r.size_in; if (r.w) { it.w = r.w; it.h = r.h; } }
        });
        render();
      }).catch(function(e){ btn.disabled = false; btn.textContent = 'Comprimir todo'; alert('Error de red.'); });
    }
    var q = document.getElementById('quality');
    function syncQ(){ document.getElementById('qval').textContent = q.value + '%'; document.querySelectorAll('.presetb').forEach(function(b){ b.classList.toggle('active', b.getAttribute('data-q') === q.value); }); }
    q.addEventListener('input', syncQ);
    document.querySelectorAll('.presetb').forEach(function(b){ b.addEventListener('click', function(){ q.value = b.getAttribute('data-q'); syncQ(); }); });
    imgList.forEach(function(it){
      if (it.size === null) fetch('index.php?api=1&action=img_info&path=' + encodeURIComponent(it.path)).then(r => r.json()).then(function(j){ if (j.ok) { it.w = j.w; it.h = j.h; it.size = j.size; render(); } });
    });
    render();
    </script>
    <?php
    page_foot();
    exit;
}

if ($action === 'convert_ui') {
    page_head('Nexa Files - Convertidor');
    page_nav();
    $tools = media_tools_info();
    $prefill = is_file($path) ? $path : '';
    ?>
    <style>
    .pbar{height:14px;background:#0b1120;border:1px solid var(--line);border-radius:999px;overflow:hidden;min-width:170px}
    .pfill{height:100%;width:0%;border-radius:999px;background:linear-gradient(90deg,#b45309,var(--acc));transition:width .6s ease;position:relative}
    .pfill.anim{background-image:linear-gradient(45deg,rgba(255,255,255,.22) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.22) 50%,rgba(255,255,255,.22) 75%,transparent 75%);background-size:14px 14px,100% 100%;animation:stripes .7s linear infinite}
    @keyframes stripes{from{background-position:0 0,0 0}to{background-position:14px 0,0 0}}
    .spin{display:inline-block;animation:rot 1s linear infinite}
    @keyframes rot{to{transform:rotate(360deg)}}
    .st{display:inline-flex;align-items:center;gap:5px;border-radius:999px;padding:3px 10px;font-size:12px;font-weight:700;border:1px solid var(--line)}
    .st.queued{color:#93c5fd}.st.running{color:var(--acc2);border-color:#57451c;background:#2b2110}
    .st.done{color:var(--ok)}.st.error{color:#f87171}.st.cancelled{color:var(--mut)}
    .joblog{display:none;width:100%}
    </style>
    <div class="bar">
      <strong><i class="ph ph-arrows-left-right"></i> Convertidor <span class="pill"><i class="ph ph-queue"></i> Cola profesional</span></strong>
      <?php if (!$tools['ok']): ?>
        <p class="err"><i class="ph ph-warning"></i> FFmpeg no esta completo en esta PC: no se puede convertir.</p>
      <?php else: ?>
        <p class="mut" style="margin:6px 0 0"><i class="ph ph-check-circle"></i> <?php echo h($tools['ffmpeg_version']); ?></p>
      <?php endif; ?>
      <p class="mut">Agrega archivos, elegi el formato y la cola los convierte <strong>uno a uno, en orden</strong>, con progreso en vivo. Podes cancelar cualquier trabajo, incluso el que esta en curso.</p>
      <p>
        <input type="text" id="addpath" placeholder="Ruta completa del video o audio" style="min-width:420px" value="<?php echo h($prefill); ?>">
        <select id="addpreset">
          <option value="mp4">MP4 (H.264)</option><option value="mp4_720">MP4 720p</option>
          <option value="webm">WebM</option><option value="gif">GIF</option>
          <option value="mp3">MP3 (solo audio)</option><option value="m4a">M4A</option>
          <option value="wav">WAV</option><option value="ogg">OGG</option>
        </select>
        <input type="text" id="addstart" placeholder="Desde (seg)" style="min-width:100px;width:110px">
        <input type="text" id="adddur" placeholder="Duracion (seg)" style="min-width:110px;width:120px">
        <button id="btnAdd"><i class="ph ph-list-plus"></i> Agregar a la cola</button>
        <span id="addmsg" class="mut"></span>
      </p>
      <p>
        <button class="ghost" id="btnClear"><i class="ph ph-eraser"></i> Limpiar terminados</button>
        <span id="summary" class="mut"></span>
      </p>
    </div>
    <div id="jobs"></div>
    <script>
    function esc(s){ var d=document.createElement('div'); d.textContent=String(s==null?'':s); return d.innerHTML; }
    function post(p){ return fetch('index.php?api=1', {method:'POST', body: new URLSearchParams(p)}).then(r=>r.json()); }
    function fmtSize(n){ if(n==null) return '-'; var u=['B','KB','MB','GB'], i=0; while(n>=1024&&i<3){n/=1024;i++;} return n.toFixed(i?1:0)+' '+u[i]; }
    function fmtDur(s){ if(!s) return '-'; s=Math.round(+s); var h=Math.floor(s/3600), m=Math.floor((s%3600)/60), ss=s%60; return (h?h+':':'')+String(m).padStart(2,'0')+':'+String(ss).padStart(2,'0'); }
    var ST = {
      queued: '<span class="st queued"><i class="ph ph-clock"></i> En cola</span>',
      running: '<span class="st running"><i class="ph ph-spinner-gap spin"></i> Convirtiendo</span>',
      done: '<span class="st done"><i class="ph ph-check-circle"></i> Listo</span>',
      error: '<span class="st error"><i class="ph ph-x-circle"></i> Error</span>',
      cancelled: '<span class="st cancelled"><i class="ph ph-stop-circle"></i> Cancelado</span>'
    };
    function render(jobs){
      var el = document.getElementById('jobs');
      var counts = {queued:0, running:0, done:0, error:0, cancelled:0};
      jobs.forEach(function(j){ counts[j.status] = (counts[j.status]||0)+1; });
      document.getElementById('summary').textContent = jobs.length + ' trabajo(s): ' + counts.running + ' en curso, ' + counts.queued + ' en cola, ' + counts.done + ' listos, ' + counts.error + ' con error, ' + counts.cancelled + ' cancelados.';
      if (!jobs.length) { el.innerHTML = '<div class="bar mut"><i class="ph ph-queue"></i> La cola esta vacia. Agrega el primer archivo arriba, o selecciona varios en el explorador y pulsa Convertir.</div>'; return; }
      var html = '<table><thead><tr><th>Archivo</th><th>Formato</th><th>Estado</th><th style="width:26%">Progreso</th><th>Tamaño</th><th>Acciones</th></tr></thead><tbody>';
      jobs.forEach(function(j){
        var pct = j.status==='done' ? 100 : Math.max(0, Math.min(100, +j.progress||0));
        var bar = '<div class="pbar"><div class="pfill' + (j.status==='running' ? ' anim' : '') + '" style="width:' + pct + '%"></div></div>'
          + '<span class="mut">' + (j.status==='running' || j.status==='done' ? pct + '%' : '') + (j.total_sec ? ' · ' + fmtDur(j.out_sec) + ' / ' + fmtDur(j.total_sec) : '') + '</span>';
        var acts = '';
        if (j.status==='queued' || j.status==='running') acts += '<button class="ghost" onclick="cancelJob(\'' + j.id + '\')"><i class="ph ph-stop-circle"></i> Cancelar</button> ';
        if (j.status==='done') acts += '<a class="act" href="index.php?action=download&path=' + encodeURIComponent(j.output) + '"><i class="ph ph-download-simple"></i> Descargar</a> <a class="act media" href="index.php?action=media_ui&path=' + encodeURIComponent(j.output) + '"><i class="ph ph-play-circle"></i> Abrir</a> ';
        if (j.status==='error') acts += '<button class="ghost" onclick="toggleLog(\'' + j.id + '\')">Registro</button> ';
        if (j.status==='done' || j.status==='error' || j.status==='cancelled') acts += '<button class="ghost" onclick="removeJob(\'' + j.id + '\')"><i class="ph ph-trash"></i> Quitar</button>';
        html += '<tr><td><span class="fname"><i class="ph fic vid ph-file-video"></i><span>' + esc(j.name) + '<br><span class="mut" style="font-weight:400;font-size:12px">' + esc(j.input) + (j.status==='done' ? '<br>→ ' + esc(j.output) : '') + (j.error ? '<br><span class="err">' + esc(String(j.error).slice(0,220)) + '</span>' : '') + '</span></span></span></td>'
          + '<td><span class="pill">' + esc(j.preset.toUpperCase()) + '</span></td>'
          + '<td>' + (ST[j.status] || esc(j.status)) + '</td>'
          + '<td>' + bar + '</td>'
          + '<td>' + fmtSize(j.size) + (j.out_size ? ' → ' + fmtSize(j.out_size) : '') + '</td>'
          + '<td><span class="acts">' + acts + '</span><pre class="joblog" id="log-' + j.id + '"></pre></td></tr>';
      });
      html += '</tbody></table>';
      el.innerHTML = html;
    }
    function refresh(){ fetch('index.php?api=1&action=media_jobs').then(r=>r.json()).then(j=>{ if (j.ok) render(j.jobs); }); }
    function cancelJob(id){ post({action:'media_job_cancel', id:id}).then(function(){ setTimeout(refresh, 400); }); }
    function removeJob(id){ post({action:'media_job_remove', id:id}).then(refresh); }
    function toggleLog(id){
      var el = document.getElementById('log-' + id);
      if (el.style.display === 'block') { el.style.display = 'none'; return; }
      fetch('index.php?api=1&action=media_job_log&id=' + encodeURIComponent(id)).then(r=>r.json()).then(j=>{ el.textContent = j.ok ? j.log : ('Error: ' + j.error); el.style.display = 'block'; });
    }
    document.getElementById('btnAdd').onclick = function(){
      var p = document.getElementById('addpath').value.trim();
      var msg = document.getElementById('addmsg');
      if (!p) { msg.textContent = 'Pega la ruta de un archivo.'; return; }
      var body = {action:'media_enqueue', path:p, preset: document.getElementById('addpreset').value};
      var s = document.getElementById('addstart').value.trim(), d = document.getElementById('adddur').value.trim();
      if (s) body.start = s; if (d) body.duration = d;
      post(body).then(j=>{ msg.textContent = j.ok ? 'Agregado a la cola.' : ('Error: ' + j.error); if (j.ok) refresh(); });
    };
    document.getElementById('btnClear').onclick = function(){ post({action:'media_jobs_clear'}).then(refresh); };
    refresh();
    setInterval(refresh, 1200);
    </script>
    </body></html>
    <?php
    exit;
}

// ============ MULTIMEDIA (FFmpeg) ============
if ($action === 'media_ui') {
    page_head('Nexa Files - Multimedia');
    page_nav();
    $isFile = is_file($path) && is_media_file($path);
    $kind = $isFile ? media_kind($path) : '';
    $tools = media_tools_info();
    ?>
    <div class="bar">
      <strong><i class="ph ph-film-strip"></i> Multimedia <span class="pill">FFmpeg</span></strong>
      <?php if (!$tools['ok']): ?>
        <p class="err"><i class="ph ph-warning"></i> ffmpeg/ffprobe no se encontraron completos en esta PC.</p>
      <?php endif; ?>
      <p class="mut" style="margin:6px 0 0">
        <i class="ph ph-scissors"></i> ffmpeg: <code><?php echo h($tools['ffmpeg'] ? $tools['ffmpeg'] : 'no encontrado'); ?></code><br>
        <i class="ph ph-info"></i> ffprobe: <code><?php echo h($tools['ffprobe'] ? $tools['ffprobe'] : 'no encontrado'); ?></code><br>
        <span><?php echo h($tools['ffmpeg_version'] ? $tools['ffmpeg_version'] : ''); ?></span>
      </p>
    </div>
    <?php if ($isFile): ?>
    <div class="bar">
      <p style="margin:0 0 8px"><i class="ph <?php echo $kind === 'audio' ? 'ph-music-notes' : 'ph-film-slate'; ?>"></i>
      <strong><?php echo h(basename($path)); ?></strong> <span class="mut"><?php echo h($path); ?> · <?php echo h(fmt_size(@filesize($path))); ?></span></p>
      <?php if ($kind === 'video'): ?>
        <video id="player" controls preload="metadata" style="width:100%;max-height:62vh;background:#000;border-radius:10px"
          poster="<?php echo h(url_for(array('action' => 'media_thumb', 'path' => $path, 't' => '2'))); ?>"
          src="<?php echo h(url_for(array('action' => 'media_stream', 'path' => $path))); ?>"></video>
      <?php else: ?>
        <img alt="Forma de onda" style="width:100%;border-radius:10px;background:#111827" src="<?php echo h(url_for(array('action' => 'media_thumb', 'path' => $path))); ?>">
        <audio id="player" controls preload="metadata" style="width:100%;margin-top:10px"
          src="<?php echo h(url_for(array('action' => 'media_stream', 'path' => $path))); ?>"></audio>
      <?php endif; ?>
      <div id="minfo" class="mut" style="margin-top:10px">Cargando informacion…</div>
    </div>
    <div class="bar">
      <strong><i class="ph ph-arrows-left-right"></i> Convertir</strong>
      <p class="mut">El resultado se guarda junto al archivo original, con sufijo <code>_nexa</code>. Cada formato agrega un trabajo a la <strong>cola</strong>: se convierte en segundo plano y podes cancelarlo cuando quieras.</p>
      <p>
        <button class="ghost preset" data-p="mp4"><i class="ph ph-film-strip"></i> MP4 (H.264)</button>
        <button class="ghost preset" data-p="mp4_720"><i class="ph ph-monitor-play"></i> MP4 720p</button>
        <button class="ghost preset" data-p="webm"><i class="ph ph-globe"></i> WebM</button>
        <button class="ghost preset" data-p="gif"><i class="ph ph-image"></i> GIF</button>
        <button class="ghost preset" data-p="mp3"><i class="ph ph-music-notes"></i> MP3 (solo audio)</button>
        <button class="ghost preset" data-p="m4a"><i class="ph ph-music-note"></i> M4A</button>
        <button class="ghost preset" data-p="wav"><i class="ph ph-waveform"></i> WAV</button>
        <button class="ghost preset" data-p="ogg"><i class="ph ph-speaker-high"></i> OGG</button>
      </p>
      <p>
        <label class="mut">Desde (seg) <input type="text" id="cstart" placeholder="0" style="min-width:80px;width:80px"></label>
        <label class="mut">Duracion (seg) <input type="text" id="cdur" placeholder="todo" style="min-width:80px;width:80px"></label>
        <span id="cmsg" class="mut"></span>
      </p>
      <?php if ($kind === 'video'): ?>
      <p><strong><i class="ph ph-camera"></i> Fotograma</strong>
        <label class="mut">Segundo <input type="text" id="ftime" value="2" style="min-width:70px;width:70px"></label>
        <button class="ghost" id="btnFrame"><i class="ph ph-aperture"></i> Capturar como .jpg</button>
        <span id="fmsg" class="mut"></span></p>
      <?php endif; ?>
      <pre id="cout" style="display:none"></pre>
    </div>
    <div class="bar">
      <strong><i class="ph ph-queue"></i> Cola de conversion</strong>
      <span class="mut"> — los trabajos avanzan en segundo plano, uno a uno.</span>
      <p><a class="chip" href="index.php?action=convert_ui"><i class="ph ph-arrows-left-right"></i> Abrir el convertidor completo</a></p>
      <div id="queue"><span class="mut">Cargando cola…</span></div>
    </div>
    <script>
    var MPATH = <?php echo json_encode($path); ?>;
    function esc(s){ var d=document.createElement('div'); d.textContent=String(s==null?'':s); return d.innerHTML; }
    function fmtDur(s){ if(s==null) return '-'; s=Math.round(+s); var h=Math.floor(s/3600), m=Math.floor((s%3600)/60), ss=s%60; return (h?h+':':'') + String(m).padStart(2,'0') + ':' + String(ss).padStart(2,'0'); }
    fetch('index.php?api=1&action=media_info&path=' + encodeURIComponent(MPATH)).then(r=>r.json()).then(j=>{
      var el = document.getElementById('minfo');
      if (!j.ok) { el.textContent = 'Error: ' + j.error; return; }
      var f = j.format || {}, html = '';
      html += '<p style="margin:0 0 6px"><i class="ph ph-info"></i> Formato: <strong>' + esc(f.format_long_name || f.format_name || '-') + '</strong>'
        + ' · Duracion: <strong>' + fmtDur(f.duration) + '</strong>'
        + ' · Bitrate: <strong>' + (f.bit_rate ? Math.round(f.bit_rate/1000) + ' kbps' : '-') + '</strong></p>';
      html += '<table><tr><th>Tipo</th><th>Codec</th><th>Detalle</th></tr>';
      (j.streams||[]).forEach(function(st){
        var det = '-';
        if (st.codec_type === 'video') det = (st.width||'?') + 'x' + (st.height||'?') + (st.avg_frame_rate && st.avg_frame_rate !== '0/0' ? ' · ' + esc(st.avg_frame_rate) + ' fps' : '');
        if (st.codec_type === 'audio') det = (st.sample_rate||'?') + ' Hz · ' + (st.channels||'?') + ' canal(es)';
        html += '<tr><td>' + esc(st.codec_type) + '</td><td>' + esc(st.codec_long_name || st.codec_name) + '</td><td>' + det + '</td></tr>';
      });
      html += '</table>';
      el.innerHTML = html;
    });
    function post(p){ return fetch('index.php?api=1', {method:'POST', body: new URLSearchParams(p)}).then(r=>r.json()); }
    document.querySelectorAll('.preset').forEach(function(b){
      b.onclick = function(){
        var msg = document.getElementById('cmsg'), out = document.getElementById('cout');
        out.style.display = 'none';
        var p = {action:'media_enqueue', path: MPATH, preset: b.dataset.p};
        var s = document.getElementById('cstart').value.trim(), d = document.getElementById('cdur').value.trim();
        if (s) p.start = s; if (d) p.duration = d;
        msg.textContent = 'Agregando a la cola…';
        post(p).then(j=>{
          msg.innerHTML = j.ok ? '<i class="ph ph-check"></i> En cola: se convierte en segundo plano, mira el progreso abajo.' : ('Error: ' + j.error);
          refreshQueue();
        }).catch(e=>{ msg.textContent = 'Error de red: ' + e; });
      };
    });
    var ST2 = {
      queued: '<span class="st queued"><i class="ph ph-clock"></i> En cola</span>',
      running: '<span class="st running"><i class="ph ph-spinner-gap spin"></i> Convirtiendo</span>',
      done: '<span class="st done"><i class="ph ph-check-circle"></i> Listo</span>',
      error: '<span class="st error"><i class="ph ph-x-circle"></i> Error</span>',
      cancelled: '<span class="st cancelled"><i class="ph ph-stop-circle"></i> Cancelado</span>'
    };
    function cancelJob2(id){ post({action:'media_job_cancel', id:id}).then(function(){ setTimeout(refreshQueue, 400); }); }
    function refreshQueue(){
      fetch('index.php?api=1&action=media_jobs').then(r=>r.json()).then(j=>{
        var el = document.getElementById('queue');
        if (!j.ok) { el.textContent = 'Error: ' + j.error; return; }
        if (!j.jobs.length) { el.innerHTML = '<span class="mut">La cola esta vacia.</span>'; return; }
        var html = '<table><thead><tr><th>Archivo</th><th>Formato</th><th>Estado</th><th style="width:30%">Progreso</th><th></th></tr></thead><tbody>';
        j.jobs.slice(0, 12).forEach(function(job){
          var pct = job.status==='done' ? 100 : Math.max(0, Math.min(100, +job.progress||0));
          html += '<tr><td>' + esc(job.name) + '</td><td><span class="pill">' + esc(job.preset.toUpperCase()) + '</span></td>'
            + '<td>' + (ST2[job.status] || esc(job.status)) + '</td>'
            + '<td><div class="pbar"><div class="pfill' + (job.status==='running' ? ' anim' : '') + '" style="width:' + pct + '%"></div></div><span class="mut">' + ((job.status==='running'||job.status==='done') ? pct + '%' : '') + '</span></td>'
            + '<td>' + ((job.status==='queued'||job.status==='running') ? '<button class="ghost" onclick="cancelJob2(\'' + job.id + '\')"><i class="ph ph-stop-circle"></i> Cancelar</button>' : (job.status==='done' ? '<a class="act" href="index.php?action=download&path=' + encodeURIComponent(job.output) + '">Descargar</a>' : '')) + '</td></tr>';
        });
        html += '</tbody></table>';
        el.innerHTML = html;
      });
    }
    refreshQueue();
    setInterval(refreshQueue, 1200);
    var bf = document.getElementById('btnFrame');
    if (bf) bf.onclick = function(){
      var t = document.getElementById('ftime').value || '2';
      post({action:'media_frame', path: MPATH, t: t}).then(j=>{
        document.getElementById('fmsg').innerHTML = j.ok ? ('<i class="ph ph-check"></i> Guardado: <code>' + esc(j.output) + '</code>') : ('Error: ' + j.error);
      });
    };
    </script>
    <?php else: ?>
    <div class="bar">
      <strong><i class="ph ph-question"></i> Como se usa</strong>
      <p>Desde el explorador de archivos, cualquier video o audio muestra la accion
      <span class="pill"><i class="ph ph-film-strip"></i> Multimedia</span>: ahi lo reproducis, ves su informacion
      tecnica (codec, resolucion, duracion, bitrate), capturas fotogramas y lo convertis a MP4, WebM, GIF, MP3, M4A, WAV u OGG con FFmpeg.</p>
      <p class="mut">Por API: <code>media_info</code>, <code>media_stream</code>, <code>media_thumb</code>,
      <code>media_convert</code> (POST, preset) y <code>media_frame</code> (POST, t), siempre con <code>path</code>.</p>
      <p><a class="chip" href="index.php"><i class="ph ph-folder-open"></i> Ir al explorador</a> <a class="chip" href="index.php?action=convert_ui"><i class="ph ph-arrows-left-right"></i> Abrir el convertidor (cola)</a></p>
    </div>
    <?php endif; ?>
    </body></html>
    <?php
    exit;
}

// ============ EDITOR DE CODIGO (estilo VS Code) ============
if ($action === 'code') {
    $openPath = is_file($path) ? $path : '';
    $startDir = is_dir($path) ? $path : (is_file($path) ? parent_path($path) : '');
    ?>
    <!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Nexa Code</title><link rel="stylesheet" href="assets/phosphor/regular/style.css"><link rel="stylesheet" href="assets/phosphor/fill/style.css"><style>
    *{box-sizing:border-box}body{margin:0;font-family:"Segoe UI",system-ui,Arial,sans-serif;background:#0d1526;color:#d4d4d4;height:100vh;display:flex;flex-direction:column}.ph,.ph-fill{vertical-align:-2px}
    #top{display:flex;align-items:center;gap:8px;background:#111827;padding:8px 12px;border-bottom:1px solid #263449;flex-wrap:wrap}
    #top .logo{color:#E8A33D;font-weight:700}
    button{background:#0e639c;color:#fff;border:0;border-radius:4px;padding:5px 10px;cursor:pointer;font-size:12px}
    button.ghost{background:#3c3c3c}button:disabled{opacity:.5;cursor:default}
    input[type=text]{background:#3c3c3c;color:#d4d4d4;border:1px solid #555;border-radius:4px;padding:5px 8px;font-size:12px}
    #main{flex:1;display:flex;min-height:0}
    #tree{width:290px;background:#111827;border-right:1px solid #263449;overflow:auto;padding:6px;font-size:13px}
    #tree .node{padding:2px 4px;white-space:nowrap;cursor:pointer;border-radius:3px}
    #tree .node:hover{background:#2a2d2e}#tree .dir{color:#dcb67a}#tree .file{color:#d4d4d4}
    #tree .kids{margin-left:14px;border-left:1px solid #333;padding-left:4px}
    #right{flex:1;display:flex;flex-direction:column;min-width:0}
    #tabs{display:flex;background:#252526;overflow-x:auto;min-height:35px}
    .tab{padding:8px 10px;font-size:12px;background:#2d2d2d;border-right:1px solid #1e1e1e;cursor:pointer;white-space:nowrap;color:#969696}
    .tab.on{background:#1e1e1e;color:#fff}.tab .x{margin-left:8px;color:#888}.tab .dot{color:#E8A33D}
    #findbar{display:none;gap:6px;padding:6px 10px;background:#252526;border-bottom:1px solid #333;align-items:center;flex-wrap:wrap}
    #edwrap{flex:1;position:relative;display:flex;min-height:0}
    #gutter{background:#1e1e1e;color:#858585;text-align:right;padding:10px 8px 10px 4px;font:13px/1.5 Consolas,monospace;overflow:hidden;user-select:none;min-width:44px}
    #codebox{flex:1;position:relative;overflow:hidden}
    #hl,#ta{margin:0;padding:10px;font:13px/1.5 Consolas,monospace;white-space:pre;overflow:auto;position:absolute;inset:0}
    #hl{pointer-events:none;color:#d4d4d4}
    #ta{background:transparent;color:transparent;caret-color:#fff;resize:none;border:0;outline:0;overflow:auto}
    #ta::selection{background:rgba(38,79,120,.55)}
    #status{display:flex;gap:16px;background:#b45309;color:#fff;font-size:12px;padding:5px 10px;flex-wrap:wrap}
    .kw{color:#569cd6}.str{color:#ce9178}.com{color:#6a9955;font-style:italic}.num{color:#b5cea8}.var{color:#9cdcfe}.tag{color:#4ec9b0}.fn{color:#dcdcaa}
    #empty{padding:30px;color:#888}
    </style></head><body>
    <div id="top">
      <span class="logo"><i class="ph-fill ph-code"></i> Nexa Code</span>
      <button id="btnSave"><i class="ph ph-floppy-disk"></i> Guardar (Ctrl+S)</button>
      <button class="ghost" id="btnNew"><i class="ph ph-file-plus"></i> Archivo nuevo</button>
      <input type="text" id="newpath" placeholder="Ruta del archivo nuevo" style="display:none;width:320px">
      <button class="ghost" id="btnFind"><i class="ph ph-magnifying-glass"></i> Buscar</button>
      <button class="ghost" id="btnWrap">Ajuste de linea</button>
      <button class="ghost" id="btnMinus">A-</button>
      <button class="ghost" id="btnPlus">A+</button>
      <a href="index.php" style="color:#fbbf24;font-size:12.5px;margin-left:auto;font-weight:600"><i class="ph ph-arrow-left"></i> Volver a Nexa Files</a>
    </div>
    <div id="findbar">
      <input type="text" id="fq" placeholder="Buscar">
      <input type="text" id="fr" placeholder="Reemplazar con">
      <button class="ghost" id="fNext">Siguiente</button>
      <button class="ghost" id="fRep">Reemplazar</button>
      <button class="ghost" id="fAll">Reemplazar todo</button>
      <span id="fmsg" style="font-size:12px;color:#aaa"></span>
    </div>
    <div id="main">
      <div id="tree"></div>
      <div id="right">
        <div id="tabs"></div>
        <div id="edwrap">
          <div id="gutter"></div>
          <div id="codebox"><pre id="hl"></pre><textarea id="ta" spellcheck="false" placeholder=""></textarea></div>
        </div>
        <div id="empty">Abri un archivo del arbol de la izquierda, o crea uno nuevo.</div>
      </div>
    </div>
    <div id="status"><span id="stPath">—</span><span id="stPos">Ln 1, Col 1</span><span id="stLang">—</span><span id="stSize">—</span><span id="stMsg"></span></div>
    <script>
    var API = 'index.php?api=1';
    function post(p){ return fetch(API, {method:'POST', body: new URLSearchParams(p)}).then(r => r.json()); }
    function get(p){ return fetch(API + '&' + new URLSearchParams(p)).then(r => r.json()); }
    function esc(s){ return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
    var KW = /\b(function|return|if|else|elseif|foreach|while|for|echo|print|class|extends|new|try|catch|throw|use|namespace|public|private|protected|static|const|var|let|async|await|switch|case|break|continue|default|typeof|instanceof|in|of|do|import|from|export|def|lambda|None|True|False|and|or|not|with|as|pass|global|include|require|require_once|include_once|isset|empty|array|list|die|exit|int|float|string|bool|void|null|true|false|select|insert|update|delete|where|table|create|values|into)\b/g;
    function highlight(code){
      var toks = [];
      function keep(html){ toks.push(html); return '\u0001' + (toks.length - 1) + '\u0002'; }
      var s = esc(code);
      s = s.replace(/(\/\*[\s\S]*?\*\/|\/\/[^\n]*|#[^\n]*|&lt;!--[\s\S]*?--&gt;)/g, function(m){ return keep('<span class="com">' + m + '</span>'); });
      s = s.replace(/(&quot;|")([^"\n]*)(")|\'([^\'\n]*)\'/g, function(m){ return keep('<span class="str">' + m + '</span>'); });
      s = s.replace(/(&lt;\?php|&lt;\?|\?&gt;|&lt;\/?[a-zA-Z][^&;\s]*)/g, function(m){ return keep('<span class="tag">' + m + '</span>'); });
      s = s.replace(/\$[a-zA-Z_][a-zA-Z0-9_]*/g, function(m){ return keep('<span class="var">' + m + '</span>'); });
      s = s.replace(KW, function(m){ return keep('<span class="kw">' + m + '</span>'); });
      s = s.replace(/\b(\d+(?:\.\d+)?)\b/g, function(m){ return keep('<span class="num">' + m + '</span>'); });
      s = s.replace(/([a-zA-Z_][a-zA-Z0-9_]*)(?=\()/g, function(m){ return keep('<span class="fn">' + m + '</span>'); });
      s = s.replace(/\u0001(\d+)\u0002/g, function(m, i){ return toks[+i]; });
      return s + '\n';
    }
    var tabs = {}, order = [], active = null, fontSize = 13, wrap = false;
    var ta = document.getElementById('ta'), hl = document.getElementById('hl'), gutter = document.getElementById('gutter');
    function langOf(p){ var e = (p.split('.').pop() || '').toLowerCase(); return ({php:'PHP',js:'JavaScript',json:'JSON',html:'HTML',css:'CSS',md:'Markdown',py:'Python',txt:'Texto',xml:'XML',sql:'SQL'})[e] || e.toUpperCase(); }
    function baseName(p){ return p.split('\\').pop(); }
    function renderTabs(){
      var el = document.getElementById('tabs'); el.innerHTML = '';
      order.forEach(function(p){
        var d = document.createElement('div'); d.className = 'tab' + (p === active ? ' on' : '');
        d.innerHTML = esc(baseName(p)) + (tabs[p].dirty ? ' <span class="dot">&#9679;</span>' : '') + ' <span class="x">&#10005;</span>';
        d.onclick = function(e){ if (e.target.className === 'x') closeTab(p); else activate(p); };
        el.appendChild(d);
      });
    }
    function sync(){
      if (!active) return;
      var v = ta.value;
      hl.innerHTML = highlight(v);
      var n = v.split('\n').length, g = '';
      for (var i = 1; i <= n; i++) g += i + '\n';
      gutter.textContent = g;
      var pos = ta.selectionStart, upto = v.slice(0, pos).split('\n');
      document.getElementById('stPos').textContent = 'Ln ' + upto.length + ', Col ' + (upto[upto.length - 1].length + 1);
      document.getElementById('stSize').textContent = v.length + ' caracteres · ' + n + ' lineas';
      hl.scrollTop = ta.scrollTop; hl.scrollLeft = ta.scrollLeft; gutter.scrollTop = ta.scrollTop;
    }
    function activate(p){
      if (active && tabs[active]) tabs[active].content = ta.value;
      active = p;
      ta.value = tabs[p].content;
      document.getElementById('stPath').textContent = p;
      document.getElementById('stLang').textContent = langOf(p);
      document.getElementById('empty').style.display = 'none';
      renderTabs(); sync(); ta.focus();
    }
    function closeTab(p){
      delete tabs[p]; order = order.filter(function(x){ return x !== p; });
      if (active === p) { active = null; ta.value = ''; hl.innerHTML = ''; gutter.textContent = ''; document.getElementById('stPath').textContent = '—'; if (order.length) activate(order[order.length - 1]); else document.getElementById('empty').style.display = 'block'; }
      renderTabs();
    }
    function openFile(p){
      if (tabs[p]) { activate(p); return; }
      get({action: 'read', path: p}).then(function(j){
        if (!j.ok) { document.getElementById('stMsg').textContent = 'Error: ' + j.error; return; }
        if (j.encoding !== 'utf-8') { document.getElementById('stMsg').textContent = 'Archivo binario: no editable en el editor.'; return; }
        tabs[p] = {content: j.content, dirty: false}; order.push(p); activate(p);
      });
    }
    function save(){
      if (!active) return;
      tabs[active].content = ta.value;
      post({action: 'write', path: active, content: ta.value}).then(function(j){
        document.getElementById('stMsg').textContent = j.ok ? ('Guardado ' + new Date().toLocaleTimeString() + ' (' + j.size + ' bytes)') : ('Error: ' + j.error);
        if (j.ok) { tabs[active].dirty = false; renderTabs(); }
      });
    }
    ta.addEventListener('input', function(){ if (active) { tabs[active].dirty = true; tabs[active].content = ta.value; renderTabs(); } sync(); });
    ta.addEventListener('scroll', sync);
    ta.addEventListener('keyup', sync); ta.addEventListener('click', sync);
    ta.addEventListener('keydown', function(e){
      if (e.key === 'Tab') { e.preventDefault(); var s = ta.selectionStart; ta.setRangeText('  ', s, ta.selectionEnd, 'end'); ta.dispatchEvent(new Event('input')); }
      if (e.key === 'Enter') {
        var pos = ta.selectionStart, before = ta.value.slice(0, pos), line = before.split('\n').pop(), indent = (line.match(/^\s*/) || [''])[0];
        if (/[{(\[:]\s*$/.test(line)) indent += '  ';
        e.preventDefault(); ta.setRangeText('\n' + indent, pos, ta.selectionEnd, 'end'); ta.dispatchEvent(new Event('input'));
      }
    });
    document.addEventListener('keydown', function(e){
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(); }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'f') { e.preventDefault(); document.getElementById('findbar').style.display = 'flex'; document.getElementById('fq').focus(); }
    });
    document.getElementById('btnSave').onclick = save;
    document.getElementById('btnWrap').onclick = function(){ wrap = !wrap; ta.style.whiteSpace = wrap ? 'pre-wrap' : 'pre'; hl.style.whiteSpace = wrap ? 'pre-wrap' : 'pre'; };
    document.getElementById('btnPlus').onclick = function(){ fontSize++; ta.style.fontSize = fontSize + 'px'; hl.style.fontSize = fontSize + 'px'; gutter.style.fontSize = fontSize + 'px'; };
    document.getElementById('btnMinus').onclick = function(){ fontSize--; ta.style.fontSize = fontSize + 'px'; hl.style.fontSize = fontSize + 'px'; gutter.style.fontSize = fontSize + 'px'; };
    document.getElementById('btnFind').onclick = function(){ var b = document.getElementById('findbar'); b.style.display = b.style.display === 'flex' ? 'none' : 'flex'; };
    document.getElementById('btnNew').onclick = function(){
      var inp = document.getElementById('newpath');
      if (inp.style.display === 'none') {
        inp.style.display = 'inline-block';
        inp.value = active ? active.replace(/\\[^\\]+$/, '') + '\\nuevo.txt' : 'C:\\nuevo.txt';
        inp.focus(); inp.select();
        document.getElementById('stMsg').textContent = 'Escribe la ruta y pulsa Archivo nuevo otra vez.';
        return;
      }
      var p = inp.value.trim(); if (!p) return;
      inp.style.display = 'none';
      post({action: 'write', path: p, content: ''}).then(function(j){
        if (!j.ok) { document.getElementById('stMsg').textContent = 'Error: ' + j.error; return; }
        buildTree(); openFile(p);
      });
    };
    function findNext(){
      var q = document.getElementById('fq').value; if (!q) return;
      var i = ta.value.indexOf(q, ta.selectionEnd);
      if (i < 0) i = ta.value.indexOf(q);
      document.getElementById('fmsg').textContent = i < 0 ? 'Sin resultados' : '';
      if (i >= 0) { ta.focus(); ta.setSelectionRange(i, i + q.length); sync(); }
    }
    document.getElementById('fNext').onclick = findNext;
    document.getElementById('fRep').onclick = function(){
      var q = document.getElementById('fq').value, r = document.getElementById('fr').value;
      if (ta.selectionStart !== ta.selectionEnd && ta.value.slice(ta.selectionStart, ta.selectionEnd) === q) { ta.setRangeText(r, ta.selectionStart, ta.selectionEnd, 'end'); ta.dispatchEvent(new Event('input')); }
      findNext();
    };
    document.getElementById('fAll').onclick = function(){
      var q = document.getElementById('fq').value, r = document.getElementById('fr').value; if (!q) return;
      ta.value = ta.value.split(q).join(r); ta.dispatchEvent(new Event('input'));
    };
    function node(label, cls){
      var d = document.createElement('div'); d.className = 'node ' + cls; d.textContent = label; return d;
    }
    function loadDir(container, dirPath){
      get({action: 'list', path: dirPath}).then(function(j){
        if (!j.ok) { container.textContent = 'Error: ' + j.error; return; }
        container.innerHTML = '';
        j.items.forEach(function(it){
          if (it.type === 'dir') {
            var d = node('▸ ' + it.name, 'dir');
            var kids = document.createElement('div'); kids.className = 'kids'; kids.style.display = 'none';
            var loaded = false;
            d.onclick = function(e){ e.stopPropagation(); var open = kids.style.display !== 'none'; kids.style.display = open ? 'none' : 'block'; d.textContent = (open ? '▸ ' : '▾ ') + it.name; if (!loaded && !open) { loaded = true; loadDir(kids, it.path); } };
            container.appendChild(d); container.appendChild(kids);
          } else {
            var f = node(it.name, 'file');
            f.onclick = function(e){ e.stopPropagation(); openFile(it.path); };
            container.appendChild(f);
          }
        });
        if (!j.items.length) container.innerHTML = '<div class="node" style="color:#666">(vacio)</div>';
      });
    }
    function buildTree(){
      var tree = document.getElementById('tree'); tree.innerHTML = '';
      var startDir = <?php echo json_encode($startDir); ?>;
      if (startDir) {
        var root = node('▾ ' + startDir, 'dir'); tree.appendChild(root);
        var kids = document.createElement('div'); kids.className = 'kids'; tree.appendChild(kids);
        loadDir(kids, startDir);
      } else {
        get({action: 'drives'}).then(function(j){
          (j.drives || []).forEach(function(drv){
            var rootPath = typeof drv === 'string' ? drv : drv.root;
            var d = node('▸ ' + rootPath, 'dir');
            var kids = document.createElement('div'); kids.className = 'kids'; kids.style.display = 'none';
            var loaded = false;
            d.onclick = function(){ var open = kids.style.display !== 'none'; kids.style.display = open ? 'none' : 'block'; d.textContent = (open ? '▸ ' : '▾ ') + rootPath; if (!loaded && !open) { loaded = true; loadDir(kids, rootPath); } };
            tree.appendChild(d); tree.appendChild(kids);
          });
        });
      }
    }
    buildTree();
    var openPath = <?php echo json_encode($openPath); ?>;
    if (openPath) openFile(openPath);
    </script>
    </body></html>
    <?php
    exit;
}

// Editor de texto
$editing = null;
if ($action === 'edit' && is_file($path)) {
    $size = filesize($path);
    if (is_text_file($path, $size)) {
        $c = file_get_contents($path);
        if (!mb_check_encoding($c, 'UTF-8')) $c = mb_convert_encoding($c, 'UTF-8', 'Windows-1252');
        $editing = $c;
    }
}

page_head('Nexa Files');
page_nav();
?>

<form method="get" action="index.php" class="bar">
  <input type="hidden" name="action" value="esearch_ui">
  <strong><i class="ph ph-magnifying-glass"></i> Buscar en TODA la PC (Everything):</strong>
  <input type="text" name="q" placeholder="nombre o parte, ej. chronicles o .apk">
  <button type="submit">Buscar</button>
  <span class="mut">Instantaneo con Everything; sin el, busqueda compatible (mas lenta).</span>
</form>

<?php if ($editing !== null): ?>
  <div class="bar"><strong>Editando:</strong> <code><?php echo h($path); ?></code></div>
  <textarea id="editor"><?php echo h($editing); ?></textarea>
  <p><button id="btnSave">Guardar</button>
  <a class="chip" href="<?php echo h(url_for(array('path' => parent_path($path)))); ?>">Volver</a>
  <span id="savemsg" class="mut"></span></p>
  <script>
  document.getElementById('btnSave').onclick = function(){
    var body = new URLSearchParams();
    body.set('action','write'); body.set('path', <?php echo json_encode($path); ?>);
    body.set('content', document.getElementById('editor').value);
    fetch('index.php?api=1', {method:'POST', body: body}).then(r => r.json()).then(j => {
      document.getElementById('savemsg').textContent = j.ok ? 'Guardado (' + j.size + ' bytes).' : ('Error: ' + j.error);
    });
  };
  </script>
<?php else: ?>
  <div class="bar">
    <strong><i class="ph ph-path"></i> Ruta:</strong> <?php echo $path === '' ? '(unidades)' : h($path); ?>
    <?php if ($path !== ''): ?>
      <br><a href="<?php echo h(url_for(array('path' => parent_path($path)))); ?>">&larr; Subir un nivel</a>
      <form method="get" action="index.php" style="display:inline;margin-left:14px">
        <input type="hidden" name="action" value="search_ui">
        <input type="hidden" name="path" value="<?php echo h($path); ?>">
        <input type="text" name="q" placeholder="Buscar dentro de esta carpeta (interna, mas lenta)" style="min-width:240px">
        <button type="submit" class="ghost">Buscar aqui</button>
      </form>
    <?php endif; ?>
  </div>

  <?php if ($path !== '' && is_dir($path)): ?>
  <div class="bar">
    <strong><i class="ph ph-stack"></i> Lote:</strong>
    <input type="text" id="dest" placeholder="Carpeta destino (copiar/mover) o nombre del .zip" style="min-width:320px">
    <button class="ghost" onclick="batch('copy')">Copiar</button>
    <button class="ghost" onclick="batch('rename')">Mover</button>
    <button class="ghost" onclick="batch('zip')">Zip</button>
    <select id="convpreset" title="Formato de conversion">
      <option value="mp4">MP4</option><option value="mp4_720">MP4 720p</option><option value="webm">WebM</option>
      <option value="gif">GIF</option><option value="mp3">MP3</option><option value="m4a">M4A</option>
      <option value="wav">WAV</option><option value="ogg">OGG</option>
    </select>
    <button onclick="batchConvert()"><i class="ph ph-arrows-left-right"></i> Convertir</button>
    <button class="ghost" onclick="batchImages()"><i class="ph ph-image"></i> Comprimir imágenes</button>
    <button class="ghost" onclick="batch('trash')">Papelera</button>
    <button class="danger" onclick="batchAskDelete()">Borrar…</button>
    <span id="batchmsg" class="mut"></span>
  </div>
  <table><tr><th><input type="checkbox" id="all"></th><th>Nombre</th><th>Tipo</th><th>Tamaño</th><th>Modificado</th><th>Acciones</th></tr>
  <?php foreach (scandir($path) as $name):
      if ($name === '.' || $name === '..') continue;
      $full = rtrim($path, '\\') . '\\' . $name;
      $isDir = is_dir($full);
      $isImg = !$isDir && preg_match('/\.(jpe?g|png|gif|webp|bmp|svg)$/i', $name);
      $kind = $isDir ? '' : media_kind($full);
      $extL = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if ($isDir) { $fic = 'folder'; $ficCls = ''; }
      elseif ($kind === 'video') { $fic = 'file-video'; $ficCls = 'vid'; }
      elseif ($kind === 'audio') { $fic = 'file-audio'; $ficCls = 'aud'; }
      elseif ($isImg) { $fic = 'file-image'; $ficCls = 'img'; }
      elseif (in_array($extL, array('zip','rar','7z','tar','gz'))) { $fic = 'file-zip'; $ficCls = 'zip'; }
      elseif (in_array($extL, array('php','js','ts','html','css','py','json','xml','sql','sh','bat','ps1'))) { $fic = 'file-code'; $ficCls = 'code'; }
      elseif (in_array($extL, array('pdf','doc','docx','txt','md','rtf','odt'))) { $fic = 'file-text'; $ficCls = 'doc'; }
      else { $fic = 'file'; $ficCls = ''; }
  ?>
    <tr>
      <td><input type="checkbox" class="sel" value="<?php echo h($full); ?>"></td>
      <td><span class="fname"><i class="ph fic <?php echo $ficCls; ?> ph-<?php echo $fic; ?>"></i><?php echo $isDir ? '<a href="' . h(url_for(array('path' => $full))) . '">' . h($name) . '</a>' : h($name); ?></span></td>
      <td><?php echo $isDir ? 'Carpeta' : ($kind === 'video' ? 'Video' : ($kind === 'audio' ? 'Audio' : 'Archivo')); ?></td>
      <td><?php echo $isDir ? '-' : h(fmt_size(@filesize($full))); ?></td>
      <td><?php echo h(date('Y-m-d H:i', @filemtime($full))); ?></td>
      <td>
        <?php if (!$isDir): ?>
          <span class="acts">
          <a class="act" href="<?php echo h(url_for(array('action' => 'edit', 'path' => $full))); ?>"><?php echo icon('pencil-simple'); ?>Editar</a>
          <a class="act" href="<?php echo h(url_for(array('action' => 'code', 'path' => $full))); ?>"><?php echo icon('code'); ?>Código</a>
          <?php if ($isImg) echo '<a class="act" href="' . h(url_for(array('action' => 'view', 'path' => $full))) . '">' . icon('eye') . 'Ver</a>'; ?>
          <?php if ($kind !== '') echo '<a class="act media" href="' . h(url_for(array('action' => 'media_ui', 'path' => $full))) . '">' . icon($kind === 'audio' ? 'music-notes' : 'film-strip') . 'Multimedia</a>'; ?>
          <?php if ($kind === 'video' || ($kind === 'audio' && $extL !== 'mp3')) echo '<button type="button" class="act mp3q" data-p="' . h($full) . '">' . icon('file-audio') . 'A MP3</button>'; ?>
          <?php if ($isImg) echo '<a class="act" href="' . h(url_for(array('action' => 'img_ui', 'path' => $full))) . '">' . icon('image') . 'Comprimir</a>'; ?>
          <a class="act" href="<?php echo h(url_for(array('action' => 'download', 'path' => $full))); ?>"><?php echo icon('download-simple'); ?>Descargar</a>
          </span>
        <?php endif; ?>
        <span class="acts">
        <a class="act" href="<?php echo h(url_for(array('action' => 'copy_form', 'path' => $full))); ?>"><?php echo icon('copy'); ?>Copiar</a>
        <a class="act" href="<?php echo h(url_for(array('action' => 'rename_form', 'path' => $full))); ?>"><?php echo icon('text-aa'); ?>Renombrar</a>
        <a class="act" href="<?php echo h(url_for(array('action' => 'confirm_delete', 'path' => $full))); ?>"><?php echo icon('trash'); ?>Borrar</a>
        </span>
      </td>
    </tr>
  <?php endforeach; ?>
  </table>

  <div class="bar">
    <form id="upform" enctype="multipart/form-data">
      <strong><i class="ph ph-upload-simple"></i> Subir archivo a esta carpeta:</strong>
      <input type="file" name="file" required> <button type="submit">Subir</button> <span id="upmsg" class="mut"></span>
    </form>
    <hr>
    <strong><i class="ph ph-plus"></i> Crear:</strong>
    <input type="text" id="newname" placeholder="nombre (ej. carpeta-nueva o archivo.txt)">
    <button onclick="doCreate('dir')">Carpeta</button>
    <button onclick="doCreate('file')">Archivo vacio</button>
    <span id="crmsg" class="mut"></span>
  </div>

  <div id="toast"></div>
  <div id="dropOverlay"><div class="in"><div class="big"><i class="ph ph-upload-simple"></i></div><p>Solta los archivos para subirlos a esta carpeta</p></div></div>
  <div id="modal"><div class="box">
    <h3>Borrar definitivamente</h3>
    <p id="modaltext"></p>
    <button class="danger" id="modalyes">Si, borrar</button>
    <button class="ghost" onclick="document.getElementById('modal').style.display='none'">Cancelar</button>
  </div></div>

  <script>
  var CUR = <?php echo json_encode($path); ?>;
  function post(params){ return fetch('index.php?api=1', {method:'POST', body: new URLSearchParams(params)}).then(r => r.json()); }
  function selected(){ return Array.prototype.map.call(document.querySelectorAll('.sel:checked'), function(c){ return c.value; }); }
  document.getElementById('all').onchange = function(){ var v = this.checked; document.querySelectorAll('.sel').forEach(function(c){ c.checked = v; }); };
  function toastShow(html){ var t = document.getElementById('toast'); t.innerHTML = html; t.classList.add('show'); setTimeout(function(){ t.classList.remove('show'); }, 6000); }
  function quickMp3(p){
    post({action:'media_enqueue', path: p, preset: 'mp3'}).then(function(j){
      if (j.ok) toastShow('<i class="ph ph-file-audio"></i> <b>En cola a MP3:</b> ' + j.jobs[0].output.split('\\').pop() + ' &nbsp;<a href="index.php?action=convert_ui">Ver Convertidor</a>');
      else toastShow('No se pudo encolar: ' + (j.error || 'error'));
    });
  }
  document.querySelectorAll('.mp3q').forEach(function(b){ b.addEventListener('click', function(){ quickMp3(b.getAttribute('data-p')); }); });
  function batchImages(){
    var items = selected().filter(function(p){ return /\.(jpe?g|png|webp|bmp|gif|tiff?|avif)$/i.test(p); });
    var msg = document.getElementById('batchmsg');
    if (!items.length) { msg.textContent = 'Marca al menos una imagen.'; return; }
    try { localStorage.setItem('nexa_img_list', JSON.stringify(items)); } catch(e) {}
    location.href = 'index.php?action=img_ui';
  }
  function batch(act){
    var items = selected();
    var msg = document.getElementById('batchmsg');
    if (!items.length) { msg.textContent = 'Marca al menos un elemento.'; return; }
    var dest = document.getElementById('dest').value.replace(/\//g, '\\');
    if ((act === 'copy' || act === 'rename') && !dest) { msg.textContent = 'Falta la carpeta destino.'; return; }
    if (act === 'zip' && !dest) { msg.textContent = 'Falta el nombre/ruta del .zip.'; return; }
    msg.textContent = 'Trabajando…';
    var chain = Promise.resolve();
    items.forEach(function(p){
      chain = chain.then(function(){
        if (act === 'copy' || act === 'rename') return post({action: act, path: p, to: dest.replace(/\\+$/,'') + '\\' + p.split('\\').pop()});
        if (act === 'zip') return post({action: 'zip', path: p, to: dest});
        return post({action: 'trash', path: p});
      });
    });
    chain.then(function(){ location.reload(); });
  }
  function batchConvert(){
    var items = selected();
    var msg = document.getElementById('batchmsg');
    if (!items.length) { msg.textContent = 'Marca al menos un archivo de video/audio.'; return; }
    msg.textContent = 'Agregando a la cola…';
    post({action:'media_enqueue', paths: JSON.stringify(items), preset: document.getElementById('convpreset').value}).then(function(j){
      if (!j.ok) { msg.textContent = 'Error: ' + j.error; return; }
      var extra = (j.skipped && j.skipped.length) ? ' (' + j.skipped.length + ' omitido(s): no eran multimedia)' : '';
      msg.innerHTML = 'En cola: ' + j.jobs.length + ' trabajo(s)' + extra + ' — <a href="index.php?action=convert_ui">ver el convertidor</a>';
    });
  }
  function batchAskDelete(){
    var items = selected();
    if (!items.length) { document.getElementById('batchmsg').textContent = 'Marca al menos un elemento.'; return; }
    document.getElementById('modaltext').textContent = 'Se borraran DEFINITIVAMENTE ' + items.length + ' elemento(s). No se puede deshacer.';
    document.getElementById('modal').style.display = 'flex';
    document.getElementById('modalyes').onclick = function(){
      var chain = Promise.resolve();
      items.forEach(function(p){ chain = chain.then(function(){ return post({action:'delete', path: p, confirm:'1'}); }); });
      chain.then(function(){ location.reload(); });
    };
  }
  function doCreate(kind){
    var name = document.getElementById('newname').value.trim();
    if (!name) return;
    var full = CUR.replace(/\\+$/,'') + '\\' + name;
    var p = kind === 'dir' ? post({action:'mkdir', path: full}) : post({action:'write', path: full, content:''});
    p.then(j => { if (j.ok) location.reload(); else document.getElementById('crmsg').textContent = j.error; });
  }
  document.getElementById('upform').onsubmit = function(){
    var fd = new FormData(this);
    fd.set('action','upload'); fd.set('path', CUR);
    fetch('index.php?api=1', {method:'POST', body: fd}).then(r => r.json()).then(j => {
      if (j.ok) location.reload(); else document.getElementById('upmsg').textContent = j.error;
    });
    return false;
  };
  // Arrastrar y soltar archivos del escritorio para subirlos a esta carpeta
  (function(){
    var overlay = document.getElementById('dropOverlay');
    if (!overlay) return;
    var depth = 0;
    function uploadFiles(files){
      var list = Array.prototype.slice.call(files);
      if (!list.length) return;
      var msg = document.getElementById('upmsg');
      var chain = Promise.resolve(), done = 0, failed = 0;
      list.forEach(function(f){
        chain = chain.then(function(){
          msg.innerHTML = '<span class="spin"><i class="ph ph-circle-notch"></i></span> Subiendo ' + (done + failed + 1) + ' de ' + list.length + ': ' + f.name;
          var fd = new FormData();
          fd.set('action', 'upload'); fd.set('path', CUR); fd.set('file', f);
          return fetch('index.php?api=1', { method: 'POST', body: fd }).then(function(r){ return r.json(); }).then(function(j){ if (j.ok) done++; else failed++; }).catch(function(){ failed++; });
        });
      });
      chain.then(function(){
        if (failed === 0) { toastShow('<i class="ph ph-check-circle"></i> <b>' + done + ' archivo(s) subidos</b> a esta carpeta.'); setTimeout(function(){ location.reload(); }, 800); }
        else { msg.textContent = 'Subidos ' + done + ' de ' + list.length + ' (' + failed + ' con error).'; setTimeout(function(){ location.reload(); }, 1600); }
      });
    }
    window.addEventListener('dragenter', function(e){ e.preventDefault(); depth++; overlay.classList.add('show'); });
    window.addEventListener('dragover', function(e){ e.preventDefault(); });
    window.addEventListener('dragleave', function(e){ e.preventDefault(); depth--; if (depth <= 0) { depth = 0; overlay.classList.remove('show'); } });
    window.addEventListener('drop', function(e){ e.preventDefault(); depth = 0; overlay.classList.remove('show'); if (e.dataTransfer) uploadFiles(e.dataTransfer.files); });
  })();
  </script>
  <?php elseif ($path !== ''): ?>
    <p>La ruta no existe o no es una carpeta: <?php echo h($path); ?></p>
  <?php else: ?>
    <p class="mut">Elige una unidad para empezar.</p>
  <?php endif; ?>
<?php endif; ?>
</body></html>
