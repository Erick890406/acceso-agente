# ============================================================
#  ACCESO AGENTE - Desinstalador
#  Detiene el servidor SSH y quita la clave del agente.
#  Para un corte inmediato basta con esto; el componente de
#  Windows puede quedarse instalado sin riesgo (queda apagado).
# ============================================================

$ErrorActionPreference = 'SilentlyContinue'

$esAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $esAdmin) {
    Start-Process powershell -Verb RunAs -ArgumentList "-ExecutionPolicy Bypass -File `"$PSCommandPath`""
    exit
}

Write-Host ""
Write-Host "  Quitando el acceso del agente..." -ForegroundColor Cyan

Stop-Service sshd
Set-Service -Name sshd -StartupType Disabled
Write-Host "  [OK] Servicio SSH detenido y deshabilitado." -ForegroundColor Green

# Quitar TODAS las claves autorizadas (la forma simple y segura:
# renombrar el archivo; Windows deja de aceptar cualquier clave).
$archivoKeys = "$env:ProgramData\ssh\administrators_authorized_keys"
if (Test-Path $archivoKeys) {
    Rename-Item $archivoKeys "administrators_authorized_keys.bak-$(Get-Date -Format yyyyMMddHHmmss)"
    Write-Host "  [OK] Claves de administrador desactivadas." -ForegroundColor Green
}
$archivoUser = Join-Path $env:USERPROFILE '.ssh\authorized_keys'
if (Test-Path $archivoUser) {
    Rename-Item $archivoUser "authorized_keys.bak-$(Get-Date -Format yyyyMMddHHmmss)"
    Write-Host "  [OK] Claves de tu carpeta de usuario desactivadas." -ForegroundColor Green
}

Write-Host ""
Write-Host "  LISTO: ningun agente puede entrar por SSH a esta PC." -ForegroundColor White
Write-Host "  (Para desinstalar el componente por completo: Configuracion >" -ForegroundColor DarkGray
Write-Host "   Aplicaciones > Caracteristicas opcionales > Servidor OpenSSH > Desinstalar.)" -ForegroundColor DarkGray
Write-Host ""
Read-Host "Pulsa Enter para cerrar"
