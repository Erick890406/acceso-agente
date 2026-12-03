# Nexa GUI Agent v1 - corre en la sesion interactiva de Windows de Erick.
# Nexa (por SSH) deja comandos JSON en C:\nexa-gui\inbox\
# El agente los ejecuta en el escritorio real y deja el resultado
# (y capturas) en C:\nexa-gui\outbox\ para que Nexa los recoja por SSH.
# Sin puertos abiertos: todo viaja por los archivos + SSH/Tailscale.

$ErrorActionPreference = 'Stop'
$base  = 'C:\nexa-gui'
$inbox = Join-Path $base 'inbox'
$outbox = Join-Path $base 'outbox'
New-Item -ItemType Directory -Force -Path $inbox, $outbox | Out-Null

Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing
Add-Type @"
using System;
using System.Runtime.InteropServices;
public class Win32 {
  [DllImport("user32.dll")] public static extern bool SetCursorPos(int x, int y);
  [DllImport("user32.dll")] public static extern void mouse_event(uint flags, uint dx, uint dy, uint data, UIntPtr extra);
  [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr hWnd);
  public const uint LEFTDOWN = 0x0002, LEFTUP = 0x0004, RIGHTDOWN = 0x0008, RIGHTUP = 0x0010;
}
"@

function Take-Screenshot([string]$path) {
  $b = [System.Windows.Forms.Screen]::PrimaryScreen.Bounds
  $bmp = New-Object System.Drawing.Bitmap $b.Width, $b.Height
  $g = [System.Drawing.Graphics]::FromImage($bmp)
  $g.CopyFromScreen($b.Location, [System.Drawing.Point]::Empty, $b.Size)
  $bmp.Save($path, [System.Drawing.Imaging.ImageFormat]::Png)
  $g.Dispose(); $bmp.Dispose()
}

function Do-Click([int]$x, [int]$y, [string]$button = 'left', [int]$times = 1) {
  [Win32]::SetCursorPos($x, $y) | Out-Null
  Start-Sleep -Milliseconds 120
  for ($i = 0; $i -lt $times; $i++) {
    if ($button -eq 'right') { [Win32]::mouse_event([Win32]::RIGHTDOWN,0,0,0,[UIntPtr]::Zero); [Win32]::mouse_event([Win32]::RIGHTUP,0,0,0,[UIntPtr]::Zero) }
    else { [Win32]::mouse_event([Win32]::LEFTDOWN,0,0,0,[UIntPtr]::Zero); [Win32]::mouse_event([Win32]::LEFTUP,0,0,0,[UIntPtr]::Zero) }
    Start-Sleep -Milliseconds 90
  }
}

while ($true) {
  $cmdFile = Get-ChildItem $inbox -Filter *.json -ErrorAction SilentlyContinue | Sort-Object Name | Select-Object -First 1
  if ($cmdFile) {
    $id = [IO.Path]::GetFileNameWithoutExtension($cmdFile.Name)
    $result = @{ id = $id; ok = $false; action = ''; detail = '' }
    try {
      $raw = $null
      for ($try = 0; $try -lt 12 -and -not $raw; $try++) {
        try { $raw = Get-Content $cmdFile.FullName -Raw } catch { Start-Sleep -Milliseconds 400 }
      }
      if (-not $raw) { throw 'no se pudo leer el comando (archivo ocupado)' }
      $cmd = $raw | ConvertFrom-Json
      $result.action = $cmd.action
      switch ($cmd.action) {
        'screenshot' { Take-Screenshot (Join-Path $outbox "$id.png"); $result.detail = "$id.png" }
        'click'      { Do-Click $cmd.x $cmd.y 'left' 1; $result.detail = "click $($cmd.x),$($cmd.y)" }
        'dblclick'   { Do-Click $cmd.x $cmd.y 'left' 2; $result.detail = "dblclick $($cmd.x),$($cmd.y)" }
        'rightclick' { Do-Click $cmd.x $cmd.y 'right' 1; $result.detail = "rightclick $($cmd.x),$($cmd.y)" }
        'type'       { [System.Windows.Forms.SendKeys]::SendWait($cmd.text); $result.detail = 'typed' }
        'key'        { [System.Windows.Forms.SendKeys]::SendWait($cmd.keys); $result.detail = "key $($cmd.keys)" }
        'launch'     { Start-Process $cmd.program; $result.detail = "launched $($cmd.program)" }
        'windows'    {
          $wins = Get-Process | Where-Object { $_.MainWindowTitle } | ForEach-Object { $_.MainWindowTitle }
          $result.detail = ($wins -join "`n")
        }
        'focus'      {
          $p = Get-Process | Where-Object { $_.MainWindowTitle -like "*$($cmd.title)*" } | Select-Object -First 1
          if ($p) { [Win32]::SetForegroundWindow($p.MainWindowHandle) | Out-Null; $result.detail = "focused $($p.MainWindowTitle)" }
          else { throw "ventana no encontrada: $($cmd.title)" }
        }
        default { throw "accion no soportada: $($cmd.action)" }
      }
      $result.ok = $true
    } catch { $result.detail = $_.Exception.Message }
    $result | ConvertTo-Json | Set-Content (Join-Path $outbox "$id.result.json") -Encoding UTF8
    Remove-Item $cmdFile.FullName -Force
  }
  Start-Sleep -Milliseconds 400
}
