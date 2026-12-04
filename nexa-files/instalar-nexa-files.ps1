# Nexa Files v2.6.1 - Instalador
# - Copia todo (codigo, convert-worker, es.exe, assets Phosphor) a
#   C:\laragon\www\nexa-files (o la ruta que pases con -Destino).
# - Crea config.php y secret.php desde los ejemplos SOLO si no
#   existen (nunca pisa tus credenciales); el token inicial es
#   aleatorio y se muestra UNA vez al final: apuntalo.
# - Crea media-jobs\ y media-cache\ con su .htaccess de denegacion.
# - Revisa PHP, Everything y FFmpeg e informa (los dos ultimos son
#   OPCIONALES: sin Everything la busqueda global usa el modo
#   compatible; sin FFmpeg no hay multimedia/conversiones).
param([string]$Destino = 'C:\laragon\www\nexa-files')
$ErrorActionPreference = 'Stop'
$src = Split-Path -Parent $MyInvocation.MyCommand.Path
New-Item -ItemType Directory -Force -Path $Destino | Out-Null
foreach ($f in 'index.php','convert-worker.php','es.exe','.htaccess','README.md') {
  Copy-Item (Join-Path $src $f) (Join-Path $Destino $f) -Force
  Write-Host "copiado $f"
}
Copy-Item (Join-Path $src 'assets') $Destino -Recurse -Force
Write-Host 'copiado assets\phosphor (iconos)'
foreach ($d in 'media-jobs','media-cache') {
  $p = Join-Path $Destino $d
  New-Item -ItemType Directory -Force -Path $p | Out-Null
  Copy-Item (Join-Path $src "$d\.htaccess") (Join-Path $p '.htaccess') -Force
}
if (-not (Test-Path (Join-Path $Destino 'config.php'))) {
  Copy-Item (Join-Path $src 'config.php.ejemplo') (Join-Path $Destino 'config.php')
  Write-Host 'creado config.php (desde el ejemplo)'
}
if (-not (Test-Path (Join-Path $Destino 'secret.php'))) {
  $tok = -join ((48..57 + 97..122) | Get-Random -Count 32 | ForEach-Object { [char]$_ })
  $tpl = Get-Content (Join-Path $src 'secret.php.ejemplo') -Raw
  $tpl = $tpl -replace 'PEGA-AQUI-TU-TOKEN', $tok
  Set-Content (Join-Path $Destino 'secret.php') $tpl
  Write-Host ''
  Write-Host "creado secret.php con un token aleatorio. TU TOKEN: $tok" -ForegroundColor Yellow
  Write-Host 'Apuntalo: es la clave de acceso a Nexa Files. No lo compartas.' -ForegroundColor Yellow
}
$php = Get-ChildItem C:\laragon\bin\php\*\php.exe -ErrorAction SilentlyContinue | Select-Object -First 1
if ($php) { & $php.FullName -l (Join-Path $Destino 'index.php'); & $php.FullName -l (Join-Path $Destino 'convert-worker.php') }
else { Write-Host 'AVISO: no se encontro PHP de Laragon; verifica la sintaxis con tu servidor local.' }
$ev = Get-Process Everything -ErrorAction SilentlyContinue
if ($ev) { Write-Host 'Everything: corriendo (busqueda global instantanea).' }
else { Write-Host 'Everything: no detectado. La busqueda global usara el modo compatible (lento). Para busqueda instantanea instalalo gratis de voidtools.com y dejalo abierto.' }
$ff = Get-Command ffmpeg -ErrorAction SilentlyContinue
if ($ff) { Write-Host "FFmpeg: $($ff.Source)" } else { Write-Host 'FFmpeg: no detectado. Sin el no hay multimedia, convertidor ni compresor. Instalalo con: winget install Gyan.FFmpeg' }
Write-Host ''
Write-Host "Nexa Files v2.6.1 instalado en $Destino"
Write-Host 'Abri http://localhost/nexa-files/ y entra con tu token.'
