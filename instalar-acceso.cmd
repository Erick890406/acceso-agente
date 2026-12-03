@echo off
REM Doble clic aqui para instalar el acceso SSH de tu agente.
cd /d "%~dp0"
powershell -ExecutionPolicy Bypass -File "%~dp0instalar-acceso.ps1"
