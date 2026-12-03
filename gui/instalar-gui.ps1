# Instala el Nexa GUI Agent: copia el agente a C:\nexa-gui y crea una
# tarea programada que lo arranca en la sesion interactiva al iniciar sesion.
# Ejecutar una vez (doble clic en instalar-gui.cmd). No abre puertos.
$ErrorActionPreference = 'Stop'
$dest = 'C:\nexa-gui'
New-Item -ItemType Directory -Force -Path $dest, "$dest\inbox", "$dest\outbox" | Out-Null
Copy-Item (Join-Path $PSScriptRoot 'nexa-gui-agent.ps1') "$dest\nexa-gui-agent.ps1" -Force
$action  = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$dest\nexa-gui-agent.ps1`""
$trigger = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
$principal = New-ScheduledTaskPrincipal -UserId $env:USERNAME -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName 'NexaGUI' -Action $action -Trigger $trigger -Principal $principal -Force | Out-Null
Start-ScheduledTask -TaskName 'NexaGUI'
Write-Host 'Nexa GUI instalado y arrancado. El agente vive en C:\nexa-gui'
Write-Host 'Para quitarlo: desinstalar-gui.ps1'
