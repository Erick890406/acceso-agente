# Revoca el Nexa GUI Agent por completo.
Unregister-ScheduledTask -TaskName 'NexaGUI' -Confirm:$false -ErrorAction SilentlyContinue
Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" |
  Where-Object { $_.CommandLine -like '*nexa-gui-agent*' } |
  ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
Write-Host 'Nexa GUI desinstalado. La carpeta C:\nexa-gui queda en disco; borrala si queres.'
