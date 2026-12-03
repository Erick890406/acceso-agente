<?php
// ============================================================
//  NEXA FILES v2.3.2
//  (v2.3.2: busqueda global afinada: primero es.exe, la CLI oficial
//   de Everything, con rutas exactas a nivel de archivo; el lector
//   HTML queda como respaldo y ahora tambien complementa parciales.)
//  (v2.3.1: el lector de resultados de Everything acepta mas
//   formatos de pagina: enlaces o rutas en el texto.)
//  (v2.3: los secretos viven en secret.php, fuera de los paquetes
//   de actualizacion; config.php lo carga si existe.)
//  (v2.2: la API acepta tambien Authorization: Bearer, ademas de
//   X-Nexa-Token y el parametro token.)
//  (v2.1: editor de codigo integrado estilo VS Code.)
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
    return $given !== '' && hash_equals(NEXA_TOKEN, $given);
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

if (!token_ok()) {
    if ($isApi) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => false, 'error' => 'Token invalido o ausente.'));
        exit;
    }
    ?>
    <!doctype html><html lang="es"><head><meta charset="utf-8">
    <title>Nexa Files - Acceso</title>
    <style>body{font-family:Segoe UI,Arial,sans-serif;background:#111827;color:#e5e7eb;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
    .box{background:#1f2937;padding:32px;border-radius:12px;width:320px}input{width:100%;padding:10px;margin:12px 0;border-radius:6px;border:1px solid #374151;background:#111827;color:#fff;box-sizing:border-box}
    button{width:100%;padding:10px;border:0;border-radius:6px;background:#E8A33D;color:#111;font-weight:700;cursor:pointer}.err{color:#f87171}</style></head>
    <body><form class="box" method="post"><h2>&#9673; Nexa Files</h2>
    <p>Ingresa el token de acceso (esta en <code>config.php</code>).</p>
    <?php if (!empty($loginError)) echo '<p class="err">' . htmlspecialchars($loginError) . '</p>'; ?>
    <input type="password" name="login_token" placeholder="Token" autofocus>
    <button type="submit">Entrar</button></form></body></html>
    <?php
    exit;
}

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
if ($isApi || $action === 'download' || $action === 'view') {
    switch ($action) {
        case 'drives': {
            $out = array();
            foreach (drives_list() as $d) {
                $out[] = array('root' => $d, 'free' => @disk_free_space($d), 'total' => @disk_total_space($d));
            }
            api_out(array('ok' => true, 'drives' => $out));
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
                'exec_enabled' => NEXA_ALLOW_EXEC,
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
                        fclose($pipes[2]);
                        proc_close($proc);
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
            $bases = array();
            if (NEXA_EVERYTHING_URL !== '') $bases[] = rtrim(NEXA_EVERYTHING_URL, '/');
            $bases[] = 'http://127.0.0.1:70';
            $bases[] = 'http://192.168.1.10:70';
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
            if ($html === null) api_err('Everything no responde (' . $lastErr . '). Revisa que este abierto, con el servidor HTTP habilitado y escuchando en esta PC.');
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
        default:
            api_err('Accion desconocida: ' . $action);
    }
}

// ---------- Interfaz web ----------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url_for($params) { return 'index.php?' . http_build_query($params); }
function page_head($title) {
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>' . h($title) . '</title><style>
    body{font-family:Segoe UI,Arial,sans-serif;margin:24px;background:#0f172a;color:#e5e7eb}
    a{color:#fbbf24;text-decoration:none}a:hover{text-decoration:underline}
    table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid #1f2937;padding:7px 9px;text-align:left}
    .chip{display:inline-block;background:#1f2937;border:1px solid #374151;border-radius:999px;padding:5px 12px;margin:2px;color:#fbbf24}
    .bar{background:#1f2937;border:1px solid #374151;border-radius:8px;padding:12px;margin:14px 0}
    input[type=text],textarea,select{background:#111827;color:#e5e7eb;border:1px solid #374151;border-radius:6px;padding:8px;box-sizing:border-box}
    input[type=text]{min-width:280px}textarea{width:100%;height:55vh;font-family:Consolas,monospace}
    button{background:#E8A33D;color:#111;border:0;border-radius:6px;padding:8px 14px;font-weight:700;cursor:pointer}
    button.danger{background:#b91c1c;color:#fff}button.ghost{background:#374151;color:#e5e7eb}
    .mut{color:#9ca3af}code{color:#fca5a5}pre{background:#111827;border:1px solid #374151;border-radius:8px;padding:12px;overflow:auto;max-height:60vh}
    #modal{position:fixed;inset:0;background:rgba(0,0,0,.7);display:none;align-items:center;justify-content:center}
    #modal .box{background:#1f2937;border:1px solid #374151;border-radius:12px;padding:24px;max-width:520px;width:92%}
    </style></head><body>';
}
function page_nav() {
    echo '<h2>&#9673; Nexa Files <span class="mut">v2.3.2</span></h2><p>';
    foreach (drives_list() as $d) echo '<a class="chip" href="' . h(url_for(array('path' => $d))) . '">' . h($d) . '</a> ';
    echo '<a class="chip" href="' . h(url_for(array('action' => 'code'))) . '">Editor</a> ';
    echo '<a class="chip" href="' . h(url_for(array('action' => 'console'))) . '">Consola</a> ';
    echo '<a class="chip" href="' . h(url_for(array('action' => 'log_ui'))) . '">Registro</a> ';
    echo '<a class="chip" href="?logout=1">Salir</a></p>';
}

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
      <strong>Consola de comandos (cmd de Windows)</strong>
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
    echo '<div class="bar"><strong>Registro de acciones (API)</strong><pre id="log" class="mut">Cargando…</pre></div>';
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
      st.textContent = j.results.length + ' resultado(s)' + (j.total ? ' de ' + j.total + ' en total' : '') + '.';
      var tb = document.getElementById('rows');
      j.results.forEach(function(it){
        var parent = it.path.replace(/\\[^\\]+$/, '');
        var acts = '';
        if (it.type === 'dir') acts = '<a href="index.php?path=' + encodeURIComponent(it.path) + '">Abrir</a>';
        else acts = '<a href="index.php?action=edit&path=' + encodeURIComponent(it.path) + '">Editar</a> · <a href="index.php?action=download&path=' + encodeURIComponent(it.path) + '">Descargar</a>';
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

// ============ EDITOR DE CODIGO (estilo VS Code) ============
if ($action === 'code') {
    $openPath = is_file($path) ? $path : '';
    $startDir = is_dir($path) ? $path : (is_file($path) ? parent_path($path) : '');
    ?>
    <!doctype html><html lang="es"><head><meta charset="utf-8"><title>Nexa Code</title><style>
    *{box-sizing:border-box}body{margin:0;font-family:Segoe UI,Arial,sans-serif;background:#1e1e1e;color:#d4d4d4;height:100vh;display:flex;flex-direction:column}
    #top{display:flex;align-items:center;gap:8px;background:#252526;padding:6px 10px;border-bottom:1px solid #333;flex-wrap:wrap}
    #top .logo{color:#E8A33D;font-weight:700}
    button{background:#0e639c;color:#fff;border:0;border-radius:4px;padding:5px 10px;cursor:pointer;font-size:12px}
    button.ghost{background:#3c3c3c}button:disabled{opacity:.5;cursor:default}
    input[type=text]{background:#3c3c3c;color:#d4d4d4;border:1px solid #555;border-radius:4px;padding:5px 8px;font-size:12px}
    #main{flex:1;display:flex;min-height:0}
    #tree{width:290px;background:#252526;border-right:1px solid #333;overflow:auto;padding:6px;font-size:13px}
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
    #status{display:flex;gap:16px;background:#007acc;color:#fff;font-size:12px;padding:4px 10px;flex-wrap:wrap}
    .kw{color:#569cd6}.str{color:#ce9178}.com{color:#6a9955;font-style:italic}.num{color:#b5cea8}.var{color:#9cdcfe}.tag{color:#4ec9b0}.fn{color:#dcdcaa}
    #empty{padding:30px;color:#888}
    </style></head><body>
    <div id="top">
      <span class="logo">&#9673; Nexa Code</span>
      <button id="btnSave">Guardar (Ctrl+S)</button>
      <button class="ghost" id="btnNew">Archivo nuevo</button>
      <input type="text" id="newpath" placeholder="Ruta del archivo nuevo" style="display:none;width:320px">
      <button class="ghost" id="btnFind">Buscar</button>
      <button class="ghost" id="btnWrap">Ajuste de linea</button>
      <button class="ghost" id="btnMinus">A-</button>
      <button class="ghost" id="btnPlus">A+</button>
      <a href="index.php" style="color:#fbbf24;font-size:12px;margin-left:auto">Volver a Nexa Files</a>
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
  <strong>Buscar en TODA la PC (Everything):</strong>
  <input type="text" name="q" placeholder="nombre o parte, ej. chronicles o .apk">
  <button type="submit">Buscar</button>
  <span class="mut">Instantaneo, usa el indice de Everything.</span>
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
    <strong>Ruta:</strong> <?php echo $path === '' ? '(unidades)' : h($path); ?>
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
    <strong>Lote:</strong>
    <input type="text" id="dest" placeholder="Carpeta destino (copiar/mover) o nombre del .zip" style="min-width:320px">
    <button class="ghost" onclick="batch('copy')">Copiar</button>
    <button class="ghost" onclick="batch('rename')">Mover</button>
    <button class="ghost" onclick="batch('zip')">Zip</button>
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
  ?>
    <tr>
      <td><input type="checkbox" class="sel" value="<?php echo h($full); ?>"></td>
      <td><?php echo $isDir ? '<a href="' . h(url_for(array('path' => $full))) . '">' . h($name) . '</a>' : h($name); ?></td>
      <td><?php echo $isDir ? 'Carpeta' : 'Archivo'; ?></td>
      <td><?php echo $isDir ? '-' : h(fmt_size(@filesize($full))); ?></td>
      <td><?php echo h(date('Y-m-d H:i', @filemtime($full))); ?></td>
      <td>
        <?php if (!$isDir): ?>
          <a href="<?php echo h(url_for(array('action' => 'edit', 'path' => $full))); ?>">Editar</a> ·
          <a href="<?php echo h(url_for(array('action' => 'code', 'path' => $full))); ?>">Código</a> ·
          <?php if ($isImg) echo '<a href="' . h(url_for(array('action' => 'view', 'path' => $full))) . '">Ver</a> · '; ?>
          <a href="<?php echo h(url_for(array('action' => 'download', 'path' => $full))); ?>">Descargar</a> ·
        <?php endif; ?>
        <a href="<?php echo h(url_for(array('action' => 'copy_form', 'path' => $full))); ?>">Copiar</a> ·
        <a href="<?php echo h(url_for(array('action' => 'rename_form', 'path' => $full))); ?>">Renombrar</a> ·
        <a href="<?php echo h(url_for(array('action' => 'confirm_delete', 'path' => $full))); ?>">Borrar</a>
      </td>
    </tr>
  <?php endforeach; ?>
  </table>

  <div class="bar">
    <form id="upform" enctype="multipart/form-data">
      <strong>Subir archivo a esta carpeta:</strong>
      <input type="file" name="file" required> <button type="submit">Subir</button> <span id="upmsg" class="mut"></span>
    </form>
    <hr>
    <strong>Crear:</strong>
    <input type="text" id="newname" placeholder="nombre (ej. carpeta-nueva o archivo.txt)">
    <button onclick="doCreate('dir')">Carpeta</button>
    <button onclick="doCreate('file')">Archivo vacio</button>
    <span id="crmsg" class="mut"></span>
  </div>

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
  </script>
  <?php elseif ($path !== ''): ?>
    <p>La ruta no existe o no es una carpeta: <?php echo h($path); ?></p>
  <?php else: ?>
    <p class="mut">Elige una unidad para empezar.</p>
  <?php endif; ?>
<?php endif; ?>
</body></html>
