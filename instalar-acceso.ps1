# ============================================================
#  ACCESO AGENTE - Instalador de acceso SSH para tu agente
#  Instala el Servidor OpenSSH de Windows, lo enciende, lo
#  limita a la red privada de Tailscale y autoriza la clave
#  publica de tu agente. Sin contrasenas: solo entra esa clave.
# ============================================================

param([string]$ClavePublica = "")

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

function Mensaje($texto) { Write-Host ""; Write-Host "  $texto" -ForegroundColor Cyan }
function Ok($texto)      { Write-Host "  [OK] $texto" -ForegroundColor Green }
function Aviso($texto)   { Write-Host "  [!]  $texto" -ForegroundColor Yellow }

Write-Host ""
Write-Host "  ==================================================" -ForegroundColor DarkCyan
Write-Host "    ACCESO AGENTE - instalador de acceso SSH" -ForegroundColor White
Write-Host "  ==================================================" -ForegroundColor DarkCyan

# --- 1. Pedir permisos de administrador si no los hay -------
$esAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $esAdmin) {
    Mensaje "Necesito permisos de administrador: se abrira otra ventana, acepta el aviso..."
    $args = "-ExecutionPolicy Bypass -File `"$PSCommandPath`""
    if ($ClavePublica -ne "") { $args += " -ClavePublica `"$ClavePublica`"" }
    Start-Process powershell -Verb RunAs -ArgumentList $args -WorkingDirectory (Split-Path $PSCommandPath)
    exit
}

# --- 2. Conseguir la clave publica del agente ---------------
if ($ClavePublica -eq "") {
    $archivoClave = Join-Path (Split-Path $PSCommandPath) 'clave.txt'
    if (Test-Path $archivoClave) {
        $ClavePublica = (Get-Content $archivoClave -Raw).Trim()
    }
}
if ($ClavePublica -eq "" -or $ClavePublica -like "*PEGA-AQUI*") {
    Mensaje "Pega la CLAVE PUBLICA de tu agente (empieza con ssh-ed25519 o ssh-rsa) y pulsa Enter:"
    $ClavePublica = (Read-Host).Trim()
}
if ($ClavePublica -notmatch '^ssh-(ed25519|rsa|ecdsa)\s+') {
    Aviso "Eso no parece una clave publica SSH. Cerrando sin cambios."
    Read-Host "Pulsa Enter para salir"
    exit 1
}
Ok "Clave del agente recibida."

# --- 3. Instalar el Servidor OpenSSH si falta ---------------
if (-not (Get-Service sshd -ErrorAction SilentlyContinue)) {
    Mensaje "Instalando el Servidor OpenSSH de Windows (puede tardar unos minutos)..."
    Add-WindowsCapability -Online -Name OpenSSH.Server~~~~0.0.1.0 | Out-Null
}
Ok "Servidor OpenSSH presente."

# --- 4. Encenderlo y dejarlo automatico ---------------------
Set-Service -Name sshd -StartupType Automatic
Start-Service sshd
Ok "Servicio SSH encendido y automatico."

# --- 5. Firewall: solo desde la red de Tailscale ------------
try {
    $regla = Get-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -ErrorAction SilentlyContinue
    if ($regla) {
        $regla | Get-NetFirewallAddressFilter | Set-NetFirewallAddressFilter -RemoteAddress '100.64.0.0/10'
        Ok "Firewall: el puerto 22 solo acepta conexiones de Tailscale."
    }
} catch { Aviso "No se pudo limitar la regla del firewall (no es critico)." }

# --- 6. Autorizar la clave (cuentas administradoras) --------
$archivoKeys = "$env:ProgramData\ssh\administrators_authorized_keys"
if (-not (Test-Path $archivoKeys)) { New-Item -ItemType File -Path $archivoKeys -Force | Out-Null }
$contenido = Get-Content $archivoKeys -Raw
if ($contenido -notlike "*$($ClavePublica.Split(' ')[1])*") {
    Add-Content -Path $archivoKeys -Value $ClavePublica -Encoding ascii
}
# Permisos por SID (no por nombre): funciona en Windows en cualquier
# idioma. S-1-5-32-544 = Administradores, S-1-5-18 = SYSTEM.
icacls.exe $archivoKeys /inheritance:r /grant "*S-1-5-32-544:F" /grant "*S-1-5-18:F" | Out-Null
Ok "Clave autorizada para cuentas administradoras."

# --- 7. Tambien en la carpeta del usuario (cuentas normales) -
$carpetaSsh = Join-Path $env:USERPROFILE '.ssh'
if (-not (Test-Path $carpetaSsh)) { New-Item -ItemType Directory -Path $carpetaSsh | Out-Null }
$archivoUser = Join-Path $carpetaSsh 'authorized_keys'
if (-not (Test-Path $archivoUser)) { New-Item -ItemType File -Path $archivoUser -Force | Out-Null }
$contenidoUser = Get-Content $archivoUser -Raw
if ($contenidoUser -notlike "*$($ClavePublica.Split(' ')[1])*") {
    Add-Content -Path $archivoUser -Value $ClavePublica -Encoding ascii
}
Ok "Clave autorizada tambien en tu carpeta de usuario."

# --- 8. Resumen para el agente -------------------------------
$ipTailscale = ""
try {
    $ipTailscale = (Get-NetIPAddress -InterfaceAlias 'Tailscale' -AddressFamily IPv4 -ErrorAction Stop).IPAddress
} catch { }
Write-Host ""
Write-Host "  ==================================================" -ForegroundColor DarkCyan
Write-Host "    LISTO. Dile a tu agente: ""ya esta instalado""" -ForegroundColor White
Write-Host "    Equipo:  $env:COMPUTERNAME" -ForegroundColor White
Write-Host "    Usuario: $env:USERNAME" -ForegroundColor White
if ($ipTailscale -ne "") { Write-Host "    IP Tailscale: $ipTailscale" -ForegroundColor White }
Write-Host "  ==================================================" -ForegroundColor DarkCyan
Write-Host ""
Read-Host "Pulsa Enter para cerrar"
